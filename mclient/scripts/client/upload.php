<?php
/**
 * file-mail general file upload endpoint.
 *
 * Accepts a file (multipart field 'file') and saves it into the
 * message-directory given by $_POST['dir'] (relative to the mail tree root).
 * Protected by HTTP Basic Auth — see auth.php.
 *
 * Optional inputs:
 *   $_POST['name']     desired target filename (defaults to the uploaded name)
 *   $_POST['redirect'] if present, a 302 redirect is sent on success (HTML forms)
 *
 * Re-uploading an existing name overwrites it (update).
 */

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

const FIELD = 'file';
const MAX_BYTES = 100 * 1024 * 1024; // 100 MiB
// Mail-tree root is now derived via file_mail_mail_root('mclient') from lib/file_mail.php.

// Server-executable / Apache-config file extensions: uploading these into the
// docroot would let them be executed or interpreted if later requested.
const DENIED_EXT_RE = '/\.(php|phtml|pht|phar|php3|php4|php5|php7|php8|cgi|pl|py|sh|shtml|htaccess|htpasswd)$/i';

function fail(int $status, string $message): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message]);
    exit;
}

require_once dirname(__DIR__, 3) . '/lib/file_mail.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'POST only');
}

// Resolve the target directory and enforce authorization BEFORE any file is
// processed: a request must be allowed to write before we accept its data.
$rel = isset($_POST['dir']) ? trim($_POST['dir']) : '';
if ($rel === '' || strpos($rel, "\0") !== false) {
    fail(400, 'missing or invalid dir');
}
$peer = file_mail_peer($rel);
file_mail_require_ability('mclient', $peer, 'rw');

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
    $msg = $errors[$file['error']] ?? ('upload error code ' . $file['error']);
    fail(400, $msg);
}
if ($file['size'] <= 0 || $file['size'] > MAX_BYTES) {
    fail(413, 'file empty or too large');
}

// Resolve and validate the target message-directory.
$realTarget = file_mail_resolve(file_mail_mail_root('mclient'), $rel);
if ($realTarget === null) {
    fail(404, 'target directory does not exist');
}
if (!is_dir($realTarget)) {
    fail(404, 'target is not a directory');
}

// Determine and sanitize the target filename.
$name = (isset($_POST['name']) && trim($_POST['name']) !== '')
    ? trim($_POST['name'])
    : trim($file['name']);
$name = basename($name); // strip any path components
if ($name === '' || $name === '.' || $name === '..' || strpos($name, "\0") !== false) {
    fail(400, 'invalid filename');
}
if (preg_match(DENIED_EXT_RE, $name) || in_array(strtolower($name), ['.htaccess', '.htpasswd'], true)) {
    fail(415, 'filename not allowed');
}

$dest    = $realTarget . '/' . $name;
$updated = file_exists($dest);

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    fail(500, 'could not save file');
}

$result = [
    'ok'      => true,
    'saved'   => $name,
    'dir'     => $rel,
    'updated' => $updated,
    'bytes'   => filesize($dest),
];

// HTML form upload: redirect back instead of returning JSON.
if (!empty($_POST['redirect'])) {
    $redirect = str_replace(["\r", "\n", "\0"], '', (string) $_POST['redirect']);
    if ($redirect !== '' && $redirect[0] === '/' && substr($redirect, 0, 2) !== '//') {
        header('Location: ' . $redirect);
        exit;
    }
}

header('Content-Type: application/json');
echo json_encode($result);
