<?php
// student/pay_online.php - creates a HitPay payment request for one installment and redirects to HitPay checkout.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/enrollment.php';
require_once __DIR__ . '/../includes/school.php';
require_once __DIR__ . '/../includes/hitpay.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: payments.php'); exit; }
if (!hitpay_configured()) { error_log('hitpay: config not filled in'); header('Location: payments.php?hp=config'); exit; }

$currentSy = get_current_school_year($pdo);
[$studentId, $student] = load_active_student_soft($pdo, $loggedInUserId);
if ($studentId === null) { header('Location: payments.php'); exit; }

$st = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
$st->execute([$studentId, $currentSy['sy_id']]);
$enrollment = $st->fetch();

$fees = $enrollment ? get_tuition_fees($pdo, (int) $currentSy['sy_id'], $enrollment['enrollment_grade_level']) : [];
$step = get_enrollment_current_step($pdo, $studentId, $currentSy['sy_id']);
$planType = $enrollment['enrollment_payment_plan'] ?? null;
if (!$enrollment || !$fees || $step < 3 || !isset(PAYMENT_PLANS[(string) $planType])) { header('Location: payments.php?hp=invalid'); exit; }

// Amount comes from the fee schedule + the parent's confirmed plan, never from the browser.
$plan = build_installments($pdo, (int) $currentSy['sy_id'], (float) array_sum(array_column($fees, 'fee_amount')), $planType);
$key = $_POST['installmentKey'] ?? '';
$inst = null;
foreach ($plan as $i) { if ($i['key'] === $key) $inst = $i; }
if (!$inst) { header('Location: payments.php?hp=invalid'); exit; }

$dupe = $pdo->prepare("SELECT 1 FROM payments WHERE paym_enrollment_id = ? AND paym_fee_type = ? AND paym_status IN ('pending','verified') LIMIT 1");
$dupe->execute([$enrollment['enrollment_id'], $key]);
if ($dupe->fetch()) { header('Location: payments.php?hp=already'); exit; }

// Already paid online but proof not submitted yet? Do not charge twice.
$un = $pdo->prepare("SELECT 1 FROM hitpay_requests WHERE hr_enrollment_id = ? AND hr_installment_key = ? AND hr_status = 'completed' LIMIT 1");
$un->execute([$enrollment['enrollment_id'], $key]);
if ($un->fetch()) { header('Location: payments.php?hp=unclaimed'); exit; }

$em = $pdo->prepare('SELECT user_email FROM users WHERE user_id = ?');
$em->execute([$loggedInUserId]);

$cfg = hitpay_cfg();
$res = hitpay_create_request([
    'amount'           => number_format($inst['amount'], 2, '.', ''),
    'currency'         => 'PHP',
    'email'            => $em->fetchColumn() ?: null,
    'name'             => trim($loggedInUserName . ' ' . ($_SESSION['user_last_name'] ?? '')),
    'purpose'          => $inst['label'] . ' - ' . $student['student_first_name'] . ' ' . $student['student_last_name'],
    'reference_number' => 'ENR' . $enrollment['enrollment_id'] . '-' . $key,
    'redirect_url'     => $cfg['site_url'] . '/student/payments.php?hp=return',
    'allow_repeated_payments' => false,
]);
if (!$res['ok']) { header('Location: payments.php?hp=failed'); exit; }

$pdo->prepare('INSERT INTO hitpay_requests (hr_request_id, hr_enrollment_id, hr_user_id, hr_installment_key, hr_amount) VALUES (?, ?, ?, ?, ?)')
    ->execute([$res['id'], $enrollment['enrollment_id'], $loggedInUserId, $key, $inst['amount']]);

header('Location: ' . $res['url']);
exit;
