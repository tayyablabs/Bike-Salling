<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_buyer_area();

$pdo = db();
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');
    $bikeId = filter_input(INPUT_POST, 'bike_id', FILTER_VALIDATE_INT);

    if (!$bikeId) {
        flash('Invalid bike selection.', 'error');
        redirect('cart.php');
    }

    if ($action === 'add') {
        $statement = $pdo->prepare(
            'SELECT id, seller_id, status, listing_type FROM bb_bikes WHERE id = :id'
        );
        $statement->execute(['id' => $bikeId]);
        $bike = $statement->fetch();

        if (!$bike) {
            flash('That bike could not be found.', 'error');
        } elseif ($bike['listing_type'] === 'auction') {
            flash('Auctions are won by bidding, not added to the cart.', 'error');
        } elseif ($bike['status'] !== 'available') {
            flash('This bike is no longer available.', 'error');
        } elseif ((int) $bike['seller_id'] === $userId) {
            flash('You cannot add your own listing to your cart.', 'error');
        } else {
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO bb_cart_items (user_id, bike_id) VALUES (:user_id, :bike_id)'
            );
            $insert->execute([
                'user_id' => $userId,
                'bike_id' => $bikeId,
            ]);

            flash(
                $insert->rowCount() > 0 ? 'Bike added to your cart.' : 'This bike is already in your cart.',
                $insert->rowCount() > 0 ? 'success' : 'info'
            );
        }
    } elseif ($action === 'remove') {
        $delete = $pdo->prepare(
            'DELETE FROM bb_cart_items WHERE user_id = :user_id AND bike_id = :bike_id'
        );
        $delete->execute([
            'user_id' => $userId,
            'bike_id' => $bikeId,
        ]);

        flash('Bike removed from your cart.');
    } else {
        flash('Unknown cart action.', 'error');
    }

    redirect('cart.php');
}

$statement = $pdo->prepare(
    "SELECT b.*, c.id AS cart_id
     FROM bb_cart_items c
     INNER JOIN bb_bikes b ON b.id = c.bike_id
     WHERE c.user_id = :user_id
     ORDER BY c.created_at DESC"
);
$statement->execute(['user_id' => $userId]);
$items = $statement->fetchAll();

$total = 0.0;
$availableCount = 0;
$availablePrices = [];

foreach ($items as $item) {
    $isAvailable = $item['status'] === 'available'
        && $item['listing_type'] === 'fixed'
        && (int) $item['seller_id'] !== $userId;

    if ($isAvailable) {
        $total += (float) $item['price'];
        $availablePrices[] = (float) $item['price'];
        $availableCount++;
    }
}

$checkoutTotals = payment_checkout_totals($availablePrices);

$pageTitle = 'Your cart';
$pageDescription = 'Review the motorcycles you shortlisted before checkout.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container-fluid px-3 px-xl-4 py-4">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
        <div>
            <span class="bb-eyebrow text-danger">YOUR SHORTLIST</span>
            <h1 class="fw-bold mb-1">Your cart</h1>
            <p class="text-secondary mb-0">Review your shortlisted bikes before checkout.</p>
        </div>
        <a class="btn btn-outline-dark" href="index.php#bikes">Continue browsing</a>
    </div>

    <?php if (!$items): ?>
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-cart-x text-secondary" style="font-size: 3rem;"></i>
                <h2 class="h4 mt-3">Your cart is empty</h2>
                <p class="text-secondary">Add a bike from the marketplace to start checkout.</p>
                <a class="btn btn-dark" href="index.php#bikes">Browse bikes</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-xl-8">
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($items as $item): ?>
                        <?php
                        $isAvailable = $item['status'] === 'available'
                            && $item['listing_type'] === 'fixed'
                            && (int) $item['seller_id'] !== $userId;
                        $cartImages = bike_gallery_images_for((int) $item['id'], (string) ($item['image_path'] ?? ''));
                        $cartImagePath = $cartImages[0]['path'] ?? null;
                        ?>
                        <article class="card bb-card border-0">
                            <div class="card-body">
                                <div class="row g-3 align-items-center">
                                    <div class="col-4 col-sm-3">
                                        <a class="bb-cart-image-link" href="bike.php?id=<?= (int) $item['id'] ?>" aria-label="View <?= e($item['title']) ?> photos">
                                            <img class="img-fluid rounded bb-cart-image" src="<?= e(image_url($cartImagePath)) ?>" alt="<?= e($item['title']) ?>" loading="lazy" decoding="async">
                                        </a>
                                    </div>
                                    <div class="col-8 col-sm-5">
                                        <h2 class="h5 mb-1"><a class="text-dark text-decoration-none" href="bike.php?id=<?= (int) $item['id'] ?>"><?= e($item['title']) ?></a></h2>
                                        <p class="small text-secondary mb-1"><?= e($item['city']) ?> · <?= e(humanize($item['status'])) ?></p>
                                        <strong class="text-danger"><?= e(format_price($item['price'])) ?></strong>
                                        <?php if (!$isAvailable): ?>
                                            <p class="small text-danger mb-0 mt-1">This bike cannot be ordered right now. Remove it or continue browsing.</p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-12 col-sm-4 d-flex flex-sm-column gap-2 justify-content-end">
                                        <a class="btn btn-sm btn-outline-dark" href="bike.php?id=<?= (int) $item['id'] ?>">Details</a>
                                        <form method="post" action="cart.php" data-confirm="Remove this bike from your cart?">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="bike_id" value="<?= (int) $item['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger w-100" type="submit">Remove</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card bb-card border-0 position-sticky" style="top: 90px;">
                    <div class="card-header bg-transparent"><h2 class="h5 mb-0">Checkout</h2></div>
                    <div class="card-body">
                        <?php if ($availableCount > 0): ?>
                            <div class="vstack gap-2 border-bottom pb-3 mb-3">
                                <div class="d-flex justify-content-between">
                                    <span class="text-secondary"><?= $availableCount ?> bike<?= $availableCount === 1 ? '' : 's' ?></span>
                                    <strong><?= e(format_price($checkoutTotals['bike_total'])) ?></strong>
                                </div>
                                <div class="d-flex justify-content-between small">
                                    <span class="text-secondary">Refundable advance</span>
                                    <span><?= e(format_price($checkoutTotals['advance_total'])) ?></span>
                                </div>
                                <div class="d-flex justify-content-between small">
                                    <span class="text-secondary">Carrier route quote</span>
                                    <span>Request before payment</span>
                                </div>
                                <div class="d-flex justify-content-between border-top pt-2">
                                    <span class="fw-semibold">Next step</span>
                                    <strong class="text-danger fs-5">Get route quote</strong>
                                </div>
                                <div class="d-flex justify-content-between small">
                                    <span class="text-secondary">Balance after inspection</span>
                                    <span><?= e(format_price($checkoutTotals['balance_total'])) ?></span>
                                </div>
                            </div>
                            <div class="alert alert-light border small mb-3">
                                <i class="bi bi-shield-check text-danger me-1"></i>
                                Transport is quoted from each seller city to your destination city. You collect the bike from the named carrier office; no home delivery is included.
                            </div>
                            <a class="btn btn-danger btn-lg w-100" href="checkout.php">
                                Continue to secure checkout <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                            <p class="small text-secondary text-center mt-2 mb-0"><i class="bi bi-lock me-1"></i>Card or bank transfer · CSRF protected</p>
                        <?php else: ?>
                            <div class="alert alert-warning mb-0">
                                <strong>No available bikes to order.</strong>
                                <p class="mb-0 small">The bikes in your cart are no longer available. Remove them and add another listing.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
