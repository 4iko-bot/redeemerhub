<?php
$allowedRoles = ['principal', 'treasury'];
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/_nav.php';
require_once __DIR__ . '/../includes/school.php';

$gradeLevels = get_grade_level_names();
$categories = ['tuition' => 'Tuition (part of the payment plan)', 'books' => 'Books', 'uniform' => 'Uniform'];

$message = '';
$errors = [];

//SCHOOL YEAR EDIT
$years = $pdo->query('SELECT sy_id, sy_label, sy_is_current FROM school_years ORDER BY sy_start_date DESC')->fetchAll();
$currentSy = get_current_school_year($pdo);
$syId = (int) ($_GET['sy'] ?? $_POST['sy_id'] ?? $currentSy['sy_id']);
$syLabel = '';
foreach ($years as $y) { if ((int) $y['sy_id'] === $syId) $syLabel = $y['sy_label']; }
if ($syLabel === '') { $syId = (int) $currentSy['sy_id']; $syLabel = $currentSy['sy_label']; }

// ===== HANDLE ACTIONS =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_fee') {
        $feeId    = (int) ($_POST['fee_id'] ?? 0);
        $label    = trim($_POST['label'] ?? '');
        $category = array_key_exists($_POST['category'] ?? '', $categories) ? $_POST['category'] : 'tuition';
        $amount   = trim($_POST['amount'] ?? '');
        $grade    = trim($_POST['grade_level'] ?? '');

        if ($label === '') $errors[] = 'A fee label is required.';
        if (!is_numeric($amount) || (float) $amount < 0) $errors[] = 'Enter a valid amount (0 or more).';
        if ($grade !== '' && !in_array($grade, $gradeLevels, true)) $errors[] = 'Invalid grade level.';

        if (empty($errors)) {
            if ($feeId) {
                $pdo->prepare('UPDATE fee_schedule SET fee_label = ?, fee_category = ?, fee_amount = ?, fee_grade_level = ? WHERE fee_id = ? AND fee_sy_id = ?')
                    ->execute([$label, $category, $amount, $grade !== '' ? $grade : null, $feeId, $syId]);
                $message = 'Fee updated.';
            } else {
                $pdo->prepare('INSERT INTO fee_schedule (fee_label, fee_category, fee_amount, fee_grade_level, fee_sy_id, fee_created_by) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$label, $category, $amount, $grade !== '' ? $grade : null, $syId, $loggedInUserId]);
                $message = 'Fee added.';
            }
        }
    }

    if ($action === 'toggle_fee') {
        $pdo->prepare('UPDATE fee_schedule SET fee_is_active = 1 - fee_is_active WHERE fee_id = ? AND fee_sy_id = ?')
            ->execute([(int) ($_POST['fee_id'] ?? 0), $syId]);
        $message = 'Fee status updated.';
    }

    if ($action === 'delete_fee') {
        $pdo->prepare('DELETE FROM fee_schedule WHERE fee_id = ? AND fee_sy_id = ?')
            ->execute([(int) ($_POST['fee_id'] ?? 0), $syId]);
        $message = 'Fee deleted.';
    }

    if ($action === 'copy_from') {
        $fromSy = (int) ($_POST['from_sy'] ?? 0);
        if ($fromSy && $fromSy !== $syId) {
            $stmt = $pdo->prepare(
                'INSERT INTO fee_schedule (fee_label, fee_category, fee_amount, fee_grade_level, fee_sy_id, fee_is_active, fee_created_by)
                 SELECT fee_label, fee_category, fee_amount, fee_grade_level, ?, fee_is_active, ? FROM fee_schedule WHERE fee_sy_id = ?'
            );
            $stmt->execute([$syId, $loggedInUserId, $fromSy]);
            $message = $stmt->rowCount() . ' fee(s) copied.';
        }
    }

    if ($action === 'upload_pricelist') {
        $kind = $_POST['kind'] ?? '';
        if (in_array($kind, ['uniform', 'books'], true) && isset($_FILES['pricelist']) && $_FILES['pricelist']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['pricelist']['name'], PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                $errors[] = 'Only PDF files are accepted.';
            } else {
                $dir = __DIR__ . '/../uploads/fee_references/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                move_uploaded_file($_FILES['pricelist']['tmp_name'], $dir . $syId . '_' . $kind . '_fees.pdf');
                $message = ucfirst($kind) . ' price list uploaded.';
            }
        } else {
            $errors[] = 'Please choose a PDF to upload.';
        }
    }

    if ($action === 'save_plan') {
        $labels  = $_POST['pi_label'] ?? [];
        $dues    = $_POST['pi_due'] ?? [];
        $percent = $_POST['pi_percent'] ?? [];
        $rows = [];
        foreach ($labels as $i => $lab) {
            $lab = trim($lab);
            if ($lab === '') continue;
            $pct = trim($percent[$i] ?? '');
            $due = trim($dues[$i] ?? '');
            if (!is_numeric($pct) || (float) $pct <= 0) { $errors[] = 'Each installment needs a percentage above 0.'; break; }
            if ($due !== '' && !DateTime::createFromFormat('Y-m-d', $due)) { $errors[] = 'Invalid due date.'; break; }
            $rows[] = ['label' => $lab, 'due' => $due !== '' ? $due : null, 'pct' => (float) $pct];
        }
        if (empty($errors) && empty($rows)) $errors[] = 'Add at least one installment.';
        if (empty($errors) && abs(array_sum(array_column($rows, 'pct')) - 100) > 0.001) {
            $errors[] = 'Installment percentages must add up to exactly 100% (currently ' . rtrim(rtrim(number_format(array_sum(array_column($rows, 'pct')), 2), '0'), '.') . '%).';
        }

        if (empty($errors)) {
            $maxUsed = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(p.paym_fee_type, 13) AS UNSIGNED)), 0)
                                      FROM payments p JOIN enrollments e ON e.enrollment_id = p.paym_enrollment_id
                                      WHERE e.enrollment_sy_id = ? AND p.paym_fee_type LIKE 'installment\\_%' AND p.paym_status IN ('pending','verified')");
            $maxUsed->execute([$syId]);
            $maxUsed = (int) $maxUsed->fetchColumn();
            if (count($rows) < $maxUsed) {
                $errors[] = "Payments already exist for installment #$maxUsed, so the plan needs at least $maxUsed installments.";
            }
        }
        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM payment_installments WHERE pi_sy_id = ?')->execute([$syId]);
                $ins = $pdo->prepare('INSERT INTO payment_installments (pi_sy_id, pi_order, pi_label, pi_due_date, pi_percent) VALUES (?, ?, ?, ?, ?)');
                foreach ($rows as $i => $r) $ins->execute([$syId, $i + 1, $r['label'], $r['due'], $r['pct']]);
                $pdo->commit();
                $message = 'Payment plan saved.';
            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Could not save the payment plan.';
            }
        }
    }
}

