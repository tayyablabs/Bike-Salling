<?php

declare(strict_types=1);

/**
 * Read a dot-notated configuration value.
 */
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['bb_config'] ?? [];

    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }

        $value = $value[$segment];
    }

    return $value;
}

/**
 * Escape a value for safe HTML output.
 */
function e(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Redirect to a relative or absolute location and stop execution.
 */
function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

/**
 * Store a one-time flash message for the next request.
 */
function flash(string $message, string $type = 'success'): void
{
    if (!in_array($type, ['success', 'error', 'info'], true)) {
        $type = 'success';
    }

    $_SESSION['flash'] = [
        'message' => $message,
        'type'    => $type,
    ];
}

/**
 * Read and clear the current flash message.
 *
 * @return array{message: string, type: string}|null
 */
function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    if (!is_array($flash) || !isset($flash['message'])) {
        return null;
    }

    $type = $flash['type'] ?? 'success';
    if (!in_array($type, ['success', 'error', 'info'], true)) {
        $type = 'success';
    }

    return [
        'message' => (string) $flash['message'],
        'type'    => $type,
    ];
}

/**
 * Return the current CSRF token, creating one when necessary.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Validate the CSRF token submitted with a POST request.
 */
function csrf_valid(): bool
{
    $submitted = $_POST['csrf_token'] ?? null;
    $stored = $_SESSION['csrf_token'] ?? null;

    return is_string($submitted)
        && $submitted !== ''
        && is_string($stored)
        && hash_equals($stored, $submitted);
}

/**
 * Abort a state-changing request when the CSRF token is missing or invalid.
 */
function verify_csrf(): void
{
    if (csrf_valid()) {
        return;
    }

    http_response_code(419);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Your security token is missing or expired. Go back, refresh the page, and try again.');
}

/**
 * Replace the CSRF token after a privileged action such as signing in.
 */
function rotate_csrf_token(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Remember the email address an OTP / reset flow is bound to.
 *
 * The reset and verification forms are read-only and the server always reads
 * the address from the session, never from a submitted form field.
 */
function auth_email_lock(string $purpose, string $email): void
{
    $purpose = trim($purpose);
    $email = strtolower(trim($email));

    if ($purpose === '' || !valid_email_address($email)) {
        return;
    }

    if (!isset($_SESSION['locked_emails']) || !is_array($_SESSION['locked_emails'])) {
        $_SESSION['locked_emails'] = [];
    }

    $_SESSION['locked_emails'][$purpose] = [
        'email'     => $email,
        'locked_at' => time(),
    ];
}

/**
 * Return the session-bound email for a flow, or an empty string when absent/expired.
 */
function auth_email_locked(string $purpose, int $ttlSeconds = 3600): string
{
    $entry = $_SESSION['locked_emails'][$purpose] ?? null;

    if (!is_array($entry) || !isset($entry['email'], $entry['locked_at'])) {
        return '';
    }

    $email = strtolower(trim((string) $entry['email']));
    $lockedAt = (int) $entry['locked_at'];

    if (
        !valid_email_address($email)
        || $lockedAt < 1
        || (time() - $lockedAt) > max(60, $ttlSeconds)
    ) {
        unset($_SESSION['locked_emails'][$purpose]);
        return '';
    }

    return $email;
}

/**
 * Clear a session-bound email lock, for example when switching accounts.
 */
function auth_email_unlock(string $purpose): void
{
    unset($_SESSION['locked_emails'][$purpose]);
}

/**
 * Format a price with the project currency.
 */
function format_price(mixed $amount): string
{
    return 'PKR ' . number_format((float) $amount);
}

/**
 * Validate a same-site relative redirect target.
 */
function safe_local_path(?string $path, string $fallback = 'index.php'): string
{
    $path = trim((string) $path);

    if (
        $path === ''
        || str_starts_with($path, '/')
        || str_contains($path, '..')
        || str_contains($path, '\\')
        || preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)
    ) {
        return $fallback;
    }

    return $path;
}

/**
 * Format a MySQL timestamp for display.
 */
function format_datetime(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('d M Y, H:i', $timestamp);
}

