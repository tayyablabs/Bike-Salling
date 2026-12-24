<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_seller();

$pdo = db();
$userId = (int) current_user_id();

$statement = $pdo->prepare('SELECT * FROM bb_users WHERE id = :id LIMIT 1');
$statement->execute(['id' => $userId]);
$user = $statement->fetch();

if (!$user) {
    logout_user();
    redirect('login.php');
}

$form = [
    'full_name'        => (string) $user['full_name'],
    'phone'            => (string) ($user['phone'] ?? ''),
    'cnic'             => (string) ($user['cnic'] ?? ''),
    'business_name'    => (string) ($user['business_name'] ?? ''),
    'business_address' => (string) ($user['business_address'] ?? ''),
    'city'             => (string) ($user['city'] ?? ''),
    'seller_bio'       => (string) ($user['seller_bio'] ?? ''),
];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach (array_keys($form) as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    $cnicDigits = preg_replace('/\D+/', '', $form['cnic']) ?? '';
    $submitVerification = isset($_POST['submit_verification']);

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) > 120) {
        $error = 'Enter your full name up to 120 characters.';
    } elseif ($form['phone'] !== '' && mb_strlen($form['phone']) > 30) {
        $error = 'Enter a phone number up to 30 characters.';
    } elseif ($form['cnic'] !== '' && strlen($cnicDigits) !== 13) {
        $error = 'Enter a CNIC with 13 digits, for example 34101-1234567-1.';
    } elseif ($form['business_name'] !== '' && mb_strlen($form['business_name']) > 150) {
        $error = 'Business name must be 150 characters or fewer.';
    } elseif ($form['business_address'] !== '' && mb_strlen($form['business_address']) > 255) {
        $error = 'Business address must be 255 characters or fewer.';
    } elseif ($form['city'] !== '' && mb_strlen($form['city']) > 100) {
        $error = 'City must be 100 characters or fewer.';
    } elseif (mb_strlen($form['seller_bio']) > 2000) {
        $error = 'Your about section must be 2000 characters or fewer.';
    } elseif ($submitVerification && ($form['phone'] === '' || $cnicDigits === '' || $form['business_address'] === '' || $form['city'] === '')) {
        $error = 'Phone, CNIC, business address, and city are required to request verification.';
    }

    if ($error === '') {
        $verificationStatus = (string) $user['verification_status'];
        $note = $user['verification_note'];

        if ($submitVerification && $verificationStatus !== 'verified') {
            $verificationStatus = 'pending';
            $note = null;
        }

        try {
            $update = $pdo->prepare(
                'UPDATE bb_users
                 SET full_name = :full_name,
                     phone = :phone,
                     cnic = :cnic,
                     business_name = :business_name,
                     business_address = :business_address,
                     city = :city,
                     seller_bio = :seller_bio,
                     verification_status = :verification_status,
                     verification_note = :verification_note
                 WHERE id = :id'
            );
            $update->execute([
                'full_name'           => $form['full_name'],
                'phone'               => $form['phone'] !== '' ? $form['phone'] : null,
                'cnic'                => $cnicDigits !== '' ? $cnicDigits : null,
                'business_name'       => $form['business_name'] !== '' ? $form['business_name'] : null,
                'business_address'    => $form['business_address'] !== '' ? $form['business_address'] : null,
                'city'                => $form['city'] !== '' ? $form['city'] : null,
                'seller_bio'          => $form['seller_bio'] !== '' ? $form['seller_bio'] : null,
                'verification_status' => $verificationStatus,
                'verification_note'   => $note,
                'id'                  => $userId,
            ]);

            refresh_session_user();

            if ($submitVerification && $verificationStatus === 'pending') {
                notify_admins(
                    'Seller verification request',
                    $form['full_name'] . ' submitted seller verification details. Review the profile and approve or reject the request.',
                    'warning',
                    'admin-seller.php?id=' . $userId
                );
                flash('Your profile was saved and sent to the admin team for verification.');
            } else {
                flash('Your seller profile was updated.');
            }

            redirect('seller.php?tab=profile');
        } catch (Throwable $exception) {
            error_log('Seller profile update failed: ' . $exception->getMessage());
            $error = 'Your profile could not be saved. Please try again.';
        }
    }
}

$pageTitle = 'Seller profile';
$pageDescription = 'Update your seller profile and request account verification.';

$dashboardNav = [
    ['label' => 'Overview', 'icon' => 'speedometer2', 'href' => 'seller.php?tab=overview'],
    ['label' => 'My listings', 'icon' => 'bicycle', 'href' => 'seller.php?tab=listings'],
    ['label' => 'Orders & payouts', 'icon' => 'receipt', 'href' => 'seller.php?tab=orders'],
    ['label' => 'Profits & agreements', 'icon' => 'cash-stack', 'href' => 'seller.php?tab=finance'],
    ['label' => 'Feedback', 'icon' => 'star', 'href' => 'seller.php?tab=feedback'],
    ['label' => 'Verification', 'icon' => 'patch-check', 'href' => 'seller.php?tab=profile', 'active' => true],
    ['divider' => true],
    ['label' => 'Notifications', 'icon' => 'bell', 'href' => 'notifications.php', 'badge' => unread_notification_count($userId) ?: null],
    ['label' => 'Sell a bike', 'icon' => 'plus-circle', 'href' => 'sell.php'],
    ['label' => 'Storefront', 'icon' => 'shop', 'href' => 'index.php'],
];

