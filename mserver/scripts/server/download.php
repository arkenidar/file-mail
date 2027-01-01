<?php
/**
 * file-mail server download endpoint — read from the relay.
 *
 * Requires the "r" ability on the accessed peer (server-side ACL). `?f=` is a
 * path relative to <data>/mserver/clients. Streams via fpassthru with HTTP
 * Range support.
 */

require_once dirname(__DIR__, 3) . '/lib/file_mail.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

$rel = isset($_GET['f']) ? trim($_GET['f'], '/') : '';
if ($rel === '' || strpos($rel, "\0") !== false) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'missing file path']);
    exit;
}

$peer = file_mail_peer($rel);
file_mail_require_ability('mserver', $peer, 'r');

$realFile = file_mail_resolve(file_mail_mail_root('mserver'), $rel);
if ($realFile === null || !is_file($realFile)) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'file not found']);
    exit;
}

file_mail_stream_file($realFile);
