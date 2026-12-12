<?php
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!pz_authed()) { http_response_code(401); echo '{"ok":false}'; exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SERVER['HTTP_X_PZ'] ?? '') !== '1') { http_response_code(403); exit; } // simple CSRF guard (custom header)
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (string)($in['id'] ?? ''); $st = (string)($in['status'] ?? '');
    if (!in_array($st, ['new', 'accepted', 'ready', 'done', 'cancelled'], true)) { http_response_code(422); exit; }
    $ok = pz_locked('orders.json', function (&$all) use ($id, $st) {
        foreach ($all as &$o) if ($o['id'] === $id) { $o['status'] = $st; $o['st_ts'] = time(); return true; }
        return false;
    });
    echo json_encode(['ok' => (bool)$ok]); exit;
}

$all = pz_locked('orders.json', fn(&$a) => $a) ?: [];
$since = time() - 36 * 3600;
$out = array_values(array_filter($all, fn($o) => $o['ts'] > $since || in_array($o['status'], ['new', 'accepted', 'ready'], true)));
usort($out, fn($a, $b) => $b['ts'] <=> $a['ts']);
echo json_encode(['ok' => true, 'now' => time(), 'orders' => $out], JSON_UNESCAPED_UNICODE);