$dashboardTitle = 'Seller workspace';
$dashboardSubtitle = 'Keep your identity and shop details current.';
$dashboardUser = [
    'name'         => (string) $user['full_name'],
    'role'         => 'Seller account',
    'verification' => (string) $user['verification_status'],
];

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell">
    <div class="container py-4">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
            <div>
                <span class="bb-eyebrow text-danger">SELLER PROFILE</span>
                <h1 class="fw-bold mb-1">Verification &amp; shop details</h1>
                <p class="text-secondary mb-0">Verified sellers earn more trust and can take part in full marketplace features.</p>
            </div>
            <a class="btn btn-outline-dark" href="seller.php?tab=profile"><i class="bi bi-arrow-left me-1"></i>Back to dashboard</a>
        </div>

        <div class="row g-4">
            <?php require VIEW_PATH . '/dashboard-sidebar.php'; ?>

            <div class="col-lg-9 col-xl-10">
                <div class="row g-4">
                    <div class="col-xl-8">
                        <div class="card bb-card border-0">
                            <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <h2 class="h5 mb-0">Profile details</h2>
                                <?= verification_badge($user['verification_status']) ?>
                            </div>
                            <div class="card-body">
                                <?php if ($error !== ''): ?>
                                    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                                <?php endif; ?>

                                <?php if (!empty($user['verification_note'])): ?>
                                    <div class="alert alert-info">
                                        <strong><i class="bi bi-info-circle me-1"></i>Admin note:</strong>
                                        <?= nl2br(e($user['verification_note'])) ?>
                                    </div>
                                <?php endif; ?>

                                <form method="post" action="seller-profile.php" class="row g-3">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                                    <div class="col-md-6">
                                        <label class="form-label" for="full_name">Full name</label>
                                        <input class="form-control" id="full_name" name="full_name" maxlength="120" required value="<?= e($form['full_name']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="phone">Phone number</label>
                                        <input class="form-control" id="phone" name="phone" maxlength="30" value="<?= e($form['phone']) ?>" placeholder="+92 300 1234567">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="cnic">CNIC</label>
                                        <input class="form-control" id="cnic" name="cnic" maxlength="20" value="<?= e(format_cnic($form['cnic'])) ?>" placeholder="34101-1234567-1" inputmode="numeric" data-cnic-format>
                                        <div class="form-text">Your CNIC is only used by the admin team for verification.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="city">City</label>
                                        <input class="form-control" id="city" name="city" maxlength="100" value="<?= e($form['city']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="business_name">Business / shop name</label>
                                        <input class="form-control" id="business_name" name="business_name" maxlength="150" value="<?= e($form['business_name']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="business_address">Business address</label>
                                        <input class="form-control" id="business_address" name="business_address" maxlength="255" value="<?= e($form['business_address']) ?>">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="seller_bio">About your shop</label>
                                        <textarea class="form-control" id="seller_bio" name="seller_bio" rows="4" maxlength="2000" placeholder="Tell buyers what you sell, how you inspect bikes, and where you are located."><?= e($form['seller_bio']) ?></textarea>
                                    </div>

                                    <div class="col-12 d-flex flex-column flex-sm-row gap-2 pt-2">
                                        <button class="btn btn-dark" type="submit">Save profile</button>
                                        <?php if ($user['verification_status'] !== 'verified'): ?>
                                            <button class="btn btn-danger" type="submit" name="submit_verification" value="1">
                                                <i class="bi bi-patch-check me-1"></i>Submit for verification
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($user['verification_status'] === 'pending'): ?>
                                        <div class="col-12">
                                            <div class="alert alert-warning mb-0 mt-2">
                                                <i class="bi bi-hourglass-split me-1"></i>
                                                Your details are waiting for admin review. You can still update them below.
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-4">
                        <div class="card bb-card border-0 mb-4">
                            <div class="card-body">
                                <h2 class="h5">Why verify?</h2>
                                <ul class="list-unstyled small text-secondary mb-0">
                                    <li class="mb-2"><i class="bi bi-check2-circle text-success me-2"></i>A verified badge on your listings.</li>
                                    <li class="mb-2"><i class="bi bi-check2-circle text-success me-2"></i>More trust from buyers and faster sales.</li>
                                    <li class="mb-2"><i class="bi bi-check2-circle text-success me-2"></i>Eligibility for auctions and priority support.</li>
                                    <li><i class="bi bi-check2-circle text-success me-2"></i>Clear commission and payout records.</li>
                                </ul>
                            </div>
                        </div>

                        <div class="card bb-card border-0">
                            <div class="card-body">
                                <h2 class="h5">Account</h2>
                                <dl class="row small mb-0">
                                    <dt class="col-5 text-secondary fw-normal">Email</dt>
                                    <dd class="col-7 text-end text-break"><?= e($user['email']) ?></dd>
                                    <dt class="col-5 text-secondary fw-normal">Verification</dt>
                                    <dd class="col-7 text-end"><?= verification_badge($user['verification_status']) ?></dd>
                                    <dt class="col-5 text-secondary fw-normal">Trust</dt>
                                    <dd class="col-7 text-end"><?= trust_badge($user['trust_status']) ?></dd>
                                    <dt class="col-5 text-secondary fw-normal">Joined</dt>
                                    <dd class="col-7 text-end"><?= e(format_datetime($user['created_at'])) ?></dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require VIEW_PATH . '/footer.php'; ?>
