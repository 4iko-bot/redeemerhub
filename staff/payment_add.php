<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

require_once __DIR__ . '/../includes/school_year.php';
$currentSy = get_current_school_year($pdo);

// Search across students who have an enrollment on file for the current
// school year, since a manual payment needs to attach to a specific child's
// enrollment (not just a login account — a parent may have several kids).
$students = $pdo->prepare(
    "SELECT s.student_id, s.student_first_name, s.student_last_name, s.student_lrn,
            e.enrollment_id, e.enrollment_grade_level, e.enrollment_submitted_by
     FROM students s
     JOIN enrollments e ON e.enrollment_student_id = s.student_id AND e.enrollment_sy_id = ?
     ORDER BY s.student_last_name"
);
$students->execute([$currentSy['sy_id']]);
$students = $students->fetchAll();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enrollmentId = (int) ($_POST['student_id'] ?? 0); // hidden field carries enrollment_id, see JS below
    $feeType   = $_POST['fee_type'] ?? '';
    $method    = $_POST['method'] ?? '';
    $amount    = $_POST['amount'] ?? '';
    $refNumber = trim($_POST['reference_number'] ?? '');

    if (!$enrollmentId) $errors[] = 'Please select a student from the search results.';
    if (!in_array($feeType, ['tuition', 'books', 'uniform'], true)) $errors[] = 'Please select a fee type.';
    if (!in_array($method, ['Cash', 'Check', 'BDO', 'BPI', 'Gcash'], true)) $errors[] = 'Please select a payment method.';
    if (!is_numeric($amount) || $amount <= 0) $errors[] = 'Please enter a valid amount.';
    if (in_array($method, ['BDO', 'BPI', 'Gcash'], true) && $refNumber === '') {
        $errors[] = 'Reference number is required for bank/e-wallet payments.';
    }
    if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please attach a scanned copy of the receipt/proof.';
    }

    $enrollmentRow = null;
    if ($enrollmentId) {
        $eStmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_id = ?');
        $eStmt->execute([$enrollmentId]);
        $enrollmentRow = $eStmt->fetch();
        if (!$enrollmentRow) {
            $errors[] = 'That student/enrollment could not be found. Please search again.';
        }
    }

    if (empty($errors)) {
        $file = $_FILES['receipt'];
        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExt, true) || $file['size'] > 5 * 1024 * 1024) {
            $errors[] = 'File must be PDF, JPG, or PNG under 5MB.';
        } else {
            $uploadDir = __DIR__ . '/../uploads/payments/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $safeName = 'manual-' . $enrollmentId . '-' . time() . '.' . $ext;
            $destPath = $uploadDir . $safeName;

            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                $relativePath = 'uploads/payments/' . $safeName;
                // paym_user_id = the account this payment belongs to (whoever
                // submitted the enrollment); paym_reviewed_by = the staff
                // member entering it, already verified since it's in-person.
                $stmt = $pdo->prepare(
                    'INSERT INTO payments (paym_user_id, paym_enrollment_id, paym_fee_type, paym_plan, paym_reference_number, paym_file_path, paym_amount, paym_status, paym_reviewed_by, paym_reviewed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, "verified", ?, NOW())'
                );
                $stmt->execute([
                    $enrollmentRow['enrollment_submitted_by'], $enrollmentId, $feeType, $method,
                    $refNumber !== '' ? $refNumber : null, $relativePath, $amount, $loggedInUserId,
                ]);
                header('Location: payment_transactions.php?added=1');
                exit;
            } else {
                $errors[] = 'Failed to save the uploaded file.';
            }
        }
    }
}

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Add Payment Transaction</h1>
    <p class="text-gray-500 text-sm md:text-base">Log a payment received in person (cash, check, or manual bank/e-wallet entry).</p>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm space-y-1">
      <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
    <form method="POST" enctype="multipart/form-data" class="space-y-5 max-w-xl">
      <div class="relative">
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Student <span class="text-red-500">*</span></label>
        <input type="text" id="student-search" autocomplete="off" required placeholder="Type a student's name or email..."
          class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <input type="hidden" name="student_id" id="student-id-input">
        <div id="student-suggestions" class="hidden absolute z-10 w-full bg-white border border-gray-200 rounded-lg shadow-lg mt-1 max-h-56 overflow-y-auto"></div>
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Fee Type <span class="text-red-500">*</span></label>
          <select name="fee_type" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <option value="">Select fee type</option>
            <option value="tuition">Tuition</option>
            <option value="books">Books</option>
            <option value="uniform">Uniform</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Payment Method <span class="text-red-500">*</span></label>
          <select name="method" id="method-select" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <option value="">Select method</option>
            <option value="Cash">Cash</option>
            <option value="Check">Check</option>
            <option value="BDO">BDO</option>
            <option value="BPI">BPI</option>
            <option value="Gcash">GCash</option>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Amount <span class="text-red-500">*</span></label>
        <div class="relative">
          <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500">₱</span>
          <input type="number" step="0.01" min="0.01" name="amount" required placeholder="0.00"
            class="w-full border border-gray-300 rounded-lg pl-8 pr-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        </div>
      </div>

      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">
          Reference Number <span id="ref-required-note" class="text-red-500 hidden">*</span>
          <span class="text-gray-400 font-normal">(required for bank/e-wallet, optional otherwise)</span>
        </label>
        <input type="text" name="reference_number" id="reference-input" placeholder="e.g. TRX-998123049 or Check #001223"
          class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>

      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Receipt / Proof <span class="text-red-500">*</span></label>
        <input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png" required
          class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white">
        <p class="text-xs text-gray-400 mt-1">PDF, JPG, or PNG, max 5MB.</p>
      </div>

      <div class="flex gap-3 pt-2">
        <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium px-6 py-2.5 rounded-lg transition-colors">Add Transaction</button>
        <a href="payment_transactions.php" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium px-6 py-2.5 rounded-lg transition-colors inline-block">Cancel</a>
      </div>
    </form>
  </div>
