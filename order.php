<?php
// Takeaway order handler. Prices are recomputed server-side from data/menu.json.
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
const TO = 'uzsakymai@pizzaiolo.lt';
const FROM = 'noreply@pizzaiolo.lt';

function fail($code, $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; }
function clean($s, $n) { $s = preg_replace('/[\r\n\t]+/', ' ', (string)$s); return mb_substr(trim($s), 0, $n); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'method');
$in = json_decode(file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($in)) fail(400, 'bad');
if (!empty($in['website'])) { echo json_encode(['ok' => true]); exit; } // honeypot

// crude rate limit: 1 order / 20 s per IP
$f = sys_get_temp_dir() . '/pz_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
if (is_file($f) && time() - filemtime($f) < 20) fail(429, 'rate');
touch($f);

$name = clean($in['name'] ?? '', 80);
$phone = clean($in['phone'] ?? '', 30);
$comment = clean($in['comment'] ?? '', 400);
$lang = in_array($in['lang'] ?? '', ['lt', 'en', 'ru', 'de'], true) ? $in['lang'] : 'lt';
$when = ($in['when'] ?? '') === 'time' && preg_match('/^\d{2}:\d{2}$/', $in['time'] ?? '') ? $in['time'] : 'ASAP';
if ($name === '' || !preg_match('/^[+\d][\d\s\-()]{5,}$/', $phone)) fail(422, 'fields');

$menu = json_decode(file_get_contents(__DIR__ . '/data/menu.json'), true);
$items = is_array($in['items'] ?? null) ? array_slice($in['items'], 0, 40) : [];
if (!$items) fail(422, 'empty');

$lines = []; $total = 0.0;
foreach ($items as $it) {
    $id = (string)($it['id'] ?? ''); $size = (string)($it['size'] ?? '0'); $qty = max(1, min(20, (int)($it['qty'] ?? 1)));
    if (!isset($menu[$id]['prices'][$size])) fail(422, 'item');
    $p = (float)$menu[$id]['prices'][$size];
    $total += $p * $qty;
    $allowed = is_array($menu[$id]['rm'] ?? null) ? $menu[$id]['rm'] : [];
    $rm = [];
    foreach ((is_array($it['rm'] ?? null) ? $it['rm'] : []) as $k) {
        if (is_string($k) && isset($allowed[$k]) && !in_array($allowed[$k], $rm, true)) $rm[] = $allowed[$k];
    }
    $lines[] = sprintf("%dx %s%s  –  %.2f EUR", $qty, $menu[$id]['name'], $size !== '0' ? " ($size cm)" : '', $p * $qty)
        . ($rm ? "\n     >>> BE: " . mb_strtoupper(implode(', ', $rm)) : '');
}

$body = "NEW TAKEAWAY ORDER (" . date('Y-m-d H:i') . ")\n\n" . implode("\n", $lines) .
    sprintf("\n\nTOTAL: %.2f EUR (pay on pickup)\n\nName: %s\nPhone: %s\nPickup: %s\nComment: %s\nSite language: %s\n", $total, $name, $phone, $when, $comment ?: '-', $lang);
$subject = "Užsakymas: $name, " . sprintf('%.2f', $total) . ' EUR';
$cfg = is_file(__DIR__ . '/config.php') ? (require __DIR__ . '/config.php') : [];
$ok = false;
if (!empty($cfg['brevo_api_key'])) { // Brevo transactional email API
    $payload = json_encode([
        'sender' => ['name' => 'Pizzaiolo', 'email' => $cfg['sender_email'] ?? FROM],
        'to' => [['email' => TO]],
        'subject' => $subject,
        'textContent' => $body,
    ]);
    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['api-key: ' . $cfg['brevo_api_key'], 'content-type: application/json', 'accept: application/json']]);
    curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 201;
    curl_close($ch);
}
if (!$ok) { // fallback: server mail()
    $headers = "From: Pizzaiolo <" . FROM . ">\r\nContent-Type: text/plain; charset=UTF-8\r\nX-Mailer: pizzaiolo-site";
    $ok = mail(TO, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}
if (!$ok) fail(500, 'mail');
echo json_encode(['ok' => true]);
