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

/*
 * Load optional local environment values from BASE_PATH/.env.
 * Values already present in the server environment take precedence.
 * Keep .env outside public/ and never commit it.
 */
(static function (): void {
    $file = BASE_PATH . '/.env';

    if (!is_file($file) || !is_readable($file)) {
        return;
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, 'export ')) {
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            } else {
                continue;
            }
        }

        $separator = strpos($line, '=');

        if ($separator === false) {
            continue;
        }

        $key = trim(substr($line, 0, $separator));

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
            continue;
        }

        if (getenv($key) !== false || array_key_exists($key, $_SERVER) || array_key_exists($key, $_ENV)) {
            continue;
        }

        $value = trim(substr($line, $separator + 1));

        if (
            strlen($value) >= 2
            && ($value[0] === '"' || $value[0] === "'")
            && str_ends_with($value, $value[0])
        ) {
            $quote = $value[0];
            $value = substr($value, 1, -1);

            if ($quote === '"') {
                $value = str_replace(
                    ['\\n', '\\r', '\\"', '\\\\'],
                    ["\n", "\r", '"', '\\'],
                    $value
                );
            }
        } else {
            $value = preg_replace('/\s+#.*$/', '', $value) ?? $value;
            $value = rtrim($value);
        }

        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
})();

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
require_once APP_PATH . '/otp.php';
require_once APP_PATH . '/mail.php';
require_once APP_PATH . '/schema.php';
require_once APP_PATH . '/auth.php';
require_once APP_PATH . '/marketplace.php';
require_once APP_PATH . '/delivery.php';
require_once APP_PATH . '/payments.php';
require_once APP_PATH . '/escrow.php';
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
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string) config('security.session_lifetime', 7200));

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
    $csp = "default-src 'self'; "
        . "base-uri 'self'; "
        . "form-action 'self' https://accounts.google.com; "
        . "frame-ancestors 'self'; "
        . "object-src 'none'; "
        . "img-src 'self' data: blob:; "
        . "style-src 'self' 'unsafe-inline'; "
        . "script-src 'self'; "
        . "font-src 'self' data:; "
        . "frame-src https://www.openstreetmap.org; "
        . "connect-src 'self'; "
        . "manifest-src 'self'";
    if ($isHttps) {
        $csp .= "; upgrade-insecure-requests";
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Content-Security-Policy: ' . $csp);
    if (function_exists('header_remove')) {
        header_remove('X-Powered-By');
    }
}

// Bring older databases in line with the marketplace release.
ensure_application_schema();
