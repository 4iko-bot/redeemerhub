<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';

//HANDLE SWITCH =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_to'])) {
    $targetId = (int) $_POST['switch_to'];
    if (set_active_student($pdo, $loggedInUserId, $targetId)) {
        header('Location: enrollment.php');
        exit;
    }
    header('Location: select_student.php?error=not_yours');
    exit;
}

require_once __DIR__ . '/../includes/child_cards.php';
$currentSy = get_current_school_year($pdo);
$activeStudentId = get_active_student_id();

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Your Children', 'Switch between the children linked to your account, or start a new enrollment. If your child already has a record but is not listed, contact the ICT office.') ?>
  <?php if (isset($_GET['error'])): ?>
    <?= ui_alert('error', "That child isn't linked to your account.") ?>
  <?php endif; ?>
  <?= render_children_panel($pdo, $loggedInUserId, $currentSy, $activeStudentId, 'select_student.php') ?>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Your Children — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>