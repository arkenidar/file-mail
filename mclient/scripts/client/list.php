<?php
// file-mail directory listing (JSON) — used by the polling client.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
header('Content-Type: application/json');

require_once dirname(__DIR__, 3) . '/lib/file_mail.php';

$rel = isset($_GET['dir']) ? trim($_GET['dir'], '/') : '';

// Authorization: listing a peer's mailbox requires the "r" ability on that peer.
$peer = file_mail_peer($rel);
file_mail_require_ability('mclient', $peer, 'r');

$realDir = file_mail_resolve(file_mail_mail_root('mclient'), $rel);
if ($realDir === null || !is_dir($realDir)) {
    echo json_encode(['ok' => false, 'error' => 'invalid directory']);
    exit;
}

$files = scandir($realDir);
$files = array_diff($files, array('.', '..'));
$entries = [];
foreach ($files as $f) {
    $fp = $realDir . '/' . $f;
    if (is_file($fp)) {
        $entries[] = ['name' => $f, 'type' => 'file', 'mtime' => filemtime($fp), 'size' => filesize($fp)];
    } elseif (is_dir($fp)) {
        $entries[] = ['name' => $f, 'type' => 'dir', 'mtime' => filemtime($fp)];
    }
}

echo json_encode(['ok' => true, 'dir' => $rel, 'files' => $entries], JSON_UNESCAPED_SLASHES);
