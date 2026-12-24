<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_guest();

$pdo = db();
$error = '';
$name = '';
$email = '';
$phone = '';
$role = 'both';
$acceptedTerms = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name = trim((string) ($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['password_confirm'] ?? '');
    $role = (string) ($_POST['role'] ?? 'both');
    $acceptedTerms = isset($_POST['accept_terms']);

    if ($name === '' || mb_strlen($name) > 120) {
        $error = 'Enter a name up to 120 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (mb_strlen($email) > 190) {
        $error = 'That email address is too long.';
    } elseif ($phone !== '' && mb_strlen($phone) > 30) {
        $error = 'Enter a phone number up to 30 characters.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif (!hash_equals($password, $confirmPassword)) {
        $error = 'The two passwords do not match.';
    } elseif (!in_array($role, ['buyer', 'seller', 'both'], true)) {
        $error = 'Choose a valid account type.';
    } elseif (!$acceptedTerms) {
        $error = 'Please accept the terms and privacy policy to create an account.';
    } else {
        try {
            $statement = $pdo->prepare(
                'INSERT INTO bb_users (full_name, email, phone, password_hash, role)
                 VALUES (:full_name, :email, :phone, :password_hash, :role)'
            );
            $statement->execute([
                'full_name'     => $name,
                'email'         => $email,
                'phone'         => $phone !== '' ? $phone : null,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role'          => $role,
            ]);

            flash('Account created. Log in to start using the marketplace.');
            redirect('login.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'That email is already registered.';
            } else {
                error_log('Signup failed: ' . $exception->getMessage());
                $error = 'Could not create your account. Please try again.';
            }
        }
    }
}

