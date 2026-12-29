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
    'full_name'          => (string) $user['full_name'],
    'phone'              => (string) ($user['phone'] ?? ''),
    'cnic'               => (string) ($user['cnic'] ?? ''),
    'business_name'      => (string) ($user['business_name'] ?? ''),
    'business_address'   => (string) ($user['business_address'] ?? ''),
    'city'               => (string) ($user['city'] ?? ''),
    'seller_bio'         => (string) ($user['seller_bio'] ?? ''),
    'bank_name'          => (string) ($user['bank_name'] ?? ''),
    'bank_account_title' => (string) ($user['bank_account_title'] ?? ''),
    'bank_account_number'=> (string) ($user['bank_account_number'] ?? ''),
];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach (array_keys($form) as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    $form['full_name'] = normalize_single_line($form['full_name']);
    $form['phone'] = normalize_phone($form['phone']);
    $form['cnic'] = normalize_cnic_digits($form['cnic']);
    $form['business_name'] = normalize_single_line($form['business_name']);
    $form['business_address'] = normalize_single_line($form['business_address']);
    $form['city'] = normalize_single_line($form['city']);
    $form['bank_name'] = normalize_single_line($form['bank_name']);
    $form['bank_account_title'] = normalize_single_line($form['bank_account_title']);
    $form['bank_account_number'] = normalize_bank_account($form['bank_account_number']);

    $cnicDigits = $form['cnic'];
    $submitVerification = isset($_POST['submit_verification']);
    $bankFieldsFilled = $form['bank_name'] !== '' || $form['bank_account_title'] !== '' || $form['bank_account_number'] !== '';
    $bankFieldsComplete = $form['bank_name'] !== '' && $form['bank_account_title'] !== '' && $form['bank_account_number'] !== '';

    if (!valid_person_name($form['full_name'], 2, 120)) {
        $error = 'Enter your full name using letters, spaces, hyphens, or apostrophes (up to 120 characters).';
    } elseif (!valid_phone_number($form['phone'])) {
        $error = 'Enter a valid phone number (7–15 digits), or leave it blank.';
    } elseif ($form['cnic'] !== '' && !valid_cnic($form['cnic'])) {
        $error = 'Enter a CNIC with 13 digits, for example 34101-1234567-1.';
    } elseif ($form['business_name'] !== '' && !valid_business_name($form['business_name'])) {
        $error = 'Enter a valid business name up to 150 characters.';
    } elseif ($form['business_address'] !== '' && (mb_strlen($form['business_address']) < 5 || mb_strlen($form['business_address']) > 255 || !valid_multiline_text($form['business_address'], 255))) {
        $error = 'Enter a valid business address between 5 and 255 characters.';
    } elseif ($form['city'] !== '' && !valid_place_name($form['city'], 2, 100)) {
        $error = 'Enter a valid city name up to 100 characters.';
    } elseif (!valid_multiline_text($form['seller_bio'], 2000)) {
        $error = 'Your about section must be 2000 characters or fewer without control characters.';
    } elseif ($form['bank_name'] !== '' && !valid_bank_name($form['bank_name'])) {
        $error = 'Enter a valid bank name up to 150 characters.';
    } elseif ($form['bank_account_title'] !== '' && !valid_bank_account_title($form['bank_account_title'])) {
        $error = 'Enter the bank account title exactly as it appears on the account (letters, spaces, hyphens, or apostrophes).';
    } elseif ($form['bank_account_number'] !== '' && !valid_bank_account_number($form['bank_account_number'])) {
        $error = 'Enter a valid bank account number or Pakistani IBAN (PK00XXXX0000000000000000).';
    } elseif ($bankFieldsFilled && !$bankFieldsComplete) {
        $error = 'Enter the bank name, account title, and account number together.';
    } elseif ($submitVerification && (
        $form['phone'] === ''
        || $cnicDigits === ''
        || $form['business_address'] === ''
        || $form['city'] === ''
        || !$bankFieldsComplete
    )) {
        $error = 'Phone, CNIC, business address, city, and complete bank details are required to request verification.';
    }

    if ($error === '') {
        $verificationStatus = (string) $user['verification_status'];
        $note = $user['verification_note'];

        if ($submitVerification && $verificationStatus !== 'verified') {
            $verificationStatus = 'pending';
            $note = null;
        }

        $existingBank = [
            'bank_name'           => (string) ($user['bank_name'] ?? ''),
            'bank_account_title'  => (string) ($user['bank_account_title'] ?? ''),
            'bank_account_number' => (string) ($user['bank_account_number'] ?? ''),
        ];
        $submittedBank = [
            'bank_name'           => $form['bank_name'],
            'bank_account_title'  => $form['bank_account_title'],
            'bank_account_number' => $form['bank_account_number'],
        ];
        $bankChanged = $existingBank !== $submittedBank;
        $existingBankStatus = (string) ($user['bank_verification_status'] ?? 'unverified');

        if (!$bankFieldsComplete) {
            $bankStatus = 'unverified';
        } elseif ($bankChanged) {
            $bankStatus = 'pending';
        } elseif (in_array($existingBankStatus, ['unverified', 'pending', 'verified', 'rejected'], true)) {
            $bankStatus = $existingBankStatus;
        } else {
            $bankStatus = 'pending';
        }

        $bankVerifiedAt = (!$bankChanged && $bankStatus === 'verified')
            ? ($user['bank_verified_at'] ?? null)
            : null;
        $bankVerificationNote = !$bankChanged ? ($user['bank_verification_note'] ?? null) : null;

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
                     bank_name = :bank_name,
                     bank_account_title = :bank_account_title,
                     bank_account_number = :bank_account_number,
                     bank_verification_status = :bank_verification_status,
                     bank_verified_at = :bank_verified_at,
                     bank_verification_note = :bank_verification_note,
                     verification_status = :verification_status,
                     verification_note = :verification_note
                 WHERE id = :id'
            );
            $update->execute([
                'full_name'               => $form['full_name'],
                'phone'                   => $form['phone'] !== '' ? $form['phone'] : null,
                'cnic'                    => $cnicDigits !== '' ? $cnicDigits : null,
                'business_name'           => $form['business_name'] !== '' ? $form['business_name'] : null,
                'business_address'        => $form['business_address'] !== '' ? $form['business_address'] : null,
                'city'                    => $form['city'] !== '' ? $form['city'] : null,
                'seller_bio'              => $form['seller_bio'] !== '' ? $form['seller_bio'] : null,
                'bank_name'               => $form['bank_name'] !== '' ? $form['bank_name'] : null,
                'bank_account_title'      => $form['bank_account_title'] !== '' ? $form['bank_account_title'] : null,
                'bank_account_number'     => $form['bank_account_number'] !== '' ? $form['bank_account_number'] : null,
                'bank_verification_status'=> $bankStatus,
                'bank_verified_at'        => $bankVerifiedAt,
                'bank_verification_note'  => $bankVerificationNote,
                'verification_status'     => $verificationStatus,
                'verification_note'       => $note,
                'id'                      => $userId,
            ]);

            refresh_session_user();

            if ($submitVerification && $verificationStatus === 'pending') {
                notify_admins(
                    'Seller verification request',
                    $form['full_name'] . ' submitted seller verification and bank details. Review the profile, bank account, and approve or reject the request.',
                    'warning',
                    'admin-seller.php?id=' . $userId
                );
                flash('Your profile and bank details were saved and sent to the admin team for verification.');
            } elseif ($bankChanged && $bankFieldsComplete) {
                notify_admins(
                    'Seller bank details updated',
                    $form['full_name'] . ' updated bank account details. Verify the account before releasing payouts.',
                    'info',
                    'admin-seller.php?id=' . $userId
                );
                flash('Your seller profile was updated. Your new bank details are awaiting admin verification.');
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
                                <?php if (!empty($user['bank_verification_note'])): ?>
                                    <div class="alert alert-secondary">
                                        <strong><i class="bi bi-bank me-1"></i>Bank review note:</strong>
                                        <?= nl2br(e($user['bank_verification_note'])) ?>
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

                                    <div class="col-12">
                                        <hr class="my-2">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                            <div>
                                                <h3 class="h6 mb-0"><i class="bi bi-bank me-1"></i>Seller bank account for payouts</h3>
                                                <p class="small text-secondary mb-0">Payouts are released to this account after the buyer's balance payment is verified. Changing these details requires admin re-verification.</p>
                                            </div>
                                            <?= status_badge($user['bank_verification_status'] ?? 'unverified', bank_verification_label($user['bank_verification_status'] ?? 'unverified')) ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="bank_name">Bank name</label>
                                        <input class="form-control" id="bank_name" name="bank_name" maxlength="150" value="<?= e($form['bank_name']) ?>" placeholder="e.g. Meezan Bank" autocomplete="off">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="bank_account_title">Account title</label>
                                        <input class="form-control" id="bank_account_title" name="bank_account_title" maxlength="150" value="<?= e($form['bank_account_title']) ?>" placeholder="Exactly as printed on the account" autocomplete="off">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label" for="bank_account_number">Account number / IBAN</label>
                                        <input class="form-control" id="bank_account_number" name="bank_account_number" maxlength="34" value="<?= e($form['bank_account_number']) ?>" placeholder="PK00XXXX0000000000000000" autocomplete="off" spellcheck="false">
                                        <div class="form-text">Only the last four characters of a verified account are shown to admins in summaries.</div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Current verified status</label>
                                        <div class="form-control-plaintext small">
                                            <?= e(bank_verification_label($user['bank_verification_status'] ?? 'unverified')) ?>
                                            <?php if (!empty($user['bank_verified_at'])): ?>
                                                <span class="d-block text-secondary">since <?= e(format_datetime($user['bank_verified_at'])) ?></span>
                                            <?php endif; ?>
                                        </div>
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
                                    <dt class="col-5 text-secondary fw-normal">Bank</dt>
                                    <dd class="col-7 text-end"><?= status_badge($user['bank_verification_status'] ?? 'unverified', bank_verification_label($user['bank_verification_status'] ?? 'unverified')) ?></dd>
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
