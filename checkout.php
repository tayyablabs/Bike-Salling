<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_buyer_area();

$pdo = db();
$userId = (int) current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    redirect('payment.php');
}

$statement = $pdo->prepare(
    "SELECT b.*
     FROM bb_cart_items c
     INNER JOIN bb_bikes b ON b.id = c.bike_id
     WHERE c.user_id = :user_id
     ORDER BY c.created_at DESC"
);
$statement->execute(['user_id' => $userId]);
$items = $statement->fetchAll();

$available = [];
$prices = [];

foreach ($items as $item) {
    if (
        $item['status'] === 'available'
        && $item['listing_type'] === 'fixed'
        && (int) $item['seller_id'] !== $userId
    ) {
        $available[] = $item;
        $prices[] = (float) $item['price'];
    }
}

$totals = payment_checkout_totals($prices);
$hasItems = $available !== [];

$pageTitle = 'Secure checkout';
$pageDescription = 'Review your bike order and continue to a card or bank-transfer payment.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container-fluid px-3 px-xl-4 py-4">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
        <div>
            <span class="bb-eyebrow text-danger">SECURE CHECKOUT</span>
            <h1 class="fw-bold mb-1">Review your order</h1>
            <p class="text-secondary mb-0">Confirm the bikes and destination city, then review carrier-office collection quotes before payment.</p>
        </div>
        <a class="btn btn-outline-dark" href="cart.php"><i class="bi bi-arrow-left me-1"></i>Back to cart</a>
    </div>

    <?php if (!$hasItems): ?>
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-cart-x text-secondary" style="font-size: 3rem;"></i>
                <h2 class="h4 mt-3">Nothing available to check out</h2>
                <p class="text-secondary">Your cart may be empty, or the bikes are no longer available.</p>
                <a class="btn btn-dark" href="index.php#bikes">Browse bikes</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-xl-8">
                <div class="card bb-card border-0 mb-4">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <h2 class="h5 mb-0">Your bikes</h2>
                        <span class="badge text-bg-dark"><?= count($available) ?></span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col">Bike</th>
                                        <th scope="col" class="text-end">Price</th>
                                        <th scope="col" class="text-end">Advance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($available as $item): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-3">
                                                    <img class="bb-thumb" src="<?= e(image_url($item['image_path'])) ?>" alt="<?= e($item['title']) ?>">
                                                    <div>
                                                        <strong class="d-block"><?= e($item['title']) ?></strong>
                                                        <span class="small text-secondary"><?= e($item['brand']) ?> · <?= e($item['city']) ?> · <?= e(humanize($item['bike_condition'])) ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-end"><?= e(format_price($item['price'])) ?></td>
                                            <td class="text-end"><?= e(format_price(payment_advance_amount((float) $item['price']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card bb-card border-0">
                    <div class="card-header bg-transparent"><h2 class="h5 mb-0">How city-to-city bike collection works</h2></div>
                    <div class="card-body">
                        <div class="bb-trust-item">
                            <span class="bb-trust-icon"><i class="bi bi-credit-card-2-front"></i></span>
                            <div>
                                <strong class="d-block">1. Pay a refundable advance online</strong>
                                <span class="small text-secondary">Use a bank card or manual bank transfer. The advance reserves the bike and is adjusted against the final price if you accept it.</span>
                            </div>
                        </div>
                        <div class="bb-trust-item">
                            <span class="bb-trust-icon"><i class="bi bi-search"></i></span>
                            <div>
                                <strong class="d-block">2. Collect and inspect at the carrier office</strong>
                                <span class="small text-secondary">The carrier transports the bike between cities. You collect it from the named transport-company office; home delivery is not included. Check the condition and documents before paying the balance.</span>
                            </div>
                        </div>
                        <div class="bb-trust-item">
                            <span class="bb-trust-icon"><i class="bi bi-check2-circle"></i></span>
                            <div>
                                <strong class="d-block">3a. Accept and pay the balance</strong>
                                <span class="small text-secondary">If you are happy after inspection, pay the remaining balance at handover. The advance is adjusted against the price.</span>
                            </div>
                        </div>
                        <div class="bb-trust-item">
                            <span class="bb-trust-icon"><i class="bi bi-arrow-counterclockwise"></i></span>
                            <div>
                                <strong class="d-block">3b. Decline and request a refund</strong>
                                <span class="small text-secondary">If you do not want the bike, follow the carrier's return process. The quoted transport fee may be non-refundable; your advance refund follows the marketplace policy.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card bb-card border-0 bb-checkout-summary">
                    <div class="card-header bg-transparent"><h2 class="h5 mb-0">Payment summary</h2></div>
                    <div class="card-body">
                        <div class="d-grid gap-2 mb-3">
                            <div class="d-flex justify-content-between"><span class="text-secondary">Bike total</span><span><?= e(format_price($totals['bike_total'])) ?></span></div>
                            <div class="d-flex justify-content-between"><span class="text-secondary">Refundable advance</span><span><?= e(format_price($totals['advance_total'])) ?></span></div>
                            <div class="d-flex justify-content-between"><span class="text-secondary">City-to-city carrier fee</span><span>Quote before payment</span></div>
                            <div class="d-flex justify-content-between border-top pt-2"><span class="fw-semibold">Next step</span><strong class="text-danger">Get route quote</strong></div>
                            <div class="d-flex justify-content-between small"><span class="text-secondary">Balance after inspection</span><span><?= e(format_price($totals['balance_total'])) ?></span></div>
                        </div>
                        <div class="alert alert-warning small">
                            <i class="bi bi-info-circle me-1"></i>
                            The buyer collects the bike from the carrier office in the destination city. Transport fees are confirmed before payment.
                        </div>
                        <a class="btn btn-danger btn-lg w-100" href="payment.php">
                            Continue to payment <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                        <p class="small text-secondary text-center mt-2 mb-0"><i class="bi bi-lock me-1"></i>No card details are stored on this site.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
