<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Show the CHILD's name (the one actually being paid for) with the paying
// account's email alongside it for contact purposes.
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
if ($dateFrom !== '') {
    $sql .= ' AND DATE(p.paym_uploaded_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $sql .= ' AND DATE(p.paym_uploaded_at) <= ?';
    $params[] = $dateTo;
}
$sql .= ' ORDER BY p.paym_uploaded_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$statsStmt = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN paym_status = 'verified' AND DATE(paym_uploaded_at) = CURDATE() THEN paym_amount ELSE 0 END), 0) AS collected_today,
        COALESCE(SUM(CASE WHEN paym_status = 'verified' AND MONTH(paym_uploaded_at) = MONTH(CURDATE()) AND YEAR(paym_uploaded_at) = YEAR(CURDATE()) THEN paym_amount ELSE 0 END), 0) AS monthly_collection,
        SUM(paym_status = 'pending') AS pending_count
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
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6 flex items-start justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Payment Transactions</h1>
      <p class="text-gray-500 text-sm md:text-base">Record and log payment transactions here.</p>
    </div>
    <a href="payment_add.php" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
      + Add Payment
    </a>
  </div>

  <?php if (isset($_GET['added'])): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm">
      Payment transaction added successfully.
    </div>
  <?php endif; ?>

  <div class="grid sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <p class="text-xs font-semibold text-gray-500 mb-1">COLLECTED TODAY</p>
      <p class="text-2xl font-bold text-status-green-text"><?= peso($stats['collected_today']) ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <p class="text-xs font-semibold text-gray-500 mb-1">MONTHLY COLLECTION</p>
      <p class="text-2xl font-bold text-gray-900"><?= peso($stats['monthly_collection']) ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <p class="text-xs font-semibold text-gray-500 mb-1">PENDING VERIFICATION</p>
      <p class="text-2xl font-bold text-status-amber-text"><?= (int) $stats['pending_count'] ?></p>
    </div>
  </div>

  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[180px]">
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
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">From</label>
      <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">To</label>
      <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $statusFilter !== '' || $dateFrom !== '' || $dateTo !== ''): ?>
      <a href="payment_transactions.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($transactions)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No transactions match your search.</p>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Student</th>
            <th class="px-5 py-3">Fee Type</th>
            <th class="px-5 py-3">Method</th>
            <th class="px-5 py-3">Reference #</th>
            <th class="px-5 py-3">Amount</th>
            <th class="px-5 py-3">Date</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Proof</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($transactions as $t): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars(trim(($t['student_first_name'] ?? '') . ' ' . ($t['student_last_name'] ?? '')) ?: 'Unknown student') ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($t['user_email']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars(ucfirst($t['paym_fee_type'])) ?></td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($t['paym_plan']) ?></td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars($t['paym_reference_number'] ?: '—') ?></td>
              <td class="px-5 py-3 font-medium text-gray-900"><?= peso($t['paym_amount']) ?></td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars(date('M j, Y', strtotime($t['paym_uploaded_at']))) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$t['paym_status']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars(strtoupper($t['paym_status'])) ?>
                </span>
              </td>
              <td class="px-5 py-3 text-right">
                <?php if (!empty($t['paym_file_path'])): ?><a href="../<?= htmlspecialchars($t['paym_file_path']) ?>" target="_blank" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                  View Proof
                </a><?php else: ?><span class="text-xs text-gray-400">No file</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  <?php endif; ?>
</div>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payment Transactions — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>