<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';
require_once __DIR__ . '/../includes/cor.php';

$currentSy = get_current_school_year($pdo);
$studentId = require_active_student($pdo, $loggedInUserId, $loggedInUserRole);

$stmt = $pdo->prepare('SELECT student_first_name, student_last_name FROM students WHERE student_id = ?');
$stmt->execute([$studentId]);
$student = $stmt->fetch();

$stmt = $pdo->prepare('SELECT enrollment_id, enrollment_standing FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
$stmt->execute([$studentId, $currentSy['sy_id']]);
$enrollment = $stmt->fetch();

// Enrolled: show the printable certificate on its own page.
if ($enrollment && $enrollment['enrollment_standing'] === 'enrolled') {
    $data = load_cor_data($pdo, (int) $enrollment['enrollment_id']);
    if ($data) {
        render_cor_page($data, 'payments.php');
        exit;
    }
}

// Not enrolled yet: explain what's missing, inside the normal layout.
ob_start();
?>
<div class="p-6 md:p-8 max-w-3xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Certificate of Registration</h1>
    <p class="text-gray-500 text-sm md:text-base">Issued once the downpayment has been verified by the Treasury Office.</p>
  </div>
  <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
    <p class="text-sm text-gray-600 mb-4">
      The certificate for <span class="font-medium text-gray-900"><?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></span>
      isn't available yet. Complete the registration form, upload requirements, and pay the downpayment — it appears here after Treasury verifies it.
    </p>
    <a href="payments.php" class="inline-block bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Go to Payments</a>
  </div>
</div>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Certificate of Registration — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'activeChildName' => $student['student_first_name'] . ' ' . $student['student_last_name'],
    'signOutHref' => '../logout.php',
]);
