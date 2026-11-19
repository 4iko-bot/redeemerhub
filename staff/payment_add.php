<?php
// Record an on-site payment (cash, check, over-the-counter) for an approved application.
// Treasury enters it directly, so it is saved as already VERIFIED.
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';
require_once __DIR__ . '/../includes/fees.php';

$currentSy = get_current_school_year($pdo);
$methods = ['Cash', 'Check', 'Bank Transfer', 'BDO', 'BPI', 'Gcash'];
$errors = [];

// Approved applications for this school year, each with its installment plan and what is already paid.
$stmt = $pdo->prepare(
    "SELECT e.enrollment_id, e.enrollment_grade_level, e.enrollment_submitted_by,
            s.student_first_name, s.student_last_name, s.student_lrn
     FROM enrollments e JOIN students s ON s.student_id = e.enrollment_student_id
     WHERE e.enrollment_sy_id = ? AND e.enrollment_status = 'approved' AND e.enrollment_interview_status IN ('not_required','completed')
     ORDER BY s.student_last_name, s.student_first_name"
);
$stmt->execute([$currentSy['sy_id']]);
$enrollments = $stmt->fetchAll();

$plans = [];
foreach ($enrollments as $e) {
    $fees = get_tuition_fees($pdo, (int) $currentSy['sy_id'], $e['enrollment_grade_level']);
    $plan = build_installments($pdo, (int) $currentSy['sy_id'], (float) array_sum(array_column($fees, 'fee_amount')));
    $taken = $pdo->prepare("SELECT paym_fee_type FROM payments WHERE paym_enrollment_id = ? AND paym_status IN ('pending','verified')");
    $taken->execute([$e['enrollment_id']]);
    $takenKeys = $taken->fetchAll(PDO::FETCH_COLUMN);
    $plans[$e['enrollment_id']] = array_values(array_filter(array_map(function ($i) use ($takenKeys) {
        return in_array($i['key'], $takenKeys, true) ? null : ['key' => $i['key'], 'label' => $i['label'] . ' (' . $i['date'] . ')', 'amount' => $i['amount']];
    }, $plan)));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enrollmentId = (int) ($_POST['enrollment_id'] ?? 0);
    $key    = $_POST['installment'] ?? '';
    $method = $_POST['method'] ?? '';
    $ref    = trim($_POST['reference'] ?? '');
    $amount = trim($_POST['amount'] ?? '');
    $note   = trim($_POST['note'] ?? '');

    $enrollment = null;
    foreach ($enrollments as $e) { if ((int) $e['enrollment_id'] === $enrollmentId) $enrollment = $e; }

    if (!$enrollment) $errors[] = 'Please choose a student with an approved application.';
    if ($enrollment && !in_array($key, array_column($plans[$enrollmentId] ?? [], 'key'), true)) $errors[] = 'Please choose an installment that has not been paid yet.';
    if (!in_array($method, $methods, true)) $errors[] = 'Please choose a payment method.';
    if (!is_numeric($amount) || (float) $amount <= 0) $errors[] = 'Enter a valid amount.';
    if ($method !== 'Cash' && $ref === '') $errors[] = 'A reference number is required for this payment method.';
    if ($enrollment && !$enrollment['enrollment_submitted_by']) $errors[] = 'This application has no linked parent account, so the payment cannot be recorded.';

    $filePath = '';
    if (empty($errors) && isset($_FILES['receipt']) && $_FILES['receipt']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $errors[] = 'Receipt must be a PDF, JPG or PNG.';
        } elseif ($_FILES['receipt']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Receipt is too large (max 5MB).';
        } else {
            $dir = __DIR__ . '/../uploads/payments/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $name = 'staff_' . $enrollmentId . '_' . time() . '.' . $ext;
            move_uploaded_file($_FILES['receipt']['tmp_name'], $dir . $name);
            $filePath = 'uploads/payments/' . $name;
        }
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "INSERT INTO payments (paym_user_id, paym_enrollment_id, paym_fee_type, paym_plan, paym_reference_number, paym_file_path, paym_amount,
                                       paym_status, paym_reviewed_by, paym_reviewed_at, paym_review_note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'verified', ?, NOW(), ?)"
            )->execute([$enrollment['enrollment_submitted_by'], $enrollmentId, $key, $method, $ref !== '' ? $ref : null, $filePath, $amount, $loggedInUserId, $note !== '' ? $note : 'Recorded by Treasury (on-site payment).']);
            if ($key === FIRST_INSTALLMENT_KEY) mark_enrolled($pdo, $enrollmentId);
            $pdo->commit();
            header('Location: payment_transactions.php?added=1');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log('payment_add failed: ' . $e->getMessage());
            $errors[] = 'The payment could not be saved. Please try again.';
        }
    }
}