$pageTitle = 'Create account';
$pageDescription = 'Create a free account to buy, bid, or sell motorcycles with inspection-first delivery.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-auth-shell flex-grow-1 py-5">
    <div class="container">
        <div class="row justify-content-center align-items-center g-4 g-xl-5">
            <div class="col-md-8 col-lg-6 col-xl-5 order-lg-2">
                <div class="card bb-card bb-auth-card border-0">
                    <div class="card-body p-4 p-lg-5">
                        <a class="d-inline-flex align-items-center text-decoration-none mb-4 bb-auth-logo" href="index.php" aria-label="Marketplace home">
                            <span class="bb-logo-wrap"><img src="assets/images/logo.png" alt="" width="165" height="65" class="bb-logo"></span>
                        </a>

                        <span class="bb-eyebrow text-danger">JOIN THE MARKETPLACE</span>
                        <h1 class="h3 fw-bold mb-1">Create your account</h1>
                        <p class="text-secondary mb-4">It is free to join. Start buying, bidding, or selling in minutes.</p>

                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger" role="alert">
                                <i class="bi bi-exclamation-octagon me-1"></i><?= e($error) ?>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="signup.php" class="vstack gap-3">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                            <div>
                                <label class="form-label" for="signup-name">Full name</label>
                                <input
                                    class="form-control"
                                    id="signup-name"
                                    name="full_name"
                                    maxlength="120"
                                    autocomplete="name"
                                    required
                                    value="<?= e($name) ?>"
                                >
                            </div>

                            <div>
                                <label class="form-label" for="signup-email">Email address</label>
                                <input
                                    class="form-control"
                                    type="email"
                                    id="signup-email"
                                    name="email"
                                    autocomplete="email"
                                    required
                                    value="<?= e($email) ?>"
                                >
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="signup-phone">Phone <span class="text-secondary fw-normal">(optional)</span></label>
                                    <input class="form-control" id="signup-phone" name="phone" maxlength="30" autocomplete="tel" value="<?= e($phone) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="signup-role">Account type</label>
                                    <select class="form-select" id="signup-role" name="role">
                                        <option value="both" <?= $role === 'both' ? 'selected' : '' ?>>Buy and sell</option>
                                        <option value="buyer" <?= $role === 'buyer' ? 'selected' : '' ?>>Buyer</option>
                                        <option value="seller" <?= $role === 'seller' ? 'selected' : '' ?>>Seller</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="form-label" for="signup-password">Password</label>
                                <div class="input-group">
                                    <input
                                        class="form-control"
                                        type="password"
                                        id="signup-password"
                                        name="password"
                                        minlength="8"
                                        autocomplete="new-password"
                                        required
                                    >
                                    <button class="btn btn-outline-secondary bb-password-toggle" type="button" data-toggle-password="#signup-password" aria-label="Show password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                                <div class="form-text">Use at least 8 characters. A mix of letters, numbers, and symbols is stronger.</div>
                                <div class="bb-password-strength" data-password-strength="#signup-password"></div>
                            </div>

                            <div>
                                <label class="form-label" for="signup-password-confirm">Confirm password</label>
                                <div class="input-group">
                                    <input
                                        class="form-control"
                                        type="password"
                                        id="signup-password-confirm"
                                        name="password_confirm"
                                        minlength="8"
                                        autocomplete="new-password"
                                        data-match-password="#signup-password"
                                        required
                                    >
                                    <button class="btn btn-outline-secondary bb-password-toggle" type="button" data-toggle-password="#signup-password-confirm" aria-label="Show password">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="signup-terms" name="accept_terms" value="1" <?= $acceptedTerms ? 'checked' : '' ?> required>
                                <label class="form-check-label small" for="signup-terms">
                                    I agree to the <a href="terms-conditions.php" target="_blank" rel="noopener">terms &amp; conditions</a>
                                    and <a href="privacy-policy.php" target="_blank" rel="noopener">privacy policy</a>.
                                </label>
                            </div>

                            <button class="btn btn-danger btn-lg" type="submit">Create account</button>
                        </form>

                        <div class="d-flex align-items-center gap-3 my-4">
                            <hr class="flex-grow-1">
                            <span class="small text-secondary">or</span>
                            <hr class="flex-grow-1">
                        </div>
                        <?php if (google_auth_enabled()): ?>
                            <form method="post" action="<?= e(app_route_url('auth/google')) ?>" class="vstack gap-2">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="flow" value="signup">
                                <label class="form-check small">
                                    <input class="form-check-input" type="checkbox" name="accept_terms" value="1" required>
                                    <span class="form-check-label">
                                        I agree to the <a href="terms-conditions.php" target="_blank" rel="noopener">terms &amp; conditions</a>
                                        and <a href="privacy-policy.php" target="_blank" rel="noopener">privacy policy</a>.
                                    </span>
                                </label>
                                <button class="btn btn-outline-dark w-100" type="submit">
                                    <i class="bi bi-google me-2"></i>Sign up with Google
                                </button>
                            </form>
                        <?php else: ?>
                            <button class="btn btn-outline-secondary w-100" type="button" disabled title="Google OAuth credentials are not configured">
                                <i class="bi bi-google me-2"></i>Google sign-in is not configured
                            </button>
                        <?php endif; ?>

                        <p class="text-center text-secondary small mt-4 mb-0">
                            Already registered? <a class="fw-semibold text-danger" href="login.php">Log in</a>
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 col-xl-5 order-lg-1 d-none d-lg-block">
                <div class="pe-xl-4">
                    <span class="bb-eyebrow text-danger">BUY, SELL, BID, RIDE</span>
                    <h2 class="display-6 fw-bold lh-sm">One account for the whole marketplace.</h2>
                    <p class="text-secondary lead">Choose how you want to start. You can switch on buyer or seller tools later.</p>

                    <div class="mt-4">
                        <div class="bb-auth-benefit">
                            <span class="bb-trust-icon"><i class="bi bi-bag-check"></i></span>
                            <div><strong class="d-block">Buy with confidence</strong><span class="small text-secondary">Reserve with a refundable advance and pay the balance only after inspection.</span></div>
                        </div>
                        <div class="bb-auth-benefit">
                            <span class="bb-trust-icon"><i class="bi bi-hammer"></i></span>
                            <div><strong class="d-block">Bid in live auctions</strong><span class="small text-secondary">Every bid is timestamped. The highest bid when the clock runs out wins.</span></div>
                        </div>
                        <div class="bb-auth-benefit">
                            <span class="bb-trust-icon"><i class="bi bi-shop"></i></span>
                            <div><strong class="d-block">Sell with clear terms</strong><span class="small text-secondary">Track listings, orders, commission, and payouts from one dashboard.</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
