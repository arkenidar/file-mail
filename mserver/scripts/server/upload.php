<?php
/**
 * file-mail server upload endpoint — write to the relay (store-and-forward).
 *
 * Requires the "rw" ability on the target peer (server-side ACL). The target
 * `dir` is relative to <data>/mserver/clients, e.g. `1/receive/incoming`.
 */

require_once dirname(__DIR__, 3) . '/lib/file_mail.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

const FIELD = 'file';
const MAX_BYTES = 100 * 1024 * 1024; // 100 MiB
const DENIED_EXT_RE = '/\.(php|phtml|pht|phar|php3|php4|php5|php7|php8|cgi|pl|py|sh|shtml|htaccess|htpasswd)$/i';

function fail(int $status, string $message): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'POST only');
}

// Resolve the target directory and enforce authorization before processing data.
$rel = isset($_POST['dir']) ? trim($_POST['dir']) : '';
if ($rel === '' || strpos($rel, "\0") !== false) {
    fail(400, 'missing or invalid dir');
}
$peer = file_mail_peer($rel);
file_mail_require_ability('mserver', $peer, 'rw');

$realTarget = file_mail_resolve(file_mail_mail_root('mserver'), $rel);
if ($realTarget === null) {
    fail(404, 'target directory does not exist');
}
if (!is_dir($realTarget)) {
    fail(404, 'target is not a directory');
}

if (!isset($_FILES[FIELD])) {
    fail(400, "missing '" . FIELD . "' file field");
}

$file = $_FILES[FIELD];
if ($file['error'] !== UPLOAD_ERR_OK) {
    $errors = [
        UPLOAD_ERR_INI_SIZE   => 'file exceeds server upload_max_filesize',
        UPLOAD_ERR_FORM_SIZE  => 'file exceeds form MAX_FILE_SIZE',
        UPLOAD_ERR_PARTIAL    => 'file was only partially uploaded',
        UPLOAD_ERR_NO_FILE    => 'no file uploaded',
        UPLOAD_ERR_NO_TMP_DIR => 'missing temporary folder',
        UPLOAD_ERR_CANT_WRITE => 'failed to write to disk',
        UPLOAD_ERR_EXTENSION  => 'a PHP extension stopped the upload',
    ];
    fail(400, $errors[$file['error']] ?? ('upload error code ' . $file['error']));
}
if ($file['size'] <= 0 || $file['size'] > MAX_BYTES) {
    fail(413, 'file empty or too large');
}

$name = (isset($_POST['name']) && trim($_POST['name']) !== '')
    ? trim($_POST['name'])
    : trim($file['name']);
$name = basename($name);
if ($name === '' || $name === '.' || $name === '..' || strpos($name, "\0") !== false) {
    fail(400, 'invalid filename');
}
if (preg_match(DENIED_EXT_RE, $name) || in_array(strtolower($name), ['.htaccess', '.htpasswd'], true)) {
    fail(415, 'filename not allowed');
}

$dest = $realTarget . '/' . $name;
$updated = file_exists($dest);
if (!move_uploaded_file($file['tmp_name'], $dest)) {
    fail(500, 'could not save file');
}

header('Content-Type: application/json');
echo json_encode([
    'ok'      => true,
    'saved'   => $name,
    'dir'     => $rel,
    'updated' => $updated,
    'bytes'   => filesize($dest),
]);
