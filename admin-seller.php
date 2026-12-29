<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_admin();
settle_expired_auctions();

$pdo = db();
$adminId = (int) current_user_id();
$sellerId = (int) ($_GET['id'] ?? $_POST['seller_id'] ?? 0);

$statement = $pdo->prepare("SELECT * FROM bb_users WHERE id = :id AND role IN ('seller', 'both') LIMIT 1");
$statement->execute(['id' => $sellerId]);
$seller = $statement->fetch();

if (!$seller) {
    flash('That seller could not be found.', 'error');
    redirect('admin.php?tab=sellers');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'profile_save') {
            $fullName = normalize_single_line((string) ($_POST['full_name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
            $cnic = normalize_cnic_digits((string) ($_POST['cnic'] ?? ''));
            $businessName = normalize_single_line((string) ($_POST['business_name'] ?? ''));
            $businessAddress = normalize_single_line((string) ($_POST['business_address'] ?? ''));
            $city = normalize_single_line((string) ($_POST['city'] ?? ''));
            $bio = trim((string) ($_POST['seller_bio'] ?? ''));

            if (!valid_person_name($fullName, 2, 120)) {
                throw new RuntimeException('Enter the seller name using letters, spaces, hyphens, or apostrophes (up to 120 characters).');
            }

            if (!valid_email_address($email)) {
                throw new RuntimeException('Enter a valid email address.');
            }

            if (!valid_phone_number($phone)) {
                throw new RuntimeException('Enter a valid phone number (7–15 digits), or leave it blank.');
            }

            if ($cnic !== '' && !valid_cnic($cnic)) {
                throw new RuntimeException('CNIC must contain 13 digits.');
            }

            if ($businessName !== '' && !valid_business_name($businessName)) {
                throw new RuntimeException('Enter a valid business name up to 150 characters.');
            }

            if ($businessAddress !== '' && (
                mb_strlen($businessAddress) < 5
                || mb_strlen($businessAddress) > 255
                || !valid_multiline_text($businessAddress, 255)
            )) {
                throw new RuntimeException('Enter a valid business address between 5 and 255 characters.');
            }

            if ($city !== '' && !valid_place_name($city, 2, 100)) {
                throw new RuntimeException('Enter a valid city name up to 100 characters.');
            }

            if (!valid_multiline_text($bio, 2000)) {
                throw new RuntimeException('The about field must be 2000 characters or fewer.');
            }

            $check = $pdo->prepare('SELECT COUNT(*) FROM bb_users WHERE email = :email AND id <> :id');
            $check->execute([
                'email' => $email,
                'id'    => $sellerId,
            ]);

            if ((int) $check->fetchColumn() > 0) {
                throw new RuntimeException('Another member already uses that email address.');
            }

            $update = $pdo->prepare(
                'UPDATE bb_users
                 SET full_name = :full_name, email = :email, phone = :phone, cnic = :cnic,
                     business_name = :business_name, business_address = :business_address,
                     city = :city, seller_bio = :seller_bio
                 WHERE id = :id'
            );
            $update->execute([
                'full_name'        => $fullName,
                'email'            => $email,
                'phone'            => $phone !== '' ? $phone : null,
                'cnic'             => $cnic !== '' ? $cnic : null,
                'business_name'    => $businessName !== '' ? $businessName : null,
                'business_address' => $businessAddress !== '' ? $businessAddress : null,
                'city'             => $city !== '' ? $city : null,
                'seller_bio'       => $bio !== '' ? $bio : null,
                'id'               => $sellerId,
            ]);

            log_admin_activity($adminId, 'seller_profile_update', 'user', $sellerId, $fullName);
            flash('Seller profile updated.');
        } elseif ($action === 'verification') {
            $verification = (string) ($_POST['verification_status'] ?? '');
            $note = trim((string) ($_POST['verification_note'] ?? ''));

            if (!in_array($verification, ['unverified', 'pending', 'verified', 'rejected'], true)) {
                throw new RuntimeException('Choose a valid verification status.');
            }

            if (!valid_multiline_text($note, 500)) {
                throw new RuntimeException('The verification note must be 500 characters or fewer without control characters.');
            }

            $update = $pdo->prepare(
                'UPDATE bb_users
                 SET verification_status = :verification, verified_at = :verified_at, verification_note = :note
                 WHERE id = :id'
            );
            $update->execute([
                'verification' => $verification,
                'verified_at'  => $verification === 'verified' ? date('Y-m-d H:i:s') : null,
                'note'         => $note !== '' ? $note : null,
                'id'           => $sellerId,
            ]);

            log_admin_activity($adminId, 'seller_verification', 'user', $sellerId, $seller['full_name'] . ' → ' . $verification);
            notify_user(
                $sellerId,
                $verification === 'verified' ? 'Seller account verified' : 'Verification status updated',
                $verification === 'verified'
                    ? 'Your seller account is verified. Your verified badge is now visible on listings.'
                    : 'Your verification status is now ' . verification_label($verification) . '.'
                        . ($note !== '' ? ' Admin note: ' . $note : ''),
                $verification === 'verified' ? 'success' : ($verification === 'rejected' ? 'warning' : 'info'),
                'seller.php?tab=profile'
            );
            flash('Verification updated to ' . verification_label($verification) . '.');
        } elseif ($action === 'bank_verification') {
            $bankStatus = (string) ($_POST['bank_verification_status'] ?? '');
            $bankNote = trim((string) ($_POST['bank_verification_note'] ?? ''));

            if (!in_array($bankStatus, ['unverified', 'pending', 'verified', 'rejected'], true)) {
                throw new RuntimeException('Choose a valid bank verification status.');
            }

            if (!valid_multiline_text($bankNote, 500)) {
                throw new RuntimeException('The bank review note must be 500 characters or fewer without control characters.');
            }

            $bankHolder = [
                'bank_name'                => $seller['bank_name'] ?? null,
                'bank_account_title'       => $seller['bank_account_title'] ?? null,
                'bank_account_number'      => $seller['bank_account_number'] ?? null,
                'bank_verification_status' => $bankStatus,
            ];

            if ($bankStatus === 'verified' && !seller_bank_ready($bankHolder)) {
                throw new RuntimeException('Complete bank name, account title, and valid account number are required before marking the bank verified.');
            }

            $update = $pdo->prepare(
                'UPDATE bb_users
                 SET bank_verification_status = :status,
                     bank_verified_at = :verified_at,
                     bank_verification_note = :note
                 WHERE id = :id'
            );
            $update->execute([
                'status'      => $bankStatus,
                'verified_at' => $bankStatus === 'verified' ? date('Y-m-d H:i:s') : null,
                'note'        => $bankNote !== '' ? $bankNote : null,
                'id'          => $sellerId,
            ]);

            log_admin_activity(
                $adminId,
                'seller_bank_verification',
                'user',
                $sellerId,
                $seller['full_name'] . ' · ' . bank_verification_label($bankStatus)
            );
            notify_user(
                $sellerId,
                $bankStatus === 'verified' ? 'Seller bank account verified' : 'Bank verification status updated',
                $bankStatus === 'verified'
                    ? 'Your bank account was verified by the admin team. Escrow payouts can now be released to this account.'
                    : 'Your bank verification status is now ' . bank_verification_label($bankStatus) . '.'
                        . ($bankNote !== '' ? ' Admin note: ' . $bankNote : ''),
                $bankStatus === 'verified' ? 'success' : ($bankStatus === 'rejected' ? 'warning' : 'info'),
                'seller.php?tab=profile'
            );
            flash('Bank verification set to ' . bank_verification_label($bankStatus) . '.');
        } elseif ($action === 'trust') {
            $trust = (string) ($_POST['trust_status'] ?? '');

            if (!in_array($trust, ['normal', 'watchlist', 'reported', 'blocked'], true)) {
                throw new RuntimeException('Choose a valid trust status.');
            }

            $update = $pdo->prepare('UPDATE bb_users SET trust_status = :trust WHERE id = :id');
            $update->execute([
                'trust' => $trust,
                'id'    => $sellerId,
            ]);

            log_admin_activity($adminId, 'seller_trust', 'user', $sellerId, $seller['full_name'] . ' → ' . $trust);
            notify_user(
                $sellerId,
                'Account trust status updated',
                'Your account trust status is now ' . humanize($trust) . '.',
                $trust === 'blocked' ? 'danger' : ($trust === 'normal' ? 'success' : 'warning')
            );
            flash('Trust status set to ' . humanize($trust) . '.');
        } elseif ($action === 'account_status') {
            $status = (string) ($_POST['status'] ?? '');

            if (!in_array($status, ['active', 'suspended'], true)) {
                throw new RuntimeException('Choose a valid account status.');
            }

            $update = $pdo->prepare('UPDATE bb_users SET status = :status WHERE id = :id');
            $update->execute([
                'status' => $status,
                'id'     => $sellerId,
            ]);

            log_admin_activity($adminId, 'seller_account_status', 'user', $sellerId, $seller['full_name'] . ' → ' . $status);
            notify_user(
                $sellerId,
                $status === 'suspended' ? 'Account suspended' : 'Account reactivated',
                $status === 'suspended'
                    ? 'Your seller account was suspended by the admin team.'
                    : 'Your seller account is active again.',
                $status === 'suspended' ? 'danger' : 'success'
            );
            flash('Seller account is now ' . $status . '.');
        } elseif ($action === 'agreement_save') {
            $title = normalize_single_line((string) ($_POST['title'] ?? ''));
            $terms = trim((string) ($_POST['terms'] ?? ''));
            $rate = filter_input(INPUT_POST, 'commission_rate', FILTER_VALIDATE_FLOAT);
            $status = (string) ($_POST['status'] ?? 'pending');
            $startsAt = trim((string) ($_POST['starts_at'] ?? ''));
            $endsAt = trim((string) ($_POST['ends_at'] ?? ''));

            if (!valid_short_text($title, 2, 180)) {
                throw new RuntimeException('Enter an agreement title up to 180 characters without control characters.');
            }

            if ($rate === false || $rate === null || $rate < 0 || $rate > 50) {
                throw new RuntimeException('Commission rate must be between 0% and 50%.');
            }

            if (!in_array($status, ['draft', 'pending', 'active', 'ended'], true)) {
                throw new RuntimeException('Choose a valid agreement status.');
            }

            if ($startsAt !== '' && !valid_iso_date($startsAt)) {
                throw new RuntimeException('Enter a valid start date.');
            }

            if ($endsAt !== '' && !valid_iso_date($endsAt)) {
                throw new RuntimeException('Enter a valid end date.');
            }

            if ($startsAt !== '' && $endsAt !== '' && $endsAt < $startsAt) {
                throw new RuntimeException('The end date must be after the start date.');
            }

            if (!valid_multiline_text($terms, 5000)) {
                throw new RuntimeException('Agreement terms must be 5000 characters or fewer without control characters.');
            }

            $pdo->beginTransaction();

            if ($status === 'active') {
                $endOthers = $pdo->prepare(
                    "UPDATE bb_seller_agreements SET status = 'ended'
                     WHERE seller_id = :seller_id AND status = 'active'"
                );
                $endOthers->execute(['seller_id' => $sellerId]);
            }

            $insert = $pdo->prepare(
                'INSERT INTO bb_seller_agreements
                    (seller_id, title, terms, commission_rate, status, starts_at, ends_at, created_by)
                 VALUES
                    (:seller_id, :title, :terms, :rate, :status, :starts_at, :ends_at, :created_by)'
            );
            $insert->execute([
                'seller_id'  => $sellerId,
                'title'      => $title,
                'terms'      => $terms !== '' ? $terms : null,
                'rate'       => $rate,
                'status'     => $status,
                'starts_at'  => $startsAt !== '' ? $startsAt : null,
                'ends_at'    => $endsAt !== '' ? $endsAt : null,
                'created_by' => $adminId,
            ]);
            $agreementId = (int) $pdo->lastInsertId();

            $pdo->commit();

            log_admin_activity($adminId, 'agreement_create', 'agreement', $agreementId, $seller['full_name'] . ' @ ' . format_percent((float) $rate));
            notify_user(
                $sellerId,
                'Seller agreement updated',
                'A new agreement “' . $title . '” is now ' . humanize($status)
                    . ' with a ' . format_percent((float) $rate) . ' commission rate.',
                $status === 'active' ? 'success' : 'info',
                'seller.php?tab=finance'
            );
            flash('Agreement saved.');
        } elseif ($action === 'payout_save') {
            $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
            $method = (string) ($_POST['method'] ?? 'bank_transfer');
            $reference = trim((string) ($_POST['reference_code'] ?? ''));
            $status = (string) ($_POST['status'] ?? 'pending');
            $note = trim((string) ($_POST['note'] ?? ''));

            if ($amount === false || $amount === null || $amount <= 0 || $amount > 100000000) {
                throw new RuntimeException('Enter a positive payout amount.');
            }

            if (!in_array($method, ['bank_transfer', 'jazzcash', 'easypaisa', 'cash', 'other'], true)) {
                throw new RuntimeException('Choose a valid payout method.');
            }

            if (!in_array($status, ['pending', 'paid', 'cancelled'], true)) {
                throw new RuntimeException('Choose a valid payout status.');
            }

            if ($status !== 'cancelled' && !seller_bank_ready($seller)) {
                throw new RuntimeException('Verify the seller bank details before recording a payout.');
            }

            if ($status === 'paid' && !escrow_valid_reference($reference, 4, 100)) {
                throw new RuntimeException('Enter the payout reference sent to the seller (4–100 characters).');
            }

            if ($reference !== '' && !escrow_valid_reference($reference, 3, 100)) {
                throw new RuntimeException('Enter a valid payout reference (3–100 characters).');
            }

            if (!valid_multiline_text($note, 500)) {
                throw new RuntimeException('The payout note must be 500 characters or fewer without control characters.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO bb_payouts
                    (seller_id, amount, commission_amount, method, reference_code, bank_name,
                     bank_account_title, bank_account_number, status, note, created_by, paid_at)
                 VALUES
                    (:seller_id, :amount, 0, :method, :reference, :bank_name,
                     :bank_account_title, :bank_account_number, :status, :note, :created_by, :paid_at)'
            );
            $insert->execute([
                'seller_id'           => $sellerId,
                'amount'              => round((float) $amount, 2),
                'method'              => $method,
                'reference'           => $reference !== '' ? $reference : null,
                'bank_name'           => $seller['bank_name'] ?? null,
                'bank_account_title'  => $seller['bank_account_title'] ?? null,
                'bank_account_number' => $seller['bank_account_number'] ?? null,
                'status'              => $status,
                'note'                => $note !== '' ? $note : null,
                'created_by'          => $adminId,
                'paid_at'             => $status === 'paid' ? date('Y-m-d H:i:s') : null,
            ]);
            $payoutId = (int) $pdo->lastInsertId();

            log_admin_activity($adminId, 'payout_create', 'payout', $payoutId, $seller['full_name'] . ' · ' . format_price($amount));
            notify_user(
                $sellerId,
                $status === 'paid' ? 'Payout sent' : 'Payout recorded',
                'A payout of ' . format_price($amount) . ' via ' . humanize($method) . ' is ' . humanize($status) . '.'
                    . ($reference !== '' ? ' Reference: ' . $reference . '.' : ''),
                $status === 'paid' ? 'success' : 'info',
                'seller.php?tab=finance'
            );
            flash('Payout recorded.');
        } elseif ($action === 'notify_seller') {
            $title = trim((string) ($_POST['title'] ?? ''));
            $message = trim((string) ($_POST['message'] ?? ''));
            $type = (string) ($_POST['type'] ?? 'info');

            $title = normalize_single_line($title);
            $message = trim($message);

            if (!valid_short_text($title, 2, 180) || $message === '' || !valid_multiline_text($message, 5000)) {
                throw new RuntimeException('Enter a valid title and message without control characters.');
            }

            if (!in_array($type, ['info', 'success', 'warning', 'danger'], true)) {
                throw new RuntimeException('Choose a valid notification type.');
            }

            notify_user($sellerId, $title, $message, $type, 'seller.php', $adminId);
            log_admin_activity($adminId, 'seller_notification', 'user', $sellerId, $title);
            flash('Notification sent to ' . $seller['full_name'] . '.');
        } else {
            throw new RuntimeException('Unknown seller admin action.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if (!($exception instanceof RuntimeException)) {
            error_log('Admin seller action failed: ' . $exception->getMessage());
        }

        flash(
            $exception instanceof RuntimeException ? $exception->getMessage() : 'That action could not be completed.',
            'error'
        );
    }

    redirect('admin-seller.php?id=' . $sellerId);
}

$refresh = $pdo->prepare('SELECT * FROM bb_users WHERE id = :id LIMIT 1');
$refresh->execute(['id' => $sellerId]);
$seller = $refresh->fetch();

$financials = seller_financials($sellerId);
$rating = seller_rating($sellerId);
$activeAgreement = active_seller_agreement($sellerId);

$ordersStatement = $pdo->prepare(
    "SELECT o.*, b.title, buyer.full_name AS buyer_name, p.status AS payment_status
     FROM bb_orders o
     INNER JOIN bb_bikes b ON b.id = o.bike_id
     INNER JOIN bb_users buyer ON buyer.id = o.buyer_id
     LEFT JOIN bb_payments p ON p.order_id = o.id
     WHERE o.seller_id = :seller_id
     ORDER BY o.created_at DESC"
);
$ordersStatement->execute(['seller_id' => $sellerId]);
$orders = $ordersStatement->fetchAll();

$listingsStatement = $pdo->prepare(
    'SELECT b.*, (SELECT COUNT(*) FROM bb_bids bi WHERE bi.bike_id = b.id) AS actual_bids
     FROM bb_bikes b WHERE b.seller_id = :seller_id ORDER BY b.created_at DESC'
);
$listingsStatement->execute(['seller_id' => $sellerId]);
$listings = $listingsStatement->fetchAll();

$agreementsStatement = $pdo->prepare(
    'SELECT * FROM bb_seller_agreements WHERE seller_id = :seller_id ORDER BY created_at DESC'
);
$agreementsStatement->execute(['seller_id' => $sellerId]);
$agreements = $agreementsStatement->fetchAll();

$payoutsStatement = $pdo->prepare('SELECT * FROM bb_payouts WHERE seller_id = :seller_id ORDER BY created_at DESC');
$payoutsStatement->execute(['seller_id' => $sellerId]);
$payouts = $payoutsStatement->fetchAll();

$feedbackStatement = $pdo->prepare(
    "SELECT f.*, reviewer.full_name AS reviewer_name, o.order_number
     FROM bb_feedback f
     INNER JOIN bb_users reviewer ON reviewer.id = f.reviewer_id
     LEFT JOIN bb_orders o ON o.id = f.order_id
     WHERE f.seller_id = :seller_id ORDER BY f.created_at DESC"
);
$feedbackStatement->execute(['seller_id' => $sellerId]);
$feedback = $feedbackStatement->fetchAll();

$reportsStatement = $pdo->prepare(
    "SELECT r.*, reporter.full_name AS reporter_name
     FROM bb_reports r LEFT JOIN bb_users reporter ON reporter.id = r.reporter_id
     WHERE r.reported_user_id = :seller_id ORDER BY r.created_at DESC"
);
$reportsStatement->execute(['seller_id' => $sellerId]);
$reports = $reportsStatement->fetchAll();

$notificationsStatement = $pdo->prepare(
    'SELECT * FROM bb_notifications WHERE user_id = :seller_id ORDER BY created_at DESC LIMIT 20'
);
$notificationsStatement->execute(['seller_id' => $sellerId]);
$sellerNotifications = $notificationsStatement->fetchAll();

$unread = unread_notification_count($adminId);
$dashboardNav = [
    ['label' => 'Platform overview', 'icon' => 'speedometer2', 'href' => 'admin.php?tab=overview'],
    ['label' => 'Sellers', 'icon' => 'shop', 'href' => 'admin.php?tab=sellers', 'active' => true],
    ['label' => 'Buyers', 'icon' => 'people', 'href' => 'admin.php?tab=buyers'],
    ['label' => 'Listings', 'icon' => 'bicycle', 'href' => 'admin.php?tab=listings'],
    ['label' => 'Orders & profit', 'icon' => 'receipt', 'href' => 'admin.php?tab=orders'],
    ['label' => 'Agreements', 'icon' => 'file-earmark-text', 'href' => 'admin.php?tab=agreements'],
    ['label' => 'Payouts', 'icon' => 'cash-stack', 'href' => 'admin.php?tab=payouts'],
    ['label' => 'Reports & police', 'icon' => 'flag', 'href' => 'admin.php?tab=reports'],
    ['label' => 'Feedback', 'icon' => 'star', 'href' => 'admin.php?tab=feedback'],
    ['label' => 'Notifications', 'icon' => 'bell', 'href' => 'admin.php?tab=notifications'],
    ['divider' => true],
    ['label' => 'Inbox', 'icon' => 'envelope', 'href' => 'notifications.php', 'badge' => $unread ?: null],
    ['label' => 'Audit log', 'icon' => 'clock-history', 'href' => 'admin.php?tab=activity'],
];

$dashboardTitle = 'Seller record';
$dashboardSubtitle = 'Verify, audit, and manage this partner.';
$dashboardUser = [
    'name' => current_user_name(),
    'role' => 'Administrator',
];

$pageTitle = $seller['full_name'];
$pageDescription = 'Manage a Bike Bazaar seller.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell">
    <div class="container-fluid px-3 px-xl-4 py-4">
        <div class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3 mb-4">
            <div class="d-flex align-items-center gap-3">
                <div class="bb-avatar bb-avatar-lg"><?= e(initials((string) $seller['full_name'])) ?></div>
                <div>
                    <span class="bb-eyebrow text-danger">SELLER RECORD</span>
                    <h1 class="fw-bold mb-1"><?= e($seller['full_name']) ?></h1>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?= verification_badge($seller['verification_status']) ?>
                        <?= trust_badge($seller['trust_status']) ?>
                        <?= status_badge($seller['status']) ?>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-dark" href="admin.php?tab=sellers"><i class="bi bi-arrow-left me-1"></i>All sellers</a>
                <a class="btn btn-outline-secondary" href="notifications.php"><i class="bi bi-bell me-1"></i>Inbox<?= $unread ? ' (' . (int) $unread . ')' : '' ?></a>
            </div>
        </div>

        <div class="row g-4">
            <?php require VIEW_PATH . '/dashboard-sidebar.php'; ?>

            <div class="col-lg-9 col-xl-10">
                <div class="row g-3 mb-4">
                    <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Gross sales</span><strong class="bb-stat-value"><?= e(format_price($financials['gross'])) ?></strong><span class="bb-stat-meta"><?= (int) $financials['completed_orders'] ?> completed orders</span></div></div></div>
                    <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Commission earned</span><strong class="bb-stat-value"><?= e(format_price($financials['commission'])) ?></strong><span class="bb-stat-meta"><?= e(format_percent($activeAgreement ? (float) $activeAgreement['commission_rate'] : default_commission_rate())) ?> active rate</span></div></div></div>
                    <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Seller net</span><strong class="bb-stat-value"><?= e(format_price($financials['net'])) ?></strong><span class="bb-stat-meta"><?= e(format_price($financials['pending'])) ?> still due</span></div></div></div>
                    <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Rating</span><strong class="bb-stat-value"><?= e(number_format($rating['average'], 1)) ?></strong><span class="bb-stat-meta"><?= (int) $rating['count'] ?> reviews</span></div></div></div>
                </div>

                <div class="row g-4">
                    <div class="col-xl-8">
                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Seller profile</h2></div>
                            <div class="card-body">
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>" class="row g-3">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="profile_save">
                                    <div class="col-md-6">
                                        <label class="form-label" for="full_name">Full name</label>
                                        <input class="form-control" id="full_name" name="full_name" maxlength="120" required value="<?= e($seller['full_name']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="email">Email</label>
                                        <input class="form-control" type="email" id="email" name="email" maxlength="190" required value="<?= e($seller['email']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="phone">Phone</label>
                                        <input class="form-control" id="phone" name="phone" maxlength="30" value="<?= e($seller['phone'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="cnic">CNIC</label>
                                        <input class="form-control" id="cnic" name="cnic" maxlength="20" value="<?= e(format_cnic($seller['cnic'])) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="business_name">Business name</label>
                                        <input class="form-control" id="business_name" name="business_name" maxlength="150" value="<?= e($seller['business_name'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="city">City</label>
                                        <input class="form-control" id="city" name="city" maxlength="100" value="<?= e($seller['city'] ?? '') ?>">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="business_address">Business address</label>
                                        <input class="form-control" id="business_address" name="business_address" maxlength="255" value="<?= e($seller['business_address'] ?? '') ?>">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="seller_bio">About</label>
                                        <textarea class="form-control" id="seller_bio" name="seller_bio" rows="3" maxlength="2000"><?= e($seller['seller_bio'] ?? '') ?></textarea>
                                    </div>
                                    <div class="col-12">
                                        <button class="btn btn-dark" type="submit">Save profile</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                                <h2 class="h5 mb-0">Recent orders</h2>
                                <a class="btn btn-sm btn-outline-dark" href="admin.php?tab=orders">All orders</a>
                            </div>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead><tr><th>Order</th><th>Buyer</th><th>Amount</th><th>Commission</th><th>Status</th></tr></thead>
                                    <tbody>
                                        <?php if (!$orders): ?><tr><td colspan="5" class="text-center text-secondary py-4">No orders yet.</td></tr><?php endif; ?>
                                        <?php foreach (array_slice($orders, 0, 10) as $order): ?>
                                            <tr>
                                                <td>
                                                    <a class="fw-semibold text-dark text-decoration-none" href="bike.php?id=<?= (int) $order['bike_id'] ?>"><?= e($order['title']) ?></a>
                                                    <div class="small text-secondary"><?= e($order['order_number']) ?> · <?= e(format_datetime($order['created_at'])) ?></div>
                                                </td>
                                                <td><?= e($order['buyer_name']) ?></td>
                                                <td><?= e(format_price($order['amount'])) ?><div class="small text-secondary">Net <?= e(format_price($order['seller_payout'])) ?></div></td>
                                                <td><?= e(format_price($order['commission_amount'])) ?><div class="small text-secondary"><?= e(format_percent((float) $order['commission_rate'])) ?></div></td>
                                                <td><?= status_badge($order['status']) ?><div class="mt-1"><?= status_badge($order['payout_status'], 'Payout ' . humanize($order['payout_status'])) ?></div></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Listings</h2></div>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead><tr><th>Bike</th><th>Type</th><th>Price</th><th>Status</th><th>Bids</th></tr></thead>
                                    <tbody>
                                        <?php if (!$listings): ?><tr><td colspan="5" class="text-center text-secondary py-4">No listings.</td></tr><?php endif; ?>
                                        <?php foreach ($listings as $listing): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <img class="bb-thumb" src="<?= e(image_url($listing['image_path'])) ?>" alt="">
                                                        <div>
                                                            <a class="text-dark text-decoration-none" href="bike.php?id=<?= (int) $listing['id'] ?>"><?= e($listing['title']) ?></a>
                                                            <div class="small text-secondary"><?= e($listing['brand']) ?> · <?= e($listing['model_year']) ?></div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?= status_badge($listing['listing_type'], $listing['listing_type'] === 'auction' ? 'Auction' : 'Fixed') ?></td>
                                                <td><?= e(format_price($listing['price'])) ?></td>
                                                <td><?= status_badge($listing['status']) ?></td>
                                                <td><?= (int) $listing['actual_bids'] ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="card bb-card border-0">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Feedback</h2></div>
                            <div class="card-body">
                                <?php if (!$feedback): ?><p class="text-secondary mb-0">No feedback yet.</p><?php endif; ?>
                                <?php foreach ($feedback as $review): ?>
                                    <div class="border-bottom pb-3 mb-3">
                                        <div class="d-flex flex-wrap justify-content-between gap-2">
                                            <strong><?= e($review['reviewer_name']) ?></strong>
                                            <span><?= rating_stars((float) $review['rating']) ?></span>
                                        </div>
                                        <p class="mb-1 mt-2"><?= nl2br(e($review['comment'] ?: '—')) ?></p>
                                        <span class="small text-secondary"><?= e(format_datetime($review['created_at'])) ?> · <?= e($review['order_number'] ?: 'No order') ?> · <?= status_badge($review['status']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-4">
                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Verification</h2></div>
                            <div class="card-body">
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>" class="row g-2">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="verification">
                                    <div class="col-12">
                                        <label class="form-label" for="verification_status">Status</label>
                                        <select class="form-select" id="verification_status" name="verification_status">
                                            <?php foreach (['unverified', 'pending', 'verified', 'rejected'] as $status): ?>
                                                <option value="<?= e($status) ?>" <?= $seller['verification_status'] === $status ? 'selected' : '' ?>><?= e(verification_label($status)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="verification_note">Note to seller</label>
                                        <textarea class="form-control" id="verification_note" name="verification_note" rows="3" maxlength="500"><?= e($seller['verification_note'] ?? '') ?></textarea>
                                    </div>
                                    <div class="col-12">
                                        <button class="btn btn-dark w-100" type="submit">Update verification</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <h2 class="h5 mb-0">Seller bank account</h2>
                                <?= status_badge($seller['bank_verification_status'] ?? 'unverified', bank_verification_label($seller['bank_verification_status'] ?? 'unverified')) ?>
                            </div>
                            <div class="card-body">
                                <?php if (trim((string) ($seller['bank_account_number'] ?? '')) === ''): ?>
                                    <p class="small text-secondary">The seller has not added bank details yet.</p>
                                <?php else: ?>
                                    <dl class="row small mb-3">
                                        <dt class="col-5 text-secondary fw-normal">Bank</dt>
                                        <dd class="col-7 text-end"><?= e($seller['bank_name'] ?: '—') ?></dd>
                                        <dt class="col-5 text-secondary fw-normal">Account title</dt>
                                        <dd class="col-7 text-end"><?= e($seller['bank_account_title'] ?: '—') ?></dd>
                                        <dt class="col-5 text-secondary fw-normal">Account / IBAN</dt>
                                        <dd class="col-7 text-end text-break font-monospace" title="Full account number for admin verification"><?= e((string) $seller['bank_account_number']) ?></dd>
                                        <dt class="col-5 text-secondary fw-normal">Reviewed</dt>
                                        <dd class="col-7 text-end"><?= !empty($seller['bank_verified_at']) ? e(format_datetime($seller['bank_verified_at'])) : '—' ?></dd>
                                    </dl>
                                <?php endif; ?>
                                <?php if (!empty($seller['bank_verification_note'])): ?>
                                    <div class="alert alert-light border small mb-3"><?= nl2br(e($seller['bank_verification_note'])) ?></div>
                                <?php endif; ?>
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>" class="row g-2">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="bank_verification">
                                    <div class="col-12">
                                        <label class="form-label" for="bank_verification_status">Bank verification status</label>
                                        <select class="form-select" id="bank_verification_status" name="bank_verification_status">
                                            <?php foreach (['unverified', 'pending', 'verified', 'rejected'] as $bankStatus): ?>
                                                <option value="<?= e($bankStatus) ?>" <?= ($seller['bank_verification_status'] ?? 'unverified') === $bankStatus ? 'selected' : '' ?>><?= e(bank_verification_label($bankStatus)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="bank_verification_note">Bank review note to seller</label>
                                        <textarea class="form-control" id="bank_verification_note" name="bank_verification_note" rows="2" maxlength="500"><?= e($seller['bank_verification_note'] ?? '') ?></textarea>
                                    </div>
                                    <div class="col-12">
                                        <button class="btn btn-dark w-100" type="submit">Update bank verification</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Trust &amp; account</h2></div>
                            <div class="card-body">
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>" class="row g-2 mb-3">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="trust">
                                    <div class="col-12">
                                        <label class="form-label" for="trust_status">Trust status</label>
                                        <select class="form-select" id="trust_status" name="trust_status">
                                            <?php foreach (['normal', 'watchlist', 'reported', 'blocked'] as $trust): ?>
                                                <option value="<?= e($trust) ?>" <?= $seller['trust_status'] === $trust ? 'selected' : '' ?>><?= e(humanize($trust)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12"><button class="btn btn-outline-dark w-100" type="submit">Update trust</button></div>
                                </form>
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="account_status">
                                    <input type="hidden" name="status" value="<?= $seller['status'] === 'active' ? 'suspended' : 'active' ?>">
                                    <button class="btn <?= $seller['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?> w-100" type="submit" data-confirm="Change this account status?">
                                        <?= $seller['status'] === 'active' ? 'Suspend account' : 'Reactivate account' ?>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Notify this seller</h2></div>
                            <div class="card-body">
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>" class="row g-2">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="notify_seller">
                                    <div class="col-12"><input class="form-control" name="title" maxlength="180" placeholder="Notification title" required></div>
                                    <div class="col-12"><textarea class="form-control" name="message" rows="3" maxlength="5000" placeholder="Message" required></textarea></div>
                                    <div class="col-8">
                                        <select class="form-select" name="type">
                                            <option value="info">Info</option>
                                            <option value="success">Success</option>
                                            <option value="warning">Warning</option>
                                            <option value="danger">Important alert</option>
                                        </select>
                                    </div>
                                    <div class="col-4"><button class="btn btn-danger w-100" type="submit">Send</button></div>
                                </form>
                            </div>
                        </div>

                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Money &amp; payouts</h2></div>
                            <div class="card-body">
                                <dl class="row small mb-3">
                                    <dt class="col-6 text-secondary fw-normal">Commission</dt><dd class="col-6 text-end"><?= e(format_price($financials['commission'])) ?></dd>
                                    <dt class="col-6 text-secondary fw-normal">Net</dt><dd class="col-6 text-end"><?= e(format_price($financials['net'])) ?></dd>
                                    <dt class="col-6 text-secondary fw-normal">Paid out</dt><dd class="col-6 text-end"><?= e(format_price($financials['paid_out'])) ?></dd>
                                    <dt class="col-6 fw-semibold">Pending</dt><dd class="col-6 text-end fw-semibold"><?= e(format_price($financials['pending'])) ?></dd>
                                </dl>
                                <?php if (!seller_bank_ready($seller)): ?>
                                    <div class="alert alert-warning small">
                                        <i class="bi bi-exclamation-triangle me-1"></i>Verify the seller bank account above before recording a payout.
                                    </div>
                                <?php endif; ?>
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>" class="row g-2">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="payout_save">
                                    <div class="col-6"><input class="form-control" type="number" name="amount" min="1" step="0.01" placeholder="Amount" required></div>
                                    <div class="col-6">
                                        <select class="form-select" name="method">
                                            <?php foreach (['bank_transfer', 'jazzcash', 'easypaisa', 'cash', 'other'] as $method): ?>
                                                <option value="<?= e($method) ?>"><?= e(humanize($method)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6"><input class="form-control" name="reference_code" maxlength="100" placeholder="Reference"></div>
                                    <div class="col-6">
                                        <select class="form-select" name="status">
                                            <option value="paid">Paid</option>
                                            <option value="pending">Pending</option>
                                            <option value="cancelled">Cancelled</option>
                                        </select>
                                    </div>
                                    <div class="col-12"><input class="form-control" name="note" maxlength="500" placeholder="Note"></div>
                                    <div class="col-12"><button class="btn btn-danger w-100" type="submit">Record payout</button></div>
                                </form>
                            </div>
                        </div>

                        <div class="card bb-card border-0 mb-4">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Reports</h2></div>
                            <div class="card-body">
                                <?php if (!$reports): ?><p class="text-secondary small mb-0">No reports against this seller.</p><?php endif; ?>
                                <?php foreach ($reports as $report): ?>
                                    <div class="border-bottom pb-2 mb-2">
                                        <div class="d-flex justify-content-between gap-2">
                                            <strong class="small"><?= e(humanize($report['category'])) ?></strong>
                                            <?= status_badge($report['status']) ?>
                                        </div>
                                        <p class="small mb-1"><?= e(mb_strimwidth((string) $report['details'], 0, 140, '…')) ?></p>
                                        <span class="small text-secondary">By <?= e($report['reporter_name'] ?: 'deleted member') ?> · <?= e(format_datetime($report['created_at'])) ?></span>
                                    </div>
                                <?php endforeach; ?>
                                <a class="btn btn-sm btn-outline-dark mt-2" href="admin.php?tab=reports">Open report centre</a>
                            </div>
                        </div>

                        <div class="card bb-card border-0">
                            <div class="card-header bg-transparent"><h2 class="h5 mb-0">Agreements</h2></div>
                            <div class="card-body">
                                <?php if (!$agreements): ?><p class="text-secondary small">No agreement. Default <?= e(format_percent(default_commission_rate())) ?> applies.</p><?php endif; ?>
                                <?php foreach ($agreements as $agreement): ?>
                                    <div class="border-bottom pb-2 mb-2">
                                        <div class="d-flex justify-content-between gap-2">
                                            <strong class="small"><?= e($agreement['title']) ?></strong>
                                            <?= status_badge($agreement['status']) ?>
                                        </div>
                                        <div class="small text-secondary"><?= e(format_percent((float) $agreement['commission_rate'])) ?> · <?= e(format_datetime($agreement['created_at'])) ?></div>
                                    </div>
                                <?php endforeach; ?>
                                <form method="post" action="admin-seller.php?id=<?= (int) $sellerId ?>" class="row g-2 mt-2">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="agreement_save">
                                    <div class="col-12"><input class="form-control" name="title" maxlength="180" placeholder="Agreement title" required></div>
                                    <div class="col-6"><input class="form-control" type="number" name="commission_rate" min="0" max="50" step="0.01" value="<?= e(number_format(default_commission_rate(), 2, '.', '')) ?>" required></div>
                                    <div class="col-6">
                                        <select class="form-select" name="status">
                                            <option value="active" selected>Active</option>
                                            <option value="pending">Pending</option>
                                            <option value="draft">Draft</option>
                                            <option value="ended">Ended</option>
                                        </select>
                                    </div>
                                    <div class="col-6"><input class="form-control" type="date" name="starts_at" value="<?= e(date('Y-m-d')) ?>"></div>
                                    <div class="col-6"><input class="form-control" type="date" name="ends_at"></div>
                                    <div class="col-12"><textarea class="form-control" name="terms" rows="2" maxlength="5000" placeholder="Terms"></textarea></div>
                                    <div class="col-12"><button class="btn btn-dark w-100" type="submit">Add agreement</button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require VIEW_PATH . '/footer.php'; ?>
