<?php
// includes/auth_check.php
session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$loggedInUserId   = $_SESSION['user_id'];
$loggedInUserName = $_SESSION['user_name'] ?? 'User';
$loggedInUserLastName = $_SESSION['user_last_name'] ?? '';
$loggedInUserRole = $_SESSION['user_role'] ?? 'student';
?>
