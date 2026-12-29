<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_seller();
settle_expired_auctions();

$pdo = db();
$userId = (int) current_user_id();
$tab = (string) ($_GET['tab'] ?? 'overview');

if (!in_array($tab, ['overview', 'listings', 'orders', 'finance', 'feedback', 'profile'], true)) {
    $tab = 'overview';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');
    $returnTab = (string) ($_POST['return_tab'] ?? $tab);

    if (!in_array($returnTab, ['overview', 'listings', 'orders', 'finance', 'feedback', 'profile'], true)) {
        $returnTab = 'overview';
    }

    try {
        if ($action === 'listing_status') {
            $listingId = (int) ($_POST['listing_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');

            if ($listingId < 1 || !in_array($status, ['available', 'paused', 'sold'], true)) {
                throw new RuntimeException('Choose a valid listing and status.');
            }

            $statement = $pdo->prepare(
                'SELECT title, status FROM bb_bikes WHERE id = :id AND seller_id = :seller_id LIMIT 1'
            );
            $statement->execute([
                'id'        => $listingId,
                'seller_id' => $userId,
            ]);
            $listing = $statement->fetch();

            if (!$listing) {
                throw new RuntimeException('That listing does not belong to your account.');
            }

            if (in_array((string) $listing['status'], ['reserved', 'sold', 'expired'], true)) {
                throw new RuntimeException('This listing is locked by an order or auction result and cannot be changed here.');
            }

            $activeOrders = $pdo->prepare(
                "SELECT COUNT(*) FROM bb_orders
                 WHERE bike_id = :bike_id AND status IN ('pending', 'confirmed')"
            );
            $activeOrders->execute(['bike_id' => $listingId]);

            if ((int) $activeOrders->fetchColumn() > 0) {
                throw new RuntimeException('This listing has an active escrow order and cannot be changed until the order closes.');
            }

            $update = $pdo->prepare(
                'UPDATE bb_bikes SET status = :status WHERE id = :id AND seller_id = :seller_id AND status IN (\'available\', \'paused\')'
            );
            $update->execute([
                'status'    => $status,
                'id'        => $listingId,
                'seller_id' => $userId,
            ]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException('That listing status changed. Refresh the page and try again.');
            }

            flash('“' . $listing['title'] . '” is now ' . strtolower(humanize($status)) . '.');
        } elseif ($action === 'listing_delete') {
            $listingId = (int) ($_POST['listing_id'] ?? 0);

            $statement = $pdo->prepare(
                'SELECT title, image_path FROM bb_bikes
                 WHERE id = :id AND seller_id = :seller_id LIMIT 1'
            );
            $statement->execute([
                'id'        => $listingId,
                'seller_id' => $userId,
            ]);
            $listing = $statement->fetch();

            if (!$listing) {
                throw new RuntimeException('That listing could not be found.');
            }

            $orders = $pdo->prepare('SELECT COUNT(*) FROM bb_orders WHERE bike_id = :bike_id');
            $orders->execute(['bike_id' => $listingId]);

            if ((int) $orders->fetchColumn() > 0) {
                throw new RuntimeException('This listing has orders and cannot be deleted. Pause it instead.');
            }

            $delete = $pdo->prepare('DELETE FROM bb_bikes WHERE id = :id AND seller_id = :seller_id');
            $delete->execute([
                'id'        => $listingId,
                'seller_id' => $userId,
            ]);

            $imagePath = (string) ($listing['image_path'] ?? '');
            if (str_starts_with($imagePath, 'uploads/') || str_starts_with($imagePath, 'bikes/uploads/')) {
                $relativeImagePath = str_starts_with($imagePath, 'uploads/')
                    ? 'bikes/' . $imagePath
                    : $imagePath;
                $absolute = PUBLIC_PATH . '/' . $relativeImagePath;
                if (is_file($absolute)) {
                    @unlink($absolute);
                }
            }

            flash('Listing “' . $listing['title'] . '” was deleted.');
        } elseif ($action === 'order_update') {
            throw new RuntimeException('Order status, payment confirmation, balance verification, and escrow release are controlled by the admin escrow workflow.');
        } elseif ($action === 'notification_read') {
            mark_notification_read((int) ($_POST['notification_id'] ?? 0), $userId);
            redirect('notifications.php');
        } else {
            throw new RuntimeException('Unknown seller action.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if (!($exception instanceof RuntimeException)) {
            error_log('Seller action failed: ' . $exception->getMessage());
        }

        flash(
            $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'That action could not be completed. Please try again.',
            'error'
        );
    }

    redirect('seller.php?tab=' . rawurlencode($returnTab));
}

$userStatement = $pdo->prepare('SELECT * FROM bb_users WHERE id = :id LIMIT 1');
$userStatement->execute(['id' => $userId]);
$user = $userStatement->fetch();

$counts = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'available'), 0) AS available,
        COALESCE(SUM(status = 'paused'), 0) AS paused,
        COALESCE(SUM(status = 'sold'), 0) AS sold,
        COALESCE(SUM(listing_type = 'auction'), 0) AS auctions,
        COALESCE(SUM(listing_type = 'fixed'), 0) AS fixed
     FROM bb_bikes WHERE seller_id = :seller_id"
);
$counts->execute(['seller_id' => $userId]);
$listingStats = $counts->fetch() ?: [];

