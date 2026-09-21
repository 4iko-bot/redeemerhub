<?php
// includes/any_auth_check.php — for pages under shared/ that BOTH staff and

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id']) || empty($_SESSION['user_type'])) {
    header('Location: ../login.php');
    exit;
}

$loggedInUserId       = $_SESSION['user_id']; // staff_id if staff, user_id if parent/student
$loggedInUserName     = $_SESSION['user_name'] ?? 'User';
$loggedInUserLastName = $_SESSION['user_last_name'] ?? '';
$loggedInUserRole     = $_SESSION['user_role'] ?? 'student';
$loggedInAccountType  = $_SESSION['user_type']; // 'staff' or 'user'
?>