</div>

<script>
  // "id" here is the ENROLLMENT id, not a login account id — a manual
  // payment attaches to a specific child's current-year enrollment.
  const students = <?= json_encode(array_map(fn($s) => [
      'id' => $s['enrollment_id'],
      'label' => $s['student_last_name'] . ', ' . $s['student_first_name'] . ' — ' . $s['enrollment_grade_level'] . ' (LRN ' . $s['student_lrn'] . ')',
  ], $students)) ?>;

  const searchInput = document.getElementById('student-search');
  const idInput = document.getElementById('student-id-input');
  const suggestionsBox = document.getElementById('student-suggestions');

  searchInput.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    idInput.value = ''; // typing invalidates any prior selection
    if (q.length < 1) {
      suggestionsBox.classList.add('hidden');
      suggestionsBox.innerHTML = '';
      return;
    }
    const matches = students.filter(s => s.label.toLowerCase().includes(q)).slice(0, 8);
    if (matches.length === 0) {
      suggestionsBox.classList.add('hidden');
      suggestionsBox.innerHTML = '';
      return;
    }
    suggestionsBox.innerHTML = matches.map(s =>
      `<div class="suggestion-item px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 cursor-pointer" data-id="${s.id}" data-label="${s.label.replace(/"/g, '&quot;')}">${s.label}</div>`
    ).join('');
    suggestionsBox.classList.remove('hidden');

    suggestionsBox.querySelectorAll('.suggestion-item').forEach(function (item) {
      item.addEventListener('click', function () {
        searchInput.value = this.dataset.label;
        idInput.value = this.dataset.id;
        suggestionsBox.classList.add('hidden');
      });
    });
  });

  document.addEventListener('click', function (e) {
    if (!suggestionsBox.contains(e.target) && e.target !== searchInput) {
      suggestionsBox.classList.add('hidden');
    }
  });

  // Reference number required only for bank/e-wallet methods
  const methodSelect = document.getElementById('method-select');
  const refInput = document.getElementById('reference-input');
  const refRequiredNote = document.getElementById('ref-required-note');

  methodSelect.addEventListener('change', function () {
    const needsRef = ['BDO', 'BPI', 'Gcash'].includes(this.value);
    refInput.required = needsRef;
    refRequiredNote.classList.toggle('hidden', !needsRef);
  });
</script>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Add Payment — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
    'breadcrumbs' => [
        ['label' => 'Payment Transactions', 'href' => 'payment_transactions.php'],
        ['label' => 'Add Payment'],
    ],
]);
?>