<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_guest();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['change'])) {
    auth_email_unlock('password_reset');
    redirect('forgot-password.php');
}

$email = strtolower(trim((string) ($_GET['email'] ?? '')));
$notice = '';
$error = '';
$otpTtlMinutes = (int) ceil(otp_ttl_seconds() / 60);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if (!valid_email_address($email)) {
        $error = 'Enter a valid email address.';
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

                    if ($limitError === null) {
                        $sent = send_password_reset_email(
                            (int) $user['id'],
                            (string) $user['email'],
                            (string) $user['full_name']
                        );

                        if (!$sent) {
                            $error = 'We could not send the password reset email right now. Please try again later or contact support.';
                        }
                    }
                    // If the account is within cooldown, still show the generic
                    // response so account existence is not revealed.
                }

                if ($error === '') {
                    // Bind the OTP/reset screen to this address in the session.
                    // The following form is read-only and never trusts POST email.
                    auth_email_lock('password_reset', $email);
                    flash('If an account exists for that email address, we sent a 6-digit reset code and a one-time reset link. Check your inbox and spam folder.');
                    redirect('reset-password.php');
                }
            }
        } catch (Throwable $exception) {
            error_log('Password reset request failed: ' . $exception->getMessage());
            $error = 'We could not process that request right now. Please try again later.';
        }
    }
}

$pageTitle = 'Forgot password';
$pageDescription = 'Request a password reset link for your Bike Bazaar account.';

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
                        <h1 class="h3 fw-bold mb-1">Forgot your password?</h1>
                        <p class="text-secondary mb-4">Enter your account email and we will send a 6-digit verification code and a one-time reset link.</p>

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

                        <form method="post" action="forgot-password.php" class="vstack gap-3">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                            <div>
                                <label class="form-label" for="forgot-email">Email address</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text bg-white text-secondary"><i class="bi bi-envelope"></i></span>
                                    <input
                                        class="form-control"
                                        type="email"
                                        id="forgot-email"
                                        name="email"
                                        value="<?= e($email) ?>"
                                        autocomplete="email"
                                        required
                                        autofocus
                                    >
                                </div>
                            </div>

                            <button class="btn btn-danger btn-lg mt-1" type="submit">Send reset code</button>
                        </form>

                        <p class="text-center text-secondary small mt-3 mb-0">
                            Already have a reset link or code? Use the link from your email, or submit your email above to request a fresh one.
                        </p>

                        <div class="d-flex align-items-center gap-3 my-4">
                            <hr class="flex-grow-1">
                            <span class="small text-secondary">Remembered it?</span>
                            <hr class="flex-grow-1">
                        </div>

                        <a class="btn btn-outline-dark w-100" href="login.php">Back to log in</a>

                        <p class="text-center text-secondary small mt-4 mb-0">
                            New here? <a class="fw-semibold text-danger" href="signup.php">Create an account</a>
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 col-xl-5 d-none d-lg-block">
                <div class="ps-xl-4">
                    <span class="bb-eyebrow text-danger">SECURE RECOVERY</span>
                    <h2 class="display-6 fw-bold lh-sm">Get back to your garage safely.</h2>
                    <p class="text-secondary lead">Codes are single-use and expire after <?= $otpTtlMinutes ?> minutes. Reset links expire after one hour. We never email your current password.</p>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-key"></i></span>
                        <div><strong class="d-block">One-time code or link</strong><span class="small text-secondary">Once you set a new password, every code and link for that request stops working immediately.</span></div>
                    </div>
                    <div class="bb-auth-benefit">
                        <span class="bb-trust-icon"><i class="bi bi-shield-lock"></i></span>
                        <div><strong class="d-block">Protected by your email</strong><span class="small text-secondary">Only someone with access to your inbox can complete the reset.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
