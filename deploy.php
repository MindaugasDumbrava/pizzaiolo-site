<?php
// Auto-deploy: pulls the latest "main" of the public GitHub repo and syncs it into this folder.
// Triggered by GitHub Actions after every push (or by opening this URL). Takes no input that
// changes what is deployed: it always installs github.com/MindaugasDumbrava/pizzaiolo-site @ main.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
@set_time_limit(120);

const REPO_ZIP = 'https://codeload.github.com/MindaugasDumbrava/pizzaiolo-site/zip/refs/heads/main';
$root  = __DIR__;
$state = dirname(__DIR__) . '/pizzaiolo-deploy';           // outside public_html
$keep  = ['config.php', 'deploy.php', '.well-known', '.user.ini', 'php.ini'];   // never deleted

function out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n"; exit; }

if (!is_dir($state) && !@mkdir($state, 0700, true)) out(['ok' => false, 'error' => 'state dir'], 500);
$lock = fopen("$state/lock", 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) out(['ok' => false, 'error' => 'busy'], 409);

$info = is_file("$state/state.json") ? (json_decode(file_get_contents("$state/state.json"), true) ?: []) : [];
if (isset($_GET['status'])) out(['ok' => true, 'state' => array_diff_key($info, ['files' => 1])]);
if (!empty($info['checked']) && time() - $info['checked'] < 10) out(['ok' => true, 'skipped' => 'too soon', 'commit' => $info['commit'] ?? null]);

// download
$zipf = "$state/main.zip";
$ch = curl_init(REPO_ZIP);
$fh = fopen($zipf, 'w');
curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60,
    CURLOPT_USERAGENT => 'pizzaiolo-deploy', CURLOPT_FAILONERROR => true]);
$okDl = curl_exec($ch); $err = curl_error($ch); curl_close($ch); fclose($fh);
if (!$okDl) out(['ok' => false, 'error' => "download: $err"], 502);

$zip = new ZipArchive();
if ($zip->open($zipf) !== true) out(['ok' => false, 'error' => 'bad zip'], 502);
$commit = trim((string)$zip->getArchiveComment());
$info['checked'] = time();
if ($commit && $commit === ($info['commit'] ?? '') && !isset($_GET['force'])) {
    file_put_contents("$state/state.json", json_encode($info));
    out(['ok' => true, 'unchanged' => true, 'commit' => $commit]);
}

// extract to a staging dir, then copy over
$stage = "$state/stage";
exec_rm($stage);
@mkdir($stage, 0755, true);
if (!$zip->extractTo($stage)) out(['ok' => false, 'error' => 'extract'], 500);
$zip->close();
$top = glob("$stage/*", GLOB_ONLYDIR);
if (count($top) !== 1) out(['ok' => false, 'error' => 'zip layout'], 500);
$src = $top[0];

$new = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = substr($f->getPathname(), strlen($src) + 1);
    if (preg_match('#^(\.git|\.github)(/|$)#', $rel) || $rel === '.gitignore' || $rel === 'README.md') continue;
    $new[] = $rel;
}
$copied = 0;
foreach ($new as $rel) {
    $dst = "$root/$rel";
    if (!is_dir(dirname($dst))) @mkdir(dirname($dst), 0755, true);
    if (is_file($dst) && md5_file($dst) === md5_file("$src/$rel")) continue;
    $tmp = "$dst.deploy-tmp";
    if (!copy("$src/$rel", $tmp) || !rename($tmp, $dst)) out(['ok' => false, 'error' => "copy $rel", 'copied' => $copied], 500);
    $copied++;
}

// remove files that the previous deploy installed but the new one no longer has
$removed = [];
foreach (array_diff($info['files'] ?? [], $new) as $rel) {
    if (in_array(explode('/', $rel)[0], $keep, true) || strpos($rel, '..') !== false) continue;
    if (is_file("$root/$rel") && @unlink("$root/$rel")) $removed[] = $rel;
}

// one-time: move leftovers of manual uploads (e.g. "meniu.6923", "site2", old zips) out of the web root
$moved = [];
if (isset($_GET['cleanup'])) {
    $known = array_unique(array_map(fn($r) => explode('/', $r)[0], $new));
    $bin = dirname(__DIR__) . '/pizzaiolo-old/' . date('Ymd-His');
    foreach (scandir($root) as $e) {
        if ($e === '.' || $e === '..' || in_array($e, $known, true) || in_array($e, $keep, true)) continue;
        if (preg_match('#^[a-z0-9_-]+\.\d+$#i', $e) || preg_match('#^site\d*$#', $e) || preg_match('#\.zip$#', $e)) {
            @mkdir($bin, 0700, true);
            if (@rename("$root/$e", "$bin/$e")) $moved[] = $e;
        }
    }
}

exec_rm($stage); @unlink($zipf);
$info = ['commit' => $commit, 'deployed_at' => date('c'), 'checked' => time(), 'files' => $new];
file_put_contents("$state/state.json", json_encode($info));
if (function_exists('opcache_reset')) @opcache_reset();
out(['ok' => true, 'commit' => $commit, 'files' => count($new), 'updated' => $copied, 'removed' => $removed, 'moved_out' => $moved]);

function exec_rm($d) {
    if (!is_dir($d)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($d);
}
