<?php

declare(strict_types=1);

/**
 * Bootstrap the application: constants, configuration, sessions, and shared
 * modules. Every public entry point requires this file exactly once.
 */

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');
define('APP_PATH', __DIR__);
define('CONFIG_PATH', BASE_PATH . '/config');
define('VIEW_PATH', APP_PATH . '/views');

if (is_file(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'BikeBazaar\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $file = BASE_PATH . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

/*
 * Configuration lives in config/config.php. Server-level environment
 * variables can still override the BB_* defaults.
 */
$GLOBALS['bb_config'] = require CONFIG_PATH . '/config.php';

require_once APP_PATH . '/helpers.php';
require_once APP_PATH . '/database.php';
require_once APP_PATH . '/schema.php';
require_once APP_PATH . '/auth.php';
require_once APP_PATH . '/marketplace.php';
require_once APP_PATH . '/payments.php';
require_once APP_PATH . '/auctions.php';
require_once APP_PATH . '/upload.php';

date_default_timezone_set((string) config('app.timezone', 'Asia/Karachi'));

error_reporting(E_ALL);
ini_set('display_errors', config('app.debug') ? '1' : '0');
ini_set('log_errors', '1');

if (PHP_SAPI !== 'cli') {
    set_exception_handler(static function (Throwable $exception): void {
        error_log('Unhandled exception: ' . $exception);

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }

        if (config('app.debug')) {
            echo '<h1>Application error</h1><pre>' . e((string) $exception) . '</pre>';
        } else {
            echo 'Something went wrong. Please try again later.';
        }
    });
}

/*
 * Sessions are only relevant to HTTP requests. CLI scripts (maintenance and
 * administrator creation) can use the database without starting a session.
 */
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name('BB_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

// Bring older databases in line with the marketplace release.
ensure_application_schema();
