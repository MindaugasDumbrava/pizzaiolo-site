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

// ---------- HTML version (inline styles for email clients; calm warm palette, high contrast text)
$ink = '#2b2622'; $mut = '#8a8178'; $line = '#ece6dc'; $gold = '#b8893a';
$rows = '';
foreach ($lines as $l) {
    $rows .= '<tr><td style="padding:14px 0;border-top:1px solid ' . $line . ';vertical-align:top;width:44px;font-size:18px;font-weight:700;color:' . $gold . '">' . $l['qty'] . '×</td>'
        . '<td style="padding:14px 0;border-top:1px solid ' . $line . ';vertical-align:top;font-size:17px;line-height:1.35;color:' . $ink . '">' . h($l['name'])
        . ($l['size'] ? ' <span style="color:' . $mut . ';font-size:15px;white-space:nowrap">· ' . h($l['size']) . '</span>' : '')
        . ($l['rm'] ? '<div style="margin-top:6px;font-size:15px;color:#b4443a"><span style="font-weight:700">Be:</span> ' . h(implode(', ', $l['rm'])) . '</div>' : '')
        . '</td><td style="padding:14px 0;border-top:1px solid ' . $line . ';vertical-align:top;text-align:right;white-space:nowrap;font-size:16px;color:' . $ink . '">' . eur($l['sum']) . '</td></tr>';
}
$whenBig = $asap ? 'Kuo greičiau' : h($in['time']);
$whenSub = $asap ? 'apie 20–30 min.' : 'šiandien';
$label = 'font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:' . $mut . ';';
$html = '<!DOCTYPE html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"></head>'
    . '<body style="margin:0;padding:24px 12px;background:#f6f2ec;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:' . $ink . '">'
    . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid ' . $line . '">'
    // header
    . '<div style="padding:22px 26px 18px;border-bottom:3px solid ' . $gold . '">'
    . '<div style="' . $label . '">Pizzaiolo · naujas užsakymas</div>'
    . '<div style="font-size:30px;font-weight:700;margin-top:4px;color:' . $ink . '">Nr. ' . $no . '</div></div>'
    // pickup + customer
    . '<table role="presentation" style="width:100%;border-collapse:collapse"><tr>'
    . '<td style="padding:20px 26px;vertical-align:top;width:50%;background:#fbf6ec">'
    . '<div style="' . $label . '">Atsiėmimas</div>'
    . '<div style="font-size:24px;font-weight:700;margin-top:4px;color:' . $ink . '">' . $whenBig . '</div>'
    . '<div style="font-size:14px;color:' . $mut . ';margin-top:2px">' . $whenSub . '</div></td>'
    . '<td style="padding:20px 26px;vertical-align:top;width:50%">'
    . '<div style="' . $label . '">Klientas</div>'
    . '<div style="font-size:18px;font-weight:700;margin-top:4px;color:' . $ink . '">' . h($name) . '</div>'
    . '<div style="margin-top:4px;font-size:16px"><a href="tel:' . h($telHref) . '" style="color:' . $ink . ';text-decoration:none;border-bottom:1px solid ' . $gold . '">' . h($phone) . '</a></div></td>'
    . '</tr></table>'
    // comment
    . ($comment !== '' ? '<div style="margin:18px 26px 0;padding:12px 16px;background:#fbf6ec;border-radius:10px;font-size:15px;line-height:1.45;color:' . $ink . '"><span style="' . $label . 'display:block;margin-bottom:4px">Komentaras</span>' . h($comment) . '</div>' : '')
    // items
    . '<div style="padding:18px 26px 4px"><div style="' . $label . 'margin-bottom:6px">Užsakymas</div>'
    . '<table role="presentation" style="width:100%;border-collapse:collapse">' . $rows
    . '<tr><td style="padding:16px 0 0;border-top:2px solid ' . $ink . '"></td><td style="padding:16px 0 0;border-top:2px solid ' . $ink . ';font-size:16px;color:' . $mut . '">Iš viso · ' . $count . ' vnt.</td>'
    . '<td style="padding:16px 0 0;border-top:2px solid ' . $ink . ';text-align:right;white-space:nowrap;font-size:22px;font-weight:700;color:' . $ink . '">' . eur($total) . '</td></tr></table>'
    . '<div style="margin-top:6px;text-align:right;font-size:14px;color:#4e7a55">Mokama atsiimant picerijoje</div></div>'
    // footer
    . '<div style="padding:18px 26px;margin-top:14px;font-size:12px;color:' . $mut . ';border-top:1px solid ' . $line . '">Gauta ' . h($received) . ' · svetainės kalba: ' . h($langName) . '</div>'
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
