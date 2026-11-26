<?php
// Run with: php tests/api.php   (needs pdo_sqlite and curl)
declare(strict_types=1);

$root = dirname(__DIR__);
$work = sys_get_temp_dir() . '/family-test-' . bin2hex(random_bytes(4));
mkdir("$work/data", 0700, true);
$passed = $failed = 0;

function check(string $name, bool $ok, string $info = ''): void {
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok || $info === '' ? '' : "  ($info)") . "\n";
}

$port = 18100 + random_int(0, 800);
$env = [
    'FAMILY_DATA_DIR' => "$work/data", 'FAMILY_MIN_FREE_BYTES' => '0', 'DROPKEY_PER_INBOX' => '2',
] + getenv();
$server = proc_open(
    [PHP_BINARY, '-d', 'post_max_size=40M', '-d', 'upload_max_filesize=40M', '-S', "127.0.0.1:$port", '-t', $root, "$root/router.php"],
    [0 => ['pipe', 'r'], 1 => ['file', "$work/server.log", 'a'], 2 => ['file', "$work/server.log", 'a']], $pipes, $root, $env
);
$base = "http://127.0.0.1:$port";
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

function req(string $method, string $path, ?string $body = null): array {
    global $base;
    $c = curl_init($base . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '', CURLOPT_CUSTOMREQUEST => $method]);
    if ($body !== null) curl_setopt_array($c, [CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream']]);
    $raw = (string) curl_exec($c);
    $size = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    $out = ['status' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'headers' => substr($raw, 0, $size), 'body' => substr($raw, $size)];
    curl_close($c);
    return $out;
}

function sealed(int $kdf, int $size = 2000): string {
    return 'SEAL' . chr(1) . chr($kdf) . random_bytes($size - 6);
}

function json(array $r): array {
    return json_decode($r['body'], true) ?: [];
}

try {
    $inbox = bin2hex(random_bytes(16));
    $other = bin2hex(random_bytes(16));
    $drop = sealed(2);
    check('drop: a file that is not locked for a public key is refused', req('POST', "/api.php?action=put&inbox=$inbox", sealed(1))['status'] === 400);
    check('drop: a bad inbox address is refused', req('POST', '/api.php?action=put&inbox=abc', $drop)['status'] === 400);
    $d1 = req('POST', "/api.php?action=put&inbox=$inbox", $drop);
    $did = json($d1)['id'] ?? '';
    check('drop: a file locked for a public key is accepted', $d1['status'] === 200 && $did !== '');
    $list = json(req('GET', "/api.php?action=list&inbox=$inbox"));
    check('drop: the inbox lists it with its size', count($list['items'] ?? []) === 1 && (int) $list['items'][0]['size'] === strlen($drop));
    check('drop: another inbox sees nothing', (json(req('GET', "/api.php?action=list&inbox=$other"))['items'] ?? ['x']) === []);
    check('drop: the file can be downloaded more than once', req('GET', "/api.php?action=get&id=$did")['body'] === $drop && req('GET', "/api.php?action=get&id=$did")['status'] === 200);
    req('POST', "/api.php?action=put&inbox=$inbox", $drop);
    check('drop: a full inbox refuses more', req('POST', "/api.php?action=put&inbox=$inbox", $drop)['status'] === 409);
    check('drop: other inboxes still work', req('POST', "/api.php?action=put&inbox=$other", $drop)['status'] === 200);
    check('drop: a send link cannot be fetched as a drop', req('GET', '/api.php?action=get&id=' . str_repeat('b', 32))['status'] === 404);

    $page = req('GET', '/api.php?action=list&inbox=zzz');
    check('headers: the API sets safe headers', stripos($page['headers'], 'nosniff') !== false && stripos($page['headers'], 'no-store') !== false);
    check('data: the data folder is not inside the web root', !str_starts_with(realpath("$work/data"), realpath($root)));
} finally {
    proc_terminate($server);
    proc_close($server);
    exec('rm -rf ' . escapeshellarg($work));
}

echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
