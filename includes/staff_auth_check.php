<?php
// includes/staff_auth_check.php — confirm a STAFF member is logged in, then
// apply the page's role restriction.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') !== 'staff') {
    header('Location: ../login.php');
    exit;
}

// Kick the person out right away if their account was deactivated while logged in.
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/account_active.php';
enforce_account_active($pdo, 'staff', (int) $_SESSION['user_id']);

$loggedInUserId       = $_SESSION['user_id'];
$loggedInUserName     = $_SESSION['user_name'] ?? 'User';
$loggedInUserLastName = $_SESSION['user_last_name'] ?? '';
$loggedInUserRole     = $_SESSION['user_role'] ?? '';

// Enforces $allowedRoles (if the page defined it).
require_once __DIR__ . '/allow_role.php';
?>
