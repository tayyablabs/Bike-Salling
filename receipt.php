<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

if (!$orderId) {
    flash('Choose a valid order receipt.', 'error');
    redirect(is_logged_in() ? (is_admin() ? 'admin.php?tab=orders' : 'orders.php') : 'login.php');
}

if (!is_logged_in()) {
    flash('Please log in to view your receipt.', 'error');
    redirect('login.php?next=' . rawurlencode('receipt.php?order_id=' . $orderId));
}

$pdo = db();
$statement = $pdo->prepare(
    "SELECT o.*,
            b.title, b.brand, b.model, b.model_year, b.image_path, b.city AS bike_city,
            buyer.full_name AS buyer_name, buyer.email AS buyer_email, buyer.phone AS buyer_phone,
            seller.full_name AS seller_name, seller.email AS seller_email,
            buyer.bank_name AS buyer_bank_name,
            q.carrier_name, q.pickup_location, q.origin_city, q.destination_city,
            p.id AS payment_id, p.method AS payment_method, p.payment_option,
            p.status AS payment_status, p.gateway AS payment_gateway,
            p.gateway_reference AS payment_gateway_reference,
            p.card_brand AS payment_card_brand, p.card_last4 AS payment_card_last4,
            p.amount AS payment_amount, p.advance_amount AS payment_advance,
            p.delivery_fee AS payment_delivery_fee, p.balance_due AS payment_balance_due,
            p.balance_status AS payment_balance_status,
            p.balance_method AS payment_balance_method,
            p.balance_gateway AS payment_balance_gateway,
            p.balance_reference AS payment_balance_reference,
            p.balance_paid_at AS payment_balance_paid_at,
            p.escrow_status AS payment_escrow_status,
            p.receipt_number AS payment_receipt_number,
            p.receipt_issued_at AS payment_receipt_issued_at,
            p.paid_at AS payment_paid_at,
            p.released_at AS payment_released_at,
            p.release_reference AS payment_release_reference,
            p.release_note AS payment_release_note,
            p.refund_status AS payment_refund_status,
            p.refunded_amount AS payment_refunded_amount,
            p.refunded_at AS payment_refunded_at
     FROM bb_orders o
     INNER JOIN bb_bikes b ON b.id = o.bike_id
     INNER JOIN bb_users buyer ON buyer.id = o.buyer_id
     INNER JOIN bb_users seller ON seller.id = o.seller_id
     LEFT JOIN bb_payments p ON p.order_id = o.id
     LEFT JOIN bb_delivery_quotes q ON q.order_id = o.id
     WHERE o.id = :id
     LIMIT 1"
);
$statement->execute(['id' => $orderId]);
$order = $statement->fetch();

if (!$order) {
    http_response_code(404);
    $pageTitle = 'Receipt not found';
    require VIEW_PATH . '/header.php';
    ?>
    <main id="main-content" class="container py-5">
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-receipt text-secondary" style="font-size: 3rem;"></i>
                <h1 class="h3 mt-3">Receipt not found</h1>
                <p class="text-secondary">That order could not be found.</p>
                <a class="btn btn-dark" href="orders.php">Back to orders</a>
            </div>
        </div>
    </main>
    <?php
    require VIEW_PATH . '/footer.php';
    exit;
}

$isAdminViewer = is_admin();
$isBuyerOwner = (int) $order['buyer_id'] === (int) current_user_id();

if (!$isAdminViewer && !$isBuyerOwner) {
    http_response_code(403);
    $pageTitle = 'Receipt unavailable';
    require VIEW_PATH . '/header.php';
    ?>
    <main id="main-content" class="container py-5">
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-shield-lock text-secondary" style="font-size: 3rem;"></i>
                <h1 class="h3 mt-3">Receipt unavailable</h1>
                <p class="text-secondary">You do not have permission to view this receipt.</p>
                <a class="btn btn-dark" href="index.php">Back to marketplace</a>
            </div>
        </div>
    </main>
    <?php
    require VIEW_PATH . '/footer.php';
    exit;
}

