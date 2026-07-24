<?php
$allowedRoles = ['admissions'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

// ===== HANDLE APPROVE/REJECT ACTIONS =====
$actionMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enrec_id'], $_POST['action'])) {
    $enrecId = (int) $_POST['enrec_id'];
    $action  = $_POST['action'];

    if (in_array($action, ['approve', 'reject'], true)) {
        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        $stmt = $pdo->prepare(
            'UPDATE enrollment_records
             SET enrec_status = ?, enrec_reviewed_by = ?, enrec_reviewed_at = NOW()
             WHERE enrec_id = ?'
        );
        $stmt->execute([$newStatus, $loggedInUserId, $enrecId]);
        $actionMessage = 'Application ' . $newStatus . ' successfully.';
    }
}

// ===== FILTERS =====
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "SELECT er.*, u.user_email
        FROM enrollment_records er
        JOIN users u ON u.user_id = er.enrec_user_id
        WHERE er.enrec_status != 'draft'";
$params = [];

if ($search !== '') {
    $sql .= ' AND (er.enrec_first_name LIKE ? OR er.enrec_last_name LIKE ? OR er.enrec_lrn LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if (in_array($statusFilter, ['submitted', 'approved', 'rejected'], true)) {
    $sql .= ' AND er.enrec_status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY er.enrec_created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$applications = $stmt->fetchAll();

// ===== STATS =====
$statsStmt = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(enrec_status = 'submitted') AS pending,
        SUM(enrec_status = 'approved') AS approved,
        SUM(enrec_status = 'rejected') AS rejected
     FROM enrollment_records
     WHERE enrec_status != 'draft'"
);
$stats = $statsStmt->fetch();

$statusStyles = [
    'submitted' => 'bg-status-amber-bg text-status-amber-text',
    'approved'  => 'bg-status-green-bg text-status-green-text',
    'rejected'  => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Applications Review</h1>
  <p class="text-gray-500 text-sm md:text-base mb-6">Review and manage student enrollment applications.</p>

  <?php if ($actionMessage): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      <?= htmlspecialchars($actionMessage) ?>
    </div>
  <?php endif; ?>

  <!-- ===== STATS ===== -->
  <div class="grid sm:grid-cols-4 gap-4 mb-6">
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">TOTAL APPLICATIONS</p>
      <p class="text-2xl font-bold text-gray-900"><?= (int) $stats['total'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">PENDING</p>
      <p class="text-2xl font-bold text-status-amber-text"><?= (int) $stats['pending'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">APPROVED</p>
      <p class="text-2xl font-bold text-status-green-text"><?= (int) $stats['approved'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">REJECTED</p>
      <p class="text-2xl font-bold text-status-red-text"><?= (int) $stats['rejected'] ?></p>
    </div>
  </div>

  <!-- ===== FILTERS ===== -->
  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search by name or LRN</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Dela Cruz" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
      <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All statuses</option>
        <option value="submitted" <?= $statusFilter === 'submitted' ? 'selected' : '' ?>>Pending</option>
        <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
        <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $statusFilter !== ''): ?>
      <a href="adm_applications.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <!-- ===== APPLICATIONS TABLE ===== -->
  <?php if (empty($applications)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No applications match your search.</p>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Student</th>
            <th class="px-5 py-3">Grade</th>
            <th class="px-5 py-3">Submitted</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($applications as $app): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars($app['enrec_first_name'] . ' ' . $app['enrec_last_name']) ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($app['user_email']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($app['enrec_grade_level']) ?></td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars(date('M j, Y', strtotime($app['enrec_created_at']))) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$app['enrec_status']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars(strtoupper($app['enrec_status'])) ?>
                </span>
              </td>
              <td class="px-5 py-3">
                <div class="flex items-center justify-end gap-2">
                  <a href="adm_app_view.php?id=<?= $app['enrec_id'] ?>" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                    View
                  </a>
                  <?php if ($app['enrec_status'] === 'submitted'): ?>
                    <form method="POST" class="inline">
                      <input type="hidden" name="enrec_id" value="<?= $app['enrec_id'] ?>">
                      <input type="hidden" name="action" value="approve">
                      <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                        Approve
                      </button>
                    </form>
                    <form method="POST" class="inline">
                      <input type="hidden" name="enrec_id" value="<?= $app['enrec_id'] ?>">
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
    'pageTitle' => 'Applications Review — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>