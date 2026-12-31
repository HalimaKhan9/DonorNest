<?php
/*
 * Loaded first by every page. Starts the session and holds the shared helpers.
 */

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Exception\ConnectionException;

error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('Asia/Karachi');

function appConfig(): array
{
    static $config = null;

    if ($config === null) {
        $config = require __DIR__ . '/../config/config.php';
        // Lets the tests use their own database
        $config['db_name'] = getenv('DONORNEST_DB') ?: $config['db_name'];
    }
    return $config;
}

if (!is_file(__DIR__ . '/../config/config.php')) {
    http_response_code(503);
    exit('Setup needed: copy config/config.example.php to config/config.php.');
}
if (!is_file(__DIR__ . '/../vendor/autoload.php')) {
    http_response_code(503);
    exit('Setup needed: run "composer install" in the project folder.');
}
if (!extension_loaded('mongodb')) {
    http_response_code(503);
    exit('Setup needed: turn on the MongoDB extension in php.ini and restart Apache.');
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/blood.php';
require __DIR__ . '/db-queries.php';
require __DIR__ . '/ui.php';
require __DIR__ . '/validation.php';

if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $error): void {
        error_log('DonorNest: ' . $error);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $databaseDown = $error instanceof ConnectionException;
        http_response_code($databaseDown ? 503 : 500);
        require __DIR__ . '/error-page.php';
    });
    ob_start();

    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header_remove('X-Powered-By');

    ini_set('session.use_strict_mode', '1');
    session_name('donornest_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => appConfig()['base_url'] . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
    ]);
    session_start();
}

function e(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return appConfig()['base_url'] . '/' . $path;
}

// The version in the link makes browsers pick up a changed file.
function asset(string $path): string
{
    return url('assets/' . $path) . '?v=' . @filemtime(__DIR__ . '/../assets/' . $path);
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

// Arrays such as email[$ne]=1 become an empty string, so nobody can inject query operators.
function inputText(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    return trim($value);
}

function toObjectId(string $id): ?ObjectId
{
    return preg_match('/^[a-f0-9]{24}$/i', $id) ? new ObjectId($id) : null;
}

// Returns an empty string for anything that is not one of the eight groups.
function inputBloodGroup(array $source, string $key): string
{
    $group = inputText($source, $key);
    return in_array($group, BLOOD_GROUPS, true) ? $group : '';
}

// Passwords are not trimmed, because spaces can be part of them.
function inputPassword(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function isPost(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . csrfToken() . '">';
}

function checkCsrf(): void
{
    if (!hash_equals(csrfToken(), inputText($_POST, 'csrf'))) {
        flash('error', 'That form was open for too long. Please try again.');
        redirect(basename($_SERVER['SCRIPT_NAME']) === 'logout.php' ? 'index.php' : basename($_SERVER['SCRIPT_NAME']));
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function takeFlashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function currentUserId(): ?ObjectId
{
    return isset($_SESSION['userId']) ? toObjectId($_SESSION['userId']) : null;
}

function logInUser(ObjectId $userId, string $name): void
{
    session_regenerate_id(true);
    $_SESSION['userId'] = (string) $userId;
    $_SESSION['name'] = $name;
    unset($_SESSION['csrf']);
}

// Visitors go to the login page first and return to $returnTo afterwards.
function requireLogin(string $returnTo): ObjectId
{
    $userId = currentUserId();
    if ($userId !== null && findUserById($userId) !== null) {
        return $userId;
    }

    unset($_SESSION['userId'], $_SESSION['name']);
    $_SESSION['returnTo'] = $returnTo;
    flash('info', 'Please log in to continue.');
    redirect('login.php');
}

function goToReturnPage(): never
{
    $page = $_SESSION['returnTo'] ?? 'dashboard.php';
    unset($_SESSION['returnTo']);
    redirect($page);
}

// Returns null for dates that do not exist, such as 2026-02-31.
function dateFromInput(string $text): ?UTCDateTime
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));
    return $date && $date->format('Y-m-d') === $text ? new UTCDateTime($date) : null;
}

function showDate(UTCDateTime $date): string
{
    return $date->toDateTime()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('j M Y');
}

// "Ayesha Siddiq" becomes "Ayesha S." so full names are not public in the search.
function shortName(string $name): string
{
    $parts = preg_split('/\s+/', $name);
    return count($parts) > 1 ? $parts[0] . ' ' . mb_substr(end($parts), 0, 1) . '.' : $name;
}
