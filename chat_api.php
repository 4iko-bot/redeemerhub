<?php
// chat_api.php - JSON endpoint for the FAQ chatbot widget (works for guests and every role).
//   GET  ?action=init  -> csrf token, greeting info, starter chips
//   POST {csrf, chip}  -> curated FAQ answer (no AI call)
//   POST {csrf, message, history} -> Gemini answer grounded on the FAQ, with offline fallback
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/chatbot_lib.php';

$cfgFile = is_file(__DIR__ . '/includes/chatbot_config.php') ? 'chatbot_config.php' : 'chatbot_config_sample.php';
$cfg = require __DIR__ . '/includes/' . $cfgFile;
$faq = require __DIR__ . '/includes/chatbot_faq.php';

function rhbot_out(array $data, int $code = 200): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }

$aud     = rhbot_audience();
$entries = rhbot_entries($faq, $aud);
$byId    = [];
foreach ($entries as $e) $byId[$e['id']] = $e;

// ----- init -----
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($_SESSION['rhbot_csrf'])) $_SESSION['rhbot_csrf'] = bin2hex(random_bytes(16));
    $csrf = $_SESSION['rhbot_csrf'];
    $name = trim((string) ($_SESSION['user_name'] ?? ''));
    session_write_close();
    $starters = [];
    foreach (rhbot_starter_ids($faq, $aud) as $id) if (isset($byId[$id])) $starters[] = ['id' => $id, 'label' => $byId[$id]['q']];
    $intro = $aud === 'guest'
        ? "I'm the RedeemerHub Assistant. I can answer common questions about enrolling at Holy Redeemer School of Kalookan: requirements, payments, scholarships, and more."
        : (in_array($aud, RHBOT_STAFF, true)
            ? "I'm the RedeemerHub Assistant. I can answer quick questions about using your pages in RedeemerHub."
            : "I'm the RedeemerHub Assistant. I can answer common questions about enrollment, requirements, payments, and using RedeemerHub.");
    rhbot_out(['csrf' => $csrf, 'audience' => $aud, 'name' => $aud === 'guest' ? '' : $name, 'intro' => $intro, 'starters' => $starters, 'max' => (int) $cfg['max_chars']]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') rhbot_out(['error' => 'method'], 405);

$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) rhbot_out(['error' => 'bad_request'], 400);
$sessionCsrf = (string) ($_SESSION['rhbot_csrf'] ?? '');
session_write_close();   // don't hold the session lock while waiting on Google
if ($sessionCsrf === '' || !hash_equals($sessionCsrf, (string) ($in['csrf'] ?? ''))) rhbot_out(['error' => 'csrf'], 403);

$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
if (rhbot_limited('all:' . $ip, 150, 600)) rhbot_out(['error' => 'rate'], 429);

$asked = array_slice(array_filter((array) ($in['asked'] ?? []), 'is_string'), 0, 30);
$facts = rhbot_facts($pdo, $faq);

$reply = function (array $entry, string $source) use ($faq, $aud, $asked, $facts) {
    $link = rhbot_link($entry, $aud);
    rhbot_out(['reply' => rhbot_fill($entry['a'], $facts), 'link' => $link, 'source' => $source,
               'suggestions' => rhbot_suggestions($faq, $entry, $aud, $asked)]);
};

// ----- chip: curated answer, no AI call -----
if (!empty($in['chip'])) {
    $entry = $byId[(string) $in['chip']] ?? null;
    if (!$entry) rhbot_out(['error' => 'unknown_chip'], 404);
    $reply($entry, 'faq');
}

// ----- typed question -----
$message = trim((string) ($in['message'] ?? ''));
$message = mb_substr(preg_replace('/\s+/u', ' ', $message), 0, (int) $cfg['max_chars']);
if ($message === '') rhbot_out(['error' => 'empty'], 400);

$starterEntry = $byId[rhbot_starter_ids($faq, $aud)[0]] ?? reset($entries);
$fallback = function () use ($entries, $message, $reply, $facts, $faq, $aud, $asked, $starterEntry) {
    $hit = rhbot_match($entries, $message);
    if ($hit) $reply($hit, 'fallback');
    rhbot_out(['reply' => "I'm not sure about that one. Try one of the topics below, or ask the school directly:\n" . $facts['contact'],
               'source' => 'fallback', 'link' => null, 'suggestions' => rhbot_suggestions($faq, $starterEntry, $aud, $asked)]);
};

$limited = rhbot_limited('ai-ip:' . $ip, (int) $cfg['ai_per_ip'], 600) || rhbot_limited('ai-s:' . session_id(), (int) $cfg['ai_per_session'], 600);
if ($limited) $fallback();

// history: last 6 turns, sanitized, must start with a user turn
$history = [];
foreach (array_slice((array) ($in['history'] ?? []), -6) as $h) {
    if (!is_array($h) || !in_array($h['role'] ?? '', ['user', 'model'], true) || !is_string($h['text'] ?? null)) continue;
    $history[] = ['role' => $h['role'], 'text' => mb_substr($h['text'], 0, 1200)];
}
while ($history && $history[0]['role'] !== 'user') array_shift($history);

$res = rhbot_gemini($cfg, rhbot_system_prompt($faq, $entries, $facts, $aud), $history, $message);
if (!$res['ok']) $fallback();

rhbot_out(['reply' => mb_substr($res['text'], 0, 2500), 'link' => null, 'source' => 'ai',
           'suggestions' => rhbot_suggestions($faq, $starterEntry, $aud, $asked)]);
