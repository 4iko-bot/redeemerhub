<?php
$allowedRoles = ['registrar'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "SELECT er.*, u.user_email
        FROM enrollment_records er
        JOIN users u ON u.user_id = er.enrec_user_id
        WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= ' AND (er.enrec_first_name LIKE ? OR er.enrec_last_name LIKE ? OR er.enrec_lrn LIKE ? OR er.enrec_student_number LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if ($statusFilter !== '') {
    $sql .= ' AND er.enrec_enrollment_status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY er.enrec_last_name, er.enrec_first_name';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$statusStyles = [
    'pending'     => 'bg-gray-100 text-gray-600',
    'enrolled'    => 'bg-status-green-bg text-status-green-text',
    'transferred' => 'bg-blue-50 text-primary',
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
      <table class="w-full text-sm">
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
                <p class="font-medium text-gray-900"><?= htmlspecialchars($r['enrec_first_name'] . ' ' . $r['enrec_last_name']) ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($r['user_email']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($r['enrec_student_number'] ?: '—') ?></td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($r['enrec_grade_level']) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$r['enrec_enrollment_status']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $r['enrec_enrollment_status']))) ?>
                </span>
              </td>
              <td class="px-5 py-3 text-right">
                <a href="student_record_view.php?id=<?= $r['enrec_id'] ?>&from=records" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                  View Record
                </a>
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
    'pageTitle' => 'Student Records — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>