// ===== LOAD DATA =====
$gradeFilter = $_GET['grade'] ?? '';
$sql = 'SELECT * FROM fee_schedule WHERE fee_sy_id = ?';
$params = [$syId];
if ($gradeFilter !== '' && in_array($gradeFilter, $gradeLevels, true)) {
    $sql .= " AND (fee_grade_level IS NULL OR fee_grade_level = '' OR fee_grade_level = ?)";
    $params[] = $gradeFilter;
} else {
    $gradeFilter = '';
}
$sql .= ' ORDER BY fee_category, fee_grade_level IS NOT NULL, fee_grade_level, fee_label';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$fees = $stmt->fetchAll();

$planStmt = $pdo->prepare('SELECT * FROM payment_installments WHERE pi_sy_id = ? ORDER BY pi_order');
$planStmt->execute([$syId]);
$plan = $planStmt->fetchAll();
if (!$plan) $plan[] = ['pi_label' => 'Downpayment', 'pi_due_date' => null, 'pi_percent' => ''];

// TUITION TOTALS PER GRADE
$totals = [];
foreach ($gradeLevels as $g) {
    $sum = array_sum(array_column(get_tuition_fees($pdo, $syId, $g), 'fee_amount'));
    if ($sum > 0) $totals[$g] = $sum;
}