/**
 * Convert a MySQL datetime into an ISO-8601 value for JavaScript.
 */
function datetime_iso(?string $value): string
{
    if ($value === null || $value === '') {
        return '';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '' : date('c', $timestamp);
}

/**
 * Turn a database enum value such as "bank_transfer" into readable text.
 */
function humanize(?string $value): string
{
    $value = trim((string) $value);

    return $value === '' ? '—' : ucfirst(str_replace('_', ' ', $value));
}

/**
 * URL path that points at the public/ directory for the current server setup.
 *
 * This works when the document root is public/, when the app is served from a
 * subdirectory such as /bike_bazaar_project/public/, and when an IDE runs a
 * root-level legacy page with the project directory as its document root.
 */
function public_base_url(): string
{
    static $base = null;

    if (is_string($base)) {
        return $base;
    }

    $configured = trim((string) config('app.asset_base', ''), '/');
    if ($configured !== '') {
        return $base = '/' . $configured;
    }

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $directory = str_replace('\\', '/', dirname($script));
    $directory = rtrim($directory, '/');
    if ($directory === '.' || $directory === '/') {
        $directory = '';
    }

    $scriptFile = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $publicRoot = realpath(PUBLIC_PATH);
    $scriptIsInPublic = $scriptFile !== false
        && $publicRoot !== false
        && str_starts_with($scriptFile, $publicRoot . DIRECTORY_SEPARATOR);

    return $base = $scriptIsInPublic ? $directory : $directory . '/public';
}

/**
 * Build a cache-safe URL for a file that lives under public/.
 */
function asset_url(string $path): string
{
    static $versions = [];

    $path = ltrim(str_replace('\\', '/', $path), '/');
    $url = public_base_url() . '/' . $path;
    $file = PUBLIC_PATH . '/' . $path;

    if (!is_file($file)) {
        return $url;
    }

    $extension = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
    if (!in_array($extension, ['css', 'js', 'png', 'jpg', 'jpeg', 'webp', 'woff', 'woff2'], true)) {
        return $url;
    }

    if (!isset($versions[$file])) {
        $mtime = @filemtime($file);
        $versions[$file] = $mtime !== false ? (string) $mtime : '';
    }

    return $versions[$file] !== '' ? $url . '?v=' . $versions[$file] : $url;
}

/**
 * Resolve a database image path to a safe public URL.
 *
 * Only local assets and bike uploads are allowed; anything else falls back to the
 * default image. This blocks path traversal and external/script URLs.
 */
function image_url(?string $path, string $fallback = 'assets/images/hero.jpg'): string
{
    $path = trim((string) $path);

    if (
        $path === ''
        || str_contains($path, '..')
        || str_starts_with($path, '/')
        || preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)
    ) {
        return asset_url($fallback);
    }

    if (!preg_match('#^(?:assets/images|bikes)/[A-Za-z0-9._/-]+$#', $path)
        && !preg_match('#^uploads/[A-Za-z0-9._/-]+$#', $path)) {
        return asset_url($fallback);
    }

    $isUpload = str_starts_with($path, 'uploads/');
    $filePath = $isUpload
        ? PUBLIC_PATH . '/bikes/' . $path
        : PUBLIC_PATH . '/' . $path;

    if (!is_file($filePath)) {
        return asset_url($fallback);
    }

    return asset_url($isUpload ? 'bikes/' . $path : $path);
}

/**
 * Check the password against the shared account password policy.
 */
function password_policy_error(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }

    if (strlen($password) > 72) {
        return 'Password must be 72 characters or fewer.';
    }

    if (preg_match('/[A-Za-z]/', $password) !== 1 || preg_match('/\d/', $password) !== 1) {
        return 'Password must include at least one letter and one number.';
    }

    return null;
}

/**
 * Normalize a single-line text value by trimming and collapsing whitespace.
 */
function normalize_single_line(string $value): string
{
    $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

    return $value;
}

/**
 * Detect invisible control characters that should never be accepted in form data.
 */
function text_has_control_chars(string $value): bool
{
    return preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1;
}