$receiptNumber = trim((string) ($order['receipt_number'] ?? ''));
if ($receiptNumber === '') {
    $receiptNumber = trim((string) ($order['payment_receipt_number'] ?? ''));
}

$eventsStatement = $pdo->prepare(
    'SELECT * FROM bb_escrow_events WHERE order_id = :order_id ORDER BY created_at, id'
);
$eventsStatement->execute(['order_id' => $orderId]);
$events = $eventsStatement->fetchAll();

$payoutStatement = $pdo->prepare('SELECT * FROM bb_payouts WHERE order_id = :order_id LIMIT 1');
$payoutStatement->execute(['order_id' => $orderId]);
$payout = $payoutStatement->fetch() ?: null;

$price = round((float) $order['amount'], 2);
$advance = round((float) $order['advance_amount'], 2);
$deliveryFee = round((float) $order['delivery_fee'], 2);
$balanceDue = round((float) $order['balance_due'], 2);
$balancePaid = (string) ($order['payment_balance_status'] ?? '') === 'paid'
    || in_array((string) ($order['escrow_status'] ?? ''), ['balance_held', 'released'], true);
$totalPaid = round($advance + $deliveryFee + ($balancePaid ? $balanceDue : 0), 2);
$commission = round((float) $order['commission_amount'], 2);
$sellerPayout = round((float) $order['seller_payout'], 2);
$issuedAt = $order['payment_receipt_issued_at'] ?? $order['receipt_issued_at'] ?? null;

