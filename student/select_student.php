<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/enrollment.php';
require_once __DIR__ . '/../includes/school.php';

//HANDLE SWITCH =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_to'])) {
    $targetId = (int) $_POST['switch_to'];
    if (set_active_student($pdo, $loggedInUserId, $targetId)) {
        $next = $_SESSION['after_child_pick'] ?? 'enrollment.php';
        unset($_SESSION['after_child_pick']);
        header('Location: ' . $next);
        exit;
    }
    header('Location: select_student.php?error=not_yours');
    exit;
}

$currentSy = get_current_school_year($pdo);
$activeStudentId = get_active_student_id();

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Your Children', 'Switch between the children linked to your account, or start a new enrollment. If your child already has a record but is not listed, contact the ICT office.') ?>
    <?php if (isset($_GET['choose'])): ?>
    <?= ui_alert('warning', '<span class="font-semibold">Choose a child first.</span> Select which child you are working on before opening other pages.') ?>
  <?php endif; ?>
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