<?php
// Shared storage + auth for the kitchen order screen (/virtuve/) and order.php.
date_default_timezone_set('Europe/Vilnius');

function pz_dir() {
    static $d = null;
    if ($d !== null) return $d;
    $outside = dirname(__DIR__, 2) . '/pizzaiolo-data';          // next to public_html, not web-reachable
    if (is_dir($outside) || @mkdir($outside, 0700, true)) { if (is_writable($outside)) return $d = $outside; }
    $inside = __DIR__ . '/_data';                                  // fallback, denied by .htaccess
    if (!is_dir($inside)) @mkdir($inside, 0700, true);
    if (!is_file("$inside/.htaccess")) @file_put_contents("$inside/.htaccess", "Require all denied\n");
    return $d = $inside;
}

// Run $fn on the decoded JSON file under an exclusive lock; $fn may modify by reference. Returns $fn's result.
function pz_locked($name, $fn) {
    $fh = fopen(pz_dir() . "/$name", 'c+');
    if (!$fh) return null;
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $data = $raw ? json_decode($raw, true) : [];
    if (!is_array($data)) $data = [];
    $before = $data;
    $res = $fn($data);
    if ($data !== $before) { ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($data, JSON_UNESCAPED_UNICODE)); fflush($fh); }
    flock($fh, LOCK_UN); fclose($fh);
    return $res;
}

function pz_save_order($o) {
    return pz_locked('orders.json', function (&$all) use ($o) {
        $cut = time() - 30 * 86400;
        $all = array_values(array_filter($all, fn($x) => ($x['ts'] ?? 0) > $cut));
        $today = date('Y-m-d');
        $n = 0;
        foreach ($all as $x) if (date('Y-m-d', $x['ts']) === $today) $n = max($n, (int)$x['no']);
        $o['no'] = $n + 1;
        $o['id'] = bin2hex(random_bytes(6));
        $o['ts'] = time();
        $o['status'] = 'new';
        $all[] = $o;
        return $o['no'];
    });
}

// ---- auth: password hash + long-lived device tokens in kitchen.json
const PZ_COOKIE = 'pz_kitchen';
function pz_cfg() { return pz_locked('kitchen.json', fn(&$c) => $c); }
function pz_has_password() { return !empty(pz_cfg()['hash']); }
function pz_issue_token() {
    $t = bin2hex(random_bytes(24));
    pz_locked('kitchen.json', function (&$c) use ($t) {
        $c['tokens'] = array_slice(array_merge([hash('sha256', $t) => time()], $c['tokens'] ?? []), 0, 20, true);
    });
    setcookie(PZ_COOKIE, $t, ['expires' => time() + 400 * 86400, 'path' => '/virtuve/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
}
function pz_authed() {
    $t = $_COOKIE[PZ_COOKIE] ?? '';
    return $t !== '' && isset((pz_cfg()['tokens'] ?? [])[hash('sha256', $t)]);
}
function pz_set_password($pw) {
    pz_locked('kitchen.json', function (&$c) use ($pw) { $c['hash'] = password_hash($pw, PASSWORD_DEFAULT); $c['tokens'] = []; });
}
// returns true/false; throttles: max 8 failed tries per 15 min (whole site)
function pz_check_password($pw) {
    return pz_locked('kitchen.json', function (&$c) use ($pw) {
        $fails = array_values(array_filter($c['fails'] ?? [], fn($t) => $t > time() - 900));
        if (count($fails) >= 8) { $c['fails'] = $fails; return false; }
        if (!empty($c['hash']) && password_verify($pw, $c['hash'])) { $c['fails'] = []; return true; }
        $fails[] = time(); $c['fails'] = $fails; return false;
    });
}
