<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_guest();

$pdo = db();
$token = trim((string) ($_GET['token'] ?? ''));
$notice = '';
$error = '';
$otpTtlMinutes = (int) ceil(otp_ttl_seconds() / 60);

// The verification email is bound to the session. A valid ?email= on the
// first GET (for example from an emailed code link) may create the lock once,
// but every POST ignores the submitted email field.
$lockedEmail = auth_email_locked('email_verification');

if ($token === '' && $lockedEmail === '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $candidateEmail = strtolower(trim((string) ($_GET['email'] ?? '')));

    if (valid_email_address($candidateEmail)) {
        auth_email_lock('email_verification', $candidateEmail);
        $lockedEmail = auth_email_locked('email_verification');
    }
}

$email = $token === '' ? $lockedEmail : '';

if ($token === '' && $email === '') {
    flash('Log in with your email and password to request a new verification code.', 'info');
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $token !== '') {
    try {
        $result = email_verification_verify($token);
    } catch (Throwable $exception) {
        error_log('Email verification failed: ' . $exception->getMessage());
        $result = 'invalid';
    }

    if ($result === 'verified') {
        auth_email_unlock('email_verification');
        flash('Your email address is verified. Log in to start using the marketplace.');
        redirect('login.php');
    }

    if ($result === 'already') {
        flash('That email address is already verified. Log in to continue.', 'info');
        redirect('login.php');
    }

    flash(
        $result === 'expired'
            ? 'This verification link has expired. Log in to request a new code.'
            : 'This verification link is invalid or has already been used. Log in to request a new code.',
        'error'
    );
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? 'verify');

    if ($action === 'resend') {
        if (!valid_email_address($email)) {
            flash('Your verification session expired. Log in to request a new code.', 'info');
            redirect('login.php');
        } else {
            try {
                $genericNotice = mail_is_local_log_driver()
                    ? 'If that email belongs to an unverified account, the new code and link were written to the local development log, not delivered. Configure SMTP to email users. The code expires in ' . $otpTtlMinutes . ' minutes.'
                    : 'If that email belongs to an unverified account, a new 6-digit code and verification link have been sent. Check your inbox and spam folder. The code expires in ' . $otpTtlMinutes . ' minutes.';
                $statement = $pdo->prepare(
                    'SELECT id, full_name, email, email_verified_at, status
                     FROM bb_users WHERE email = :email LIMIT 1'
                );
                $statement->execute(['email' => $email]);
                $user = $statement->fetch();

                if ($user && $user['status'] === 'active' && $user['email_verified_at'] === null) {
                    $limitError = otp_request_limit_error((int) $user['id'], OTP_PURPOSE_EMAIL_VERIFICATION);

                    if ($limitError !== null) {
                        // Connection-level throttling is safe to disclose. Per-account
                        // cooldown/quotas use the generic response to avoid revealing
                        // whether an email address belongs to an account.
                        if (str_contains($limitError, 'from this connection')) {
                            $error = $limitError;
                        } else {
                            $notice = $genericNotice;
                        }
                    } else {
                        $sent = send_verification_email((int) $user['id'], (string) $user['email'], (string) $user['full_name']);

                        if ($sent) {
                            $notice = $genericNotice;
                        } else {
                            $error = 'We could not send the verification email right now. Please try again later or contact support.';
                        }
                    }
                } else {
                    // Consume the IP bucket so unknown or already-verified addresses
                    // cannot be used for probing or email flooding.
                    $limitError = otp_request_limit_error(null, OTP_PURPOSE_EMAIL_VERIFICATION);

                    if ($limitError !== null) {
                        $error = $limitError;
                    } else {
                        $notice = $genericNotice;
                    }
                }
            } catch (Throwable $exception) {
                error_log('Verification resend failed: ' . $exception->getMessage());
                $error = 'We could not process that request right now. Please try again later.';
            }
        }
    } else {
        $code = trim((string) ($_POST['otp_code'] ?? ''));

        if (!valid_email_address($email)) {
            flash('Your verification session expired. Log in to request a new code.', 'info');
            redirect('login.php');
        } elseif (strlen(otp_normalize_code($code)) !== 6) {
            $error = 'Enter the 6-digit verification code from your email.';
        } else {
            try {
                $statement = $pdo->prepare(
                    'SELECT id, full_name, email, email_verified_at, status
                     FROM bb_users WHERE email = :email LIMIT 1'
                );
                $statement->execute(['email' => $email]);
                $user = $statement->fetch();

                if ($user && $user['status'] === 'active' && $user['email_verified_at'] === null) {
                    $result = otp_verify_code((int) $user['id'], OTP_PURPOSE_EMAIL_VERIFICATION, $code);

                    if ($result['status'] === 'ok') {
                        $update = $pdo->prepare(
                            'UPDATE bb_users SET email_verified_at = NOW()
                             WHERE id = :id AND email_verified_at IS NULL'
                        );
                        $update->execute(['id' => (int) $user['id']]);
                        auth_token_invalidate_user((int) $user['id'], AUTH_TOKEN_EMAIL_VERIFICATION);
                        auth_email_unlock('email_verification');
                        flash('Your email address is verified. Log in to start using the marketplace.');
                        redirect('login.php');
                    }

                    $error = $result['message'];
                } else {
                    $fallback = otp_verify_code(null, OTP_PURPOSE_EMAIL_VERIFICATION, $code);
                    $error = $fallback['status'] === 'throttled'
                        ? $fallback['message']
                        : 'That code is invalid or has expired. Request a new code below.';
                }
            } catch (Throwable $exception) {
                error_log('Verification code check failed: ' . $exception->getMessage());
                $error = 'We could not verify that code right now. Please try again later.';
            }
        }
    }
}

