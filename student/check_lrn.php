<?php
// Live LRN duplicate check used by the Enrollment form. Returns {"exists": true|false}.
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json');
$lrn = preg_replace('/\D/', '', $_GET['lrn'] ?? '');
$exclude = (int) ($_GET['exclude'] ?? 0);
if (strlen($lrn) !== 12) { echo json_encode(['exists' => false]); exit; }

$stmt = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_lrn = ? AND student_id <> ?');
$stmt->execute([$lrn, $exclude]);
echo json_encode(['exists' => (int) $stmt->fetchColumn() > 0]);
