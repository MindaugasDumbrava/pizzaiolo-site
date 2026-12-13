<?php
// Takeaway order handler. Prices are recomputed server-side from data/menu.json.
// Sends one clear order email (HTML + plain text) to TO and CC (CC list comes from site.json "order_cc").
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
date_default_timezone_set('Europe/Vilnius');
const TO = 'uzsakymai@pizzaiolo.lt';
const CC = ['Qahramanov.v1987@gmail.com', 'pizzaiolo.pizza.hot@gmail.com'];
const FROM = 'noreply@pizzaiolo.lt';

function fail($code, $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; }
function clean($s, $n) { $s = preg_replace('/[\r\n\t]+/', ' ', (string)$s); return mb_substr(trim($s), 0, $n); }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function eur($x) { return number_format($x, 2, ',', ' ') . ' €'; }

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
$asap = !(($in['when'] ?? '') === 'time' && preg_match('/^\d{2}:\d{2}$/', $in['time'] ?? ''));
$when = $asap ? 'KUO GREIČIAU' : $in['time'];
if ($name === '' || !preg_match('/^[+\d][\d\s\-()]{5,}$/', $phone)) fail(422, 'fields');

$menu = json_decode(file_get_contents(__DIR__ . '/data/menu.json'), true);
$items = is_array($in['items'] ?? null) ? array_slice($in['items'], 0, 40) : [];
if (!$items) fail(422, 'empty');

$lines = []; $total = 0.0; $count = 0;
foreach ($items as $it) {
    $id = (string)($it['id'] ?? ''); $size = (string)($it['size'] ?? '0'); $qty = max(1, min(20, (int)($it['qty'] ?? 1)));
    if (!isset($menu[$id]['prices'][$size])) fail(422, 'item');
    $p = (float)$menu[$id]['prices'][$size];
    $total += $p * $qty; $count += $qty;
    $allowed = is_array($menu[$id]['rm'] ?? null) ? $menu[$id]['rm'] : [];
    $rm = [];
    foreach ((is_array($it['rm'] ?? null) ? $it['rm'] : []) as $k) {
        if (is_string($k) && isset($allowed[$k]) && !in_array($allowed[$k], $rm, true)) $rm[] = $allowed[$k];
    }
    $lines[] = ['qty' => $qty, 'name' => $menu[$id]['name'], 'size' => $size !== '0' ? "$size cm" : '', 'sum' => $p * $qty, 'rm' => $rm];
}

// Order number: daily counter, shared with the kitchen screen storage when available.
$no = null;
if (is_file(__DIR__ . '/virtuve/lib.php')) {
    try {
        require_once __DIR__ . '/virtuve/lib.php';
        $no = pz_save_order(['name' => $name, 'phone' => $phone, 'when' => $asap ? 'ASAP' : $in['time'], 'comment' => $comment,
            'lang' => $lang, 'total' => round($total, 2), 'items' => $lines]);
    } catch (Throwable $e) { $no = null; }
}
if (!$no) {
    $cf = sys_get_temp_dir() . '/pz_counter_' . date('Ymd');
    $fh = @fopen($cf, 'c+');
    if ($fh) { flock($fh, LOCK_EX); $no = (int)stream_get_contents($fh) + 1; ftruncate($fh, 0); rewind($fh); fwrite($fh, (string)$no); flock($fh, LOCK_UN); fclose($fh); }
    else $no = (int)date('Hi');
}

$langName = ['lt' => 'lietuvių', 'en' => 'anglų', 'ru' => 'rusų', 'de' => 'vokiečių'][$lang];
$received = date('Y-m-d H:i');
$telHref = preg_replace('/[^\d+]/', '', $phone);

// ---------- plain text version
$txt = "NAUJAS UŽSAKYMAS Nr. $no\n" . str_repeat('=', 32) . "\n\n";
$txt .= "ATSIĖMIMAS: $when\n\n";
foreach ($lines as $l) {
    $txt .= sprintf("%d x %s%s  —  %s\n", $l['qty'], $l['name'], $l['size'] ? " ({$l['size']})" : '', eur($l['sum']));
    if ($l['rm']) $txt .= "     >>> BE: " . mb_strtoupper(implode(', ', $l['rm'])) . "\n";
}
$txt .= "\nIŠ VISO: " . eur($total) . " (mokama atsiimant picerijoje)\n\n";
$txt .= "Klientas: $name\nTelefonas: $phone\nKomentaras: " . ($comment !== '' ? $comment : '—') . "\n\n";
$txt .= "Gauta: $received · Svetainės kalba: $langName\n";

