<?php
$allowedRoles = ['registrar'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$enrecId = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['student_number'])) {
    $newNumber = trim($_POST['student_number']);
    $stmt = $pdo->prepare('UPDATE enrollment_records SET enrec_student_number = ? WHERE enrec_id = ?');
    $stmt->execute([$newNumber !== '' ? $newNumber : null, $enrecId]);
    header('Location: student_record_view.php?id=' . $enrecId . '&saved=1');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT er.*, u.user_email FROM enrollment_records er
     JOIN users u ON u.user_id = er.enrec_user_id
     WHERE er.enrec_id = ?"
);
$stmt->execute([$enrecId]);
$student = $stmt->fetch();

if (!$student) {
    header('Location: student_records.php');
    exit;
}

$statusStyles = [
    'draft'     => 'bg-gray-100 text-gray-600',
    'submitted' => 'bg-status-amber-bg text-status-amber-text',
    'approved'  => 'bg-status-green-bg text-status-green-text',
    'rejected'  => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-4xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6 flex items-start justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-2xl font-bold text-gray-900 mb-1"><?= htmlspecialchars($student['enrec_first_name'] . ' ' . $student['enrec_last_name']) ?></h1>
      <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$student['enrec_status']] ?? 'bg-gray-100 text-gray-600' ?>">
        <?= htmlspecialchars(strtoupper($student['enrec_status'])) ?>
      </span>
    </div>
    <a href="student_records.php" class="text-sm font-medium text-primary hover:underline shrink-0">← Back to Student Records</a>
  </div>

  <?php if (isset($_GET['saved'])): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      Student number updated.
    </div>
  <?php endif; ?>

  <!-- ===== STUDENT NUMBER ASSIGNMENT ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-3">Student Number</h2>
    <form method="POST" class="flex gap-3">
      <input type="text" name="student_number" value="<?= htmlspecialchars($student['enrec_student_number'] ?? '') ?>" placeholder="e.g. HRSK-20901" class="flex-1 max-w-xs border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium px-5 py-2.5 rounded-lg transition-colors">Save</button>
    </form>
  </div>

  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Student Information</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">LRN:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_lrn']) ?></span></div>
      <div><span class="text-gray-500">Email:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['user_email']) ?></span></div>
      <div><span class="text-gray-500">Birth Date:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($student['enrec_birth_date']))) ?></span></div>
      <div><span class="text-gray-500">Sex:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(ucfirst($student['enrec_sex'])) ?></span></div>
      <div><span class="text-gray-500">Grade Level:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_grade_level']) ?></span></div>
      <?php if ($student['enrec_strand']): ?>
        <div><span class="text-gray-500">Strand:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_strand']) ?></span></div>
      <?php endif; ?>
      <div class="md:col-span-2"><span class="text-gray-500">Address:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_address']) ?></span></div>
      <div class="md:col-span-2"><span class="text-gray-500">Last School Attended:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_last_school_attended']) ?></span></div>
      <div><span class="text-gray-500">General Average:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_general_average']) ?></span></div>
    </div>
  </div>

  <div class="bg-card border border-gray-200 rounded-xl p-8">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Family Background</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">Father's Name:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_father_name'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Mother's Name:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_mother_name'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Guardian's Name:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_guardian_name'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Relationship:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_guardian_relationship'] ?: '—') ?></span></div>
    </div>
  </div>
</div>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Student Record — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>