/**
 * Validate a person's or business name for display.
 */
function valid_person_name(string $value, int $minLength = 2, int $maxLength = 120): bool
{
    $value = normalize_single_line($value);

    return $value !== ''
        && !text_has_control_chars($value)
        && mb_strlen($value) >= $minLength
        && mb_strlen($value) <= $maxLength
        && preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'\-]*$/u', $value) === 1;
}

/**
 * Validate a business / shop name.
 */
function valid_business_name(string $value, int $maxLength = 150): bool
{
    $value = normalize_single_line($value);

    return $value !== ''
        && !text_has_control_chars($value)
        && mb_strlen($value) >= 2
        && mb_strlen($value) <= $maxLength
        && preg_match('/^[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N} .,&()\'\/+\-]*$/u', $value) === 1;
}

/**
 * Validate a city / area name.
 */
function valid_place_name(string $value, int $minLength = 2, int $maxLength = 100): bool
{
    $value = normalize_single_line($value);

    return $value !== ''
        && !text_has_control_chars($value)
        && mb_strlen($value) >= $minLength
        && mb_strlen($value) <= $maxLength
        && preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .,\'()\-]*$/u', $value) === 1;
}

/**
 * Validate a short single-line display text (listing titles, brands, models, etc.).
 */
function valid_short_text(string $value, int $minLength, int $maxLength): bool
{
    $value = normalize_single_line($value);

    return $value !== ''
        && !text_has_control_chars($value)
        && mb_strlen($value) >= $minLength
        && mb_strlen($value) <= $maxLength
        && preg_match('/^[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N} .,&()\'\/+#\-:;!?%$@_]*$/u', $value) === 1;
}

/**
 * Validate an email address and its database length limit.
 */
function valid_email_address(string $email): bool
{
    $email = strtolower(trim($email));

    return $email !== ''
        && mb_strlen($email) <= 190
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Normalize a phone number for storage.
 */
function normalize_phone(string $phone): string
{
    return normalize_single_line($phone);
}

/**
 * Validate an optional or required phone number.
 */
function valid_phone_number(string $phone, bool $required = false): bool
{
    $phone = normalize_phone($phone);

    if ($phone === '') {
        return !$required;
    }

    if (mb_strlen($phone) < 7 || mb_strlen($phone) > 30) {
        return false;
    }

    if (preg_match('/^[0-9+\-().\s]+$/', $phone) !== 1) {
        return false;
    }

    $digits = preg_replace('/\D+/', '', $phone) ?? '';

    return strlen($digits) >= 7 && strlen($digits) <= 15;
}

/**
 * Extract the 13 digits of a CNIC.
 */
function normalize_cnic_digits(string $cnic): string
{
    return preg_replace('/\D+/', '', $cnic) ?? '';
}

/**
 * Validate a Pakistani CNIC (13 digits).
 */
function valid_cnic(string $cnic): bool
{
    return strlen(normalize_cnic_digits($cnic)) === 13;
}

/**
 * Normalize a bank account number / IBAN.
 */
function normalize_bank_account(string $value): string
{
    return strtoupper(preg_replace('/[\s\-]+/', '', trim($value)) ?? '');
}

/**
 * Validate a bank account number or Pakistani IBAN.
 */
function valid_bank_account_number(string $value): bool
{
    $normalized = normalize_bank_account($value);

    if (strlen($normalized) < 8 || strlen($normalized) > 34) {
        return false;
    }

    if (preg_match('/^[A-Z0-9]+$/', $normalized) !== 1) {
        return false;
    }

    if (str_starts_with($normalized, 'PK') && preg_match('/^PK\d{2}[A-Z]{4}\d{16}$/', $normalized) !== 1) {
        return false;
    }

    return true;
}

/**
 * Validate a bank name.
 */
function valid_bank_name(string $value): bool
{
    $value = normalize_single_line($value);

    return $value !== ''
        && !text_has_control_chars($value)
        && mb_strlen($value) >= 2
        && mb_strlen($value) <= 150
        && preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .,&\'()\/\-]*$/u', $value) === 1;
}

