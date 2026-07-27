<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

// ===== HANDLE VERIFY/REJECT ACTIONS =====
$actionMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paym_id'], $_POST['action'])) {
    $paymId = (int) $_POST['paym_id'];
    $action = $_POST['action'];

    if (in_array($action, ['verify', 'reject'], true)) {
        $newStatus = $action === 'verify' ? 'verified' : 'rejected';
        $stmt = $pdo->prepare(
            'UPDATE payments
             SET paym_status = ?, paym_reviewed_by = ?, paym_reviewed_at = NOW()
             WHERE paym_id = ?'
        );
        $stmt->execute([$newStatus, $loggedInUserId, $paymId]);
        $actionMessage = 'Payment ' . $newStatus . ' successfully.';
    }
}

// ===== FILTERS =====
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "SELECT p.*, u.user_first_name, u.user_last_name, u.user_email
        FROM payments p
        JOIN users u ON u.user_id = p.paym_user_id
        WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= ' AND (u.user_first_name LIKE ? OR u.user_last_name LIKE ? OR u.user_email LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if (in_array($statusFilter, ['pending', 'verified', 'rejected'], true)) {
    $sql .= ' AND p.paym_status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY p.paym_uploaded_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

// ===== STATS =====
$statsStmt = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(paym_status = 'pending') AS pending,
        SUM(paym_status = 'verified') AS verified,
        SUM(paym_status = 'rejected') AS rejected
     FROM payments"
);
$stats = $statsStmt->fetch();

$statusStyles = [
    'pending'  => 'bg-status-amber-bg text-status-amber-text',
    'verified' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Payment Verification</h1>
  <p class="text-gray-500 text-sm md:text-base mb-6">Review and verify student proof-of-payment submissions.</p>

  <?php if ($actionMessage): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      <?= htmlspecialchars($actionMessage) ?>
    </div>
  <?php endif; ?>

  <!-- ===== STATS ===== -->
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

  <!-- ===== FILTERS ===== -->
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

  <!-- ===== PAYMENTS TABLE ===== -->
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
                <p class="font-medium text-gray-900"><?= htmlspecialchars($p['user_first_name'] . ' ' . $p['user_last_name']) ?></p>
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
                <div class="flex items-center justify-end gap-2">
                  <a href="../<?= htmlspecialchars($p['paym_file_path']) ?>" target="_blank" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                    View
                  </a>
                  <?php if ($p['paym_status'] === 'pending'): ?>
                    <form method="POST" class="inline">
                      <input type="hidden" name="paym_id" value="<?= $p['paym_id'] ?>">
                      <input type="hidden" name="action" value="verify">
                      <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                        Verify
                      </button>
                    </form>
                    <form method="POST" class="inline">
                      <input type="hidden" name="paym_id" value="<?= $p['paym_id'] ?>">
                      <input type="hidden" name="action" value="reject">
                      <button type="submit" class="border border-status-red-text text-status-red-text hover:bg-status-red-bg font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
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