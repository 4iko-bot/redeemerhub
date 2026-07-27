<?php
// includes/allow_role.php - only for pages restricted to specific staff roles
// Define $allowedRoles = ['admissions']; BEFORE requiring this file. 
// Always put AFTER auth_check.php.

if (!empty($allowedRoles) && !in_array($loggedInUserRole, $allowedRoles, true)) {
    $staffRoles = ['admissions', 'treasury', 'registrar', 'faculty', 'principal', 'ict_head'];
    if (in_array($loggedInUserRole, $staffRoles, true)) {
        header('Location: ../staff/dashboard.php');
    } else {
        header('Location: ../student/enrollment.php');
    }
    exit;
}
?>