$ordersStatement = $pdo->prepare(
    "SELECT o.*, b.title, b.image_path, b.listing_type,
            buyer.full_name AS buyer_name, buyer.email AS buyer_email,
            b.city AS origin_city,
            q.carrier_name, q.pickup_location,
            p.id AS payment_id,
            p.method AS payment_method,
            p.status AS payment_status,
            p.balance_status AS payment_balance_status,
            p.balance_method AS payment_balance_method,
            p.balance_reference AS payment_balance_reference,
            p.balance_paid_at AS payment_balance_paid_at,
            p.escrow_status AS payment_escrow_status,
            p.receipt_number AS payment_receipt_number,
            p.receipt_issued_at AS payment_receipt_issued_at,
            p.released_at AS payment_released_at,
            p.release_reference AS payment_release_reference
     FROM bb_orders o
     INNER JOIN bb_bikes b ON b.id = o.bike_id
     INNER JOIN bb_users buyer ON buyer.id = o.buyer_id
     LEFT JOIN bb_payments p ON p.order_id = o.id
     LEFT JOIN bb_delivery_quotes q ON q.order_id = o.id
     WHERE o.seller_id = :seller_id
     ORDER BY o.created_at DESC"
);
$ordersStatement->execute(['seller_id' => $userId]);
$orders = $ordersStatement->fetchAll();

$listingsStatement = $pdo->prepare(
    "SELECT b.*,
            (SELECT COUNT(*) FROM bb_bids bi WHERE bi.bike_id = b.id) AS actual_bids
     FROM bb_bikes b
     WHERE b.seller_id = :seller_id
     ORDER BY b.created_at DESC"
);
$listingsStatement->execute(['seller_id' => $userId]);
$listings = $listingsStatement->fetchAll();

$feedbackStatement = $pdo->prepare(
    "SELECT f.*, reviewer.full_name AS reviewer_name, o.order_number
     FROM bb_feedback f
     INNER JOIN bb_users reviewer ON reviewer.id = f.reviewer_id
     LEFT JOIN bb_orders o ON o.id = f.order_id
     WHERE f.seller_id = :seller_id
     ORDER BY f.created_at DESC"
);
$feedbackStatement->execute(['seller_id' => $userId]);
$feedback = $feedbackStatement->fetchAll();

$notificationsStatement = $pdo->prepare(
    'SELECT * FROM bb_notifications WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 8'
);
$notificationsStatement->execute(['user_id' => $userId]);
$notifications = $notificationsStatement->fetchAll();

$agreementsStatement = $pdo->prepare(
    'SELECT * FROM bb_seller_agreements WHERE seller_id = :seller_id ORDER BY created_at DESC'
);
$agreementsStatement->execute(['seller_id' => $userId]);
$agreements = $agreementsStatement->fetchAll();

$payoutsStatement = $pdo->prepare(
    'SELECT * FROM bb_payouts WHERE seller_id = :seller_id ORDER BY created_at DESC'
);
$payoutsStatement->execute(['seller_id' => $userId]);
$payouts = $payoutsStatement->fetchAll();

$reportsStatement = $pdo->prepare(
    "SELECT r.*, reporter.full_name AS reporter_name
     FROM bb_reports r
     LEFT JOIN bb_users reporter ON reporter.id = r.reporter_id
     WHERE r.reported_user_id = :seller_id
       AND r.status IN ('open', 'reviewing', 'police_reported')
     ORDER BY r.created_at DESC"
);
$reportsStatement->execute(['seller_id' => $userId]);
$openReports = $reportsStatement->fetchAll();

$rating = seller_rating($userId);
$financials = seller_financials($userId);
$unread = unread_notification_count($userId);
$bestSeller = seller_is_best([
    'rating_avg'       => $rating['average'],
    'rating_count'     => $rating['count'],
    'completed_orders' => $financials['completed_orders'],
]);
$activeAgreement = active_seller_agreement($userId);