$pageTitle = $receiptNumber !== '' ? 'Receipt ' . $receiptNumber : 'Order receipt';
$pageDescription = 'Payment receipt and escrow record for order ' . $order['order_number'] . '.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container py-4 py-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="bb-eyebrow text-danger">PAYMENT RECEIPT</span>
            <h1 class="fw-bold mb-1"><?= $receiptNumber !== '' ? 'Receipt ' . e($receiptNumber) : 'Order receipt' ?></h1>
            <p class="text-secondary mb-0">Order <?= e($order['order_number']) ?> · <?= e(format_datetime($order['created_at'])) ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($receiptNumber !== ''): ?>
                <button class="btn btn-dark" type="button" data-print-report><i class="bi bi-printer me-1"></i>Print / Save PDF</button>
            <?php endif; ?>
            <a class="btn btn-outline-dark" href="<?= $isAdminViewer ? 'admin.php?tab=orders' : 'orders.php' ?>"><i class="bi bi-arrow-left me-1"></i>Back to <?= $isAdminViewer ? 'orders' : 'my orders' ?></a>
        </div>
    </div>

    <?php if ($receiptNumber === ''): ?>
        <div class="alert alert-warning">
            <i class="bi bi-hourglass-split me-1"></i>
            This receipt has not been issued yet. It becomes available once your balance payment is verified and held in escrow.
        </div>
    <?php endif; ?>

    <article class="card bb-card border-0 mb-4 bb-receipt">
        <div class="card-body p-4">
            <div class="row g-4 pb-4 border-bottom">
                <div class="col-md-6">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <img src="<?= e(asset_url('assets/images/logo.png')) ?>" alt="" width="140" height="56" class="bb-receipt-logo">
                    </div>
                    <p class="small text-secondary mb-0">
                        Bike Bazaar Marketplace<br>
                        <?= e(config('contact.address', 'Rana Colony, Gujranwala, Punjab, Pakistan')) ?><br>
                        <?= e(config('contact.email', '')) ?>
                    </p>
                </div>
                <div class="col-md-6 text-md-end">
                    <h2 class="h5 mb-1">Official payment receipt</h2>
                    <p class="small mb-1">Receipt no: <strong><?= e($receiptNumber !== '' ? $receiptNumber : 'Pending') ?></strong></p>
                    <p class="small mb-1">Order no: <strong><?= e($order['order_number']) ?></strong></p>
                    <p class="small mb-1">Issued: <strong><?= $issuedAt ? e(format_datetime($issuedAt)) : 'Pending' ?></strong></p>
                    <p class="small mb-0">Status: <?= status_badge($order['status']) ?> <?= status_badge($order['escrow_status'] ?? 'pending', 'Escrow ' . humanize($order['escrow_status'] ?? 'pending')) ?></p>
                </div>
            </div>

            <div class="row g-4 py-4">
                <div class="col-md-6">
                    <h2 class="h6 text-uppercase text-secondary">Buyer</h2>
                    <p class="mb-1"><strong><?= e($order['buyer_name']) ?></strong></p>
                    <p class="small text-secondary mb-1"><?= e($order['buyer_email']) ?></p>
                    <?php if (!empty($order['buyer_phone'])): ?>
                        <p class="small text-secondary mb-1"><?= e($order['buyer_phone']) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($order['delivery_city'])): ?>
                        <p class="small text-secondary mb-0">Collection city: <?= e($order['delivery_city']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <h2 class="h6 text-uppercase text-secondary">Seller</h2>
                    <p class="mb-1"><strong><?= e($order['seller_name']) ?></strong></p>
                    <p class="small text-secondary mb-1"><?= e($order['seller_email']) ?></p>
                    <?php if (!empty($order['carrier_name'])): ?>
                        <p class="small text-secondary mb-0">
                            Carrier: <?= e($order['carrier_name']) ?>
                            <?php if (!empty($order['pickup_location'])): ?> · <?= e($order['pickup_location']) ?><?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table align-middle bb-receipt-table">
                    <thead>
                        <tr>
                            <th scope="col">Bike</th>
                            <th scope="col" class="text-end">Price</th>
                            <th scope="col" class="text-end">Advance paid</th>
                            <th scope="col" class="text-end">Carrier fee</th>
                            <th scope="col" class="text-end">Balance paid</th>
                            <th scope="col" class="text-end">Total paid</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <strong><?= e($order['title']) ?></strong>
                                <div class="small text-secondary"><?= e($order['brand'] . ' ' . $order['model'] . ' ' . $order['model_year']) ?></div>
                            </td>
                            <td class="text-end"><?= e(format_price($price)) ?></td>
                            <td class="text-end"><?= e(format_price($advance)) ?></td>
                            <td class="text-end"><?= e(format_price($deliveryFee)) ?></td>
                            <td class="text-end"><?= $balancePaid ? e(format_price($balanceDue)) : 'Pending' ?></td>
                            <td class="text-end fw-semibold"><?= e(format_price($totalPaid)) ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="5" class="text-end">Total paid</th>
                            <th class="text-end fs-5"><?= e(format_price($totalPaid)) ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="row g-4 pt-2">
                <div class="col-md-6">
                    <h2 class="h6 text-uppercase text-secondary">Payment record</h2>
                    <dl class="row small mb-0">
                        <dt class="col-6 text-secondary fw-normal">Advance method</dt>
                        <dd class="col-6 text-end mb-1"><?= e(($order['payment_method'] ?? '') === 'card' ? 'Bank card' : humanize((string) ($order['payment_method'] ?? '—'))) ?></dd>
                        <?php if (!empty($order['payment_card_brand']) && !empty($order['payment_card_last4'])): ?>
                            <dt class="col-6 text-secondary fw-normal">Card</dt>
                            <dd class="col-6 text-end mb-1"><?= e($order['payment_card_brand']) ?> •••• <?= e($order['payment_card_last4']) ?></dd>
                        <?php endif; ?>
                        <dt class="col-6 text-secondary fw-normal">Balance status</dt>
                        <dd class="col-6 text-end mb-1"><?= status_badge($order['payment_balance_status'] ?? 'pending', humanize($order['payment_balance_status'] ?? 'pending')) ?></dd>
                        <?php if (!empty($order['payment_balance_method'])): ?>
                            <dt class="col-6 text-secondary fw-normal">Balance method</dt>
                            <dd class="col-6 text-end mb-1"><?= e(humanize((string) $order['payment_balance_method'])) ?></dd>
                        <?php endif; ?>
                        <?php if (!empty($order['payment_balance_reference'])): ?>
                            <dt class="col-6 text-secondary fw-normal">Balance reference</dt>
                            <dd class="col-6 text-end mb-1 text-break font-monospace"><?= e($order['payment_balance_reference']) ?></dd>
                        <?php endif; ?>
                        <?php if (!empty($order['payment_balance_paid_at'])): ?>
                            <dt class="col-6 text-secondary fw-normal">Balance paid</dt>
                            <dd class="col-6 text-end mb-1"><?= e(format_datetime($order['payment_balance_paid_at'])) ?></dd>
                        <?php endif; ?>
                        <dt class="col-6 text-secondary fw-normal">Escrow status</dt>
                        <dd class="col-6 text-end mb-0"><?= status_badge($order['escrow_status'] ?? 'pending', humanize($order['escrow_status'] ?? 'pending')) ?></dd>
                    </dl>
                </div>
                <div class="col-md-6">
                    <h2 class="h6 text-uppercase text-secondary">Settlement</h2>
                    <dl class="row small mb-0">
                        <dt class="col-6 text-secondary fw-normal">Marketplace commission</dt>
                        <dd class="col-6 text-end mb-1"><?= e(format_price($commission)) ?> (<?= e(format_percent((float) $order['commission_rate'])) ?>)</dd>
                        <dt class="col-6 text-secondary fw-normal">Seller net payout</dt>
                        <dd class="col-6 text-end mb-1 fw-semibold"><?= e(format_price($sellerPayout)) ?></dd>
                        <dt class="col-6 text-secondary fw-normal">Payout status</dt>
                        <dd class="col-6 text-end mb-1"><?= status_badge($order['payout_status'] ?? 'pending') ?></dd>
                        <?php if ($payout): ?>
                            <dt class="col-6 text-secondary fw-normal">Payout reference</dt>
                            <dd class="col-6 text-end mb-1 text-break font-monospace"><?= e($payout['reference_code'] ?: '—') ?></dd>
                            <dt class="col-6 text-secondary fw-normal">Payout method</dt>
                            <dd class="col-6 text-end mb-1"><?= e(humanize((string) $payout['method'])) ?></dd>
                            <dt class="col-6 text-secondary fw-normal">Released</dt>
                            <dd class="col-6 text-end mb-0"><?= !empty($payout['paid_at']) ? e(format_datetime($payout['paid_at'])) : '—' ?></dd>
                        <?php elseif (!empty($order['release_reference'] ?? null)): ?>
                            <dt class="col-6 text-secondary fw-normal">Release reference</dt>
                            <dd class="col-6 text-end mb-0 text-break font-monospace"><?= e($order['release_reference']) ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>
            </div>

            <p class="small text-secondary border-top pt-3 mt-4 mb-0">
                This receipt records funds held in escrow by Bike Bazaar and released to the seller after admin verification.
                The buyer's receipt is issued when the remaining balance is verified. Keep this receipt for your records.
            </p>
        </div>
    </article>

    <div class="card bb-card border-0">
        <div class="card-header bg-transparent"><h2 class="h5 mb-0">Escrow activity</h2></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Date</th><th>Event</th><th>Status</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th><th>Note</th></tr>
                </thead>
                <tbody>
                    <?php if (!$events): ?>
                        <tr><td colspan="7" class="text-center text-secondary py-4">No escrow activity has been recorded yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($events as $event): ?>
                        <tr>
                            <td class="small text-nowrap"><?= e(format_datetime($event['created_at'])) ?></td>
                            <td><?= e(humanize((string) $event['event_type'])) ?></td>
                            <td><?= status_badge($event['status']) ?></td>
                            <td class="small"><?= e($event['method'] ? humanize((string) $event['method']) : '—') ?></td>
                            <td class="small text-break font-monospace"><?= e($event['reference'] ?: '—') ?></td>
                            <td class="text-end text-nowrap"><?= e(format_price($event['amount'])) ?></td>
                            <td class="small text-secondary"><?= e($event['note'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
