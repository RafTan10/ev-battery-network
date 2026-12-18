<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
// Keep the two developers' local sessions outside the web root.
$sessionDir = __DIR__ . '/../var/sessions';
if (!is_dir($sessionDir)) {
    mkdir($sessionDir, 0700, true);
}
session_save_path($sessionDir);
session_name('ev_network_' . (int) $_SERVER['SERVER_PORT']);
session_start([
    'cookie_httponly' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_samesite' => 'Lax',
]);
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirectTo(string $path): void
{
    header('Location: ' . $path, true, 303);
    exit;
}

function postValue(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . $_SESSION['csrf_token'] . '">';
}

function checkCsrf(): void
{
    if (!hash_equals($_SESSION['csrf_token'], postValue('csrf_token'))) {
        http_response_code(403);
        exit('Your form expired. Reload the page and try again.');
    }
}

function requireLogin(?string $role = null): int
{
    if (!isset($_SESSION['user_id'])) {
        redirectTo('/login.php');
    }
    if ($role !== null && $_SESSION['role'] !== $role) {
        http_response_code(403);
        exit('You do not have access to this page.');
    }
    return $_SESSION['user_id'];
}
