<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_guest();

$pdo = db();
$error = '';
$email = '';
$next = safe_local_path($_GET['next'] ?? $_POST['next'] ?? '', '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $loginWindow = max(60, (int) config('security.login_window', 900));
    $accountKey = $email !== '' ? $email : 'unknown';
    $accountMax = (int) config('security.login_account_max', 5);
    $ipMax = (int) config('security.login_ip_max', 25);

    // Check without consuming first: only failed passwords use up the quota.
    $accountStatus = rate_limit_status('login_account', $accountKey, $accountMax);
    $ipStatus = rate_limit_status('login_ip', client_ip(), $ipMax);

    if (!$accountStatus['allowed'] || !$ipStatus['allowed']) {
        $retryAfter = max((int) $accountStatus['retry_after'], (int) $ipStatus['retry_after']);
        $error = 'Too many failed login attempts. Please try again in ' . duration_label($retryAfter) . '.';
    } else {
        $statement = $pdo->prepare(
            'SELECT id, full_name, email, email_verified_at, password_hash, role, status
             FROM bb_users
             WHERE email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        if (
            $user
            && $user['status'] === 'active'
            && password_verify($password, (string) $user['password_hash'])
        ) {
            rate_limit_reset('login_account', $accountKey);

            if ($user['email_verified_at'] === null) {
                flash('Please verify your email address before logging in. Enter the 6-digit code from your email or request a new one below.', 'info');
                auth_email_lock('email_verification', (string) $user['email']);
                redirect('verify-email.php?email=' . rawurlencode((string) $user['email']));
            }

            login_user($user);
            flash('Welcome back, ' . $user['full_name'] . '.');

            if ($next !== '') {
                redirect($next);
            }

            redirect(is_admin() ? 'admin.php' : (is_seller() ? 'seller.php' : 'index.php'));
        }

        rate_limit_consume('login_account', $accountKey, $accountMax, $loginWindow);
        rate_limit_consume('login_ip', client_ip(), $ipMax, $loginWindow);

        $error = 'Email or password is incorrect, or the account is inactive.';
    }
}

$pageTitle = 'Log in';
$pageDescription = 'Log in to manage your purchases, listings, and account.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-auth-shell flex-grow-1 py-5">
    <div class="container">
        <div class="row justify-content-center align-items-center g-4 g-xl-5">
            <div class="col-md-8 col-lg-6 col-xl-5">
                <div class="card bb-card bb-auth-card border-0">
                    <div class="card-body p-4 p-lg-5">
                        <a class="d-inline-flex align-items-center text-decoration-none mb-4 bb-auth-logo" href="index.php" aria-label="Marketplace home">
                            <span class="bb-logo-wrap"><img src="<?= e(asset_url('assets/images/logo.png')) ?>" alt="" width="165" height="65" class="bb-logo"></span>
                        </a>

                        <span class="bb-eyebrow text-danger">WELCOME BACK</span>
                        <h1 class="h3 fw-bold mb-1">Log in to your account</h1>
                        <p class="text-secondary mb-4">Manage your purchases, bids, listings, and payouts.</p>

                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger" role="alert">
                                <i class="bi bi-exclamation-octagon me-1"></i><?= e($error) ?>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="login.php" class="vstack gap-3">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <?php if ($next !== ''): ?>
                                <input type="hidden" name="next" value="<?= e($next) ?>">
                            <?php endif; ?>

                            <div>
                                <label class="form-label" for="login-email">Email address</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text bg-white text-secondary"><i class="bi bi-envelope"></i></span>
                                    <input
                                        class="form-control"
                                        type="email"
                                        id="login-email"
                                        name="email"
                                        value="<?= e($email) ?>"
                                        autocomplete="email"
                                        required
                                        autofocus
                                    >
                                </div>
                            </div>

                            <div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <label class="form-label" for="login-password">Password</label>
                                    <a class="small fw-semibold text-danger text-decoration-none" href="forgot-password.php">Forgot password?</a>
                                </div>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text bg-white text-secondary"><i class="bi bi-lock"></i></span>
                                    <input
                                        class="form-control"
                                        type="password"
                                        id="login-password"
                                        name="password"
                                        autocomplete="current-password"
                                        required
                                    >
                                    <button class="btn btn-outline-secondary bb-password-toggle" type="button" data-toggle-password="#login-password" aria-label="Show password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <button class="btn btn-danger btn-lg mt-1" type="submit">Log in</button>
                        </form>

                        <div class="d-flex align-items-center gap-3 my-4">
                            <hr class="flex-grow-1">
                            <span class="small text-secondary">or</span>
                            <hr class="flex-grow-1">
                        </div>
                        <?php if (google_auth_enabled()): ?>
                            <a class="btn btn-outline-dark w-100" href="<?= e(app_route_url('auth/google') . ($next !== '' ? '?next=' . rawurlencode($next) : '')) ?>">
                                <i class="bi bi-google me-2"></i>Continue with Google
                            </a>
                        <?php else: ?>
                            <button class="btn btn-outline-secondary w-100" type="button" disabled aria-describedby="google-login-unavailable">
                                <i class="bi bi-google me-2"></i>Continue with Google
                            </button>
                            <p class="form-text text-center mt-2 mb-0" id="google-login-unavailable">
                                Google sign-in is not configured on this server yet.
                            </p>
                        <?php endif; ?>

                        <div class="d-flex align-items-center gap-3 my-4">
                            <hr class="flex-grow-1">
                            <span class="small text-secondary">New here?</span>
                            <hr class="flex-grow-1">
                        </div>

                        <a class="btn btn-outline-dark w-100" href="signup.php">Create an account</a>

                        <p class="text-center text-secondary small mt-4 mb-0">
                            <i class="bi bi-shield-lock me-1"></i>Protected login with brute-force limits. We will never email your password.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 col-xl-5 d-none d-lg-block">
                <div class="ps-xl-4">
                    <span class="bb-eyebrow text-danger">BUY, SELL, BID, RIDE</span>
                    <h2 class="display-6 fw-bold lh-sm">A safer way to buy your next bike.</h2>
                    <p class="text-secondary lead">Browse verified listings, reserve with a refundable advance, and pay the balance only after you inspect the bike.</p>

                    <div class="mt-4">
                        <div class="bb-auth-benefit">
                            <span class="bb-trust-icon"><i class="bi bi-search"></i></span>
                            <div><strong class="d-block">Inspect before you pay</strong><span class="small text-secondary">Check the bike and documents at delivery. Accept it or return it.</span></div>
                        </div>
                        <div class="bb-auth-benefit">
                            <span class="bb-trust-icon"><i class="bi bi-arrow-counterclockwise"></i></span>
                            <div><strong class="d-block">Refundable advance</strong><span class="small text-secondary">Decline the bike and your advance is refunded within <?= payment_refund_days() ?> business days.</span></div>
                        </div>
                        <div class="bb-auth-benefit">
                            <span class="bb-trust-icon"><i class="bi bi-shield-check"></i></span>
                            <div><strong class="d-block">Verified sellers</strong><span class="small text-secondary">CNIC and business checks help you know who you are dealing with.</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