$inputClass = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?= ui_header('Record Payment', 'Enter an on-site payment (cash, check or over-the-counter) for an approved application. It is saved as verified.', '<a href="payment_transactions.php" class="border border-gray-300 hover:border-primary hover:text-primary text-gray-700 font-medium text-sm px-4 py-2 rounded-lg transition-colors">← Back to Transactions</a>') ?>

  <?= ui_alert_list('error', $errors) ?>
  <?php if (empty($enrollments)): ?>
    <?= ui_alert('info', 'There are no approved applications for S.Y. ' . htmlspecialchars($currentSy['sy_label']) . ' yet.') ?>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" class="<?= UI_CARD ?> p-6 md:p-8 space-y-5">
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-1.5">Student</label>
      <select name="enrollment_id" id="enrollmentSelect" required class="<?= $inputClass ?> bg-white">
        <option value="">Select a student…</option>
        <?php foreach ($enrollments as $e): ?>
          <option value="<?= (int) $e['enrollment_id'] ?>" <?= (int) ($_POST['enrollment_id'] ?? 0) === (int) $e['enrollment_id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($e['student_last_name'] . ', ' . $e['student_first_name'] . ' — ' . $e['enrollment_grade_level'] . ' (LRN ' . $e['student_lrn'] . ')') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="grid md:grid-cols-2 gap-5">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Installment</label>
        <select name="installment" id="installmentSelect" required class="<?= $inputClass ?> bg-white"><option value="">Select a student first</option></select>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Amount (₱)</label>
        <input type="number" name="amount" id="amountInput" step="0.01" min="0.01" required value="<?= htmlspecialchars($_POST['amount'] ?? '') ?>" class="<?= $inputClass ?>">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Payment method</label>
        <select name="method" id="methodSelect" required class="<?= $inputClass ?> bg-white">
          <option value="">Select…</option>
          <?php foreach ($methods as $m): ?><option <?= ($_POST['method'] ?? '') === $m ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Reference / receipt no. <span id="refHint" class="text-gray-400 font-normal">(optional for cash)</span></label>
        <input type="text" name="reference" value="<?= htmlspecialchars($_POST['reference'] ?? '') ?>" class="<?= $inputClass ?>">
      </div>
      <div class="md:col-span-2">
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Note <span class="text-gray-400 font-normal">(optional)</span></label>
        <input type="text" name="note" maxlength="500" value="<?= htmlspecialchars($_POST['note'] ?? '') ?>" class="<?= $inputClass ?>">
      </div>
      <div class="md:col-span-2">
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Receipt scan <span class="text-gray-400 font-normal">(optional · PDF, JPG, PNG)</span></label>
        <input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-sm text-gray-700 border border-gray-300 rounded-lg px-3 py-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:bg-gray-100 file:text-gray-700">
      </div>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Record payment</button>
      <a href="payment_transactions.php" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Cancel</a>
    </div>
  </form>
</div>

<script>
  var plans = <?= json_encode($plans) ?>;
  var enrollSel = document.getElementById('enrollmentSelect');
  var instSel = document.getElementById('installmentSelect');
  var amountIn = document.getElementById('amountInput');
  var chosenInstallment = <?= json_encode($_POST['installment'] ?? '') ?>;

  function loadInstallments(keepChoice) {
    var list = plans[enrollSel.value] || [];
    instSel.innerHTML = '';
    if (!enrollSel.value) { instSel.innerHTML = '<option value="">Select a student first</option>'; return; }
    if (!list.length) { instSel.innerHTML = '<option value="">No unpaid installments left</option>'; return; }
    list.forEach(function (i) {
      var o = document.createElement('option');
      o.value = i.key; o.textContent = i.label + ' — ₱' + Number(i.amount).toLocaleString('en-PH', {minimumFractionDigits: 2});
      o.dataset.amount = i.amount;
      if (keepChoice && i.key === chosenInstallment) o.selected = true;
      instSel.appendChild(o);
    });
    if (!keepChoice || !amountIn.value) amountIn.value = instSel.options[instSel.selectedIndex].dataset.amount;
  }
  enrollSel.addEventListener('change', function () { loadInstallments(false); });
  instSel.addEventListener('change', function () { var o = instSel.options[instSel.selectedIndex]; if (o && o.dataset.amount) amountIn.value = o.dataset.amount; });
  document.getElementById('methodSelect').addEventListener('change', function () {
    document.getElementById('refHint').textContent = this.value === 'Cash' || this.value === '' ? '(optional for cash)' : '(required)';
  });
  loadInstallments(true);
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Record Payment — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
