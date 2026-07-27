<?php
$allowedRoles = ['registrar'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$enrecId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT er.*, u.user_email, u.user_phone
     FROM enrollment_records er
     JOIN users u ON u.user_id = er.enrec_user_id
     WHERE er.enrec_id = ? AND er.enrec_status = 'approved'"
);
$stmt->execute([$enrecId]);
$student = $stmt->fetch();

if (!$student) {
    header('Location: enrolled_students.php');
    exit;
}

// Confirm they're genuinely fully enrolled (not just approved) before
// showing this page — otherwise someone could guess a URL for a student
// who's approved but hasn't actually paid yet.
$payCheck = $pdo->prepare(
    "SELECT paym_uploaded_at, paym_reviewed_at FROM payments
     WHERE paym_user_id = ? AND paym_fee_type = 'tuition' AND paym_status = 'verified'
     ORDER BY paym_uploaded_at DESC LIMIT 1"
);
$payCheck->execute([$student['enrec_user_id']]);
$verifiedPayment = $payCheck->fetch();

if (!$verifiedPayment) {
    header('Location: enrolled_students.php');
    exit;
}

ob_start();
?>
<div class="p-6 md:p-8 max-w-4xl w-full mx-auto">
  <div class="flex items-start justify-between gap-4 flex-wrap mb-6">
    <div>
      <h1 class="text-2xl font-bold text-gray-900 mb-1">
        <?= htmlspecialchars($student['enrec_first_name'] . ' ' . $student['enrec_last_name']) ?>
      </h1>
      <span class="text-xs font-semibold px-2.5 py-1 rounded-md bg-status-green-bg text-status-green-text">
        OFFICIALLY ENROLLED
      </span>
    </div>
    <a href="enrolled_students.php" class="text-sm font-medium text-primary hover:underline shrink-0">
      ← Back to Enrolled Students
    </a>
  </div>

  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Student Record</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">Student Number:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_student_number'] ?: '—') ?></span></div>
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
      <div><span class="text-gray-500">Application Approved:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($student['enrec_reviewed_at']))) ?></span></div>
      <div><span class="text-gray-500">Payment Verified:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($verifiedPayment['paym_reviewed_at']))) ?></span></div>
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