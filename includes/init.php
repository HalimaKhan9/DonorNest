<?php
/*
 * Loaded first by every page: settings, error handling, security headers and the session.
 */

use MongoDB\Driver\Exception\ConnectionException;

error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');
// Keeps passwords and phone numbers out of the error log
ini_set('zend.exception_ignore_args', '1');
date_default_timezone_set('Asia/Karachi');

function stopSetup(string $message): never
{
    http_response_code(503);
    exit('Setup needed: ' . $message);
}

if (!is_file(__DIR__ . '/../config/config.php')) {
    stopSetup('copy config/config.example.php to config/config.php.');
}
if (!is_file(__DIR__ . '/../vendor/autoload.php')) {
    stopSetup('run "composer install" in the project folder.');
}
if (!extension_loaded('mongodb')) {
    stopSetup('turn on the MongoDB extension in php.ini and restart Apache.');
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/session.php';
require __DIR__ . '/blood.php';
require __DIR__ . '/validation.php';
require __DIR__ . '/db-queries.php';
require __DIR__ . '/ui.php';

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
    header('Permissions-Policy: camera=(), geolocation=(), microphone=()');
    if (isHttps()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    header_remove('X-Powered-By');

    startSession();
}
