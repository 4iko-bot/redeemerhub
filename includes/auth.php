<?php
// includes/auth.php - login + role check


require_once __DIR__ . '/db.php';

// ===== Role home pages =====

function role_home_path(string $role): string {
    switch ($role) {
        case 'admissions':
            return 'admissions/admissions.php';
        case 'treasury':
            return 'treasury/payment_verification.php';
        case 'registrar':
            return 'registrar/enrolled_students.php';
        case 'ict_head':
            return 'ict/user_management.php';
        case 'principal':
            return 'finance/finance.php';
        case 'guidance':
            return 'guidance/interviews.php';
        case 'faculty':
            return 'faculty/my_classes.php';
        default:
            return 'student/enrollment.php';
    }
}

// ===== Deactivated accounts =====

function enforce_account_active(PDO $pdo, string $accountType, int $accountId): void {
    if ($accountType === 'staff') {
        $stmt = $pdo->prepare('SELECT staff_is_active FROM staff WHERE staff_id = ? LIMIT 1');
    } else {
        $stmt = $pdo->prepare('SELECT user_is_active FROM users WHERE user_id = ? LIMIT 1');
    }
    $stmt->execute([$accountId]);
    $flag = $stmt->fetchColumn();

    if ($flag === false || (int) $flag !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: ../login.php?deactivated=1');
        exit;
    }
}

// ===== The check itself =====

if (!defined('AUTH_FUNCTIONS_ONLY')) {
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$authFolder = basename(dirname($_SERVER['SCRIPT_NAME']));
$authType = $authFolder === 'student' ? 'user' : ($authFolder === 'shared' ? 'any' : 'staff');

if (empty($_SESSION['user_id']) || empty($_SESSION['user_type'])
    || ($authType === 'user' && $_SESSION['user_type'] !== 'user')
    || ($authType === 'staff' && $_SESSION['user_type'] !== 'staff')) {
    header('Location: ../login.php');
    exit;
}

// DEACTIVATED CHECK
enforce_account_active($pdo, $_SESSION['user_type'], (int) $_SESSION['user_id']);

$loggedInUserId       = $_SESSION['user_id'];
$loggedInUserName     = $_SESSION['user_name'] ?? 'User';
$loggedInUserLastName = $_SESSION['user_last_name'] ?? '';
$loggedInUserRole     = $_SESSION['user_role'] ?? ($authType === 'staff' ? '' : 'student');
$loggedInAccountType  = $_SESSION['user_type'];

if ($authType === 'staff' && !empty($allowedRoles) && $loggedInUserRole !== 'ict_head' && !in_array($loggedInUserRole, $allowedRoles, true)) {
    header('Location: ../' . role_home_path($loggedInUserRole));
    exit;
}

// PARENT MUST PICK A CHILD FIRST
$page = basename($_SERVER['SCRIPT_NAME']);
if ($authFolder === 'student' && strtolower($loggedInUserRole) === 'parent' && empty($_SESSION['active_student_id'])
    && !in_array($page, ['select_student.php', 'check_lrn.php'], true)
    && !($page === 'enrollment.php' && (isset($_GET['new']) || isset($_POST['switch_to'])))) {
    require_once __DIR__ . '/enrollment.php';
    $kids = get_linked_students($pdo, (int) $loggedInUserId);
    if (count($kids) === 1) {
        $_SESSION['active_student_id'] = (int) $kids[0]['student_id'];
    } elseif (count($kids) > 1) {
        $_SESSION['after_child_pick'] = $page;
        header('Location: select_student.php?choose=1');
        exit;
    }
}
}