$dashboardNav = [
    ['label' => 'Overview', 'icon' => 'speedometer2', 'href' => 'seller.php?tab=overview', 'active' => $tab === 'overview'],
    ['label' => 'My listings', 'icon' => 'bicycle', 'href' => 'seller.php?tab=listings', 'active' => $tab === 'listings'],
    ['label' => 'Orders & payouts', 'icon' => 'receipt', 'href' => 'seller.php?tab=orders', 'active' => $tab === 'orders'],
    ['label' => 'Profits & agreements', 'icon' => 'cash-stack', 'href' => 'seller.php?tab=finance', 'active' => $tab === 'finance'],
    ['label' => 'Feedback', 'icon' => 'star', 'href' => 'seller.php?tab=feedback', 'active' => $tab === 'feedback'],
    ['label' => 'Verification', 'icon' => 'patch-check', 'href' => 'seller.php?tab=profile', 'active' => $tab === 'profile'],
    ['divider' => true],
    ['label' => 'Notifications', 'icon' => 'bell', 'href' => 'notifications.php', 'badge' => $unread > 0 ? $unread : null],
    ['label' => 'Sell a bike', 'icon' => 'plus-circle', 'href' => 'sell.php'],
    ['label' => 'Storefront', 'icon' => 'shop', 'href' => 'index.php'],
];

$dashboardTitle = 'Seller workspace';
$dashboardSubtitle = 'Manage everything about your bike sales.';
$dashboardUser = [
    'name'         => (string) $user['full_name'],
    'role'         => 'Seller account',
    'verification' => (string) $user['verification_status'],
];