/**
 * Validate a bank account title.
 */
function valid_bank_account_title(string $value): bool
{
    return valid_person_name($value, 2, 150);
}

/**
 * Format a bank account number for safe display (show only the last four).
 */
function mask_bank_account(?string $value): string
{
    $normalized = normalize_bank_account((string) $value);

    if ($normalized === '') {
        return '—';
    }

    if (strlen($normalized) <= 4) {
        return $normalized;
    }

    return str_repeat('•', max(4, strlen($normalized) - 4)) . substr($normalized, -4);
}

/**
 * Human-readable seller bank verification label.
 */
function bank_verification_label(?string $status): string
{
    return match ((string) $status) {
        'verified' => 'Bank verified',
        'pending'  => 'Bank review pending',
        'rejected' => 'Bank rejected',
        default    => 'Bank not added',
    };
}

/**
 * Validate a free-text field length and control characters.
 */
function valid_multiline_text(string $value, int $maxLength): bool
{
    return !text_has_control_chars($value) && mb_strlen($value) <= $maxLength;
}

/**
 * Validate a real calendar date in YYYY-MM-DD format.
 */
function valid_iso_date(string $value): bool
{
    $value = trim($value);

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
        return false;
    }

    $year = (int) substr($value, 0, 4);
    if ($year < 1000) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

/**
 * Format a percentage without trailing zero decimals.
 */
function format_percent(float $value): string
{
    return rtrim(rtrim(number_format($value, 2), '0'), '.') . '%';
}

/**
 * Map an application status onto a Bootstrap badge colour.
 */
function status_badge_class(?string $status): string
{
    return match ((string) $status) {
        'available', 'active', 'completed', 'paid', 'won', 'verified', 'visible', 'resolved', 'refunded', 'accepted', 'released' => 'success',
        'reserved', 'pending', 'confirmed', 'reviewing', 'watchlist', 'requested', 'info', 'refund_pending', 'not_required', 'advance_held', 'balance_held', 'submitted' => 'warning',
        'advance_paid', 'processing', 'quoted', 'arrived' => 'info',
        'paused', 'draft', 'unverified' => 'secondary',
        'suspended', 'failed', 'cancelled', 'lost', 'rejected', 'danger', 'blocked', 'removed' => 'danger',
        'reported', 'police_reported', 'flagged' => 'dark',
        default => 'secondary',
    };
}

/**
 * Render a Bootstrap status badge.
 */
function status_badge(?string $status, ?string $label = null): string
{
    $text = $label ?? humanize($status);

    return '<span class="badge text-bg-' . status_badge_class($status) . '">' . e($text) . '</span>';
}

/**
 * Render a seller verification badge.
 */
function verification_badge(?string $status): string
{
    $status = (string) $status;
    $labels = [
        'unverified' => 'Not verified',
        'pending'    => 'Verification pending',
        'verified'   => 'Verified seller',
        'rejected'   => 'Verification rejected',
    ];

    return '<span class="badge text-bg-' . status_badge_class($status) . '">'
        . '<i class="bi bi-patch-check me-1"></i>' . e($labels[$status] ?? 'Not verified') . '</span>';
}

/**
 * Render a trust/safety badge for a member.
 */
function trust_badge(?string $status): string
{
    $status = (string) $status;
    $labels = [
        'normal'    => 'Normal',
        'watchlist' => 'Watchlist',
        'reported'  => 'Reported',
        'blocked'   => 'Blocked',
    ];

    return '<span class="badge text-bg-' . status_badge_class($status) . '">'
        . e($labels[$status] ?? 'Normal') . '</span>';
}

/**
 * Render accessible star icons for a rating.
 */
function rating_stars(float $rating, int $count = 0): string
{
    $rating = max(0, min(5, $rating));
    $full = (int) floor($rating);
    $half = ($rating - $full) >= 0.5;
    $html = '<span class="bb-rating" aria-label="' . e(number_format($rating, 1)) . ' out of 5">';

    for ($i = 1; $i <= 5; $i++) {
        if ($i <= $full) {
            $html .= '<i class="bi bi-star-fill"></i>';
        } elseif ($i === $full + 1 && $half) {
            $html .= '<i class="bi bi-star-half"></i>';
        } else {
            $html .= '<i class="bi bi-star"></i>';
        }
    }

    $html .= '<span class="bb-rating-value">' . e(number_format($rating, 1));

    if ($count > 0) {
        $html .= ' <span class="text-secondary">(' . (int) $count . ')</span>';
    }

    return $html . '</span></span>';
}

