<?php
/*
 * Every page loads this file first: settings, session, security and small helpers.
 */

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('Asia/Karachi');

/* ---------- Settings ---------- */

function appConfig(): array
{
    static $config = null;
    return $config ??= require __DIR__ . '/../config/config.php';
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

if (PHP_SAPI !== 'cli') {
    /* ---------- If something breaks, show a friendly page, not the technical error ---------- */
    set_exception_handler(function (Throwable $error): void {
        error_log('DonorNest: ' . $error);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(503);
        require __DIR__ . '/error-page.php';
    });
    ob_start();

    /* ---------- Security headers ---------- */
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header_remove('X-Powered-By');

    /* ---------- Login session ---------- */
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

/* ---------- Links and output ---------- */

// Escape text before printing it in HTML.
function e(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return appConfig()['base_url'] . '/' . $path;
}

// Link to a css, js or image file. The version number makes browsers load new changes.
function asset(string $path): string
{
    return url('assets/' . $path) . '?v=' . @filemtime(__DIR__ . '/../assets/' . $path);
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/* ---------- Reading input safely ---------- */

// Only normal text is accepted. Arrays such as email[$ne]=1 become an empty string.
function inputText(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    return trim($value);
}

// Turn a text id into an ObjectId, or null if it is not a valid id.
function toObjectId(string $id): ?ObjectId
{
    return preg_match('/^[a-f0-9]{24}$/i', $id) ? new ObjectId($id) : null;
}

function isPost(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/* ---------- CSRF protection: every form sends a secret token ---------- */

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

/* ---------- Short messages shown on the next page ---------- */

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

/* ---------- Logged-in user ---------- */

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

// Send visitors to the login page, then bring them back afterwards.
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

/* ---------- Dates and names ---------- */

// "2026-05-01" becomes a MongoDB date. Returns null if the date is not real.
function dateFromInput(string $text): ?UTCDateTime
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));
    return $date && $date->format('Y-m-d') === $text ? new UTCDateTime($date) : null;
}

function showDate(UTCDateTime $date): string
{
    return $date->toDateTime()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('j M Y');
}

// "Demo Donor" becomes "Demo D." so full names are not public in the search.
function shortName(string $name): string
{
    $parts = preg_split('/\s+/', $name);
    return count($parts) > 1 ? $parts[0] . ' ' . mb_substr(end($parts), 0, 1) . '.' : $name;
}
