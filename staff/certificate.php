<?php
$allowedRoles = ['registrar', 'treasury', 'principal', 'ict_head'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/cor.php';

$data = load_cor_data($pdo, (int) ($_GET['id'] ?? 0));
if (!$data || $data['e']['enrollment_standing'] !== 'enrolled') {
    http_response_code(404);
    echo 'Certificate not available: this student is not officially enrolled.';
    exit;
}
render_cor_page($data, 'enrolled_students.php');