/**
 * Return up to two initials for an avatar bubble.
 */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

    if ($parts === []) {
        return 'BB';
    }

    $first = mb_substr($parts[0], 0, 1);
    $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '';

    return mb_strtoupper($first . $last);
}

/**
 * Format a CNIC number as 34101-1234567-1 when possible.
 */
function format_cnic(?string $cnic): string
{
    $digits = preg_replace('/\D+/', '', (string) $cnic);

    if (strlen((string) $digits) !== 13) {
        return trim((string) $cnic) !== '' ? (string) $cnic : '—';
    }

    return substr($digits, 0, 5) . '-' . substr($digits, 5, 7) . '-' . substr($digits, 12, 1);
}

/**
 * Build a URL query string while preserving the current page.
 *
 * @param array<string, scalar|null> $params
 */
function query_url(string $path, array $params): string
{
    $params = array_filter(
        $params,
        static fn (mixed $value): bool => $value !== null && $value !== ''
    );

    return $path . ($params !== [] ? '?' . http_build_query($params) : '');
}

/**
 * Build a route URL that works when public/ is mounted in a subdirectory.
 */
function app_route_url(string $path): string
{
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $base = rtrim(str_replace('\\', '/', dirname($script)), '/.');
    $base = $base === '' ? '' : $base;

    $path = ltrim($path, '/');
    $parts = explode('?', $path, 2);
    $routePath = $parts[0];
    $query = $parts[1] ?? '';

    $scriptFile = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $publicRoot = realpath(PUBLIC_PATH);
    $scriptIsInPublic = $scriptFile !== false
        && $publicRoot !== false
        && str_starts_with($scriptFile, $publicRoot . DIRECTORY_SEPARATOR);

    // When a legacy root page is running directly (for example from an IDE),
    // controller routes still go through the public front controller.
    if (
        !$scriptIsInPublic
        && !is_file(BASE_PATH . '/' . $routePath)
        && !str_starts_with($routePath, 'public/')
    ) {
        return $base . '/public/index.php?route=' . rawurlencode($routePath)
            . ($query !== '' ? '&' . $query : '');
    }

    return $base . '/' . $path;
}

/**
 * Build an absolute URL for emails and redirects.
 */
function app_absolute_url(string $path): string
{
    $configured = rtrim((string) config('app.url', ''), '/');
    if ($configured !== '') {
        return $configured . '/' . ltrim($path, '/');
    }

    if (PHP_SAPI === 'cli') {
        return app_route_url($path);
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';

    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:]+\])(?::\d+)?$/', $host)) {
        $host = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
        $port = (int) ($_SERVER['SERVER_PORT'] ?? 0);
        if ($port > 0 && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
            $host .= ':' . $port;
        }
    }

    return $scheme . '://' . $host . app_route_url($path);
}

/**
 * Resolve the Google OAuth callback URL.
 *
 * The redirect URI can be configured explicitly with BB_GOOGLE_REDIRECT_URI.
 * When it is left blank we derive it from BB_APP_URL (or the current request),
 * so only the OAuth client ID and secret are required in .env.
 */
function google_redirect_uri(): string
{
    $google = config('google', []);
    $configured = is_array($google) ? trim((string) ($google['redirect_uri'] ?? '')) : '';

    if ($configured !== '') {
        return $configured;
    }

    return app_absolute_url('auth/google/callback');
}

/**
 * Return whether Google sign-in has the required server-side credentials.
 */
function google_auth_enabled(): bool
{
    $google = config('google', []);

    return is_array($google)
        && trim((string) ($google['client_id'] ?? '')) !== ''
        && trim((string) ($google['client_secret'] ?? '')) !== '';
}
