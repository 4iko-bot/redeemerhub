<?php
// hitpay_webhook.php - put in the PROJECT ROOT (next to chat_api.php). No login: HitPay's server calls this.
declare(strict_types=1);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/school.php';
require_once __DIR__ . '/includes/hitpay.php';

$raw = (string) file_get_contents('php://input');
$sig = $_SERVER['HTTP_HITPAY_SIGNATURE'] ?? '';

error_log('hitpay webhook: ' . $raw); // TEMPORARY: remove once you have confirmed the payload fields

if (!hitpay_valid_signature($raw, $sig)) { http_response_code(401); exit; }

$d = json_decode($raw, true);
if (!is_array($d)) { http_response_code(400); exit; }

// Field names are read defensively; confirm them against the logged payload.
$requestId = (string) ($d['payment_request_id'] ?? ($d['id'] ?? ''));
$status    = (string) ($d['status'] ?? '');
$paymentId = (string) ($d['payment_id'] ?? ($d['id'] ?? ''));
if ($requestId === '' || $status !== 'completed') { http_response_code(200); exit; }

$stmt = $pdo->prepare('SELECT * FROM hitpay_requests WHERE hr_request_id = ? LIMIT 1');
$stmt->execute([$requestId]);
$hr = $stmt->fetch();
if (!$hr) { http_response_code(200); exit; }

if (isset($d['amount']) && abs(hitpay_amount($d['amount']) - (float) $hr['hr_amount']) > 0.009) {
    error_log('hitpay webhook amount mismatch for ' . $requestId);
    http_response_code(200);
    exit;
}

hitpay_mark_completed($pdo, $hr, $paymentId);
http_response_code(200);
