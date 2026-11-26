<?php
declare(strict_types=1);
require __DIR__ . '/family/lib.php';

const DROP_TTL = 604800;
const DROP_PER_INBOX = 20;

$action = $_GET['action'] ?? '';

if ($action === 'put') {
    fam_start('POST');
    $inbox = fam_hex($_GET['inbox'] ?? '', 32);
    $body = fam_body(FAM_MAX_BLOB);
    fam_sealed($body, 2);
    $count = fam_db()->prepare("SELECT COUNT(*) FROM blobs WHERE kind = 'drop' AND owner = ?");
    $count->execute([$inbox]);
    if ((int) $count->fetchColumn() >= fam_env('DROPKEY_PER_INBOX', DROP_PER_INBOX)) {
        fam_fail(409, 'inbox_full', 'This inbox is full. Ask them to empty it, or try again later.');
    }
    fam_limit('drop', fam_env('DROPKEY_PER_IP_HOUR', 30), fam_env('DROPKEY_GLOBAL_HOUR', 1000));
    fam_json(200, ['ok' => true] + fam_store('drop', $inbox, $body, DROP_TTL));
}

fam_start('GET');

if ($action === 'list') {
    $inbox = fam_hex($_GET['inbox'] ?? '', 32);
    $rows = fam_db()->prepare("SELECT id, size, created_at, expires_at FROM blobs WHERE kind = 'drop' AND owner = ? AND expires_at > ? ORDER BY created_at DESC");
    $rows->execute([$inbox, time()]);
    fam_json(200, ['ok' => true, 'items' => $rows->fetchAll()]);
}

if ($action === 'get') {
    $id = fam_hex($_GET['id'] ?? '', 32);
    $row = fam_db()->prepare("SELECT id FROM blobs WHERE id = ? AND kind = 'drop' AND expires_at > ?");
    $row->execute([$id, time()]);
    if (!$row->fetch()) fam_fail(404, 'gone', 'That file is gone or has expired.');
    fam_send_file($id);
}

fam_fail(400, 'bad_action', 'Unknown request.');
