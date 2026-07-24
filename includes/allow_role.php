<?php
// includes/allow_role.php — OPTIONAL, only for pages restricted to
// specific roles. Define $allowedRoles = ['admissions']; BEFORE
// requiring this file. Must be required AFTER auth_check.php.

if (!empty($allowedRoles) && !in_array($loggedInUserRole, $allowedRoles, true)) {
    // Wrong role for this page — send them somewhere safe based on
    // what they actually are.
    $staffRoles = ['admissions', 'treasury', 'registrar', 'faculty', 'principal', 'ict_head'];
    if (in_array($loggedInUserRole, $staffRoles, true)) {
        header('Location: ../staff/dashboard.php');
    } else {
        header('Location: ../student/enrollment.php');
    }
    exit;
}
?>