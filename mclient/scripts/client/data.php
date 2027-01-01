<?php
/**
 * file-mail client data gateway (read).
 *
 * Serves message files through PHP so access is enforced by the ACL
 * ("front-access-manager"). Requires the "r" ability on the accessed peer.
 *
 * ?f=<relpath>  — file path relative to <data>/mclient/clients, e.g.
 *                 0/send/draft/hello/hello-text.md
 *
 * Uses fpassthru() streaming (constant memory) with HTTP Range support so
 * <audio>/<video> can seek. The data tree is OUTSIDE the docroot, so this is
 * the only HTTP path to message content (private-by-default).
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
file_mail_require_ability('mclient', $peer, 'r');

$realFile = file_mail_resolve(file_mail_mail_root('mclient'), $rel);
if ($realFile === null || !is_file($realFile)) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'file not found']);
    exit;
}

file_mail_stream_file($realFile);
