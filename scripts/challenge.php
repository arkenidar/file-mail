#!/usr/bin/env php
<?php
/**
 * file-mail challenge manager — manage per-side filesystem ACL grants.
 *
 * A "challenge" is a shared secret that grants an ability. Each grant is one
 * file: <data_dir>/<side>/acl/<peer>/<accessor> → {"secret": "<bcrypt>", "access": "r"|"rw"}.
 *
 * Usage:
 *   php scripts/challenge.php <side> <peer> <accessor> [r|rw] [--secret=…]   # create/update
 *   php scripts/challenge.php <side> <peer> <accessor> --delete              # revoke
 *   php scripts/challenge.php <side> <peer> --list                           # list grants
 *
 * By default a random secret is generated and printed ONCE. Pass
 * --secret=<value> to set a specific secret (e.g. a chosen passphrase).
 *
 * <side> = mclient | mserver
 * <peer> = accessed client integer id (e.g. 0)
 * <accessor> = the identity being granted access (e.g. 1, or "alice")
 */

require_once dirname(__DIR__) . '/lib/file_mail.php';

function usage(): void {
    fwrite(STDERR, "usage:\n"
        . "  php scripts/challenge.php <side> <peer> <accessor> [r|rw] [--secret=…]\n"
        . "  php scripts/challenge.php <side> <peer> <accessor> --delete\n"
        . "  php scripts/challenge.php <side> <peer> --list\n"
        . "  <side> = mclient | mserver\n");
}

$argv = $_SERVER['argv'] ?? [];
$side = $argv[1] ?? '';
$peer = $argv[2] ?? '';
$arg3 = $argv[3] ?? '';
$arg4 = $argv[4] ?? '';

if (!in_array($side, ['mclient', 'mserver'], true)) {
    usage();
    exit(1);
}
if (!file_mail_valid_id($peer)) {
    fwrite(STDERR, "invalid peer id: '$peer'\n");
    exit(1);
}

$aclDir = file_mail_data_dir() . '/' . $side . '/acl/' . $peer;

// ---- list ----
if ($arg3 === '--list') {
    if (!is_dir($aclDir)) {
        echo "(no grants for $side/$peer)\n";
        exit(0);
    }
    $names = scandir($aclDir);
    $names = array_values(array_diff($names, ['.', '..']));
    if ($names === []) {
        echo "(no grants for $side/$peer)\n";
        exit(0);
    }
    foreach ($names as $accessor) {
        $grant = file_mail_grant($side, $peer, $accessor);
        $access = is_array($grant) ? ($grant['access'] ?? '?') : '?';
        echo "$accessor  ->  $access\n";
    }
    exit(0);
}

// ---- create/update or delete ----
if (!file_mail_valid_id($arg3)) {
    fwrite(STDERR, "invalid accessor id: '$arg3'\n");
    exit(1);
}
$accessor = $arg3;

if ($arg4 === '--delete') {
    $f = file_mail_grant_file($side, $peer, $accessor);
    if (!is_file($f)) {
        fwrite(STDERR, "grant '$side/$peer/$accessor' not found\n");
        exit(1);
    }
    unlink($f);
    echo "revoked: $side/$peer/$accessor\n";
    exit(0);
}

// access mode (default read-only) + optional explicit secret
$mode = ($arg4 === 'rw') ? 'rw' : 'r';
$secretOverride = null;
foreach (array_slice($argv, 4) as $opt) {
    if (strpos($opt, '--secret=') === 0) {
        $secretOverride = substr($opt, strlen('--secret='));
    }
}

// Use the provided secret, or generate one. Store only its bcrypt hash.
$secret = ($secretOverride !== null && $secretOverride !== '')
    ? $secretOverride
    : bin2hex(random_bytes(24));
$grant = [
    'secret' => password_hash($secret, PASSWORD_BCRYPT),
    'access' => $mode,
];

if (!is_dir($aclDir) && !mkdir($aclDir, 0770, true) && !is_dir($aclDir)) {
    fwrite(STDERR, "could not create ACL directory: $aclDir\n");
    exit(1);
}
$f = file_mail_grant_file($side, $peer, $accessor);
file_put_contents($f, json_encode($grant, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

echo "granted: $side/$peer/$accessor  access=$mode\n";
echo "challenge-secret (share this with the accessor, shown only once):\n";
echo "  $accessor:$secret\n";
