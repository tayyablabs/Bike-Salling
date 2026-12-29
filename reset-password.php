<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_guest();

$pdo = db();
$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$error = '';
$tokenRow = null;
$tokenExpired = false;
$otpTtlMinutes = (int) ceil(otp_ttl_seconds() / 60);

// The reset email is locked in the session. A valid ?email= parameter on a
// first GET (for example from an emailed code link) may establish the lock
// once, but POST requests always use the session value and ignore $_POST['email'].
$lockedEmail = auth_email_locked('password_reset');

if ($token === '' && $lockedEmail === '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $candidateEmail = strtolower(trim((string) ($_GET['email'] ?? '')));

    if (valid_email_address($candidateEmail)) {
        auth_email_lock('password_reset', $candidateEmail);
        $lockedEmail = auth_email_locked('password_reset');
    }
}

$email = $token === '' ? $lockedEmail : strtolower(trim((string) ($_GET['email'] ?? '')));

if ($token === '' && $email === '') {
    flash('Enter your email address to request a password reset code.', 'info');
    redirect('forgot-password.php');
}

if ($token !== '') {
    try {
        $tokenRow = auth_token_find($token, AUTH_TOKEN_PASSWORD_RESET);

        if ($tokenRow !== null && auth_token_expired($tokenRow)) {
            $tokenExpired = true;
            $tokenRow = null;
        } elseif ($tokenRow !== null && $tokenRow['status'] !== 'active') {
            $tokenRow = null;
        }
        // The token lookup above already filters used tokens; inactive accounts
        // fall through to the generic invalid-link message below.
    } catch (Throwable $exception) {
        error_log('Password reset token check failed: ' . $exception->getMessage());
        $tokenRow = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token !== '') {
    verify_csrf();

    if ($tokenRow === null) {
        $error = $tokenExpired
            ? 'This password reset link has expired. Request a new code below.'
            : 'This password reset link is invalid or has already been used. Request a new code below.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['password_confirm'] ?? '');
        $passwordPolicyError = password_policy_error($password);

        if ($passwordPolicyError !== null) {
            $error = $passwordPolicyError;
        } elseif (!hash_equals($password, $confirmPassword)) {
            $error = 'The two passwords do not match.';
        } else {
            try {
                password_reset_consume(
                    (int) $tokenRow['user_id'],
                    password_hash($password, PASSWORD_DEFAULT),
                    (int) $tokenRow['token_id']
                );
                auth_email_unlock('password_reset');
                rate_limit_reset('login_account', strtolower((string) $tokenRow['email']));
                flash('Your password was updated. Log in with your new password.');
                redirect('login.php');
            } catch (Throwable $exception) {
                error_log('Password reset failed: ' . $exception->getMessage());
                $error = 'Your password could not be updated right now. Please try again.';
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $token === '') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? 'reset');

    if ($action === 'resend') {
        if (!valid_email_address($email)) {
            flash('Your reset session expired. Enter your email address to request a new code.', 'info');
            redirect('forgot-password.php');
        } else {
            try {
                $ipLimit = rate_limit_consume('password_reset_ip', client_ip(), 10, 3600);

                if (!$ipLimit['allowed']) {
                    $error = 'Too many password reset requests from this connection. Please try again in '
                        . duration_label((int) $ipLimit['retry_after']) . '.';
                } else {
                    $statement = $pdo->prepare(
                        'SELECT id, full_name, email, status
                         FROM bb_users WHERE email = :email LIMIT 1'
                    );
                    $statement->execute(['email' => $email]);
                    $user = $statement->fetch();

                    if ($user && $user['status'] === 'active') {
                        $limitError = otp_request_limit_error((int) $user['id'], OTP_PURPOSE_PASSWORD_RESET);

                        if ($limitError !== null) {
                            if (str_contains($limitError, 'from this connection')) {
                                $error = $limitError;
                            } else {
                                flash('If an account exists for that email address, a new 6-digit reset code and reset link were sent. Check your inbox and spam folder. The code expires in ' . $otpTtlMinutes . ' minutes.');
                                redirect('reset-password.php');
                            }
                        } else {
                            $sent = send_password_reset_email(
                                (int) $user['id'],
                                (string) $user['email'],
                                (string) $user['full_name']
                            );

                            if ($sent) {
                                flash('If an account exists for that email address, a new 6-digit reset code and reset link were sent. Check your inbox and spam folder. The code expires in ' . $otpTtlMinutes . ' minutes.');
                                redirect('reset-password.php');
                            }

                            $error = 'We could not send the password reset email right now. Please try again later or contact support.';
                        }
                    } else {
                        $limitError = otp_request_limit_error(null, OTP_PURPOSE_PASSWORD_RESET);

                        if ($limitError !== null) {
                            if (str_contains($limitError, 'from this connection')) {
                                $error = $limitError;
                            } else {
                                flash('If an account exists for that email address, a new 6-digit reset code and reset link were sent. Check your inbox and spam folder. The code expires in ' . $otpTtlMinutes . ' minutes.');
                                redirect('reset-password.php');
                            }
                        } else {
                            flash('If an account exists for that email address, a new 6-digit reset code and reset link were sent. Check your inbox and spam folder. The code expires in ' . $otpTtlMinutes . ' minutes.');
                            redirect('reset-password.php');
                        }
                    }
                }
            } catch (Throwable $exception) {
                error_log('Password reset resend failed: ' . $exception->getMessage());
                $error = 'We could not process that request right now. Please try again later.';
            }
        }
    } else {
        $code = trim((string) ($_POST['otp_code'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['password_confirm'] ?? '');
        $passwordPolicyError = password_policy_error($password);

        if (!valid_email_address($email)) {
            flash('Your reset session expired. Enter your email address to request a new code.', 'info');
            redirect('forgot-password.php');
        } elseif (strlen(otp_normalize_code($code)) !== 6) {
            $error = 'Enter the 6-digit reset code from your email.';
        } elseif ($passwordPolicyError !== null) {
            $error = $passwordPolicyError;
        } elseif (!hash_equals($password, $confirmPassword)) {
            $error = 'The two passwords do not match.';
        } else {
            try {
                $statement = $pdo->prepare(
                    'SELECT id, email, status FROM bb_users WHERE email = :email LIMIT 1'
                );
                $statement->execute(['email' => $email]);
                $user = $statement->fetch();

                if ($user && $user['status'] === 'active') {
                    $result = otp_verify_code((int) $user['id'], OTP_PURPOSE_PASSWORD_RESET, $code);

                    if ($result['status'] === 'ok') {
                        password_reset_consume((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
                        auth_email_unlock('password_reset');
                        rate_limit_reset('login_account', strtolower((string) $user['email']));
                        flash('Your password was updated. Log in with your new password.');
                        redirect('login.php');
                    }

                    $error = $result['message'];
                } else {
                    otp_verify_code(null, OTP_PURPOSE_PASSWORD_RESET, $code);
                    $error = 'That reset code is invalid or has expired. Request a new code.';
                }
            } catch (Throwable $exception) {
                error_log('Password reset with OTP failed: ' . $exception->getMessage());
                $error = 'Your password could not be updated right now. Please try again.';
            }
        }
    }
}

if ($token !== '' && $tokenRow === null && $error === '') {
    $error = $tokenExpired
        ? 'This password reset link has expired. Request a new code below.'
        : 'This password reset link is invalid or has already been used. Request a new code below.';
}

$pageTitle = 'Reset password';
$pageDescription = 'Reset your Bike Bazaar password with a one-time email code or reset link.';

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

                        <span class="bb-eyebrow text-danger">ACCOUNT RECOVERY</span>
                        <h1 class="h3 fw-bold mb-1">Choose a new password</h1>

                        <?php if ($token !== '' && $tokenRow === null): ?>
                            <p class="text-secondary mb-4">This reset link is not usable anymore.</p>
                            <div class="alert alert-danger" role="alert">
                                <i class="bi bi-exclamation-octagon me-1"></i><?= e($error) ?>
                            </div>
                            <a class="btn btn-danger btn-lg w-100" href="forgot-password.php<?= $email !== '' ? '?email=' . rawurlencode($email) : '' ?>">Request a new code or link</a>
                            <a class="btn btn-outline-dark w-100 mt-2" href="login.php">Back to log in</a>
                        <?php elseif ($token !== '' && $tokenRow !== null): ?>
                            <p class="text-secondary mb-4">Set a new password for <strong><?= e((string) $tokenRow['email']) ?></strong>. Use 8–72 characters.</p>

                            <?php if ($error !== ''): ?>
                                <div class="alert alert-danger" role="alert">
                                    <i class="bi bi-exclamation-octagon me-1"></i><?= e($error) ?>
                                </div>
                            <?php endif; ?>

                            <form method="post" action="reset-password.php" class="vstack gap-3">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="token" value="<?= e($token) ?>">

                                <div>
                                    <label class="form-label" for="reset-password">New password</label>
                                    <div class="input-group">
                                        <input
                                            class="form-control"
                                            type="password"
                                            id="reset-password"
                                            name="password"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            required
                                            autofocus
                                        >
                                        <button class="btn btn-outline-secondary bb-password-toggle" type="button" data-toggle-password="#reset-password" aria-label="Show password">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                    <div class="form-text">Use 8–72 characters. A mix of letters, numbers, and symbols is stronger.</div>
                                    <div class="bb-password-strength" data-password-strength="#reset-password"></div>
                                </div>

                                <div>
                                    <label class="form-label" for="reset-password-confirm">Confirm new password</label>
                                    <div class="input-group">
                                        <input
                                            class="form-control"
                                            type="password"
                                            id="reset-password-confirm"
                                            name="password_confirm"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            data-match-password="#reset-password"
                                            required
                                        >
                                        <button class="btn btn-outline-secondary bb-password-toggle" type="button" data-toggle-password="#reset-password-confirm" aria-label="Show password">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <button class="btn btn-danger btn-lg" type="submit">Update password</button>
                            </form>

                            <p class="text-center text-secondary small mt-4 mb-0">
                                <a class="fw-semibold text-danger" href="login.php">Back to log in</a>
                            </p>
                        <?php else: ?>
                            <p class="text-secondary mb-4">Enter the 6-digit code we emailed you and choose a new password. The code expires in <?= $otpTtlMinutes ?> minutes.</p>

                            <?php if ($error !== ''): ?>
                                <div class="alert alert-danger" role="alert">
                                    <i class="bi bi-exclamation-octagon me-1"></i><?= e($error) ?>
                                </div>
                            <?php endif; ?>

                            <form method="post" action="reset-password.php" class="vstack gap-3">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                                <div>
                                    <label class="form-label" for="reset-email">Email address</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white text-secondary"><i class="bi bi-envelope"></i></span>
                                        <input
                                            class="form-control bg-light"
                                            type="email"
                                            id="reset-email"
                                            name="email"
                                            value="<?= e($email) ?>"
                                            autocomplete="off"
                                            aria-describedby="reset-email-help"
                                            aria-readonly="true"
                                            readonly
                                            tabindex="-1"
                                            required
                                        >
                                    </div>
                                    <div class="form-text" id="reset-email-help">
                                        <i class="bi bi-lock me-1" aria-hidden="true"></i>This address is locked to your reset request. Use “different email” below to start again with another address.
                                    </div>
                                </div>

                                <div>
                                    <label class="form-label" for="reset-code">6-digit reset code</label>
                                    <input
                                        class="form-control bb-otp-input text-center"
                                        type="text"
                                        id="reset-code"
                                        name="otp_code"
                                        inputmode="numeric"
                                        pattern="[0-9]{6}"
                                        maxlength="6"
                                        autocomplete="one-time-code"
                                        placeholder="000000"
                                        aria-describedby="reset-code-help"
                                        required
                                    >
                                    <div class="form-text" id="reset-code-help">Check your inbox and spam folder. Each code works once and allows 5 attempts.</div>
                                </div>

                                <div>
                                    <label class="form-label" for="reset-password">New password</label>
                                    <div class="input-group">
                                        <input
                                            class="form-control"
                                            type="password"
                                            id="reset-password"
                                            name="password"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            required
                                        >
                                        <button class="btn btn-outline-secondary bb-password-toggle" type="button" data-toggle-password="#reset-password" aria-label="Show password">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                    <div class="form-text">Use 8–72 characters. A mix of letters, numbers, and symbols is stronger.</div>
                                    <div class="bb-password-strength" data-password-strength="#reset-password"></div>
                                </div>

                                <div>
                                    <label class="form-label" for="reset-password-confirm">Confirm new password</label>
                                    <div class="input-group">
                                        <input
                                            class="form-control"
                                            type="password"
                                            id="reset-password-confirm"
                                            name="password_confirm"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            data-match-password="#reset-password"
                                            required
                                        >
                                        <button class="btn btn-outline-secondary bb-password-toggle" type="button" data-toggle-password="#reset-password-confirm" aria-label="Show password">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <button class="btn btn-danger btn-lg" type="submit" name="action" value="reset">Reset password</button>
                                <button class="btn btn-outline-secondary" type="submit" name="action" value="resend" formnovalidate>
                                    <i class="bi bi-arrow-repeat me-1"></i>Send a new code
                                </button>
                            </form>

                            <p class="text-center text-secondary small mt-4 mb-0">
                                <a class="fw-semibold text-danger" href="forgot-password.php?change=1">Use a different email</a>
                                <span class="text-secondary mx-1">·</span>
                                <a class="fw-semibold text-danger" href="login.php">Back to log in</a>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 col-xl-5 d-none d-lg-block">
                <div class="ps-xl-4">
                    <span class="bb-eyebrow text-danger">STAY PROTECTED</span>
                    <h2 class="display-6 fw-bold lh-sm">Pick a strong, unique password.</h2>
                    <p class="text-secondary lead">Do not reuse a password from another website. Bike Bazaar staff will never ask for your password or one-time code.</p>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-shield-check"></i></span>
                        <div><strong class="d-block">Hashed and private</strong><span class="small text-secondary">Passwords are stored as one-way hashes, never as readable text.</span></div>
                    </div>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-envelope-check"></i></span>
                        <div><strong class="d-block">Single-use recovery</strong><span class="small text-secondary">Codes expire in <?= $otpTtlMinutes ?> minutes and stop working as soon as your password is changed.</span></div>
                    </div>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-hourglass-split"></i></span>
                        <div><strong class="d-block">Rate limited</strong><span class="small text-secondary">Repeated requests and wrong guesses are blocked automatically.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
