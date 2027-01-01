<?php
// file-mail directory listing (JSON) — used by the polling client.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
header('Content-Type: application/json');

$rel = isset($_GET['dir']) ? trim($_GET['dir'], '/') : '';

$base = dirname(__DIR__, 2) . '/clients'; // <repo>/mclient/clients
$realBase = realpath($base);
$realDir = ($rel === '') ? $realBase : realpath($base . '/' . $rel);
if ($realBase === false || $realDir === false || strpos($realDir . '/', $realBase . '/') !== 0) {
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
