<?php
// includes/role_home.php — the "home" page for each role, relative to the site root.
// Used by login.php (after sign-in) and allow_role.php (when someone opens a page
// their role isn't allowed to see).

function role_home_path(string $role): string {
    switch ($role) {
        case 'admissions':
            return 'staff/admissions.php';
        case 'treasury':
            return 'staff/payment_verification.php';
        case 'registrar':
            return 'staff/enrolled_students.php';
        case 'ict_head':
            return 'staff/user_management.php';
        case 'faculty':
        case 'principal':
            // No dedicated pages for these roles yet — Announcements is the
            // first page they can actually open. Change once they get a dashboard.
            return 'shared/announcements.php';
        default:
            return 'student/enrollment.php';
    }
}
?>