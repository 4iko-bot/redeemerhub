<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';
require_once __DIR__ . '/../includes/cor.php';

$currentSy = get_current_school_year($pdo);
[$studentId, $student] = load_active_student_soft($pdo, $loggedInUserId);

$enrollment = null;
if ($studentId !== null) {
    $stmt = $pdo->prepare('SELECT enrollment_id, enrollment_standing FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
    $stmt->execute([$studentId, $currentSy['sy_id']]);
    $enrollment = $stmt->fetch();
}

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
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?php if (!$enrollment): ?>
    <div class="bg-status-amber-bg text-status-amber-text rounded-xl px-4 py-3 mb-6 text-sm"><p><span class="font-semibold">Please finish the Registration Form first.</span> This page is available, but the certificate can only be issued after enrollment. <a href="enrollment.php" class="underline font-semibold">Go to Enrollment</a></p>
    </div>
  <?php endif; ?>
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Certificate of Registration</h1>
    <p class="text-gray-500 text-sm md:text-base">Issued, together with your payment receipt, once Treasury verifies your downpayment.</p>
  </div>
  <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
    <p class="text-sm text-gray-600 mb-4">
      <?= $student ? 'The certificate for <span class="font-medium text-gray-900">' . htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) . '</span>' : 'The certificate' ?>
      isn't available yet. Complete the registration form, upload requirements, and pay the downpayment — it appears here, with your receipt, after Treasury verifies it.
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
    'activeChildName' => $student ? $student['student_first_name'] . ' ' . $student['student_last_name'] : null,
    'signOutHref' => '../logout.php',
]);
