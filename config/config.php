<?php

declare(strict_types=1);

/**
 * Application configuration.
 *
 * Defaults live here. A server-level environment variable with the matching
 * BB_* name still overrides the value if one is set.
 */
$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);

    // Apache SetEnv values can arrive through $_SERVER/$_ENV instead of
    // getenv() depending on the PHP SAPI.
    if ($value === false || $value === '') {
        $value = $_SERVER[$key] ?? $_ENV[$key] ?? null;
    }

    return $value === null || $value === '' ? $default : (string) $value;
};

return [
    'app' => [
        'name'         => 'Bike Bazaar',
        'tagline'      => 'Buy, Sell, Bid, Ride Better',
        'debug'        => filter_var($env('BB_DEBUG', '0'), FILTER_VALIDATE_BOOL),
        'timezone'     => $env('BB_TIMEZONE', 'Asia/Karachi'),
        'url'          => rtrim($env('BB_APP_URL'), '/'),
        // Optional URL path prefix for public assets. Leave empty to detect it
        // automatically from the running script.
        'asset_base'   => trim($env('BB_ASSET_BASE', ''), '/'),
        // Keep the database in step with app/schema.php. Turn this off on a
        // server where schema changes are handled by a release process.
        'auto_migrate' => filter_var($env('BB_AUTO_MIGRATE', '1'), FILTER_VALIDATE_BOOL),
    ],

    'mail' => [
        // auto = SMTP when host/username/password are set, otherwise log.
        // Use smtp in production; log writes messages to storage/mail.log.
        'driver'     => strtolower($env('BB_MAIL_DRIVER', 'auto')),
        'host'       => $env('BB_MAIL_HOST', 'smtp.gmail.com'),
        'port'       => (int) $env('BB_MAIL_PORT', '587'),
        // tls = STARTTLS (port 587), ssl = implicit TLS (port 465), none = plain.
        'encryption' => strtolower($env('BB_MAIL_ENCRYPTION', 'tls')),
        'username'   => $env('BB_MAIL_USERNAME', ''),
        'password'   => $env('BB_MAIL_PASSWORD', ''),
        'from_email' => $env('BB_MAIL_FROM_EMAIL', $env('BB_MAIL_USERNAME', 'no-reply@bikebazaar.pk')),
        'from_name'  => $env('BB_MAIL_FROM_NAME', 'Bike Bazaar'),
        'timeout'    => (int) $env('BB_MAIL_TIMEOUT', '15'),
        'log_file'   => $env('BB_MAIL_LOG', BASE_PATH . '/storage/mail.log'),
    ],

    'google' => [
        'client_id'     => $env('BB_GOOGLE_CLIENT_ID'),
        'client_secret' => $env('BB_GOOGLE_CLIENT_SECRET'),
        'redirect_uri'  => $env('BB_GOOGLE_REDIRECT_URI'),
    ],

    'marketplace' => [
        // Used when a seller has no active agreement with a custom rate.
        'commission_rate' => (float) $env('BB_COMMISSION_RATE', '3'),
        'min_payout'      => (float) $env('BB_MIN_PAYOUT', '1000'),

        // Inspection-first delivery. Carrier fees are quoted per city route.
        'delivery_quote_valid_days' => (int) $env('BB_DELIVERY_QUOTE_VALID_DAYS', '7'),
        'advance_rate'       => (float) $env('BB_ADVANCE_RATE', '5'),
        'advance_min'        => (float) $env('BB_ADVANCE_MIN', '2000'),
        'refund_days'        => (int) $env('BB_REFUND_DAYS', '5'),
    ],

    'payments' => [
        // Card payments stay blocked until Safepay is configured or demo mode is explicitly selected.
        'mode'                 => $env('BB_PAYMENT_MODE', 'psp_required'),
        'safepay_environment'  => strtolower($env('BB_SAFEPAY_ENVIRONMENT', 'sandbox')),
        'safepay_api_key'      => $env('BB_SAFEPAY_API_KEY'),
        'safepay_v1_secret'    => $env('BB_SAFEPAY_V1_SECRET'),
        'bank_name'     => $env('BB_BANK_NAME', 'Meezan Bank'),
        'bank_title'    => $env('BB_BANK_TITLE', 'Bike Bazaar Marketplace'),
        'bank_account'  => $env('BB_BANK_ACCOUNT', 'PK00MEZN0000000000000000'),
        'bank_iban'     => $env('BB_BANK_IBAN', 'PK00MEZN0000000000000000'),
    ],

    'contact' => [
        'phone'       => $env('BB_PHONE', '+92 300 1234567'),
        'phone_href'  => $env('BB_PHONE_HREF', '+923001234567'),
        'email'       => $env('BB_EMAIL', 'support@bikebazaar.pk'),
        'address'     => $env('BB_ADDRESS', 'Rana Colony, Gujranwala, Punjab, Pakistan'),
        'hours'       => $env('BB_HOURS', 'Monday – Saturday, 9:00 AM – 8:00 PM'),
        'map_lat'     => $env('BB_MAP_LAT', '32.1605'),
        'map_lng'     => $env('BB_MAP_LNG', '74.1830'),
        'map_zoom'    => (int) $env('BB_MAP_ZOOM', '15'),
    ],

    'social' => [
        'facebook'  => $env('BB_FACEBOOK', 'https://www.facebook.com/bikebazaar.pk'),
        'instagram' => $env('BB_INSTAGRAM', 'https://www.instagram.com/bikebazaar.pk'),
        'youtube'   => $env('BB_YOUTUBE', 'https://www.youtube.com/@bikebazaar'),
        'whatsapp'  => $env('BB_WHATSAPP', 'https://wa.me/923001234567'),
        'tiktok'    => $env('BB_TIKTOK', 'https://www.tiktok.com/@bikebazaar.pk'),
    ],

    'db' => [
        'host'    => $env('BB_DB_HOST', '127.0.0.1'),
        'port'    => (int) $env('BB_DB_PORT', '3306'),
        'name'    => $env('BB_DB_NAME', 'bike_bazaar'),
        'user'    => $env('BB_DB_USER', 'root'),
        'pass'    => $env('BB_DB_PASS'),
        'charset' => 'utf8mb4',
    ],

    'security' => [
        // Secret used for HMACs (OTP codes). Generate with:
        //   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
        'app_key' => $env('BB_APP_KEY', ''),
        'session_lifetime' => max(1800, (int) $env('BB_SESSION_LIFETIME', '7200')),

        // Email OTP lifetime and verification limits.
        'otp_ttl'               => (int) $env('BB_OTP_TTL', '600'),
        'otp_resend_cooldown'   => (int) $env('BB_OTP_RESEND_COOLDOWN', '60'),
        'otp_max_attempts'      => (int) $env('BB_OTP_MAX_ATTEMPTS', '5'),
        'otp_max_requests'      => (int) $env('BB_OTP_MAX_REQUESTS', '5'),
        'otp_request_window'    => (int) $env('BB_OTP_REQUEST_WINDOW', '3600'),
        'otp_ip_max_requests'   => (int) $env('BB_OTP_IP_MAX_REQUESTS', '15'),
        'otp_ip_window'         => (int) $env('BB_OTP_IP_WINDOW', '3600'),
        'otp_verify_ip_max'     => (int) $env('BB_OTP_VERIFY_IP_MAX', '60'),
        'otp_verify_user_max'   => (int) $env('BB_OTP_VERIFY_USER_MAX', '15'),
        'otp_verify_window'     => (int) $env('BB_OTP_VERIFY_WINDOW', '900'),

        // Login brute-force protection.
        'login_account_max'     => (int) $env('BB_LOGIN_ACCOUNT_MAX', '5'),
        'login_ip_max'          => (int) $env('BB_LOGIN_IP_MAX', '25'),
        'login_window'          => (int) $env('BB_LOGIN_WINDOW', '900'),
    ],

    'uploads' => [
        'directory'      => PUBLIC_PATH . '/bikes/uploads',
        'public_prefix'  => 'bikes/uploads/',
        'max_bytes'      => 5 * 1024 * 1024,
        'max_dimension'  => 6000,
        'mime_extensions' => [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ],
    ],
];
