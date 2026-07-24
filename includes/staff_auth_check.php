<?php
// includes/staff_auth_check.php — all staff pages
// $allowedRoles = ['admissions', 'ict_head'];


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$staffRoles = ['admissions', 'treasury', 'registrar', 'faculty', 'principal', 'ict_head'];


if (!in_array($_SESSION['user_role'], $staffRoles, true)) {
    header('Location: ../student/enrollment.php');
    exit;
}

if (!empty($allowedRoles) && !in_array($_SESSION['user_role'], $allowedRoles, true)) {
    header('Location: adm_applications.php'); 
    exit;
}

$loggedInUserId       = $_SESSION['user_id'];
$loggedInUserName     = $_SESSION['user_name'] ?? 'Staff';
$loggedInUserLastName = $_SESSION['user_last_name'] ?? '';
$loggedInUserRole     = $_SESSION['user_role'] ?? 'staff';
?>


