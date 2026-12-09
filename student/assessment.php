<?php
// assessment.php - assessment step
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/enrollment.php';
require_once __DIR__ . '/../includes/school.php';
require_once __DIR__ . '/../includes/mailer.php';

$currentSy = get_current_school_year($pdo);
[$studentId, $student] = load_active_student_soft($pdo, $loggedInUserId);

$accountEmail = $pdo->prepare('SELECT user_email FROM users WHERE user_id = ?');
$accountEmail->execute([$loggedInUserId]);
$loggedInUserEmail = $accountEmail->fetchColumn() ?: null;

$enrollment = null;
$window = null;
if ($studentId !== null) {
    $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
    $stmt->execute([$studentId, $currentSy['sy_id']]);
    $enrollment = $stmt->fetch() ?: null;
    if ($enrollment && !empty($enrollment['enrollment_interview_window_id'])) {
        $w = $pdo->prepare('SELECT * FROM interview_windows WHERE iw_id = ?');
        $w->execute([$enrollment['enrollment_interview_window_id']]);
        $window = $w->fetch() ?: null;
    }
}

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];
$currentStep = $studentId !== null ? get_enrollment_current_step($pdo, $studentId, $currentSy['sy_id']) : 0;
$currentStep = enrollment_display_step($currentStep, $enrollment);

$iv = $enrollment['enrollment_interview_status'] ?? 'not_required';
$status = $enrollment['enrollment_status'] ?? null;
$submitted = $enrollment && in_array($status, ['submitted', 'approved'], true);

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Assessment', 'The school reviews your application, and Senior High applicants have a short career interview.') ?>

  <div class="<?= UI_CARD_BODY ?> mb-6">
    <h2 class="<?= UI_H2 ?>">Enrollment Steps</h2>
    <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
      <?php foreach ($steps as $index => $step): ?>
        <?php $isComplete = $index < $currentStep; $isCurrent = $index === $currentStep; ?>
        <div class="flex items-center gap-2">
          <div class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0 <?= $isComplete ? 'bg-forest text-white' : ($isCurrent ? 'bg-primary text-white' : 'bg-gray-200 text-gray-500') ?>"><?= $isComplete ? '✓' : ($index + 1) ?></div>
          <div>
            <p class="text-sm font-medium <?= $isComplete || $isCurrent ? 'text-gray-900' : 'text-gray-400' ?>"><?= htmlspecialchars($step['label']) ?></p>
            <?php if ($isComplete): ?><p class="text-xs text-forest">Complete</p><?php endif; ?>
            <?php if ($isCurrent): ?><p class="text-xs text-primary">In progress</p><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!$submitted): ?>
    <?php if ($enrollment): ?>
      <?= ui_alert('info', '<span class="font-semibold">Submit your application first.</span> Your assessment starts once the registration form and all required documents are submitted.', '<a href="requirements.php" class="' . UI_BTN_PRIMARY . '">Go to Requirements</a>') ?>
    <?php else: ?>
      <?= ui_alert('info', '<span class="font-semibold">Start with the Registration Form.</span> Your assessment starts once the form and the required documents are submitted.', '<a href="enrollment.php' . ($studentId === null ? '?new=1' : '') . '" class="' . UI_BTN_PRIMARY . '">Open Registration Form</a>') ?>
    <?php endif; ?>
  <?php else: ?>

  <div class="<?= UI_CARD_BODY ?> mb-6">
    <h2 class="<?= UI_H2 ?>">Admissions Review</h2>
    <?php if ($status === 'approved'): ?>
      <?= ui_badge('green', 'Approved') ?>
      <p class="text-sm text-gray-600 mt-3">The Admissions office approved this application.</p>
    <?php else: ?>
      <?= ui_badge('amber', 'Under review') ?>
      <p class="text-sm text-gray-600 mt-3">The Admissions office is reviewing the application and documents.</p>
    <?php endif; ?>
  </div>

  <div class="<?= UI_CARD_BODY ?>">
    <h2 class="<?= UI_H2 ?>">Career Interview</h2>
    <?php if ($iv === 'not_required'): ?>
      <p class="text-sm text-gray-600">No interview is needed for this grade level.</p>

    <?php elseif ($iv === 'pending'): ?>
      <?= ui_badge('amber', 'Waiting for schedule') ?>
      <p class="text-sm text-gray-600 mt-3">Grade 11/12 applicants have a short interview with the school to choose the best cluster. The school will set the day and hours to visit, and the schedule will appear on this page (and be emailed once email is turned on).</p>
      <?php if (!empty($enrollment['enrollment_intended_course'])): ?>
        <p class="text-sm text-gray-600 mt-3">Intended course you entered: <span class="font-medium text-gray-900"><?= htmlspecialchars($enrollment['enrollment_intended_course']) ?></span></p>
      <?php endif; ?>

    <?php elseif ($iv === 'scheduled' && $window): ?>
      <?= ui_badge('blue', 'Scheduled') ?>
      <div class="mt-4 rounded-lg border border-gray-200 p-4 text-sm space-y-1">
        <p><span class="text-gray-500">When:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(format_interview_when($window)) ?></span></p>
        <p><span class="text-gray-500">Where:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($window['iw_venue']) ?></span></p>
        <?php if (!empty($window['iw_note'])): ?><p><span class="text-gray-500">Note:</span> <?= htmlspecialchars($window['iw_note']) ?></p><?php endif; ?>
      </div>
      <p class="text-sm text-gray-600 mt-3">Please bring the student and a parent or guardian. Can't make it? Contact the school so a new slot can be arranged.</p>

        <?php elseif ($iv === 'scheduled'): ?>
      <p class="text-sm text-gray-600">Your interview schedule is being updated. Please check back or contact the school.</p>

<?php elseif ($iv === 'completed'): ?>
      <?= ui_badge('green', 'Completed') ?>
      <p class="text-sm text-gray-600 mt-3">Assigned cluster: <span class="font-semibold text-gray-900"><?= htmlspecialchars((string) $enrollment['enrollment_strand']) ?></span></p>
    <?php endif; ?>
  </div>

  <?php if ($iv === 'completed' || $iv === 'not_required'): ?>
    <?php if ($status === 'approved'): ?>
      <div class="mt-6"><?= ui_alert('success', '<span class="font-semibold">Assessment complete.</span> You can now settle your downpayment.', '<a href="payments.php" class="' . UI_BTN_PRIMARY . '">Go to Payments</a>') ?></div>
    <?php endif; ?>
  <?php elseif ($status === 'approved'): ?>
    <div class="mt-6"><?= ui_alert('warning', '<span class="font-semibold">Payment opens after your interview.</span> Admissions already approved the application; the interview is the last assessment step.') ?></div>
  <?php endif; ?>

  <?php endif; ?>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Assessment — RedeemerHub',
    'sectionLabel' => 'student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'activeChildName' => $student ? ($student['student_first_name'] . ' ' . $student['student_last_name']) : null,
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'RedeemerHub',
    'signOutHref' => '../logout.php',
]);
