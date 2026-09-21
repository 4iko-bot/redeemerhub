<?php
// includes/allow_role.php - only for pages restricted to specific staff roles.
// You don't need to include this yourself: staff_auth_check.php does it.
// Just define $allowedRoles = ['admissions']; BEFORE requiring staff_auth_check.php.

if (!empty($allowedRoles) && !in_array($loggedInUserRole, $allowedRoles, true)) {
    require_once __DIR__ . '/role_home.php';
    header('Location: ../' . role_home_path($loggedInUserRole));
    exit;
}
?>
