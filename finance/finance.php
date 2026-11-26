<?php
// Fees & Scholarships — one home for the fee schedule, scholarship programs and scholarship applications.
$allowedRoles = ['principal', 'treasury'];
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/school.php';
require_once __DIR__ . '/_nav.php';

$isPrincipal = in_array($loggedInUserRole, ['principal', 'ict_head'], true);
$currentSy = get_current_school_year($pdo);
$syId = (int) $currentSy['sy_id'];

$q = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return (int) $s->fetchColumn(); };

$feeItems    = $q("SELECT COUNT(*) FROM fee_schedule WHERE fee_sy_id = ? AND fee_is_active = 1", [$syId]);
$tuitionItems = $q("SELECT COUNT(*) FROM fee_schedule WHERE fee_sy_id = ? AND fee_is_active = 1 AND fee_category = 'tuition'", [$syId]);
$installments = $q("SELECT COUNT(*) FROM payment_installments WHERE pi_sy_id = ?", [$syId]);

$programsActive = $programsTotal = $pending = $approved = $rejected = 0;
if ($isPrincipal) {
    $programsActive = $q("SELECT COUNT(*) FROM scholarships WHERE schol_status = 'active'");
    $programsTotal  = $q("SELECT COUNT(*) FROM scholarships");
    $pending  = $q("SELECT COUNT(*) FROM scholarship_applications sa JOIN enrollments e ON e.enrollment_id = sa.scholapp_enrollment_id WHERE e.enrollment_sy_id = ? AND sa.scholapp_status = 'pending'", [$syId]);
    $approved = $q("SELECT COUNT(*) FROM scholarship_applications sa JOIN enrollments e ON e.enrollment_id = sa.scholapp_enrollment_id WHERE e.enrollment_sy_id = ? AND sa.scholapp_status = 'approved'", [$syId]);
    $rejected = $q("SELECT COUNT(*) FROM scholarship_applications sa JOIN enrollments e ON e.enrollment_id = sa.scholapp_enrollment_id WHERE e.enrollment_sy_id = ? AND sa.scholapp_status = 'rejected'", [$syId]);
}

$tile = function (string $label, string $value, string $sub = '') {
    return '<div class="' . UI_CARD_BODY . '"><p class="text-xs font-medium text-gray-500 uppercase tracking-wide">' . htmlspecialchars($label) . '</p>'
         . '<p class="text-3xl font-bold text-gray-900 mt-1">' . htmlspecialchars($value) . '</p>'
         . ($sub !== '' ? '<p class="text-xs text-gray-500 mt-1">' . $sub . '</p>' : '') . '</div>';
};

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Fees & Scholarships', 'What families pay and the help the school gives, for S.Y. ' . $currentSy['sy_label'] . '.') ?>
  <?= finance_tabs('overview', $loggedInUserRole) ?>

  <?php if ($tuitionItems === 0): ?>
    <div class="mb-6"><?= ui_alert('warning', '<span class="font-semibold">No tuition fees set for this school year.</span> Parents will not see an amount to pay until the fee schedule has tuition lines.', '<a href="fee_schedule.php" class="' . UI_BTN_PRIMARY . '">Set up fees</a>') ?></div>
  <?php endif; ?>

  <div class="grid gap-4 sm:grid-cols-2 <?= $isPrincipal ? 'lg:grid-cols-4' : 'lg:grid-cols-2' ?> mb-6">
    <?= $tile('Active fee lines', (string) $feeItems, $tuitionItems . ' tuition') ?>
    <?= $tile('Installments', (string) $installments, 'Payment plan splits tuition across the year') ?>
    <?php if ($isPrincipal): ?>
      <?= $tile('Active programs', (string) $programsActive, 'of ' . $programsTotal . ' scholarship program' . ($programsTotal === 1 ? '' : 's')) ?>
      <?= $tile('Pending applications', (string) $pending, $approved . ' approved · ' . $rejected . ' declined') ?>
    <?php endif; ?>
  </div>

  <div class="grid gap-6 <?= $isPrincipal ? 'lg:grid-cols-3' : 'lg:grid-cols-1 max-w-xl' ?>">

    <div class="<?= UI_CARD_BODY ?> flex flex-col">
      <h2 class="<?= UI_H2 ?>">Fee Schedule</h2>
      <p class="text-sm text-gray-600 mb-4">Tuition, books and uniform amounts per grade level, plus the payment plan (how many installments and when). Parents' Payments page and the Certificate of Registration come from this.</p>
      <p class="text-sm text-gray-500 mb-5"><?= $feeItems ?> active fee line<?= $feeItems === 1 ? '' : 's' ?> · <?= $installments ?> installment<?= $installments === 1 ? '' : 's' ?></p>
      <div class="mt-auto flex flex-wrap gap-2"><a href="fee_schedule.php" class="<?= UI_BTN_PRIMARY ?>">Open Fee Schedule</a></div>
    </div>

    <?php if ($isPrincipal): ?>
    <div class="<?= UI_CARD_BODY ?> flex flex-col">
      <h2 class="<?= UI_H2 ?>">Scholarship Programs</h2>
      <p class="text-sm text-gray-600 mb-4">The scholarships families can apply for: their requirements, deadline and whether they are open.</p>
      <p class="text-sm text-gray-500 mb-5"><?= $programsActive ?> open · <?= $programsTotal - $programsActive ?> closed</p>
      <div class="mt-auto flex flex-wrap gap-2"><a href="scholarship_programs.php" class="<?= UI_BTN_PRIMARY ?>">Manage Programs</a></div>
    </div>

    <div class="<?= UI_CARD_BODY ?> flex flex-col">
      <div class="flex items-center justify-between gap-2 mb-3">
        <h2 class="text-lg font-bold text-gray-900">Applications</h2>
        <?php if ($pending > 0): ?><?= ui_badge('amber', $pending . ' pending') ?><?php endif; ?>
      </div>
      <p class="text-sm text-gray-600 mb-4">Review each family's scholarship application and the documents they uploaded, then approve or decline.</p>
      <p class="text-sm text-gray-500 mb-5"><?= $pending ?> waiting · <?= $approved ?> approved · <?= $rejected ?> declined</p>
      <div class="mt-auto flex flex-wrap gap-2">
        <a href="scholarships.php<?= $pending > 0 ? '?status=pending' : '' ?>" class="<?= UI_BTN_PRIMARY ?>"><?= $pending > 0 ? 'Review ' . $pending . ' pending' : 'View applications' ?></a>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Fees & Scholarships — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
