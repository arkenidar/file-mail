#!/usr/bin/env php
<?php
/**
 * file-mail user manager — server-agnostic (PHP password_hash, no htpasswd).
 *
 * Usage:
 *   php scripts/user.php <username>              # prompt for password
 *   php scripts/user.php <username> <password>   # non-interactive
 *   php scripts/user.php --delete <username>     # remove a user
 */

$configFile = dirname(__DIR__) . '/config.json';

function load_users(string $configFile): array {
    if (is_file($configFile)) {
        $cfg = json_decode((string) file_get_contents($configFile), true);
        return (is_array($cfg) && is_array($cfg['users'] ?? null)) ? $cfg['users'] : [];
    }
    return [];
}

function save_users(string $configFile, array $users): void {
    $data = ['users' => $users];
    file_put_contents(
        $configFile,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
    );
}

function prompt_password(): string {
    if (PHP_OS_FAMILY === 'Windows') {
        fwrite(STDOUT, 'Password: ');
        return rtrim(fgets(STDIN), "\r\n");
    }
    fwrite(STDOUT, 'Password: ');
    shell_exec('stty -echo');
    $p = rtrim(fgets(STDIN), "\r\n");
    shell_exec('stty echo');
    fwrite(STDOUT, "\n");
    return $p;
}

$argv = $_SERVER['argv'] ?? [];

if (($argv[1] ?? '') === '--delete') {
    $username = $argv[2] ?? '';
    if ($username === '') {
        fwrite(STDERR, "usage: user.php --delete <username>\n");
        exit(1);
    }
    $users = load_users($configFile);
    if (!isset($users[$username])) {
        fwrite(STDERR, "user '$username' not found\n");
        exit(1);
    }
    unset($users[$username]);
    save_users($configFile, $users);
    echo "deleted user '$username'\n";
    exit(0);
}

$username = $argv[1] ?? '';
if ($username === '') {
    fwrite(STDERR, "usage: user.php <username> [password]\n");
    exit(1);
}

$password = $argv[2] ?? '';
if ($password === '') {
    $password = prompt_password();
}

$users = load_users($configFile);
$users[$username] = password_hash($password, PASSWORD_BCRYPT);
save_users($configFile, $users);
echo "ok: user '$username' added/updated\n";
