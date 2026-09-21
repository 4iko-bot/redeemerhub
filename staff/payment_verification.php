<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

$actionMessage = '';
$actionError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paym_id'], $_POST['action'])) {
    $paymId = (int) $_POST['paym_id'];
    $action = $_POST['action'];

    if (in_array($action, ['verify', 'reject'], true)) {
        if (empty($_POST['viewed_proof'])) {
            $actionError = 'You must open and view the proof of payment before verifying or rejecting.';
        } else {
            $newStatus = $action === 'verify' ? 'verified' : 'rejected';
            $stmt = $pdo->prepare(
                'UPDATE payments SET paym_status = ?, paym_reviewed_by = ?, paym_reviewed_at = NOW() WHERE paym_id = ?'
            );
            $stmt->execute([$newStatus, $loggedInUserId, $paymId]);
            $actionMessage = 'Payment ' . $newStatus . ' successfully.';
        }
    }
}

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "SELECT p.*, u.user_email,
               s.student_first_name, s.student_last_name
        FROM payments p
        LEFT JOIN users u ON u.user_id = p.paym_user_id
        LEFT JOIN enrollments e ON e.enrollment_id = p.paym_enrollment_id
        LEFT JOIN students s ON s.student_id = e.enrollment_student_id
        WHERE 1=1";
$params = [];
if ($search !== '') {
    $sql .= ' AND (s.student_first_name LIKE ? OR s.student_last_name LIKE ? OR u.user_email LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if (in_array($statusFilter, ['pending', 'verified', 'rejected'], true)) {
    $sql .= ' AND p.paym_status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY p.paym_uploaded_at ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$statsStmt = $pdo->query(
    "SELECT COUNT(*) AS total, SUM(paym_status = 'pending') AS pending,
            SUM(paym_status = 'verified') AS verified, SUM(paym_status = 'rejected') AS rejected
     FROM payments"
);
$stats = $statsStmt->fetch();

$statusStyles = [
    'pending' => 'bg-status-amber-bg text-status-amber-text',
    'verified' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Payment Verification</h1>
    <p class="text-gray-500 text-sm md:text-base">Review and verify student proof-of-payment submissions.</p>
  </div>

  <?php if ($actionMessage): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($actionMessage) ?></div>
  <?php endif; ?>
  <?php if ($actionError): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($actionError) ?></div>
  <?php endif; ?>

  <div class="grid sm:grid-cols-4 gap-4 mb-6">
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">TOTAL SUBMISSIONS</p>
      <p class="text-2xl font-bold text-gray-900"><?= (int) $stats['total'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">PENDING</p>
      <p class="text-2xl font-bold text-status-amber-text"><?= (int) $stats['pending'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">VERIFIED</p>
      <p class="text-2xl font-bold text-status-green-text"><?= (int) $stats['verified'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">REJECTED</p>
      <p class="text-2xl font-bold text-status-red-text"><?= (int) $stats['rejected'] ?></p>
    </div>
  </div>

  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search by student name or email</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Dela Cruz" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
      <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All statuses</option>
        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="verified" <?= $statusFilter === 'verified' ? 'selected' : '' ?>>Verified</option>
        <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $statusFilter !== ''): ?>
      <a href="payment_verification.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($payments)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No payment submissions match your search.</p>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Student</th>
            <th class="px-5 py-3">Fee Type</th>
            <th class="px-5 py-3">Amount</th>
            <th class="px-5 py-3">Submitted</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($payments as $p): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars(trim(($p['student_first_name'] ?? '') . ' ' . ($p['student_last_name'] ?? '')) ?: 'Unknown student') ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($p['user_email']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars(ucfirst($p['paym_fee_type'])) ?></td>
              <td class="px-5 py-3 font-medium text-gray-900"><?= peso($p['paym_amount']) ?></td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($p['paym_uploaded_at']))) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$p['paym_status']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars(strtoupper($p['paym_status'])) ?>
                </span>
              </td>
              <td class="px-5 py-3">
                <div class="flex items-center justify-end gap-2 flex-wrap">
                  <a href="../<?= htmlspecialchars($p['paym_file_path']) ?>" target="_blank"
                     class="view-link border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors"
                     data-viewed-for="<?= $p['paym_id'] ?>">
                    View Proof
                  </a>

                  <?php if ($p['paym_status'] === 'pending'): ?>
                    <form method="POST" class="verify-form inline">
                      <input type="hidden" name="paym_id" value="<?= $p['paym_id'] ?>">
                      <input type="hidden" name="action" value="verify">
                      <input type="hidden" name="viewed_proof" class="viewed-flag" data-for="<?= $p['paym_id'] ?>" value="">
                      <button type="submit" data-for="<?= $p['paym_id'] ?>" disabled
                        class="action-btn bg-forest hover:bg-forest-hover disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                        Verify
                      </button>
                    </form>
                    <form method="POST" class="reject-form inline">
                      <input type="hidden" name="paym_id" value="<?= $p['paym_id'] ?>">
                      <input type="hidden" name="action" value="reject">
                      <input type="hidden" name="viewed_proof" class="viewed-flag" data-for="<?= $p['paym_id'] ?>" value="">
                      <button type="submit" data-for="<?= $p['paym_id'] ?>" disabled
                        class="action-btn border border-status-red-text text-status-red-text hover:bg-status-red-bg disabled:border-gray-300 disabled:text-gray-300 disabled:cursor-not-allowed font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                        Reject
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script>
  document.querySelectorAll('.view-link').forEach(function (link) {
    link.addEventListener('click', function () {
      const id = this.dataset.viewedFor;
      document.querySelectorAll(`[data-for="${id}"]`).forEach(function (el) {
        if (el.classList.contains('action-btn')) el.disabled = false;
        if (el.classList.contains('viewed-flag')) el.value = '1';
      });
      const hint = document.querySelector(`.hint-${id}`);
      if (hint) hint.style.display = 'none';
    });
  });

  document.querySelectorAll('.verify-form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!confirm('Verify this payment? This confirms the amount and proof are correct.')) e.preventDefault();
    });
  });
  document.querySelectorAll('.reject-form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!confirm('Reject this payment submission?')) e.preventDefault();
    });
  });
</script>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payment Verification — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>