<?php
$allowedRoles = ['registrar'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

require_once __DIR__ . '/../includes/school_year.php';
$currentSy = get_current_school_year($pdo);

$elementaryGrades = ['Kinder 1','Kinder 2','Grade 1','Grade 2','Grade 3','Grade 4','Grade 5','Grade 6'];
$jhsGrades = ['Grade 7','Grade 8','Grade 9','Grade 10'];
$shsGrades = ['Grade 11','Grade 12'];

$search = trim($_GET['search'] ?? '');
$gradeFilter = trim($_GET['grade'] ?? '');

$sql = "SELECT e.*, s.student_first_name, s.student_last_name, s.student_lrn, s.student_number, u.user_email
        FROM enrollments e
        JOIN students s ON s.student_id = e.enrollment_student_id
        LEFT JOIN users u ON u.user_id = e.enrollment_submitted_by
        WHERE e.enrollment_sy_id = ? AND e.enrollment_standing = 'enrolled'";
$params = [$currentSy['sy_id']];

if ($search !== '') {
    $sql .= ' AND (s.student_first_name LIKE ? OR s.student_last_name LIKE ? OR s.student_lrn LIKE ? OR s.student_number LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if ($gradeFilter !== '') {
    $sql .= ' AND e.enrollment_grade_level = ?';
    $params[] = $gradeFilter;
}
$sql .= ' ORDER BY s.student_last_name, s.student_first_name';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

//STATS BY GRADE BAND (this school year) =====
$statsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(enrollment_grade_level IN ('Kinder 1','Kinder 2','Grade 1','Grade 2','Grade 3','Grade 4','Grade 5','Grade 6')) AS elementary,
        SUM(enrollment_grade_level IN ('Grade 7','Grade 8','Grade 9','Grade 10')) AS jhs,
        SUM(enrollment_grade_level IN ('Grade 11','Grade 12')) AS shs
     FROM enrollments
     WHERE enrollment_sy_id = ? AND enrollment_standing = 'enrolled'"
);
$statsStmt->execute([$currentSy['sy_id']]);
$stats = $statsStmt->fetch();

$gradeLevels = array_merge($elementaryGrades, $jhsGrades, $shsGrades);

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Enrolled Students</h1>
    <p class="text-gray-500 text-sm md:text-base">
      Official record of students who have completed enrollment — application approved and tuition payment verified.
    </p>
  </div>

  <div class="grid sm:grid-cols-4 gap-4 mb-6">
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">TOTAL ENROLLED</p>
      <p class="text-2xl font-bold text-status-green-text"><?= (int) $stats['total'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">ELEMENTARY</p>
      <p class="text-2xl font-bold text-gray-900"><?= (int) $stats['elementary'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">JUNIOR HIGH</p>
      <p class="text-2xl font-bold text-gray-900"><?= (int) $stats['jhs'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">SENIOR HIGH</p>
      <p class="text-2xl font-bold text-gray-900"><?= (int) $stats['shs'] ?></p>
    </div>
  </div>

  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search by name, LRN, or student number</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Dela Cruz" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Grade Level</label>
      <select name="grade" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All grades</option>
        <?php foreach ($gradeLevels as $grade): ?>
          <option value="<?= htmlspecialchars($grade) ?>" <?= $gradeFilter === $grade ? 'selected' : '' ?>><?= htmlspecialchars($grade) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $gradeFilter !== ''): ?>
      <a href="enrolled_students.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($students)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No enrolled students match your search.</p>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Student</th>
            <th class="px-5 py-3">LRN</th>
            <th class="px-5 py-3">Grade Level</th>
            <th class="px-5 py-3">Strand</th>
            <th class="px-5 py-3 text-right">Details</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($students as $s): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars($s['student_first_name'] . ' ' . $s['student_last_name']) ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($s['user_email']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($s['student_lrn']) ?></td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars($s['enrollment_grade_level']) ?></td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars($s['enrollment_strand'] ?: '—') ?></td>
              <td class="px-5 py-3 text-right">
                <a href="certificate.php?id=<?= (int) $s['enrollment_id'] ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors mr-1">COR</a>
                <a href="student_record_view.php?id=<?= $s['enrollment_student_id'] ?>&from=enrolled" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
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
    'pageTitle' => 'Enrolled Students — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>