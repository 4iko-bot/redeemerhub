<?php
$allowedRoles = ['principal', 'ict_head'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';

$message = '';
$errors = [];

// ===== HANDLE ACTIONS =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_year') {
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate   = trim($_POST['end_date'] ?? '');
        $makeCurrent = !empty($_POST['make_current']);

        $startOk = DateTime::createFromFormat('Y-m-d', $startDate);
        $endOk   = DateTime::createFromFormat('Y-m-d', $endDate);

        if (!$startOk || !$endOk) {
            $errors[] = 'Please enter both a start and an end date.';
        } elseif ($endDate <= $startDate) {
            $errors[] = 'The end date must be after the start date.';
        } else {
            // Label is derived from the dates so it can't drift out of sync, e.g. 2027-2028.
            $label = $startOk->format('Y') . '-' . $endOk->format('Y');
            if ($startOk->format('Y') === $endOk->format('Y')) {
                $errors[] = 'A school year should span two calendar years (e.g. June 2027 to May 2028).';
            } else {
                $dupe = $pdo->prepare('SELECT sy_id FROM school_years WHERE sy_label = ? LIMIT 1');
                $dupe->execute([$label]);
                if ($dupe->fetch()) {
                    $errors[] = 'School year ' . $label . ' already exists.';
                }
            }
        }

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                if ($makeCurrent) {
                    $pdo->exec('UPDATE school_years SET sy_is_current = 0');
                }
                // New years start with enrollment CLOSED until staff opens it.
                $ins = $pdo->prepare('INSERT INTO school_years (sy_label, sy_start_date, sy_end_date, sy_is_current) VALUES (?, ?, ?, ?)');
                $ins->execute([$label, $startDate, $endDate, $makeCurrent ? 1 : 0]);
                $pdo->commit();
                $message = 'School year ' . $label . ' created.';
            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Could not create the school year. Please try again.';
            }
        }
    }

    if ($action === 'set_current') {
        $syId = (int) ($_POST['sy_id'] ?? 0);
        $check = $pdo->prepare('SELECT sy_label FROM school_years WHERE sy_id = ?');
        $check->execute([$syId]);
        $row = $check->fetch();
        if ($row) {
            $pdo->beginTransaction();
            try {
                $pdo->exec('UPDATE school_years SET sy_is_current = 0');
                $pdo->prepare('UPDATE school_years SET sy_is_current = 1 WHERE sy_id = ?')->execute([$syId]);
                $pdo->commit();
                $message = 'S.Y. ' . $row['sy_label'] . ' is now the current school year.';
            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Could not change the current school year.';
            }
        }
    }

    if ($action === 'save_period') {
        $syId  = (int) ($_POST['sy_id'] ?? 0);
        $start = trim($_POST['enroll_start'] ?? '');
        $end   = trim($_POST['enroll_end'] ?? '');

        if ($start !== '' && !DateTime::createFromFormat('Y-m-d', $start)) $errors[] = 'Invalid enrollment start date.';
        if ($end !== '' && !DateTime::createFromFormat('Y-m-d', $end))     $errors[] = 'Invalid enrollment end date.';
        if ($start !== '' && $end !== '' && $end < $start) $errors[] = 'The enrollment end date can\'t be before the start date.';

        if (empty($errors) && $syId) {
            $pdo->prepare('UPDATE school_years SET sy_enrollment_start = ?, sy_enrollment_end = ? WHERE sy_id = ?')
                ->execute([$start !== '' ? $start : null, $end !== '' ? $end : null, $syId]);
            $message = 'Enrollment dates saved.';
        }
    }

    if ($action === 'toggle_enrollment') {
        $syId = (int) ($_POST['sy_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? '') === 'open' ? 'open' : 'closed';
        if ($syId) {
            $pdo->prepare('UPDATE school_years SET sy_enrollment_status = ? WHERE sy_id = ?')->execute([$newStatus, $syId]);
            $message = $newStatus === 'open' ? 'Enrollment is now OPEN.' : 'Enrollment is now CLOSED.';
        }
    }
}

// ===== LOAD DATA =====
$years = $pdo->query(
    'SELECT sy.*,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_sy_id = sy.sy_id) AS enrollment_count,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_sy_id = sy.sy_id AND e.enrollment_status = "submitted") AS pending_count,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_sy_id = sy.sy_id AND e.enrollment_standing = "enrolled") AS enrolled_count,
            (SELECT COUNT(*) FROM sections sc WHERE sc.section_sy_id = sy.sy_id) AS section_count
     FROM school_years sy
     ORDER BY sy.sy_start_date DESC'
)->fetchAll();

$current = null;
foreach ($years as $y) {
    if ((int) $y['sy_is_current'] === 1) { $current = $y; break; }
}
$currentOpen = $current ? is_enrollment_open($current) : false;

$inputClass = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('School Years', 'Create school years, choose the current one, and open or close enrollment. Parents see only the current school year.',
      '<button type="button" onclick="openModal(\'addModal\')" class="' . UI_BTN_FOREST . '">+ New School Year</button>') ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if (!empty($errors)): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>

  <?php if ($current):
      $switchOn = ($current['sy_enrollment_status'] ?? 'closed') === 'open';
  ?>
    <!-- CURRENT SCHOOL YEAR -->
    <div class="<?= UI_CARD_BODY ?> mb-6">
      <div class="flex items-start justify-between gap-4 flex-wrap mb-6">
        <div>
          <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Current school year</p>
          <h2 class="text-2xl font-bold text-gray-900">S.Y. <?= htmlspecialchars($current['sy_label']) ?></h2>
          <p class="text-sm text-gray-500 mt-0.5"><?= date('M j, Y', strtotime($current['sy_start_date'])) ?> – <?= date('M j, Y', strtotime($current['sy_end_date'])) ?></p>
        </div>
        <?= ui_badge($currentOpen ? 'green' : 'red', $currentOpen ? 'Enrollment open' : 'Enrollment closed') ?>
      </div>

      <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <?php foreach ([['Applications', $current['enrollment_count']], ['Awaiting review', $current['pending_count']], ['Enrolled', $current['enrolled_count']], ['Sections', $current['section_count']]] as [$l, $n]): ?>
          <div class="rounded-lg border border-gray-200 px-4 py-3"><p class="text-xs text-gray-500"><?= $l ?></p><p class="text-xl font-bold text-gray-900"><?= (int) $n ?></p></div>
        <?php endforeach; ?>
      </div>

      <?php if ($switchOn && !$currentOpen): ?>
        <?= ui_alert('warning', 'The switch is ON, but today is outside the enrollment window below, so parents currently can\'t submit.') ?>
      <?php endif; ?>

      <div class="grid md:grid-cols-2 gap-6">
        <div class="rounded-xl border border-gray-200 p-5">
          <h3 class="<?= UI_H3 ?> mb-1">1. Enrollment switch</h3>
          <p class="text-sm text-gray-500 mb-4">
            <?= $switchOn ? 'Parents can register children and submit applications now.' : 'Parents can\'t start or submit new applications.' ?>
            Applications already submitted can still upload documents, pay and be reviewed.
          </p>
          <form method="POST" onsubmit="return confirm('<?= $switchOn ? 'Close enrollment? Parents will no longer be able to submit new applications.' : 'Open enrollment? Parents will be able to submit applications.' ?>');">
            <input type="hidden" name="action" value="toggle_enrollment"><input type="hidden" name="sy_id" value="<?= (int) $current['sy_id'] ?>">
            <input type="hidden" name="new_status" value="<?= $switchOn ? 'closed' : 'open' ?>">
            <button type="submit" class="<?= $switchOn ? UI_BTN_DANGER : UI_BTN_FOREST ?>"><?= $switchOn ? 'Close enrollment' : 'Open enrollment' ?></button>
          </form>
        </div>
        <form method="POST" class="rounded-xl border border-gray-200 p-5">
          <h3 class="<?= UI_H3 ?> mb-1">2. Enrollment window <span class="text-gray-400 font-normal">(optional)</span></h3>
          <p class="text-sm text-gray-500 mb-4">Only applies while the switch is ON. Leave blank for no date limit.</p>
          <input type="hidden" name="action" value="save_period"><input type="hidden" name="sy_id" value="<?= (int) $current['sy_id'] ?>">
          <div class="grid grid-cols-2 gap-3 mb-4">
            <div><label class="<?= UI_LABEL ?>">Opens</label><input type="date" name="enroll_start" value="<?= htmlspecialchars($current['sy_enrollment_start'] ?? '') ?>" class="<?= $inputClass ?>"></div>
            <div><label class="<?= UI_LABEL ?>">Closes</label><input type="date" name="enroll_end" value="<?= htmlspecialchars($current['sy_enrollment_end'] ?? '') ?>" class="<?= $inputClass ?>"></div>
          </div>
          <button type="submit" class="<?= UI_BTN_NEUTRAL ?>">Save dates</button>
        </form>
      </div>
    </div>
  <?php else: ?>
    <?= ui_alert('warning', 'No school year is set as current. Create one or set an existing year as current below.') ?>
  <?php endif; ?>

  <!-- ALL SCHOOL YEARS -->
  <div class="<?= UI_CARD ?> overflow-hidden">
    <div class="p-6 pb-4"><h2 class="text-lg font-bold text-gray-900">All school years</h2></div>
    <div class="overflow-x-auto border-t border-gray-200">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="<?= UI_THEAD_ROW ?>">
            <th class="<?= UI_TH ?>">School year</th><th class="<?= UI_TH ?>">Dates</th><th class="<?= UI_TH ?>">Enrollment</th>
            <th class="<?= UI_TH ?>">Applications</th><th class="<?= UI_TH ?>">Status</th><th class="<?= UI_TH ?> text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (empty($years)): ?><tr><td colspan="6" class="px-5 py-10 text-center text-gray-500">No school years yet.</td></tr><?php endif; ?>
          <?php foreach ($years as $y): $isCur = (int) $y['sy_is_current'] === 1; $open = is_enrollment_open($y); ?>
            <tr class="hover:bg-gray-50">
              <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($y['sy_label']) ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= date('M j, Y', strtotime($y['sy_start_date'])) ?> – <?= date('M j, Y', strtotime($y['sy_end_date'])) ?></td>
              <td class="<?= UI_TD ?>"><?= ui_badge($open ? 'green' : 'gray', $open ? 'Open' : 'Closed') ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= (int) $y['enrollment_count'] ?></td>
              <td class="<?= UI_TD ?>"><?= $isCur ? ui_badge('blue', 'Current') : '<span class="text-xs text-gray-400">—</span>' ?></td>
              <td class="<?= UI_TD ?> text-right">
                <?php if (!$isCur): ?>
                  <form method="POST" class="inline" onsubmit="return confirm('Make S.Y. <?= htmlspecialchars($y['sy_label']) ?> the current school year? Parents will see this year\'s enrollment.');">
                    <input type="hidden" name="action" value="set_current"><input type="hidden" name="sy_id" value="<?= (int) $y['sy_id'] ?>">
                    <button type="submit" class="<?= UI_BTN_OUTLINE_SM ?>">Set as current</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- NEW SCHOOL YEAR MODAL -->
<div id="addModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-lg p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900">New School Year</h3>
      <button type="button" onclick="closeModal('addModal')" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="action" value="create_year">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="<?= UI_LABEL ?>">Start date</label>
          <input type="date" name="start_date" required class="<?= $inputClass ?>">
        </div>
        <div>
          <label class="<?= UI_LABEL ?>">End date</label>
          <input type="date" name="end_date" required class="<?= $inputClass ?>">
        </div>
      </div>
      <p class="text-xs text-gray-500">The label (e.g. 2027-2028) is generated from these dates. New years start with enrollment closed.</p>
      <label class="flex items-center gap-2 text-sm text-gray-700">
        <input type="checkbox" name="make_current" value="1" class="rounded border-gray-300">
        Make this the current school year
      </label>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('addModal')" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Cancel</button>
        <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Create</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openModal(id) {
    document.getElementById(id).classList.remove('hidden');
    document.getElementById(id).classList.add('flex');
  }
  function closeModal(id) {
    document.getElementById(id).classList.add('hidden');
    document.getElementById(id).classList.remove('flex');
  }
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'School Years — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
