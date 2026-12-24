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

    return $value === false || $value === '' ? $default : $value;
};

return [
    'app' => [
        'name'         => 'Bike Bazaar',
        'tagline'      => 'Buy, Sell, Bid, Ride Better',
        'debug'        => filter_var($env('BB_DEBUG', '0'), FILTER_VALIDATE_BOOL),
        'timezone'     => $env('BB_TIMEZONE', 'Asia/Karachi'),
        'url'          => rtrim($env('BB_APP_URL'), '/'),
        // Keep the database in step with app/schema.php. Turn this off on a
        // server where schema changes are handled by a release process.
        'auto_migrate' => filter_var($env('BB_AUTO_MIGRATE', '1'), FILTER_VALIDATE_BOOL),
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

        // Inspection-first delivery. Buyers pay a refundable reservation
        // advance online; the bike balance is paid only after inspection.
        'delivery_fee'       => (float) $env('BB_DELIVERY_FEE', '1500'),
        'advance_rate'       => (float) $env('BB_ADVANCE_RATE', '5'),
        'advance_min'        => (float) $env('BB_ADVANCE_MIN', '2000'),
        'refund_days'        => (int) $env('BB_REFUND_DAYS', '5'),
    ],

    'payments' => [
        // Demo gateway. Replace with a real PSP adapter before going live.
        'mode'          => $env('BB_PAYMENT_MODE', 'demo'),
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