$priceListDir = __DIR__ . '/../uploads/fee_references/';
$priceLists = [
    'uniform' => ['label' => 'Uniform price list'],
    'books'   => ['label' => 'Book price list'],
];
foreach ($priceLists as $k => &$pl) {
    $pl['file'] = $syId . '_' . $k . '_fees.pdf';
    $pl['exists'] = file_exists($priceListDir . $pl['file']);
}
unset($pl);

$inputClass = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Fee Schedule', 'Set the fees and the payment plan for a school year. The parents\' Payments page and the Certificate of Registration are generated from this.') ?>
  <?= finance_tabs('fees', $loggedInUserRole) ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if (!empty($errors)): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>

  <!-- Toolbar -->
  <div class="<?= UI_CARD ?> p-4 mb-6 flex flex-wrap gap-3 items-end justify-between">
    <form method="GET" class="flex flex-wrap gap-3 items-end">
      <div>
        <label class="<?= UI_LABEL ?>">School year</label>
        <select name="sy" class="<?= UI_INPUT ?> bg-white">
          <?php foreach ($years as $y): ?>
            <option value="<?= (int) $y['sy_id'] ?>" <?= (int) $y['sy_id'] === $syId ? 'selected' : '' ?>><?= htmlspecialchars($y['sy_label']) ?><?= $y['sy_is_current'] ? ' (current)' : '' ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="<?= UI_LABEL ?>">Grade level</label>
        <select name="grade" class="<?= UI_INPUT ?> bg-white">
          <option value="">All grade levels</option>
          <?php foreach ($gradeLevels as $g): ?><option value="<?= $g ?>" <?= $gradeFilter === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="<?= UI_BTN_PRIMARY ?>">Filter</button>
      <?php if ($gradeFilter !== ''): ?><a href="fee_schedule.php?sy=<?= $syId ?>" class="text-sm text-gray-500 hover:text-gray-700 py-2">Clear</a><?php endif; ?>
    </form>
    <div class="flex flex-wrap items-center gap-3">
      <?php if (count($years) > 1): ?>
        <form method="POST" class="flex items-center gap-2" onsubmit="return confirm('Copy all fees from the selected year into S.Y. <?= htmlspecialchars($syLabel) ?>? Existing fees here are kept.');">
          <input type="hidden" name="action" value="copy_from"><input type="hidden" name="sy_id" value="<?= $syId ?>">
          <select name="from_sy" class="<?= UI_INPUT ?> bg-white">
            <?php foreach ($years as $y): if ((int) $y['sy_id'] === $syId) continue; ?>
              <option value="<?= (int) $y['sy_id'] ?>">Copy fees from <?= htmlspecialchars($y['sy_label']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="<?= UI_BTN_NEUTRAL ?>">Copy</button>
        </form>
      <?php endif; ?>
      <button type="button" onclick="openFee(null)" class="<?= UI_BTN_FOREST ?>">+ Add Fee</button>
    </div>
  </div>

  <div class="space-y-6">
    <!-- FEES + TUITION PER GRADE -->
    <div class="space-y-6 min-w-0">
      <div class="<?= UI_CARD ?> overflow-hidden">
        <div class="p-6 pb-4">
          <h2 class="text-lg font-bold text-gray-900">Fees · S.Y. <?= htmlspecialchars($syLabel) ?></h2>
          <p class="text-sm text-gray-500">Tuition fees make up the payment plan. Books and uniform are listed for reference.</p>
        </div>
        <div class="overflow-x-auto border-t border-gray-200">
          <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
              <tr class="<?= UI_THEAD_ROW ?>">
                <th class="<?= UI_TH ?>">Fee</th><th class="<?= UI_TH ?>">Category</th><th class="<?= UI_TH ?>">Applies to</th>
                <th class="<?= UI_TH ?>">Amount</th><th class="<?= UI_TH ?>">Status</th><th class="<?= UI_TH ?> text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <?php if (empty($fees)): ?>
                <tr><td colspan="6" class="px-5 py-10 text-center text-gray-500">No fees yet for this school year. Click "+ Add Fee" to start.</td></tr>
              <?php endif; ?>
              <?php foreach ($fees as $f): ?>
                <tr class="hover:bg-gray-50 <?= $f['fee_is_active'] ? '' : 'opacity-60' ?>">
                  <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($f['fee_label']) ?></td>
                  <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars(ucfirst($f['fee_category'])) ?></td>
                  <td class="<?= UI_TD ?> text-gray-700"><?= $f['fee_grade_level'] ? htmlspecialchars($f['fee_grade_level']) : 'All grade levels' ?></td>
                  <td class="<?= UI_TD ?> font-medium text-gray-900 whitespace-nowrap"><?= peso_fmt($f['fee_amount']) ?></td>
                  <td class="<?= UI_TD ?>"><?= ui_badge($f['fee_is_active'] ? 'green' : 'gray', $f['fee_is_active'] ? 'Active' : 'Inactive') ?></td>
                  <td class="<?= UI_TD ?>">
                    <div class="flex items-center justify-end gap-2">
                      <button type="button" onclick='openFee(<?= htmlspecialchars(json_encode(['id' => (int) $f['fee_id'], 'label' => $f['fee_label'], 'category' => $f['fee_category'], 'amount' => $f['fee_amount'], 'grade' => $f['fee_grade_level']]), ENT_QUOTES) ?>)' class="<?= UI_BTN_OUTLINE_SM ?>">Edit</button>
                      <form method="POST" class="inline">
                        <input type="hidden" name="action" value="toggle_fee"><input type="hidden" name="sy_id" value="<?= $syId ?>"><input type="hidden" name="fee_id" value="<?= (int) $f['fee_id'] ?>">
                        <button type="submit" class="<?= UI_BTN_NEUTRAL_SM ?>"><?= $f['fee_is_active'] ? 'Deactivate' : 'Activate' ?></button>
                      </form>
                      <form method="POST" class="inline" onsubmit="return confirm('Delete this fee?');">
                        <input type="hidden" name="action" value="delete_fee"><input type="hidden" name="sy_id" value="<?= $syId ?>"><input type="hidden" name="fee_id" value="<?= (int) $f['fee_id'] ?>">
                        <button type="submit" class="<?= UI_BTN_DANGER_SM ?>">Delete</button>
                      </form>
                    </div>
                  </td>
                </tr>
                <?php if ($f['fee_category'] === 'tuition' && $f['fee_is_active']): ?>
                <tr><td colspan="6" class="px-5 pb-4">
                  <details>
                    <summary class="cursor-pointer text-xs font-semibold text-primary">Installment breakdown for <?= htmlspecialchars($f['fee_label']) ?></summary>
                    <div class="grid md:grid-cols-3 gap-3 mt-3 items-start">
                      <?php foreach (PAYMENT_PLANS as $type => $meta): ?>
                        <div class="rounded-lg border border-gray-200 p-3">
                          <p class="text-xs font-bold text-gray-900 mb-2"><?= htmlspecialchars($meta['label']) ?></p>
                          <?php foreach (build_installments($pdo, $syId, (float) $f['fee_amount'], $type) as $i): ?>
                            <div class="flex justify-between gap-2 text-xs py-1">
                              <span class="text-gray-500"><?= htmlspecialchars($i['label']) ?> · <?= htmlspecialchars($i['date']) ?></span>
                              <span class="font-medium text-gray-900 whitespace-nowrap"><?= peso_fmt($i['amount']) ?></span>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </details>
                </td></tr>
                <?php endif; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="<?= UI_CARD_BODY ?>">
        <h2 class="<?= UI_H2 ?> mb-1">Tuition per grade level</h2>
        <p class="text-sm text-gray-500 mb-5">What a parent is assessed: the sum of active tuition fees for that grade.</p>
        <?php if (empty($totals)): ?>
          <p class="text-sm text-gray-500">No tuition fees set yet.</p>
        <?php else: ?>
          <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
            <?php foreach ($totals as $g => $sum): ?>
              <div class="rounded-lg border border-gray-200 px-4 py-3">
                <p class="text-xs text-gray-500"><?= htmlspecialchars($g) ?></p>
                <p class="text-base font-bold text-gray-900"><?= peso_fmt($sum) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- PAYMENT PLAN + PRICE LISTS -->
    <div class="space-y-6 min-w-0">
      <details class="<?= UI_CARD ?>"<?= ($errors && ($_POST['action'] ?? '') === 'save_plan') ? ' open' : '' ?>>
      <summary class="cursor-pointer p-6 text-sm font-semibold text-gray-900">Default plan for walk-in payments and older records</summary>
      <form method="POST" class="px-6 pb-6" id="planForm">
        <h2 class="<?= UI_H2 ?> mb-1">Payment plan</h2>
        <p class="text-sm text-gray-500 mb-5">Split the tuition into installments. The <span class="font-medium">1st row is the downpayment</span>: once Treasury verifies it, the student is enrolled. Leave the date blank for "Upon enrollment".</p>
        <input type="hidden" name="action" value="save_plan"><input type="hidden" name="sy_id" value="<?= $syId ?>">

        <div id="planRows" class="space-y-3">
          <?php foreach ($plan as $n => $row): ?>
            <div class="plan-row rounded-lg border border-gray-200 p-3">
              <div class="flex items-center gap-2 mb-2">
                <span class="plan-num w-6 h-6 rounded-full bg-primary text-white text-xs font-semibold flex items-center justify-center shrink-0"><?= $n + 1 ?></span>
                <input type="text" name="pi_label[]" value="<?= htmlspecialchars($row['pi_label']) ?>" placeholder="e.g. 1st Installment" class="<?= $inputClass ?>">
                <button type="button" onclick="removePlanRow(this)" class="text-gray-400 hover:text-status-red-text text-lg leading-none px-1" title="Remove">×</button>
              </div>
              <div class="grid grid-cols-[1fr_6rem] gap-2 pl-8">
                <input type="date" name="pi_due[]" value="<?= htmlspecialchars($row['pi_due_date'] ?? '') ?>" class="<?= $inputClass ?>" title="Due date">
                <div class="relative"><input type="number" name="pi_percent[]" step="0.01" min="0" max="100" value="<?= htmlspecialchars((string) ($row['pi_percent'] === '' ? '' : (float) $row['pi_percent'])) ?>" oninput="planTotal()" class="<?= $inputClass ?> pr-7" title="Percent of tuition"><span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-gray-400">%</span></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <button type="button" onclick="addPlanRow()" class="<?= UI_BTN_NEUTRAL_SM ?> mt-3">+ Add installment</button>

        <div class="mt-5 rounded-lg bg-gray-50 px-4 py-3 flex items-center justify-between">
          <span class="text-sm font-medium text-gray-700">Total</span>
          <span id="planTotal" class="text-sm font-bold">0%</span>
        </div>
        <p id="planHint" class="text-xs mt-1.5 text-gray-500">Percentages must add up to exactly 100%.</p>
        <button type="submit" id="planSave" class="<?= UI_BTN_PRIMARY ?> mt-4 w-full">Save payment plan</button>
      </form>
      </details>

      <div class="<?= UI_CARD_BODY ?>">
        <h2 class="<?= UI_H2 ?> mb-1">Price lists</h2>
        <p class="text-sm text-gray-500 mb-4">Optional PDFs for S.Y. <?= htmlspecialchars($syLabel) ?>. Parents see them on their Payments page.</p>
        <div class="space-y-3">
          <?php foreach ($priceLists as $kind => $pl): ?>
            <div class="border border-gray-200 rounded-lg px-4 py-3 flex items-center justify-between gap-3 flex-wrap">
              <div>
                <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($pl['label']) ?></p>
                <p class="text-xs text-gray-500"><?= $pl['exists'] ? 'Uploaded ' . date('M j, Y', filemtime($priceListDir . $pl['file'])) : 'Not yet uploaded' ?></p>
              </div>
              <div class="flex items-center gap-2">
                <?php if ($pl['exists']): ?><a href="../uploads/fee_references/<?= htmlspecialchars($pl['file']) ?>" target="_blank" class="<?= UI_BTN_OUTLINE_SM ?>">View</a><?php endif; ?>
                <form method="POST" enctype="multipart/form-data" class="inline-flex">
                  <input type="hidden" name="action" value="upload_pricelist"><input type="hidden" name="sy_id" value="<?= $syId ?>"><input type="hidden" name="kind" value="<?= $kind ?>">
                  <input type="file" name="pricelist" id="pl-<?= $kind ?>" accept=".pdf" class="hidden" onchange="this.form.submit()">
                  <label for="pl-<?= $kind ?>" class="cursor-pointer <?= UI_BTN_FOREST_SM ?>"><?= $pl['exists'] ? 'Replace' : 'Upload' ?></label>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ADD / EDIT FEE MODAL -->
<div id="feeModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-lg p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900" id="feeTitle">Add Fee</h3>
      <button type="button" onclick="closeFee()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="action" value="save_fee">
      <input type="hidden" name="sy_id" value="<?= $syId ?>">
      <input type="hidden" name="fee_id" id="feeId" value="">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Fee label</label>
        <input type="text" name="label" id="feeLabel" required placeholder="e.g. Tuition Fee" class="<?= $inputClass ?>">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Amount (₱)</label>
          <input type="number" name="amount" id="feeAmount" required min="0" step="0.01" class="<?= $inputClass ?>">
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Category</label>
          <select name="category" id="feeCategory" class="<?= $inputClass ?> bg-white">
            <?php foreach ($categories as $k => $lab): ?><option value="<?= $k ?>"><?= htmlspecialchars($lab) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Applies to</label>
        <select name="grade_level" id="feeGrade" class="<?= $inputClass ?> bg-white">
          <option value="">All grade levels</option>
          <?php foreach ($gradeLevels as $g): ?><option value="<?= $g ?>"><?= $g ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeFee()" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Cancel</button>
        <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
  var PLAN_INPUT = <?= json_encode($inputClass) ?>;
  function planTotal() {
    var sum = 0;
    document.querySelectorAll('#planRows input[name="pi_percent[]"]').forEach(function (i) { sum += parseFloat(i.value) || 0; });
    sum = Math.round(sum * 100) / 100;
    var ok = Math.abs(sum - 100) < 0.001;
    var t = document.getElementById('planTotal');
    t.textContent = sum + '%'; t.className = 'text-sm font-bold ' + (ok ? 'text-status-green-text' : 'text-status-red-text');
    document.getElementById('planHint').textContent = ok ? 'Looks good.' : (sum < 100 ? (Math.round((100 - sum) * 100) / 100) + '% still to assign.' : (Math.round((sum - 100) * 100) / 100) + '% over.');
    document.getElementById('planSave').disabled = !ok;
    document.getElementById('planSave').classList.toggle('opacity-50', !ok);
    document.getElementById('planSave').classList.toggle('cursor-not-allowed', !ok);
  }
  function renumberPlan() {
    document.querySelectorAll('#planRows .plan-num').forEach(function (n, i) { n.textContent = i + 1; });
  }
  function addPlanRow() {
    var rows = document.querySelectorAll('#planRows .plan-row');
    var clone = rows[rows.length - 1].cloneNode(true);
    clone.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    document.getElementById('planRows').appendChild(clone);
    renumberPlan(); planTotal();
  }
  function removePlanRow(btn) {
    if (document.querySelectorAll('#planRows .plan-row').length <= 1) return;
    btn.closest('.plan-row').remove(); renumberPlan(); planTotal();
  }
  document.addEventListener('DOMContentLoaded', planTotal);
  function openFee(fee) {
    document.getElementById('feeTitle').textContent = fee ? 'Edit Fee' : 'Add Fee';
    document.getElementById('feeId').value = fee ? fee.id : '';
    document.getElementById('feeLabel').value = fee ? fee.label : '';
    document.getElementById('feeAmount').value = fee ? fee.amount : '';
    document.getElementById('feeCategory').value = fee ? fee.category : 'tuition';
    document.getElementById('feeGrade').value = fee && fee.grade ? fee.grade : '';
    document.getElementById('feeModal').classList.remove('hidden');
    document.getElementById('feeModal').classList.add('flex');
  }
  function closeFee() {
    document.getElementById('feeModal').classList.add('hidden');
    document.getElementById('feeModal').classList.remove('flex');
  }
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Fee Schedule — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
