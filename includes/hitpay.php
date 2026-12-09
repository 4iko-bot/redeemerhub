<?php
// includes/hitpay.php - HitPay helpers
require_once __DIR__ . '/school.php';

function hitpay_cfg(): array {
    static $c = null;
    return $c ??= require __DIR__ . '/hitpay_config.php';
}

// False while the config still has placeholder values.
function hitpay_configured(): bool {
    $c = hitpay_cfg();
    return strpos($c['api_key'], 'PASTE_') !== 0
        && strpos($c['salt'], 'PASTE_') !== 0
        && strpos($c['site_url'], 'YOUR') === false;
}

function hitpay_http(string $method, string $path, ?array $body = null): array {
    $cfg = hitpay_cfg();
    $ch = curl_init($cfg['base_url'] . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => [
            'X-BUSINESS-API-KEY: ' . $cfg['api_key'],
            'X-Requested-With: XMLHttpRequest',
            'Content-Type: application/json',
        ],
    ];
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    curl_setopt_array($ch, $opts);
    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($raw === false || $code < 200 || $code >= 300) {
        error_log('hitpay ' . $method . ' ' . $path . ' failed (HTTP ' . $code . ') ' . $err . ' ' . substr((string) $raw, 0, 500));
    }
    return [$code, json_decode((string) $raw, true)];
}

function hitpay_create_request(array $payload): array {
    if (!hitpay_configured()) {
        error_log('hitpay: includes/hitpay_config.php still has placeholder values (api_key / salt / site_url)');
        return ['ok' => false, 'why' => 'config'];
    }
    $payload = array_filter($payload, fn($v) => $v !== null && $v !== '');
    [$code, $json] = hitpay_http('POST', '/payment-requests', $payload);
    if ($code >= 200 && $code < 300 && !empty($json['url']) && !empty($json['id'])) {
        return ['ok' => true, 'id' => $json['id'], 'url' => $json['url']];
    }
    return ['ok' => false, 'why' => 'api'];
}

// Ask HitPay directly for a payment request's current state (server-to-server, so it can be trusted).
function hitpay_fetch_request(string $id): ?array {
    [$code, $json] = hitpay_http('GET', '/payment-requests/' . rawurlencode($id));
    return ($code === 200 && is_array($json)) ? $json : null;
}

// HMAC-SHA256 of the RAW webhook body, keyed with your salt, compared to the Hitpay-Signature header.
function hitpay_valid_signature(string $rawBody, string $signature): bool {
    $calc = hash_hmac('sha256', $rawBody, hitpay_cfg()['webhook_salt'] ?? hitpay_cfg()['salt']);
    return $signature !== '' && hash_equals($calc, $signature);
}

// auto_verify mode: record the HitPay payment as verified straight away.
function hitpay_record_verified(PDO $pdo, array $hr, string $paymentId): void {
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            "INSERT INTO payments (paym_user_id, paym_enrollment_id, paym_fee_type, paym_plan, paym_reference_number, paym_file_path, paym_amount,
                                   paym_status, paym_reviewed_at, paym_review_note, paym_hitpay_request_id)
             VALUES (?, ?, ?, 'HitPay', ?, '', ?, 'verified', NOW(), 'Paid online via HitPay.', ?)"
        )->execute([$hr['hr_user_id'], $hr['hr_enrollment_id'], $hr['hr_installment_key'], $paymentId, $hr['hr_amount'], $hr['hr_request_id']]);
        $pdo->prepare("UPDATE hitpay_requests SET hr_status = 'claimed' WHERE hr_id = ?")->execute([$hr['hr_id']]);
        if ($hr['hr_installment_key'] === FIRST_INSTALLMENT_KEY) {
            mark_enrolled($pdo, (int) $hr['hr_enrollment_id']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('hitpay_record_verified failed: ' . $e->getMessage());
    }
}

// HitPay confirmed this request. Safe to call many times (webhook + return page).
function hitpay_mark_completed(PDO $pdo, array $hr, string $paymentId): void {
    $u = $pdo->prepare("UPDATE hitpay_requests SET hr_status = 'completed', hr_payment_id = ? WHERE hr_id = ? AND hr_status = 'created'");
    $u->execute([$paymentId !== '' ? $paymentId : null, $hr['hr_id']]);
    if ($u->rowCount() === 1 && !empty(hitpay_cfg()['auto_verify'])) {
        hitpay_record_verified($pdo, $hr, $paymentId);
    }
}



function hitpay_amount($v): float { return (float) str_replace(',', '', (string) $v); }

function hitpay_is_paid(array $remote): bool {
    if (($remote['status'] ?? '') === 'completed') return true;
    foreach (($remote['payments'] ?? []) as $p) {
        if (in_array($p['status'] ?? '', ['succeeded', 'completed'], true)) return true;
    }
    return false;
}

// Re-check unconfirmed requests whenever the Payments page opens.
function hitpay_sync_pending(PDO $pdo, int $enrollmentId): void {
    $s = $pdo->prepare("SELECT hr_request_id FROM hitpay_requests WHERE hr_enrollment_id = ? AND hr_status = 'created' ORDER BY hr_id DESC LIMIT 3");
    $s->execute([$enrollmentId]);
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $id) hitpay_sync_request($pdo, (string) $id);
}

// Used on the return page: if the webhook has not arrived yet, ask HitPay ourselves.
function hitpay_sync_request(PDO $pdo, string $requestId): ?array {
    if ($requestId === '') return null;
    $load = function () use ($pdo, $requestId) {
        $s = $pdo->prepare('SELECT * FROM hitpay_requests WHERE hr_request_id = ? LIMIT 1');
        $s->execute([$requestId]);
        return $s->fetch() ?: null;
    };
    $hr = $load();
    if (!$hr) return null;
    if ($hr['hr_status'] === 'created' && hitpay_configured()) {
        $remote = hitpay_fetch_request($requestId);
        if ($remote && hitpay_is_paid($remote)
            && abs(hitpay_amount($remote['amount'] ?? $hr['hr_amount']) - (float) $hr['hr_amount']) < 0.01) {
            $payId = '';
            foreach (($remote['payments'] ?? []) as $p) {
                if (!empty($p['id'])) { $payId = (string) $p['id']; break; }
            }
            hitpay_mark_completed($pdo, $hr, $payId);
            $hr = $load();
        }
    }
    return $hr;
}