// ---------- HTML version (inline styles for email clients)
$td = 'padding:10px 8px;border-bottom:1px solid #eee;vertical-align:top;';
$rows = '';
foreach ($lines as $l) {
    $rows .= '<tr><td style="' . $td . 'font-size:20px;font-weight:700;white-space:nowrap">' . $l['qty'] . ' ×</td>'
        . '<td style="' . $td . 'font-size:17px"><b>' . h($l['name']) . '</b>'
        . ($l['size'] ? ' <span style="color:#555">(' . h($l['size']) . ')</span>' : '')
        . ($l['rm'] ? '<div style="margin-top:6px;padding:4px 8px;background:#fde2e1;color:#b3261e;font-weight:700;border-radius:4px;display:inline-block">BE: ' . h(mb_strtoupper(implode(', ', $l['rm']))) . '</div>' : '')
        . '</td><td style="' . $td . 'font-size:16px;text-align:right;white-space:nowrap">' . eur($l['sum']) . '</td></tr>';
}
$whenBox = $asap ? 'KUO GREIČIAU' : 'Šiandien ' . h($in['time']);
$html = '<!DOCTYPE html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
    . '<body style="margin:0;padding:0;background:#f3efe8;font-family:Arial,Helvetica,sans-serif;color:#111">'
    . '<div style="max-width:600px;margin:0 auto;background:#fff">'
    . '<div style="background:#0d0b09;color:#f3e6c8;padding:18px 20px"><div style="font-size:13px;letter-spacing:2px;color:#d4a84b">PIZZAIOLO · PYLIMO G. 55</div>'
    . '<div style="font-size:28px;font-weight:700;margin-top:4px">Užsakymas Nr. ' . $no . '</div></div>'
    . '<div style="padding:16px 20px;background:#d4a84b;color:#0d0b09"><div style="font-size:13px;font-weight:700;letter-spacing:1px">ATSIĖMIMO LAIKAS</div>'
    . '<div style="font-size:30px;font-weight:700">' . $whenBox . '</div></div>'
    . '<div style="padding:16px 20px"><table role="presentation" style="width:100%;border-collapse:collapse;font-size:16px">'
    . '<tr><td style="padding:4px 0;color:#555;width:110px">Klientas</td><td style="padding:4px 0;font-size:18px;font-weight:700">' . h($name) . '</td></tr>'
    . '<tr><td style="padding:4px 0;color:#555">Telefonas</td><td style="padding:4px 0;font-size:18px;font-weight:700"><a href="tel:' . h($telHref) . '" style="color:#0b57d0">' . h($phone) . '</a></td></tr>'
    . '</table></div>'
    . ($comment !== '' ? '<div style="margin:0 20px 8px;padding:12px 14px;background:#fff4cc;border-left:5px solid #e0a800;font-size:16px"><b>Komentaras:</b> ' . h($comment) . '</div>' : '')
    . '<div style="padding:8px 12px"><table role="presentation" style="width:100%;border-collapse:collapse">' . $rows
    . '<tr><td></td><td style="padding:14px 8px;font-size:18px;font-weight:700">IŠ VISO (' . $count . ' vnt.)</td><td style="padding:14px 8px;font-size:22px;font-weight:700;text-align:right;white-space:nowrap">' . eur($total) . '</td></tr></table></div>'
    . '<div style="margin:0 20px 16px;padding:10px 14px;background:#e8f3ea;color:#1e5c2b;font-weight:700">Mokama atsiimant picerijoje</div>'
    . '<div style="padding:12px 20px;border-top:1px solid #eee;color:#777;font-size:13px">Gauta ' . h($received) . ' · Svetainės kalba: ' . h($langName) . ' · pizzaiolo.lt</div>'
    . '</div></body></html>';

$subject = "Užsakymas Nr. $no · " . ($asap ? 'kuo greičiau' : $in['time']) . " · $name · " . eur($total);
$cc = array_values(array_filter(CC, fn($a) => filter_var($a, FILTER_VALIDATE_EMAIL)));
$domain = substr(FROM, strpos(FROM, '@') + 1);
$msgId = '<order-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '@' . $domain . '>';

$cfg = is_file(__DIR__ . '/config.php') ? (require __DIR__ . '/config.php') : [];
$ok = false;
if (!empty($cfg['brevo_api_key'])) { // Brevo transactional email API
    $data = ['sender' => ['name' => 'Pizzaiolo užsakymai', 'email' => $cfg['sender_email'] ?? FROM], 'to' => [['email' => TO]],
        'subject' => $subject, 'htmlContent' => $html, 'textContent' => $txt];
    if ($cc) $data['cc'] = array_map(fn($a) => ['email' => $a], $cc);
    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($data), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['api-key: ' . $cfg['brevo_api_key'], 'content-type: application/json', 'accept: application/json']]);
    curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 201;
    curl_close($ch);
}
if (!$ok) { // server mail(), multipart text + HTML
    $b = 'pz' . bin2hex(random_bytes(8));
    $headers = "From: =?UTF-8?B?" . base64_encode('Pizzaiolo užsakymai') . "?= <" . FROM . ">\r\n"
        . ($cc ? "Cc: " . implode(', ', $cc) . "\r\n" : '')
        . "Message-ID: $msgId\r\nMIME-Version: 1.0\r\nX-Mailer: pizzaiolo-site\r\n"
        . "Content-Type: multipart/alternative; boundary=\"$b\"";
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($txt))
        . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
        . "--$b--\r\n";
    $ok = mail(TO, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . FROM);
}
if (!$ok) fail(500, 'mail');
echo json_encode(['ok' => true, 'no' => $no]);
