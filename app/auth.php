<?php

declare(strict_types=1);

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

function current_user_id(): ?int
{
    return is_logged_in() ? (int) $_SESSION['user_id'] : null;
}

function current_user_name(): string
{
    return (string) ($_SESSION['user_name'] ?? 'Rider');
}

/**
 * The role stored in the current session.
 */
function current_user_role(): string
{
    return is_logged_in() ? (string) ($_SESSION['user_role'] ?? '') : '';
}

function is_admin(): bool
{
    return current_user_role() === 'admin';
}

/**
 * Sellers and mixed buyer/seller accounts can use the seller dashboard.
 */
function is_seller(): bool
{
    return in_array(current_user_role(), ['seller', 'both'], true);
}

/**
 * Protect seller-only screens.
 */
function require_seller(): void
{
    require_login();

    if (is_seller()) {
        return;
    }

    flash(
        is_admin()
            ? 'The seller workspace is for seller accounts. Use the admin console instead.'
            : 'Switch your account to a seller account to open the seller workspace.',
        'error'
    );
    redirect('index.php');
}

function current_user_email(): string
{
    return (string) ($_SESSION['user_email'] ?? '');
}

/**
 * Buyers and mixed buyer/seller accounts can use the shopping area.
 * Pure sellers and administrators cannot.
 */
function can_use_buyer_area(): bool
{
    return in_array(current_user_role(), ['buyer', 'both'], true);
}

/**
 * Protect buyer-only screens: cart, checkout, payment, bids, and purchases.
 */
function require_buyer_area(): void
{
    require_login();

    if (is_admin()) {
        flash('Administrators use the admin console. Buyer tools are not part of that workspace.', 'error');
        redirect('admin.php');
    }

    if (!can_use_buyer_area()) {
        flash('Your seller account is for managing your own listings and sales. Switch to a buyer account to shop.', 'error');
        redirect('seller.php');
    }
}

/**
 * Refresh the cached session details after a profile change.
 */
function refresh_session_user(): void
{
    if (!is_logged_in()) {
        return;
    }

    $statement = db()->prepare(
        'SELECT id, full_name, email, role, status FROM bb_users WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => (int) current_user_id()]);
    $user = $statement->fetch();

    if (!$user) {
        logout_user();
        return;
    }

    $_SESSION['user_name']  = (string) $user['full_name'];
    $_SESSION['user_email'] = (string) $user['email'];
    $_SESSION['user_role']  = (string) $user['role'];
}

/**
 * Send guests to the login page and remember why they were redirected.
 */
function require_login(): void
{
    if (is_logged_in()) {
        return;
    }

    flash('Please log in to continue.', 'error');
    redirect('login.php');
}

/**
 * Protect administrator-only screens.
 */
function require_admin(): void
{
    if (!is_logged_in()) {
        flash('Log in with an administrator account to open the admin panel.', 'error');
        redirect('login.php?next=' . rawurlencode('admin.php'));
    }

    if (!is_admin()) {
        flash('Administrator access is required for that page.', 'error');
        redirect('index.php');
    }
}

/**
 * Keep signed-in users away from login and registration pages.
 */
function require_guest(): void
{
    if (is_logged_in()) {
        redirect('index.php');
    }
}

/**
 * Establish an authenticated session for a user row.
 *
 * @param array<string, mixed> $user
 */
function login_user(array $user): void
{
    session_regenerate_id(true);

    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = (string) $user['full_name'];
    $_SESSION['user_email'] = (string) $user['email'];
    $_SESSION['user_role']  = (string) $user['role'];

    rotate_csrf_token();
}

/**
 * Destroy the current session and its cookie.
 */
function logout_user(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}