$pageTitle = 'Verify your email';
$pageDescription = 'Enter the one-time code we emailed you to verify your Bike Bazaar account.';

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

                        <span class="bb-eyebrow text-danger">ONE MORE STEP</span>
                        <h1 class="h3 fw-bold mb-1">Verify your email</h1>
                        <p class="text-secondary mb-4">
                            <?php if (mail_is_local_log_driver()): ?>
                                Email is in local development log mode and is not delivered. Configure SMTP or use the code and link in <code>storage/mail.log</code>. The code expires in <?= $otpTtlMinutes ?> minutes.
                            <?php else: ?>
                                We sent a 6-digit code to your email address. Enter it below to activate your account. The code expires in <?= $otpTtlMinutes ?> minutes.
                            <?php endif; ?>
                        </p>

                        <?php if ($notice !== ''): ?>
                            <div class="alert alert-success" role="status">
                                <i class="bi bi-envelope-check me-1"></i><?= e($notice) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger" role="alert">
                                <i class="bi bi-exclamation-octagon me-1"></i><?= e($error) ?>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="verify-email.php" class="vstack gap-3">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                            <div>
                                <label class="form-label" for="verify-email-address">Email address</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text bg-white text-secondary"><i class="bi bi-envelope"></i></span>
                                    <input
                                        class="form-control bg-light"
                                        type="email"
                                        id="verify-email-address"
                                        name="email"
                                        value="<?= e($email) ?>"
                                        autocomplete="off"
                                        aria-describedby="verify-email-help"
                                        aria-readonly="true"
                                        readonly
                                        tabindex="-1"
                                        required
                                    >
                                </div>
                                <div class="form-text" id="verify-email-help">
                                    <i class="bi bi-lock me-1" aria-hidden="true"></i>This address is locked to your verification request. Create a new account or log in to use a different address.
                                </div>
                            </div>

                            <div>
                                <label class="form-label" for="verify-otp">6-digit verification code</label>
                                <input
                                    class="form-control form-control-lg bb-otp-input text-center"
                                    type="text"
                                    id="verify-otp"
                                    name="otp_code"
                                    inputmode="numeric"
                                    pattern="[0-9]{6}"
                                    maxlength="6"
                                    autocomplete="one-time-code"
                                    placeholder="000000"
                                    aria-describedby="verify-otp-help"
                                    required
                                >
                                <div class="form-text" id="verify-otp-help">Check your inbox and spam folder. Each code works once and allows 5 attempts.</div>
                            </div>

                            <button class="btn btn-danger btn-lg" type="submit" name="action" value="verify">
                                <i class="bi bi-shield-check me-1"></i>Verify email
                            </button>

                            <button class="btn btn-outline-secondary" type="submit" name="action" value="resend" formnovalidate>
                                <i class="bi bi-arrow-repeat me-1"></i>Send a new code
                            </button>
                        </form>

                        <div class="d-flex align-items-center gap-3 my-4">
                            <hr class="flex-grow-1">
                            <span class="small text-secondary">or</span>
                            <hr class="flex-grow-1">
                        </div>

                        <a class="btn btn-outline-dark w-100" href="login.php">Back to log in</a>

                        <p class="text-center text-secondary small mt-4 mb-0">
                            Need a different account? <a class="fw-semibold text-danger" href="signup.php">Create a new account</a>
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 col-xl-5 d-none d-lg-block">
                <div class="ps-xl-4">
                    <span class="bb-eyebrow text-danger">SAFE ACCOUNTS</span>
                    <h2 class="display-6 fw-bold lh-sm">Confirm it is really you.</h2>
                    <p class="text-secondary lead">One-time codes protect your account, password resets, bids, orders, and seller payouts from misuse.</p>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-shield-check"></i></span>
                        <div><strong class="d-block">Time-limited one-time code</strong><span class="small text-secondary">Codes expire after <?= $otpTtlMinutes ?> minutes, are single-use, and lock after too many wrong attempts.</span></div>
                    </div>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-envelope-check"></i></span>
                        <div><strong class="d-block">Verified contact address</strong><span class="small text-secondary">Order updates and password reset codes go only to your confirmed email.</span></div>
                    </div>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-clock-history"></i></span>
                        <div><strong class="d-block">Resend protection</strong><span class="small text-secondary">A short cooldown and hourly limits stop email flooding and code spam.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