$pageTitle = 'Seller Dashboard';
$pageDescription = 'Manage your Bike Bazaar listings, orders, feedback, and finances.';
$pageHeading = match ($tab) {
    'listings' => 'My listings',
    'orders'   => 'Orders & payouts',
    'finance'  => 'Profits & agreements',
    'feedback' => 'Feedback',
    'profile'  => 'Verification & profile',
    default    => 'Seller overview',
};

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell">
    <div class="container py-4">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
            <div>
                <span class="bb-eyebrow text-danger">SELLER DASHBOARD</span>
                <h1 class="fw-bold mb-1"><?= e($pageHeading) ?></h1>
                <p class="text-secondary mb-0">Welcome back, <?= e($user['full_name']) ?>. Sell, manage, and grow on the marketplace.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-dark" href="seller-profile.php"><i class="bi bi-person-badge me-1"></i>Edit profile</a>
                <a class="btn btn-danger" href="sell.php"><i class="bi bi-plus-lg me-1"></i>List a bike</a>
            </div>
        </div>

        <div class="row g-4">
            <?php require VIEW_PATH . '/dashboard-sidebar.php'; ?>

            <div class="col-lg-9 col-xl-10">
                <?php if ($user['verification_status'] !== 'verified'): ?>
                    <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                        <div>
                            <strong><i class="bi bi-shield-exclamation me-1"></i>Your seller account is not verified yet.</strong>
                            <p class="mb-0">Add your CNIC, business name, and address so the admin team can verify you. Verified sellers get a badge and more buyer trust.</p>
                        </div>
                        <a class="btn btn-dark text-nowrap" href="seller-profile.php">Complete verification</a>
                    </div>
                <?php endif; ?>
                <?php if (!seller_bank_ready($user)): ?>
                    <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                        <div>
                            <strong><i class="bi bi-bank me-1"></i>Seller bank account not verified.</strong>
                            <p class="mb-0">Add your bank name, account title, and account/IBAN so escrow payouts can be released after a sale.</p>
                        </div>
                        <a class="btn btn-dark text-nowrap" href="seller-profile.php">Add bank details</a>
                    </div>
                <?php endif; ?>

                <?php if ($openReports): ?>
                    <div class="alert alert-danger">
                        <strong><i class="bi bi-flag me-1"></i>Account attention needed.</strong>
                        There <?= count($openReports) === 1 ? 'is 1 open report' : 'are ' . count($openReports) . ' open reports' ?> linked to your account.
                        Please review the details and respond to the admin team.
                    </div>
                <?php endif; ?>

                <?php if ($tab === 'overview'): ?>
                    <?php if ($bestSeller): ?>
                        <div class="alert alert-success d-flex align-items-center gap-2">
                            <i class="bi bi-trophy-fill"></i>
                            <div><strong>Top-rated seller.</strong> Your visible feedback average is <?= e(number_format($rating['average'], 1)) ?> / 5.</div>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3 mb-4">
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100">
                                <div class="card-body">
                                    <span class="bb-stat-label">Active listings</span>
                                    <strong class="bb-stat-value"><?= (int) $listingStats['available'] ?></strong>
                                    <span class="bb-stat-meta"><?= (int) $listingStats['paused'] ?> paused · <?= (int) $listingStats['total'] ?> total</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100">
                                <div class="card-body">
                                    <span class="bb-stat-label">Open orders</span>
                                    <strong class="bb-stat-value"><?= (int) $financials['open_orders'] ?></strong>
                                    <span class="bb-stat-meta"><?= (int) $financials['completed_orders'] ?> completed</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100">
                                <div class="card-body">
                                    <span class="bb-stat-label">Net earnings</span>
                                    <strong class="bb-stat-value"><?= e(format_price($financials['net'])) ?></strong>
                                    <span class="bb-stat-meta">After <?= e(format_percent($activeAgreement ? (float) $activeAgreement['commission_rate'] : default_commission_rate())) ?> commission</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100">
                                <div class="card-body">
                                    <span class="bb-stat-label">Seller rating</span>
                                    <strong class="bb-stat-value"><?= e(number_format($rating['average'], 1)) ?></strong>
                                    <span class="bb-stat-meta"><?= (int) $rating['count'] ?> review<?= $rating['count'] === 1 ? '' : 's' ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-4">
                        <div class="col-xl-8">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-header bg-transparent d-flex align-items-center justify-content-between">
                                    <h2 class="h5 mb-0">Recent orders</h2>
                                    <a class="btn btn-sm btn-outline-dark" href="seller.php?tab=orders">View all</a>
                                </div>
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead>
                                            <tr><th>Bike</th><th>Buyer</th><th>Amount</th><th>Status</th><th>Date</th></tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!$orders): ?>
                                                <tr><td colspan="5" class="text-center text-secondary py-4">No orders yet. <a href="sell.php">List your first bike</a>.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach (array_slice($orders, 0, 6) as $order): ?>
                                                <tr>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <img class="bb-thumb" src="<?= e(image_url($order['image_path'])) ?>" alt="">
                                                            <a class="fw-semibold text-dark text-decoration-none" href="bike.php?id=<?= (int) $order['bike_id'] ?>"><?= e($order['title']) ?></a>
                                                        </div>
                                                    </td>
                                                    <td><?= e($order['buyer_name']) ?></td>
                                                    <td><?= e(format_price($order['amount'])) ?></td>
                                                    <td><?= status_badge($order['status']) ?></td>
                                                    <td class="text-secondary small"><?= e(format_datetime($order['created_at'])) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent d-flex align-items-center justify-content-between">
                                    <h2 class="h5 mb-0">Latest feedback</h2>
                                    <a class="btn btn-sm btn-outline-dark" href="seller.php?tab=feedback">View all</a>
                                </div>
                                <div class="card-body">
                                    <?php if (!$feedback): ?>
                                        <p class="text-secondary mb-0">No feedback yet. Completed buyers can rate their experience.</p>
                                    <?php endif; ?>
                                    <?php foreach (array_slice($feedback, 0, 3) as $review): ?>
                                        <div class="border-bottom pb-3 mb-3 last-border-0">
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                <strong><?= e($review['reviewer_name']) ?></strong>
                                                <div><?= rating_stars((float) $review['rating']) ?></div>
                                            </div>
                                            <p class="mb-1 mt-2"><?= nl2br(e($review['comment'])) ?></p>
                                            <span class="small text-secondary"><?= e(format_datetime($review['created_at'])) ?> · <?= status_badge($review['status']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-xl-4">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-body">
                                    <h2 class="h5">Verification</h2>
                                    <p class="mb-2"><?= verification_badge($user['verification_status']) ?></p>
                                    <p class="text-secondary small">
                                        <?= $user['verification_status'] === 'verified'
                                            ? 'Your identity is verified. Buyers can see the verified seller badge on your listings.'
                                            : 'Complete your seller profile so the admin team can verify your identity and business details.' ?>
                                    </p>
                                    <a class="btn btn-sm btn-outline-dark" href="seller-profile.php">Manage verification</a>
                                </div>
                            </div>

                            <div class="card bb-card border-0 mb-4">
                                <div class="card-body">
                                    <h2 class="h5">Money snapshot</h2>
                                    <dl class="row mb-0 small">
                                        <dt class="col-7 text-secondary fw-normal">Gross sales</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($financials['gross'])) ?></dd>
                                        <dt class="col-7 text-secondary fw-normal">Commission</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($financials['commission'])) ?></dd>
                                        <dt class="col-7 text-secondary fw-normal">Net earned</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($financials['net'])) ?></dd>
                                        <dt class="col-7 text-secondary fw-normal">Paid out</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($financials['paid_out'])) ?></dd>
                                        <dt class="col-7 fw-semibold">Pending payout</dt>
                                        <dd class="col-5 text-end fw-semibold"><?= e(format_price($financials['pending'])) ?></dd>
                                    </dl>
                                    <a class="btn btn-sm btn-outline-dark mt-3" href="seller.php?tab=finance">Open profit report</a>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-body">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <h2 class="h5 mb-0">Notifications</h2>
                                        <?php if ($unread > 0): ?><span class="badge text-bg-danger"><?= (int) $unread ?> new</span><?php endif; ?>
                                    </div>
                                    <?php if (!$notifications): ?>
                                        <p class="text-secondary small mb-0">No notifications yet.</p>
                                    <?php endif; ?>
                                    <?php foreach (array_slice($notifications, 0, 4) as $notification): ?>
                                        <div class="border-bottom pb-2 mb-2">
                                            <strong class="d-block small"><?= e($notification['title']) ?></strong>
                                            <span class="text-secondary small"><?= e(mb_strimwidth($notification['message'], 0, 90, '…')) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                    <a class="btn btn-sm btn-outline-dark" href="notifications.php">Open inbox</a>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($tab === 'listings'): ?>
                    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
                        <p class="text-secondary mb-0">Pause, resume, edit, or remove your listings. Buyers only see available bikes.</p>
                        <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-dark" href="dashboard/export?kind=seller_listings&amp;format=csv"><i class="bi bi-download me-1"></i>Download CSV</a><a class="btn btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=seller_listings&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a><a class="btn btn-danger" href="sell.php"><i class="bi bi-plus-lg me-1"></i>New listing</a></div>
                    </div>

                    <div class="card bb-card border-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr><th>Bike</th><th>Type</th><th>Price</th><th>Status</th><th>Bids</th><th>Actions</th></tr>
                                </thead>
                                <tbody>
                                    <?php if (!$listings): ?>
                                        <tr><td colspan="6" class="text-center py-5 text-secondary">You have not listed a bike yet. <a href="sell.php">Create your first listing</a>.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($listings as $listing): ?>
                                        <?php
                                        $isAuction = $listing['listing_type'] === 'auction';
                                        $displayPrice = $isAuction
                                            ? ($listing['current_bid'] !== null ? $listing['current_bid'] : $listing['starting_bid'])
                                            : $listing['price'];
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <img class="bb-thumb" src="<?= e(image_url($listing['image_path'])) ?>" alt="">
                                                    <div>
                                                        <a class="fw-semibold text-dark text-decoration-none" href="bike.php?id=<?= (int) $listing['id'] ?>"><?= e($listing['title']) ?></a>
                                                        <div class="small text-secondary"><?= e($listing['brand']) ?> · <?= e($listing['model_year']) ?> · <?= e($listing['city']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?= status_badge($listing['listing_type'], $isAuction ? 'Auction' : 'Fixed') ?></td>
                                            <td><?= e(format_price($displayPrice)) ?></td>
                                            <td><?= status_badge($listing['status']) ?></td>
                                            <td><?= (int) $listing['actual_bids'] ?></td>
                                            <td>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <a class="btn btn-sm btn-outline-dark" href="edit-listing.php?id=<?= (int) $listing['id'] ?>">Edit</a>
                                                    <form method="post" action="seller.php" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="listing_status">
                                                        <input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                                                        <input type="hidden" name="return_tab" value="listings">
                                                        <?php if ($listing['status'] === 'paused'): ?>
                                                            <input type="hidden" name="status" value="available">
                                                            <button class="btn btn-sm btn-outline-success" type="submit">Resume</button>
                                                        <?php elseif ($listing['status'] === 'available'): ?>
                                                            <input type="hidden" name="status" value="paused">
                                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Pause</button>
                                                        <?php endif; ?>
                                                    </form>
                                                    <?php if ($listing['status'] === 'available' || $listing['status'] === 'paused'): ?>
                                                        <form method="post" action="seller.php" class="d-inline" data-confirm="Mark this bike as sold? It will stop accepting buyers.">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                            <input type="hidden" name="action" value="listing_status">
                                                            <input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                                                            <input type="hidden" name="return_tab" value="listings">
                                                            <input type="hidden" name="status" value="sold">
                                                            <button class="btn btn-sm btn-outline-primary" type="submit">Mark sold</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="post" action="seller.php" class="d-inline" data-confirm="Delete this listing permanently? This cannot be undone.">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="listing_delete">
                                                        <input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                                                        <input type="hidden" name="return_tab" value="listings">
                                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'orders'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=seller_orders&amp;format=csv"><i class="bi bi-download me-1"></i>Download orders</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=seller_orders&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a></div>
                    <div class="alert alert-info">
                        <i class="bi bi-shield-check me-1"></i>
                        Escrow manages every order: the buyer pays the advance, the admin team marks arrival at the carrier office, the buyer inspects and pays the remaining balance into escrow, and the admin releases your net payout after deducting commission. Order, payment, and payout statuses are read-only here.
                    </div>

                    <?php if (!seller_bank_ready($user)): ?>
                        <div class="alert alert-warning">
                            <strong><i class="bi bi-bank me-1"></i>Add and verify your bank account to receive payouts.</strong>
                            <p class="small mb-2">Escrow funds can only be released once your bank name, account title, and account number are complete and verified by the admin team.</p>
                            <a class="btn btn-sm btn-dark" href="seller-profile.php">Update bank details</a>
                        </div>
                    <?php endif; ?>

                    <div class="card bb-card border-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr><th>Order</th><th>Buyer</th><th>Amount</th><th>Escrow progress</th><th>Payment &amp; payout</th></tr>
                                </thead>
                                <tbody>
                                    <?php if (!$orders): ?>
                                        <tr><td colspan="5" class="text-center py-5 text-secondary">No orders yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($orders as $order): ?>
                                        <?php
                                        $sellerReceipt = trim((string) ($order['receipt_number'] ?? $order['payment_receipt_number'] ?? ''));
                                        $sellerBalanceStatus = (string) ($order['payment_balance_status'] ?? 'pending');
                                        $sellerEscrowStatus = (string) ($order['escrow_status'] ?? 'pending');
                                        ?>
                                        <tr>
                                            <td>
                                                <a class="fw-semibold text-dark text-decoration-none" href="bike.php?id=<?= (int) $order['bike_id'] ?>"><?= e($order['title']) ?></a>
                                                <div class="small text-secondary"><?= e($order['order_number']) ?> · <?= e($order['source'] === 'auction' ? 'Auction win' : 'Direct purchase') ?></div>
                                                <?php if (!empty($order['carrier_name'])): ?>
                                                    <div class="small text-secondary"><i class="bi bi-truck me-1" aria-hidden="true"></i><?= e($order['origin_city']) ?> → <?= e($order['delivery_city']) ?> · Carrier: <?= e($order['carrier_name']) ?> · Collect at <?= e($order['pickup_location']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div><?= e($order['buyer_name']) ?></div>
                                                <div class="small text-secondary"><?= e($order['buyer_email']) ?></div>
                                            </td>
                                            <td>
                                                <div><?= e(format_price($order['amount'])) ?></div>
                                                <div class="small text-secondary">Net payout <?= e(format_price($order['seller_payout'])) ?></div>
                                                <div class="small text-secondary">Commission <?= e(format_price($order['commission_amount'])) ?> (<?= e(format_percent((float) $order['commission_rate'])) ?>)</div>
                                            </td>
                                            <td>
                                                <div class="d-flex flex-wrap gap-1 mb-1">
                                                    <?= status_badge($order['status']) ?>
                                                    <?= status_badge($order['arrival_status'] ?? 'pending', ($order['arrival_status'] ?? 'pending') === 'arrived' ? 'Arrived at carrier' : 'Awaiting arrival') ?>
                                                    <?= status_badge($order['inspection_status'], $order['inspection_status'] === 'pending' ? 'Not inspected' : 'Inspection ' . humanize($order['inspection_status'])) ?>
                                                    <?= status_badge($sellerEscrowStatus, 'Escrow ' . humanize($sellerEscrowStatus)) ?>
                                                </div>
                                                <div class="small text-secondary">
                                                    Advance <?= e(format_price($order['advance_amount'])) ?> · Balance <?= e(format_price($order['balance_due'])) ?> (<?= e(humanize($sellerBalanceStatus)) ?>)
                                                </div>
                                                <?php if (!empty($order['refund_status']) && $order['refund_status'] !== 'not_required'): ?>
                                                    <div class="small text-warning-emphasis">Refund: <?= e(humanize($order['refund_status'])) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="small">
                                                    Advance: <?= e(($order['payment_method'] ?? '') === 'card' ? 'Bank card' : humanize($order['payment_method'] ?? '—')) ?>
                                                    <?= status_badge($order['payment_status'] ?? 'pending', humanize($order['payment_status'] ?? 'pending')) ?>
                                                </div>
                                                <div class="small text-secondary">
                                                    Balance: <?= e($sellerBalanceStatus === 'pending' ? 'awaiting buyer' : humanize($sellerBalanceStatus)) ?>
                                                    <?php if (!empty($order['payment_balance_method'])): ?> via <?= e(humanize($order['payment_balance_method'])) ?><?php endif; ?>
                                                    <?php if (!empty($order['payment_balance_reference'])): ?> · Ref <span class="font-monospace"><?= e($order['payment_balance_reference']) ?></span><?php endif; ?>
                                                </div>
                                                <?php if ($sellerReceipt !== ''): ?>
                                                    <div class="small text-secondary">Buyer receipt: <strong><?= e($sellerReceipt) ?></strong></div>
                                                <?php endif; ?>
                                                <?php if (!empty($order['release_reference'])): ?>
                                                    <div class="small text-success">Payout released <?= !empty($order['released_at']) ? e(format_datetime($order['released_at'])) : '' ?> · Ref <span class="font-monospace"><?= e($order['release_reference']) ?></span></div>
                                                <?php elseif ($sellerEscrowStatus === 'balance_held'): ?>
                                                    <div class="small text-warning-emphasis">Balance held in escrow; admin is preparing your payout.</div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'finance'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=seller_finance&amp;format=csv"><i class="bi bi-download me-1"></i>Download finance CSV</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=seller_finance&amp;format=print"><i class="bi bi-printer me-1"></i>Print report</a></div>
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Gross sales</span><strong class="bb-stat-value"><?= e(format_price($financials['gross'])) ?></strong>
                                <span class="bb-stat-meta">Non-cancelled orders</span>
                            </div></div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Commission deducted</span><strong class="bb-stat-value"><?= e(format_price($financials['commission'])) ?></strong>
                                <span class="bb-stat-meta">Platform commission</span>
                            </div></div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Net earned</span><strong class="bb-stat-value"><?= e(format_price($financials['net'])) ?></strong>
                                <span class="bb-stat-meta">From completed orders</span>
                            </div></div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Pending payout</span><strong class="bb-stat-value"><?= e(format_price($financials['pending'])) ?></strong>
                                <span class="bb-stat-meta"><?= e(format_price($financials['paid_out'])) ?> paid so far</span>
                            </div></div>
                        </div>
                    </div>

                    <div class="row g-4">
                        <div class="col-xl-7">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Commission by order</h2></div>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead><tr><th>Order</th><th>Amount</th><th>Rate</th><th>Commission</th><th>Net</th></tr></thead>
                                        <tbody>
                                            <?php $completedOrders = array_filter($orders, static fn (array $o): bool => $o['status'] === 'completed'); ?>
                                            <?php if (!$completedOrders): ?>
                                                <tr><td colspan="5" class="text-center text-secondary py-4">Completed orders will appear here.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach ($completedOrders as $order): ?>
                                                <tr>
                                                    <td>
                                                        <span class="fw-semibold"><?= e($order['title']) ?></span>
                                                        <div class="small text-secondary"><?= e($order['order_number']) ?></div>
                                                    </td>
                                                    <td><?= e(format_price($order['amount'])) ?></td>
                                                    <td><?= e(format_percent((float) $order['commission_rate'])) ?></td>
                                                    <td><?= e(format_price($order['commission_amount'])) ?></td>
                                                    <td class="fw-semibold"><?= e(format_price($order['seller_payout'])) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Payout history</h2></div>
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th>Status</th><th>Amount</th></tr></thead>
                                        <tbody>
                                            <?php if (!$payouts): ?>
                                                <tr><td colspan="5" class="text-center text-secondary py-4">No payouts recorded yet.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach ($payouts as $payout): ?>
                                                <tr>
                                                    <td><?= e(format_datetime($payout['created_at'])) ?></td>
                                                    <td><?= e(humanize($payout['method'])) ?></td>
                                                    <td><?= e($payout['reference_code'] ?: '—') ?></td>
                                                    <td><?= status_badge($payout['status']) ?></td>
                                                    <td class="fw-semibold"><?= e(format_price($payout['amount'])) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="col-xl-5">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Your agreements</h2></div>
                                <div class="card-body">
                                    <?php if (!$agreements): ?>
                                        <p class="text-secondary small mb-0">No agreement yet. The default marketplace commission is <?= e(format_percent(default_commission_rate())) ?>.</p>
                                    <?php endif; ?>
                                    <?php foreach ($agreements as $agreement): ?>
                                        <div class="border-bottom pb-3 mb-3">
                                            <div class="d-flex align-items-start justify-content-between gap-2">
                                                <strong><?= e($agreement['title']) ?></strong>
                                                <?= status_badge($agreement['status']) ?>
                                            </div>
                                            <div class="small text-secondary mt-1">
                                                Commission <?= e(format_percent((float) $agreement['commission_rate'])) ?>
                                                <?php if ($agreement['starts_at']): ?> · from <?= e(format_datetime($agreement['starts_at'])) ?><?php endif; ?>
                                                <?php if ($agreement['ends_at']): ?> · until <?= e(format_datetime($agreement['ends_at'])) ?><?php endif; ?>
                                            </div>
                                            <?php if (!empty($agreement['terms'])): ?>
                                                <p class="small mb-0 mt-2"><?= nl2br(e($agreement['terms'])) ?></p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <p class="small text-secondary mb-0">Commission rates are set by the admin team in your seller agreement.</p>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-body">
                                    <h2 class="h5">How commission works</h2>
                                    <p class="text-secondary small mb-2">The marketplace deducts the agreed commission from each completed sale. The rest is your seller payout.</p>
                                    <div class="display-6 fw-bold text-danger"><?= e(format_percent($activeAgreement ? (float) $activeAgreement['commission_rate'] : default_commission_rate())) ?></div>
                                    <p class="text-secondary small mb-0">Current active rate</p>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($tab === 'feedback'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=seller_feedback&amp;format=csv"><i class="bi bi-download me-1"></i>Download feedback CSV</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=seller_feedback&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a></div>
                    <div class="row g-4">
                        <div class="col-lg-4">
                            <div class="card bb-card border-0">
                                <div class="card-body text-center">
                                    <div class="display-4 fw-bold"><?= e(number_format($rating['average'], 1)) ?></div>
                                    <div class="mb-2"><?= rating_stars($rating['average'], $rating['count']) ?></div>
                                    <p class="text-secondary mb-0"><?= (int) $rating['count'] ?> visible review<?= $rating['count'] === 1 ? '' : 's' ?></p>
                                    <?php if ($bestSeller): ?>
                                        <span class="badge text-bg-success mt-3"><i class="bi bi-trophy me-1"></i>Top-rated seller</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-8">
                            <?php if (!$feedback): ?>
                                <div class="card bb-card border-0"><div class="card-body text-center py-5">
                                    <i class="bi bi-chat-square-heart text-secondary" style="font-size: 2.5rem;"></i>
                                    <h3 class="h5 mt-3">No feedback yet</h3>
                                    <p class="text-secondary mb-0">Buyers can rate you after a completed order.</p>
                                </div></div>
                            <?php endif; ?>
                            <?php foreach ($feedback as $review): ?>
                                <article class="card bb-card border-0 mb-3">
                                    <div class="card-body">
                                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                            <div>
                                                <strong><?= e($review['reviewer_name']) ?></strong>
                                                <div class="small text-secondary">
                                                    <?= e(format_datetime($review['created_at'])) ?>
                                                    <?php if ($review['order_number']): ?> · <?= e($review['order_number']) ?><?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="text-end">
                                                <?= rating_stars((float) $review['rating']) ?>
                                                <div class="mt-1"><?= status_badge($review['status']) ?></div>
                                            </div>
                                        </div>
                                        <p class="mb-0"><?= nl2br(e($review['comment'])) ?></p>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </div>

                <?php else: ?>
                    <div class="row g-4">
                        <div class="col-xl-7">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Seller profile</h2></div>
                                <div class="card-body">
                                    <dl class="row mb-0">
                                        <dt class="col-sm-4 text-secondary fw-normal">Full name</dt>
                                        <dd class="col-sm-8"><?= e($user['full_name']) ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Email</dt>
                                        <dd class="col-sm-8"><?= e($user['email']) ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Phone</dt>
                                        <dd class="col-sm-8"><?= e($user['phone'] ?: 'Not provided') ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">CNIC</dt>
                                        <dd class="col-sm-8"><?= e(format_cnic($user['cnic'])) ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Business</dt>
                                        <dd class="col-sm-8"><?= e($user['business_name'] ?: 'Not provided') ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Address</dt>
                                        <dd class="col-sm-8"><?= e($user['business_address'] ?: 'Not provided') ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">City</dt>
                                        <dd class="col-sm-8"><?= e($user['city'] ?: 'Not provided') ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">About</dt>
                                        <dd class="col-sm-8"><?= $user['seller_bio'] ? nl2br(e($user['seller_bio'])) : 'Not provided' ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Bank verification</dt>
                                        <dd class="col-sm-8"><?= status_badge($user['bank_verification_status'] ?? 'unverified', bank_verification_label($user['bank_verification_status'] ?? 'unverified')) ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Bank</dt>
                                        <dd class="col-sm-8"><?= e($user['bank_name'] ?: 'Not provided') ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Account title</dt>
                                        <dd class="col-sm-8"><?= e($user['bank_account_title'] ?: 'Not provided') ?></dd>
                                        <dt class="col-sm-4 text-secondary fw-normal">Account / IBAN</dt>
                                        <dd class="col-sm-8 font-monospace"><?= e(mask_bank_account($user['bank_account_number'] ?? '')) ?></dd>
                                    </dl>
                                    <a class="btn btn-dark mt-3" href="seller-profile.php">Edit profile & verification</a>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Account safety</h2></div>
                                <div class="card-body">
                                    <p class="mb-2">Verification: <?= verification_badge($user['verification_status']) ?></p>
                                    <p class="mb-2">Trust status: <?= trust_badge($user['trust_status']) ?></p>
                                    <?php if (!empty($user['verification_note'])): ?>
                                        <div class="alert alert-info"><strong>Admin note:</strong> <?= nl2br(e($user['verification_note'])) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($user['bank_verification_note'])): ?>
                                        <div class="alert alert-secondary mb-0"><strong>Bank review note:</strong> <?= nl2br(e($user['bank_verification_note'])) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-xl-5">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-body">
                                    <h2 class="h5">Verification status</h2>
                                    <div class="mb-3"><?= verification_badge($user['verification_status']) ?></div>
                                    <p class="text-secondary small">
                                        <?= $user['verification_status'] === 'verified'
                                            ? 'Your account is verified. Keep your business details current.'
                                            : 'Submit or update your CNIC, business name, and address. The admin team will review the request.' ?>
                                    </p>
                                    <a class="btn btn-danger" href="seller-profile.php">Update verification details</a>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-body">
                                    <h2 class="h5">Account</h2>
                                    <p class="mb-1">Role: <?= status_badge($user['role'], humanize($user['role'])) ?></p>
                                    <p class="mb-1">Status: <?= status_badge($user['status']) ?></p>
                                    <p class="mb-0">Joined: <?= e(format_datetime($user['created_at'])) ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
