<?php
// includes/auth.php — login check + role check + "home page for each role". One file for every page.
//
// Just require it at the top of a page. Who may open the page depends on its folder:
//   student/   → parents and students only
//   shared/    → anyone signed in
//   any other  → staff (admissions/, registrar/, treasury/, …); set $allowedRoles = ['registrar']; BEFORE requiring
//                this file to limit the page to certain roles. The ICT Head (super admin) can open every staff page.

require_once __DIR__ . '/db.php';

// ===== Role home pages =====
// includes/role_home.php — the "home" page for each role, relative to the site root.
// Used by login.php (after sign-in) and allow_role.php (when someone opens a page their role isn't allowed to see)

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
// includes/account_active.php — logs out anyone whose account has been deactivated or deleted
function enforce_account_active(PDO $pdo, string $accountType, int $accountId): void {
    if ($accountType === 'staff') {
        $stmt = $pdo->prepare('SELECT staff_is_active FROM staff WHERE staff_id = ? LIMIT 1');
    } else {
        $stmt = $pdo->prepare('SELECT user_is_active FROM users WHERE user_id = ? LIMIT 1');
    }
    $stmt->execute([$accountId]);
    $flag = $stmt->fetchColumn(); // false if the row no longer exists

    if ($flag === false || (int) $flag !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: ../login.php?deactivated=1');
        exit;
    }
}

// ===== The check itself =====
// (login.php defines AUTH_FUNCTIONS_ONLY to borrow role_home_path() without running the check)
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

// Kick the person out right away if their account was deactivated while logged in.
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
}
