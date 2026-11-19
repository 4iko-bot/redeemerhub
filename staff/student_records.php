<?php
$allowedRoles = ['registrar'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

// Full archive: one row per student (ever), showing their most recent
// school year's enrollment status/grade — not scoped to just this year.
$sql = "SELECT s.*, e.enrollment_id, e.enrollment_status, e.enrollment_standing, e.enrollment_grade_level, u.user_email
        FROM students s
        LEFT JOIN enrollments e ON e.enrollment_id = (
            SELECT e2.enrollment_id FROM enrollments e2
            WHERE e2.enrollment_student_id = s.student_id
            ORDER BY e2.enrollment_sy_id DESC LIMIT 1
        )
        LEFT JOIN users u ON u.user_id = e.enrollment_submitted_by
        WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= ' AND (s.student_first_name LIKE ? OR s.student_last_name LIKE ? OR s.student_lrn LIKE ? OR s.student_number LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if ($statusFilter !== '') {
    $sql .= ' AND e.enrollment_standing = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY s.student_last_name, s.student_first_name';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$statusStyles = [
    'pending'     => 'bg-gray-100 text-gray-600',
    'enrolled'    => 'bg-status-green-bg text-status-green-text',
    'transferred' => 'bg-status-blue-bg text-status-blue-text',
    'dropped_out' => 'bg-status-red-bg text-status-red-text',
    'graduated'   => 'bg-status-amber-bg text-status-amber-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Student Records</h1>
    <p class="text-gray-500 text-sm md:text-base">
      Full archive of every student who has ever applied — including transferred, dropped out, and graduated students.
    </p>
  </div>

  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search by name, LRN, or student number</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Dela Cruz" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
      <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All statuses</option>
        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="enrolled" <?= $statusFilter === 'enrolled' ? 'selected' : '' ?>>Enrolled</option>
        <option value="transferred" <?= $statusFilter === 'transferred' ? 'selected' : '' ?>>Transferred</option>
        <option value="dropped_out" <?= $statusFilter === 'dropped_out' ? 'selected' : '' ?>>Dropped Out</option>
        <option value="graduated" <?= $statusFilter === 'graduated' ? 'selected' : '' ?>>Graduated</option>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $statusFilter !== ''): ?>
      <a href="student_records.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($records)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No records match your search.</p>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Student</th>
            <th class="px-5 py-3">Student No.</th>
            <th class="px-5 py-3">Grade</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($records as $r): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars($r['student_first_name'] . ' ' . $r['student_last_name']) ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($r['user_email']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($r['student_number'] ?: '—') ?></td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($r['enrollment_grade_level'] ?? '—') ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$r['enrollment_standing']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $r['enrollment_standing'] ?? 'pending'))) ?>
                </span>
              </td>
              <td class="px-5 py-3 text-right">
                <a href="student_record_view.php?id=<?= $r['student_id'] ?>&from=records" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                  View Record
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
    'pageTitle' => 'Student Records — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>