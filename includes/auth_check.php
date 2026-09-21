<?php
// includes/auth_check.php - confirm a PARENT/STUDENT (not staff) is logged in

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') !== 'user') {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/account_active.php';
enforce_account_active($pdo, 'user', (int) $_SESSION['user_id']);

$loggedInUserId       = $_SESSION['user_id'];
$loggedInUserName     = $_SESSION['user_name'] ?? 'User';
$loggedInUserLastName = $_SESSION['user_last_name'] ?? '';
$loggedInUserRole     = $_SESSION['user_role'] ?? 'student';
?>
