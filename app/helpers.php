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
        return $fallback;
    }

    if (!preg_match('#^(?:assets/images|bikes)/[A-Za-z0-9._/-]+$#', $path)
        && !preg_match('#^uploads/[A-Za-z0-9._/-]+$#', $path)) {
        return $fallback;
    }

    $filePath = str_starts_with($path, 'uploads/')
        ? PUBLIC_PATH . '/bikes/' . $path
        : PUBLIC_PATH . '/' . $path;

    if (!is_file($filePath)) {
        return $fallback;
    }

    return str_starts_with($path, 'uploads/') ? 'bikes/' . $path : $path;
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
        'available', 'active', 'completed', 'paid', 'won', 'verified', 'visible', 'resolved', 'refunded', 'accepted' => 'success',
        'reserved', 'pending', 'confirmed', 'reviewing', 'watchlist', 'info', 'refund_pending', 'not_required' => 'warning',
        'advance_paid', 'processing' => 'info',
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

    return $base . '/' . ltrim($path, '/');
}

/**
 * Return whether Google sign-in has all required server-side credentials.
 */
function google_auth_enabled(): bool
{
    $google = config('google', []);

    return is_array($google)
        && (string) ($google['client_id'] ?? '') !== ''
        && (string) ($google['client_secret'] ?? '') !== ''
        && (string) ($google['redirect_uri'] ?? '') !== '';
}
