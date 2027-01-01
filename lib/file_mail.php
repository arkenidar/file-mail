<?php
/**
 * file-mail shared library — server-agnostic, filesystem-backed.
 *
 * Design choices & rationale (see HISTORY.md for the full diary):
 *
 * 1. Filesystem IS the authorization store.
 *    Rationale: the app already treats "a message = a directory of files" and
 *    separates runtime data onto disk; reusing the filesystem as the ACL store
 *    keeps it server-agnostic (no DB, no Apache/nginx/.htaccess config).
 *
 * 2. Per-side ACL: <data_dir>/<side>/acl/<peer>/<accessor>
 *    (side = "mclient" | "mserver").
 *    Rationale: client (mailbox) and server (relay) are decoupled hosts, so each
 *    side owns its own access policy. A server-only relay host does not need any
 *    mclient code and vice-versa.
 *
 * 3. A "challenge" is a shared secret; knowing it grants an ability.
 *    Rationale: peer-to-peer trust — the same secret proves identity (handshake)
 *    and grants access (capability). Stored as a bcrypt hash only.
 *
 * 4. Access modes are "r" (read + list) and "rw" (read + list + write).
 *    Rationale: minimal for now; listing is part of "r"; finer scopes can be
 *    added later without a schema change (ability strings are forward-compatible).
 *
 * 5. Private-by-default.
 *    Rationale: data files live OUTSIDE the HTTP docroot (reached only through
 *    the PHP gateways), so there is no static URL that can bypass the ACL.
 */

/** Absolute path to the repository root (this file lives at <repo>/lib/). */
function file_mail_repo_root(): string {
    return dirname(__DIR__);
}

/** Full config.json array (gitignored symlink at the repo root → <site>/data/). */
function file_mail_config(): array {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = [];
    $f = file_mail_repo_root() . '/config.json';
    if (is_file($f)) {
        $decoded = json_decode((string) file_get_contents($f), true);
        if (is_array($decoded)) {
            $cfg = $decoded;
        }
    }
    return $cfg;
}

/**
 * Runtime data root. Primary source is config.json "data_dir"; fallback is the
 * install.sh convention <site-root>/data (repo lives at <site-root>/gh/file-mail).
 */
function file_mail_data_dir(): string {
    $cfg = file_mail_config();
    if (isset($cfg['data_dir']) && is_string($cfg['data_dir']) && $cfg['data_dir'] !== '') {
        return rtrim($cfg['data_dir'], '/');
    }
    return dirname(file_mail_repo_root(), 2) . '/data';
}

/** Filesystem root of a side's message tree: <data_dir>/<side>/clients. */
function file_mail_mail_root(string $side): string {
    return file_mail_data_dir() . '/' . $side . '/clients';
}

/**
 * HTTP Basic Auth credentials [user, pass], or null. Works under Apache mod_php,
 * nginx+php-fpm, php -S and FrankenPHP. The "user" is the accessor id; the
 * "pass" is the shared secret (the "challenge").
 */
function file_mail_basic_credentials(): ?array {
    if (isset($_SERVER['PHP_AUTH_USER'])) {
        return [$_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ?? ''];
    }
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $auth = $v;
                break;
            }
        }
    }
    if (preg_match('/^Basic\s+(.+)$/i', $auth, $m)) {
        $decoded = base64_decode($m[1], true);
        if ($decoded !== false && strpos($decoded, ':') !== false) {
            return explode(':', $decoded, 2);
        }
    }
    return null;
}

/** First path segment = the accessed peer (client integer id). "0/send/draft/x" → "0". */
function file_mail_peer(string $rel): string {
    $rel = trim($rel, '/');
    $pos = strpos($rel, '/');
    return $pos === false ? $rel : substr($rel, 0, $pos);
}

/** A single safe path segment (no traversal, no slashes, no NUL). */
function file_mail_valid_id(string $id): bool {
    return $id !== '' && $id !== '.' && $id !== '..'
        && strpos($id, "\0") === false
        && strpos($id, '/') === false
        && strpos($id, '\\') === false;
}

/**
 * URL-encode a relative path for a query string, preserving "/" separators so
 * URLs stay readable (e.g. ?f=0/send/draft/hello/x.mp3 instead of %2F).
 */
function file_mail_encode_path(string $rel): string {
    return implode('/', array_map('rawurlencode', explode('/', $rel)));
}

/** Filesystem path of one grant file: <data>/<side>/acl/<peer>/<accessor>. */
function file_mail_grant_file(string $side, string $peer, string $accessor): string {
    return file_mail_data_dir() . '/' . $side . '/acl/' . $peer . '/' . $accessor;
}

