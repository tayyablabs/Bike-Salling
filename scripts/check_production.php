<?php

declare(strict_types=1);

/*
 * Production configuration check.
 *
 * Usage:
 *   php scripts/check_production.php
 *
 * Exits non-zero when a production blocker is found.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../app/bootstrap.php';

$failures = [];
$warnings = [];
$passed = [];

$check = static function (string $label, bool $ok, string $message, bool $warningOnly = false) use (&$failures, &$warnings, &$passed): void {
    if ($ok) {
        $passed[] = $label;
        echo "[OK]   {$label}\n";
        return;
    }

    if ($warningOnly) {
        $warnings[] = $label;
        echo "[WARN] {$label}: {$message}\n";
        return;
    }

    $failures[] = $label;
    echo "[FAIL] {$label}: {$message}\n";
};

echo "Bike Bazaar production configuration check\n";
echo "==========================================\n";

$check('.env or server environment present', is_file(BASE_PATH . '/.env'), 'No .env file found. Create one from .env.example or set BB_* environment variables.', true);

$appUrl = (string) config('app.url', '');
$check('App URL is set', $appUrl !== '', 'Set BB_APP_URL to the public site URL.');
$check('App URL uses HTTPS', str_starts_with(strtolower($appUrl), 'https://'), 'Production should use https:// in BB_APP_URL.');
$check('Debug mode is off', !config('app.debug', false), 'Set BB_DEBUG=0.');
$check('Automatic schema migration is off', !config('app.auto_migrate', true), 'Import database/schema.sql, then set BB_AUTO_MIGRATE=0.');

$appKey = trim((string) config('security.app_key', ''));
$check(
    'Application key is set',
    $appKey !== '' && !str_starts_with($appKey, 'CHANGE_ME'),
    'Set BB_APP_KEY to a private random secret. Generate one with: php -r \'echo bin2hex(random_bytes(32)), PHP_EOL;\''
);
$check(
    'Application key is strong',
    strlen($appKey) >= 32,
    'BB_APP_KEY should be at least 32 characters (64 hex characters recommended) and unique to this deployment.'
);

foreach (['pdo_mysql', 'openssl', 'mbstring', 'fileinfo', 'json'] as $extension) {
    $check(
        'PHP extension ' . $extension . ' loaded',
        extension_loaded($extension),
        'Install/enable the PHP ' . $extension . ' extension on the server.'
    );
}

// Database connection (do not use db(), which exits on failure).
$db = (array) config('db', []);
$pdo = null;
try {
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'] ?? '127.0.0.1',
        (int) ($db['port'] ?? 3306),
        $db['name'] ?? 'bike_bazaar',
        $db['charset'] ?? 'utf8mb4'
    );
    $pdo = new PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $check('Database connection', true, '');
} catch (Throwable $exception) {
    $check('Database connection', false, $exception->getMessage());
}

if ($pdo instanceof PDO) {
    $requiredTables = [
        'bb_users', 'bb_user_tokens', 'bb_otp_codes', 'bb_rate_limits', 'bb_bikes',
        'bb_bids', 'bb_cart_items', 'bb_orders', 'bb_payments', 'bb_seller_agreements',
        'bb_notifications', 'bb_feedback', 'bb_reports', 'bb_payouts', 'bb_admin_activity',
        'bb_schema_meta',
    ];
    $existing = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_values(array_diff($requiredTables, $existing));
    $check('Database schema imported', $missing === [], 'Missing tables: ' . implode(', ', $missing) . '. Import database/schema.sql.');

    if (in_array('bb_schema_meta', $existing, true)) {
        $schemaVersion = (string) $pdo->query(
            "SELECT meta_value FROM bb_schema_meta WHERE meta_key = 'schema_version' LIMIT 1"
        )->fetchColumn();
        $check(
            'Database schema is current',
            $schemaVersion === SCHEMA_VERSION,
            'Found schema version "' . ($schemaVersion !== '' ? $schemaVersion : 'unknown') . '". Expected "' . SCHEMA_VERSION . '". Import the current database/schema.sql or run the schema upgrade before launch.'
        );
    }

    $adminCount = 0;
    if (in_array('bb_users', $existing, true)) {
        $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM bb_users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
        $demoCount = (int) $pdo->query("SELECT COUNT(*) FROM bb_users WHERE email LIKE '%@bikebazaar.pk'")->fetchColumn();
        $check('Real administrator account exists', $adminCount > 0, 'Create one with: php scripts/create_admin.php admin@your-domain.example');
        $check('No demo seed accounts present', $demoCount === 0, 'Demo accounts (@bikebazaar.pk) were found. Import database/schema.sql into a clean database instead of setup.sql.', true);
    }
}

$mail = (array) config('mail', []);
$driver = strtolower((string) ($mail['driver'] ?? 'auto'));
$smtpReady = trim((string) ($mail['host'] ?? '')) !== ''
    && trim((string) ($mail['username'] ?? '')) !== ''
    && (string) ($mail['password'] ?? '') !== '';
$effectiveDriver = ($driver === 'auto' || $driver === '') ? ($smtpReady ? 'smtp' : 'log') : $driver;
$check('Email driver is not log', $effectiveDriver !== 'log', 'Configure BB_MAIL_DRIVER=smtp and SMTP credentials; otherwise users never receive verification/reset emails.');

if ($effectiveDriver === 'smtp') {
    $check('SMTP host is set', trim((string) ($mail['host'] ?? '')) !== '', 'Set BB_MAIL_HOST.');
    $check('SMTP username is set', trim((string) ($mail['username'] ?? '')) !== '', 'Set BB_MAIL_USERNAME.');
    $check('SMTP password is set', (string) ($mail['password'] ?? '') !== '', 'Set BB_MAIL_PASSWORD (use a provider app password/API key).');
}

$fromEmail = trim((string) ($mail['from_email'] ?? ''));
$check('From email is valid', filter_var($fromEmail, FILTER_VALIDATE_EMAIL) !== false, 'Set BB_MAIL_FROM_EMAIL to a valid sender address.');

$gatewayMode = payment_gateway_mode();
$check(
    'Card gateway is not demo mode',
    $gatewayMode !== 'demo',
    'Set BB_PAYMENT_MODE=psp_required or configure Safepay; demo mode approves fake cards locally.'
);
if ($gatewayMode === 'safepay') {
    $check('Safepay merchant credentials are configured', payment_safepay_configured(), 'Set BB_SAFEPAY_API_KEY and BB_SAFEPAY_V1_SECRET.');
    $check(
        'Safepay is in production environment',
        strtolower((string) config('payments.safepay_environment', 'sandbox')) === 'production',
        'Set BB_SAFEPAY_ENVIRONMENT=production after completing Safepay merchant onboarding.'
    );
}

$bank = (array) config('payments', []);
$check(
    'Bank transfer details replaced',
    !str_contains((string) ($bank['bank_account'] ?? ''), 'PK00')
        && !str_contains((string) ($bank['bank_iban'] ?? ''), 'PK00YOURBANK'),
    'Replace the placeholder bank account and IBAN values.',
    true
);

$google = (array) config('google', []);
$googleId = trim((string) ($google['client_id'] ?? ''));
$googleSecret = trim((string) ($google['client_secret'] ?? ''));
$googleRedirect = trim((string) ($google['redirect_uri'] ?? ''));
$googleDisabled = $googleId === '' && $googleSecret === '' && $googleRedirect === '';
$googleEnabled = $googleId !== '' && $googleSecret !== '';
$googleRedirectValid = $googleRedirect === ''
    || (filter_var($googleRedirect, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower((string) parse_url($googleRedirect, PHP_URL_SCHEME)), ['http', 'https'], true));
$check(
    'Google OAuth configuration is complete or disabled',
    $googleDisabled || ($googleEnabled && $googleRedirectValid),
    'Set BB_GOOGLE_CLIENT_ID and BB_GOOGLE_CLIENT_SECRET (BB_GOOGLE_REDIRECT_URI is optional and auto-derived when blank), or leave all three blank.',
    true
);

$contact = (array) config('contact', []);
$contactPhone = preg_replace('/\D+/', '', (string) ($contact['phone'] ?? '')) ?? '';
$contactEmail = strtolower(trim((string) ($contact['email'] ?? '')));
$contactAddress = trim((string) ($contact['address'] ?? ''));
$check(
    'Contact phone replaced',
    $contactPhone !== '' && $contactPhone !== '923001234567',
    'BB_PHONE is still the placeholder number (+92 300 1234567). Replace it with a real business number.',
    true
);
$check(
    'Contact email replaced',
    $contactEmail !== '' && $contactEmail !== 'support@bikebazaar.pk' && !str_ends_with($contactEmail, '.example'),
    'BB_EMAIL is still the placeholder address. Replace it with a monitored business inbox.',
    true
);
$check(
    'Office address and map location set',
    $contactAddress !== '' && !str_contains(strtolower($contactAddress), 'rana colony')
        && trim((string) ($contact['map_lat'] ?? '')) !== '' && trim((string) ($contact['map_lng'] ?? '')) !== '',
    'Review BB_ADDRESS, BB_MAP_LAT, BB_MAP_LNG, and BB_MAP_ZOOM so the footer shows the real business location.',
    true
);

$social = (array) config('social', []);
$socialPlaceholders = ['facebook.com/bikebazaar.pk', 'instagram.com/bikebazaar.pk', 'youtube.com/@bikebazaar', 'tiktok.com/@bikebazaar.pk', 'wa.me/923001234567'];
$socialHasPlaceholder = false;
foreach ($socialPlaceholders as $placeholder) {
    foreach ($social as $url) {
        if (str_contains(strtolower(trim((string) $url)), $placeholder)) {
            $socialHasPlaceholder = true;
            break 2;
        }
    }
}
$check(
    'Social media links replaced or removed',
    !$socialHasPlaceholder,
    'Default placeholder social links are still configured. Replace them with real profiles or leave them blank.',
    true
);

$storage = BASE_PATH . '/storage';
if (!is_dir($storage)) {
    @mkdir($storage, 0775, true);
}
$check('storage/ is writable', is_dir($storage) && is_writable($storage), 'Make storage/ writable by the web server user.');

$uploads = (string) config('uploads.directory', PUBLIC_PATH . '/bikes/uploads');
if (!is_dir($uploads)) {
    @mkdir($uploads, 0775, true);
}
$check('Upload directory is writable', is_dir($uploads) && is_writable($uploads), 'Make public/bikes/uploads writable by the web server user.');

echo "\n";
foreach ($warnings as $warning) {
    echo "[WARN] {$warning}\n";
}
echo count($passed) . " passed, " . count($warnings) . " warning(s), " . count($failures) . " failure(s).\n";

exit($failures === [] ? 0 : 1);
