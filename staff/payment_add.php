<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$students = $pdo->query(
    "SELECT user_id, user_first_name, user_last_name, user_email
     FROM users WHERE user_role = 'student' ORDER BY user_last_name"
)->fetchAll();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $feeType   = $_POST['fee_type'] ?? '';
    $method    = $_POST['method'] ?? '';
    $amount    = $_POST['amount'] ?? '';

    if (!$studentId) $errors[] = 'Please select a student.';
    if (!in_array($feeType, ['tuition', 'books', 'uniform'], true)) $errors[] = 'Please select a fee type.';
    if (!in_array($method, ['Cash', 'Check', 'BDO', 'BPI', 'Gcash'], true)) $errors[] = 'Please select a payment method.';
    if (!is_numeric($amount) || $amount <= 0) $errors[] = 'Please enter a valid amount.';
    if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please attach a scanned copy of the receipt/proof.';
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

            $safeName = 'manual-' . $studentId . '-' . time() . '.' . $ext;
            $destPath = $uploadDir . $safeName;

            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                $relativePath = 'uploads/payments/' . $safeName;

                $stmt = $pdo->prepare(
                    'INSERT INTO payments (paym_user_id, paym_fee_type, paym_plan, paym_file_path, paym_amount, paym_status, paym_reviewed_by, paym_reviewed_at)
                     VALUES (?, ?, ?, ?, ?, "verified", ?, NOW())'
                );
                $stmt->execute([$studentId, $feeType, $method, $relativePath, $amount, $loggedInUserId]);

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
<div class="p-6 md:p-8 max-w-2xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">Add Payment Transaction</h1>
    <p class="text-gray-500 text-sm">Log a payment received in person (cash or check).</p>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm space-y-1">
      <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 space-y-5">
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-1.5">Student</label>
      <select name="student_id" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">Select a student</option>
        <?php foreach ($students as $s): ?>
          <option value="<?= $s['user_id'] ?>"><?= htmlspecialchars($s['user_last_name'] . ', ' . $s['user_first_name'] . ' — ' . $s['user_email']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="grid grid-cols-2 gap-4">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Fee Type</label>
        <select name="fee_type" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="tuition">Tuition</option>
          <option value="books">Books</option>
          <option value="uniform">Uniform</option>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1.5">Payment Method</label>
        <select name="method" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="Cash">Cash</option>
          <option value="Check">Check</option>
          <option value="BDO">BDO</option>
          <option value="BPI">BPI</option>
          <option value="Gcash">GCash</option>
        </select>
      </div>
    </div>

    <div>
      <label class="block text-sm font-medium text-gray-700 mb-1.5">Amount (₱)</label>
      <input type="number" step="0.01" name="amount" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>

    <div>
      <label class="block text-sm font-medium text-gray-700 mb-1.5">Receipt / Proof (PDF, JPG, PNG)</label>
      <input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png" required class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 bg-white">
    </div>

    <div class="flex gap-3 pt-2">
      <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium px-6 py-2.5 rounded-lg transition-colors">Add Transaction</button>
      <a href="payment_transactions.php" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium px-6 py-2.5 rounded-lg transition-colors inline-block">Cancel</a>
    </div>
  </form>
</div>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Add Payment — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>