/** The grant (decoded JSON) for accessor→peer on a side, or null. */
function file_mail_grant(string $side, string $peer, string $accessor): ?array {
    $f = file_mail_grant_file($side, $peer, $accessor);
    if (!is_file($f)) {
        return null;
    }
    $g = json_decode((string) file_get_contents($f), true);
    return is_array($g) ? $g : null;
}

/** Can the current request perform $ability ("r" | "rw") on $peer (side $side)? */
function file_mail_can(string $side, string $peer, string $ability): bool {
    if (!file_mail_valid_id($peer)) {
        return false;
    }
    $creds = file_mail_basic_credentials();
    if (!$creds) {
        return false;
    }
    [$accessor, $secret] = $creds;
    if (!file_mail_valid_id($accessor)) {
        return false;
    }
    $grant = file_mail_grant($side, $peer, $accessor);
    if (!$grant || !isset($grant['secret']) || !password_verify($secret, (string) $grant['secret'])) {
        return false;
    }
    $access = $grant['access'] ?? '';
    if ($ability === 'r') {
        return $access === 'r' || $access === 'rw';
    }
    if ($ability === 'rw') {
        return $access === 'rw';
    }
    return false;
}

/**
 * Gate access to $peer on $side. Returns 401 (and challenges) when credentials
 * are missing or invalid so the browser re-prompts; returns 403 only when the
 * credentials are valid but the grant's mode doesn't include $ability.
 */
function file_mail_require_ability(string $side, string $peer, string $ability): void {
    $grant = null;
    if (file_mail_valid_id($peer)) {
        $creds = file_mail_basic_credentials();
        if ($creds && file_mail_valid_id($creds[0])) {
            $g = file_mail_grant($side, $peer, $creds[0]);
            if ($g && isset($g['secret']) && password_verify($creds[1], (string) $g['secret'])) {
                $grant = $g;
            }
        }
    }

    if (!$grant) {
        header('WWW-Authenticate: Basic realm="file-mail"');
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'unauthorized']);
        exit;
    }

    $access = $grant['access'] ?? '';
    $allowed = ($ability === 'r') ? ($access === 'r' || $access === 'rw') : ($access === 'rw');
    if ($allowed) {
        return;
    }

    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}

/** Resolve $rel within $base to a real path, or null if missing/outside (traversal guard). */
function file_mail_resolve(string $base, string $rel): ?string {
    $realBase = realpath($base);
    if ($realBase === false) {
        return null;
    }
    $real = realpath($base . '/' . ltrim($rel, '/'));
    if ($real === false) {
        return null;
    }
    if (strpos($real . '/', $realBase . '/') !== 0) {
        return null;
    }
    return $real;
}

/** MIME type with octet-stream fallback (uses fileinfo when available). */
function file_mail_mime(string $path): string {
    if (function_exists('mime_content_type')) {
        $m = @mime_content_type($path);
        if (is_string($m) && $m !== '') {
            return $m;
        }
    }
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $m = finfo_file($finfo, $path);
            finfo_close($finfo);
            if (is_string($m) && $m !== '') {
                return $m;
            }
        }
    }
    return 'application/octet-stream';
}

/**
 * Stream a file with HTTP Range support (206 Partial Content).
 * Rationale: fpassthru() streams in chunks (constant memory for large media),
 * and Range lets <audio>/<video> seek.
 */
function file_mail_stream_file(string $path): void {
    $size = @filesize($path);
    if ($size === false || $size <= 0) {
        header('Content-Type: ' . file_mail_mime($path));
        header('Content-Length: 0');
        http_response_code(200);
        exit;
    }

    $fh = @fopen($path, 'rb');
    if ($fh === false) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'could not open file']);
        exit;
    }

    header('Content-Type: ' . file_mail_mime($path));
    header('Accept-Ranges: bytes');

    $status = 200;
    $length = $size;
    $start = 0;
    $end = $size - 1;

    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $m)) {
        $status = 206;
        if ($m[1] === '' && $m[2] === '') {
            $status = 416;
        } elseif ($m[1] === '') {
            $n = (int) $m[2]; // suffix: last N bytes
            if ($n <= 0) {
                $status = 416;
            } else {
                $start = max(0, $size - $n);
                $end = $size - 1;
            }
        } else {
            $start = (int) $m[1];
            $end = ($m[2] === '') ? ($size - 1) : min((int) $m[2], $size - 1);
        }

        if ($status === 416 || $start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            fclose($fh);
            exit;
        }

        $length = $end - $start + 1;
        fseek($fh, $start);
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
        header("Content-Length: $length");
    } else {
        http_response_code(200);
        header("Content-Length: $size");
    }

    if ($status === 206) {
        $remaining = $length;
        while ($remaining > 0 && !feof($fh)) {
            $chunk = fread($fh, min(8192, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
    } else {
        fpassthru($fh);
    }
    fclose($fh);
}

