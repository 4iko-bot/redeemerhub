<?php
$allowedRoles = ['principal'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';

$currentSy = get_current_school_year($pdo);

// ===== FILTERS =====
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$scholFilter = (int) ($_GET['schol'] ?? 0);

$scholarships = $pdo->query('SELECT schol_id, schol_title FROM scholarships ORDER BY schol_title')->fetchAll();

$sql = "SELECT sa.*, s.student_first_name, s.student_last_name, s.student_lrn,
               e.enrollment_grade_level, e.enrollment_sy_id,
               sc.schol_title
        FROM scholarship_applications sa
        JOIN enrollments e ON e.enrollment_id = sa.scholapp_enrollment_id
        JOIN students s ON s.student_id = e.enrollment_student_id
        JOIN scholarships sc ON sc.schol_id = sa.scholapp_schol_id
        WHERE e.enrollment_sy_id = ?";
$params = [$currentSy['sy_id']];

if ($search !== '') {
    $sql .= ' AND (s.student_first_name LIKE ? OR s.student_last_name LIKE ? OR s.student_lrn LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if (in_array($statusFilter, ['pending', 'approved', 'rejected'], true)) {
    $sql .= ' AND sa.scholapp_status = ?';
    $params[] = $statusFilter;
}
if ($scholFilter > 0) {
    $sql .= ' AND sa.scholapp_schol_id = ?';
    $params[] = $scholFilter;
}

// Pending applications surface first (oldest first, so the queue is fair);
// already-decided ones sort newest-first since order no longer matters once
// they're resolved.
$sql .= " ORDER BY
    CASE WHEN sa.scholapp_status = 'pending' THEN 0 ELSE 1 END,
    CASE WHEN sa.scholapp_status = 'pending' THEN sa.scholapp_id END ASC,
    sa.scholapp_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$applications = $stmt->fetchAll();

// ===== STATS (this school year only) =====
$statsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(sa.scholapp_status = 'pending') AS pending,
        SUM(sa.scholapp_status = 'approved') AS approved,
        SUM(sa.scholapp_status = 'rejected') AS rejected
     FROM scholarship_applications sa
     JOIN enrollments e ON e.enrollment_id = sa.scholapp_enrollment_id
     WHERE e.enrollment_sy_id = ?"
);
$statsStmt->execute([$currentSy['sy_id']]);
$stats = $statsStmt->fetch();

$statusStyles = [
    'pending'  => 'bg-status-amber-bg text-status-amber-text',
    'approved' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <!--HEADER CARD-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Scholarship Applications</h1>
    <p class="text-gray-500 text-sm md:text-base">Review and decide on scholarship and discount applications.</p>
  </div>

  <!--STATS-->
  <div class="grid sm:grid-cols-4 gap-4 mb-6">
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <p class="text-xs font-semibold text-gray-500 mb-1">TOTAL APPLICATIONS</p>
      <p class="text-2xl font-bold text-gray-900"><?= (int) $stats['total'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <p class="text-xs font-semibold text-gray-500 mb-1">PENDING</p>
      <p class="text-2xl font-bold text-status-amber-text"><?= (int) $stats['pending'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <p class="text-xs font-semibold text-gray-500 mb-1">APPROVED</p>
      <p class="text-2xl font-bold text-status-green-text"><?= (int) $stats['approved'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <p class="text-xs font-semibold text-gray-500 mb-1">REJECTED</p>
      <p class="text-2xl font-bold text-status-red-text"><?= (int) $stats['rejected'] ?></p>
    </div>
  </div>

  <!--FILTERS-->
  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search by name or LRN</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Dela Cruz" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Scholarship</label>
      <select name="schol" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="0">All scholarships</option>
        <?php foreach ($scholarships as $sc): ?>
          <option value="<?= $sc['schol_id'] ?>" <?= $scholFilter === (int) $sc['schol_id'] ? 'selected' : '' ?>><?= htmlspecialchars($sc['schol_title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
      <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All statuses</option>
        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
        <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $statusFilter !== '' || $scholFilter > 0): ?>
      <a href="scholarships.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <!--APPLICATIONS TABLE-->
  <?php if (empty($applications)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No scholarship applications match your search.</p>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Student</th>
            <th class="px-5 py-3">Grade</th>
            <th class="px-5 py-3">Scholarship</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($applications as $app): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars($app['student_first_name'] . ' ' . $app['student_last_name']) ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($app['student_lrn']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($app['enrollment_grade_level']) ?></td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($app['schol_title']) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$app['scholapp_status']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars(strtoupper($app['scholapp_status'])) ?>
                </span>
              </td>
              <td class="px-5 py-3 text-right">
                <a href="scholarship_view.php?id=<?= $app['scholapp_id'] ?>" class="text-xs font-medium text-primary hover:underline">
                  <?= $app['scholapp_status'] === 'pending' ? 'Review' : 'View' ?>
                </a>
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
    'pageTitle' => 'Scholarship Applications — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>
