<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_buyer_area();
settle_expired_auctions();

$pdo = db();
$userId = (int) current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ajaxRequest = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

    if ($ajaxRequest && !csrf_valid()) {
        http_response_code(419);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Your security token is missing or expired. Refresh the page and try again.']);
        exit;
    }

    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if (in_array($action, ['accept_delivery', 'reject_delivery'], true)) {
        $orderId = (int) ($_POST['order_id'] ?? 0);

        try {
            settle_order_inspection(
                $orderId,
                $userId,
                $action === 'accept_delivery' ? 'accepted' : 'rejected'
            );
            flash(
                $action === 'accept_delivery'
                    ? 'Bike accepted at inspection. Pay the remaining balance into escrow to continue; the order completes after admin verification and seller payout release.'
                    : 'Bike rejected at inspection. Your advance refund request is recorded; transport charges follow carrier terms.'
            );
        } catch (Throwable $exception) {
            if (!($exception instanceof RuntimeException)) {
                error_log('Inspection update failed: ' . $exception->getMessage());
            }

            flash(
                $exception instanceof RuntimeException ? $exception->getMessage() : 'The inspection decision could not be saved.',
                'error'
            );
        }

        redirect('orders.php');
    }

    if ($action === 'submit_balance_transfer') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $reference = (string) ($_POST['balance_reference'] ?? '');

        try {
            if ($orderId < 1) {
                throw new RuntimeException('Choose a valid order.');
            }

            escrow_submit_balance_transfer($orderId, $userId, $reference);
            flash('Bank transfer reference submitted. The admin team will verify the balance and issue your receipt.');
        } catch (Throwable $exception) {
            if (!($exception instanceof RuntimeException)) {
                error_log('Balance transfer submission failed: ' . $exception->getMessage());
            }

            flash(
                $exception instanceof RuntimeException ? $exception->getMessage() : 'The bank transfer reference could not be submitted.',
                'error'
            );
        }

        redirect('orders.php');
    }

    if ($action === 'pay_balance_card') {
        $orderId = (int) ($_POST['order_id'] ?? 0);

        try {
            if ($orderId < 1) {
                throw new RuntimeException('Choose a valid order.');
            }

            $mode = payment_gateway_mode();

            if ($mode === 'safepay' && payment_safepay_configured()) {
                $checkoutUrl = escrow_start_balance_safepay($orderId, $userId);
                redirect($checkoutUrl);
            }

            if ($mode !== 'demo') {
                throw new RuntimeException('Online card payment is not configured. Choose bank transfer or contact support.');
            }

            $cardResult = payment_validate_card($_POST);

            if (!$cardResult['ok']) {
                throw new RuntimeException(implode(' ', $cardResult['errors']));
            }

            $completed = escrow_complete_balance_card_demo(
                $orderId,
                $userId,
                (string) $cardResult['brand'],
                (string) $cardResult['last4'],
                'balance-' . $orderId . '-' . bin2hex(random_bytes(8))
            );

            flash('Balance paid into escrow. Receipt ' . $completed['receipt_number'] . ' has been issued.');
        } catch (Throwable $exception) {
            if (!($exception instanceof RuntimeException)) {
                error_log('Balance card payment failed: ' . $exception->getMessage());
            }

            flash(
                $exception instanceof RuntimeException ? $exception->getMessage() : 'The balance card payment could not be completed.',
                'error'
            );
        }

        redirect('orders.php');
    }

    if ($action === 'feedback') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
        $comment = trim((string) ($_POST['comment'] ?? ''));

        $feedbackError = null;
        $feedbackStatusCode = 500;

        try {
            if ($orderId < 1 || $rating === false || $rating === null || $rating < 1 || $rating > 5) {
                throw new RuntimeException('Choose a rating from 1 to 5 stars.');
            }

            if (!valid_multiline_text($comment, 2000)) {
                throw new RuntimeException('Your review must be 2000 characters or fewer without control characters.');
            }

            $statement = $pdo->prepare(
                "SELECT o.*, b.title
                 FROM bb_orders o INNER JOIN bb_bikes b ON b.id = o.bike_id
                 WHERE o.id = :id AND o.buyer_id = :buyer_id LIMIT 1"
            );
            $statement->execute([
                'id'       => $orderId,
                'buyer_id' => $userId,
            ]);
            $order = $statement->fetch();

            if (!$order) {
                throw new RuntimeException('That order could not be found in your purchases.');
            }

            if ($order['status'] !== 'completed') {
                throw new RuntimeException('You can leave feedback after the order is completed.');
            }

            $existing = $pdo->prepare('SELECT COUNT(*) FROM bb_feedback WHERE order_id = :order_id AND reviewer_id = :reviewer_id');
            $existing->execute([
                'order_id'    => $orderId,
                'reviewer_id' => $userId,
            ]);

            if ((int) $existing->fetchColumn() > 0) {
                throw new RuntimeException('You have already reviewed this order.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO bb_feedback (order_id, seller_id, reviewer_id, rating, comment, status)
                 VALUES (:order_id, :seller_id, :reviewer_id, :rating, :comment, :status)'
            );
            $insert->execute([
                'order_id'    => $orderId,
                'seller_id'   => (int) $order['seller_id'],
                'reviewer_id' => $userId,
                'rating'      => $rating,
                'comment'     => $comment !== '' ? $comment : null,
                'status'      => 'visible',
            ]);

            notify_user(
                (int) $order['seller_id'],
                'New buyer feedback',
                'You received a ' . $rating . '-star review for “' . $order['title'] . '”.',
                $rating >= 4 ? 'success' : 'info',
                'seller.php?tab=feedback'
            );

            if (!$ajaxRequest) {
                flash('Thanks for your feedback.');
            }
        } catch (Throwable $exception) {
            if (!($exception instanceof RuntimeException)) {
                error_log('Feedback submission failed: ' . $exception->getMessage());
            }

            $feedbackError = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Your feedback could not be saved.';
            $feedbackStatusCode = $exception instanceof RuntimeException ? 422 : 500;

            if (!$ajaxRequest) {
                flash($feedbackError, 'error');
            }
        }

        if ($ajaxRequest) {
            header('Content-Type: application/json; charset=utf-8');

            if ($feedbackError !== null) {
                http_response_code($feedbackStatusCode);
                echo json_encode(['success' => false, 'message' => $feedbackError]);
            } else {
                echo json_encode([
                    'success' => true,
                    'message' => 'Thanks for your feedback.',
                    'rating' => $rating,
                ]);
            }

            exit;
        }

        redirect('orders.php');
    }

    flash('Unknown order action.', 'error');
    redirect('orders.php');
}

$statement = $pdo->prepare(
    "SELECT
        o.*,
        b.title,
        b.image_path,
        b.city AS origin_city,
        buyer.full_name AS buyer_name,
        seller.full_name AS seller_name,
        q.carrier_name,
        q.pickup_location,
        p.id AS payment_id,
        p.method,
        p.status AS payment_status,
        p.payment_option,
        p.advance_amount AS paid_advance,
        p.delivery_fee AS paid_delivery_fee,
        p.balance_due AS payment_balance_due,
        p.balance_status,
        p.balance_method,
        p.balance_gateway,
        p.balance_reference,
        p.balance_paid_at,
        p.escrow_status AS payment_escrow_status,
        p.receipt_number AS payment_receipt_number,
        p.receipt_issued_at AS payment_receipt_issued_at,
        p.card_brand,
        p.card_last4,
        p.refund_status AS payment_refund_status,
        p.refund_due_at AS payment_refund_due_at,
        p.refunded_amount,
        f.id AS feedback_id,
        f.rating AS feedback_rating
     FROM bb_orders o
     INNER JOIN bb_bikes b ON b.id = o.bike_id
     INNER JOIN bb_users buyer ON buyer.id = o.buyer_id
     INNER JOIN bb_users seller ON seller.id = o.seller_id
     LEFT JOIN bb_payments p ON p.order_id = o.id
     LEFT JOIN bb_delivery_quotes q ON q.order_id = o.id
     LEFT JOIN bb_feedback f ON f.order_id = o.id AND f.reviewer_id = :reviewer_id
     WHERE o.buyer_id = :buyer_id
     ORDER BY o.created_at DESC"
);
$statement->execute([
    'reviewer_id' => $userId,
    'buyer_id'    => $userId,
]);
$orders = $statement->fetchAll();

$pageTitle = 'Orders';
$pageDescription = 'Track your purchases, inspection decisions, and refunds.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container-fluid px-3 px-xl-4 py-4">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
        <div>
            <span class="bb-eyebrow text-danger">YOUR ACTIVITY</span>
            <h1 class="fw-bold mb-1">Orders</h1>
            <p class="text-secondary mb-0">Track your purchases, auction wins, and sales in one place.</p>
        </div>
        <a class="btn btn-danger" href="index.php#bikes">Browse bikes</a>
    </div>

    <?php if (!$orders): ?>
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-receipt text-secondary" style="font-size: 3rem;"></i>
                <h2 class="h4 mt-3">No orders yet</h2>
                <p class="text-secondary">Your purchases and sales will appear here.</p>
                <a class="btn btn-dark" href="index.php#bikes">Find a bike</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-column gap-3">
        <?php foreach ($orders as $order): ?>
            <?php
            $isBuyer = (int) $order['buyer_id'] === $userId;
            $role = $isBuyer ? 'You bought' : 'You sold';
            $source = $order['source'] === 'auction' ? 'Auction win' : 'Direct purchase';
            $advanceConfirmed = in_array((string) ($order['payment_status'] ?? ''), ['advance_paid', 'paid'], true);
            $arrivalStatus = (string) ($order['arrival_status'] ?? 'pending');
            $inspectionStatus = (string) $order['inspection_status'];
            $balanceStatus = (string) ($order['balance_status'] ?? 'pending');
            $escrowStatus = (string) ($order['escrow_status'] ?? 'pending');
            $balanceDue = round((float) $order['balance_due'], 2);
            $receiptNumber = trim((string) ($order['receipt_number'] ?? ''));
            $balancePayable = $order['status'] === 'confirmed'
                && $arrivalStatus === 'arrived'
                && $inspectionStatus === 'accepted'
                && $advanceConfirmed
                && $balanceDue > 0.01
                && $balanceStatus === 'pending'
                && !in_array($escrowStatus, ['balance_held', 'released', 'refund_pending', 'refunded'], true);
            ?>
            <article class="card bb-card border-0">
                <div class="card-body">
                    <div class="row g-3 align-items-start">
                        <div class="col-4 col-sm-3 col-lg-2">
                            <a href="bike.php?id=<?= (int) $order['bike_id'] ?>">
                                <img class="img-fluid rounded bb-cart-image" src="<?= e(image_url($order['image_path'])) ?>" alt="<?= e($order['title']) ?>">
                            </a>
                        </div>
                        <div class="col-8 col-sm-9 col-lg-6">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span class="badge text-bg-dark"><?= e($role) ?></span>
                                <?= status_badge($order['status']) ?>
                                <?= status_badge($order['payment_status'] ?? 'pending', 'Payment ' . strtolower(humanize($order['payment_status'] ?? 'pending'))) ?>
                                <?= status_badge($arrivalStatus, $arrivalStatus === 'arrived' ? 'Arrived at carrier' : 'Awaiting arrival') ?>
                                <?= status_badge($escrowStatus, 'Escrow ' . strtolower(humanize($escrowStatus))) ?>
                                <?= status_badge($balanceStatus, 'Balance ' . strtolower(humanize($balanceStatus))) ?>
                            </div>
                            <h2 class="h5 mb-1"><a class="text-dark text-decoration-none" href="bike.php?id=<?= (int) $order['bike_id'] ?>"><?= e($order['title']) ?></a></h2>
                            <p class="small text-secondary mb-1"><?= e($source) ?> · <?= e($order['order_number']) ?> · <?= e(format_datetime($order['created_at'])) ?></p>
                            <p class="small text-secondary mb-0">
                                <?= $isBuyer ? 'Seller: ' . e($order['seller_name']) : 'Buyer: ' . e($order['buyer_name']) ?>
                                <?php if (!empty($order['method'])): ?> · <?= e(humanize($order['method'])) ?><?php endif; ?>
                            </p>
                            <?php if (!empty($order['carrier_name'])): ?>
                                <p class="small text-secondary mt-2 mb-0">
                                    <i class="bi bi-truck me-1" aria-hidden="true"></i>
                                    <?= e($order['carrier_name']) ?> · <?= e($order['origin_city']) ?> to <?= e($order['delivery_city']) ?>.
                                    Collect from: <strong><?= e($order['pickup_location']) ?></strong>
                                </p>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 col-lg-4 text-lg-end">
                            <strong class="fs-4 text-danger d-block"><?= e(format_price($order['amount'])) ?></strong>
                            <div class="small text-secondary mb-2">Seller: <?= e($order['seller_name']) ?></div>
                            <div class="d-flex flex-wrap justify-content-lg-end gap-2">
                                <?php if ($receiptNumber !== ''): ?>
                                    <a class="btn btn-sm btn-outline-success" href="receipt.php?order_id=<?= (int) $order['id'] ?>"><i class="bi bi-receipt me-1"></i>Receipt</a>
                                <?php endif; ?>
                                <a class="btn btn-sm btn-outline-dark" href="bike.php?id=<?= (int) $order['bike_id'] ?>">View bike</a>
                                <?php if ((int) $order['seller_id'] !== $userId): ?>
                                    <a class="btn btn-sm btn-outline-danger" href="report.php?order_id=<?= (int) $order['id'] ?>&return_to=<?= rawurlencode('orders.php') ?>"><i class="bi bi-flag me-1"></i>Report</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ((float) $order['advance_amount'] > 0 || (float) $order['delivery_fee'] > 0): ?>
                        <hr>
                        <div class="row g-3 small">
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Advance paid</span>
                                <strong><?= e(format_price($order['advance_amount'])) ?></strong>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Carrier transport</span>
                                <strong><?= e(format_price($order['delivery_fee'])) ?></strong>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Remaining balance</span>
                                <strong><?= e(format_price($order['balance_due'])) ?></strong>
                                <span class="d-block text-secondary"><?= e(humanize($balanceStatus)) ?></span>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Inspection</span>
                                <?= status_badge($inspectionStatus, $inspectionStatus === 'pending' ? 'Not inspected' : ucfirst($inspectionStatus)) ?>
                                <span class="d-block text-secondary mt-1"><?= $arrivalStatus === 'arrived' ? 'At carrier office' : 'In transit' ?></span>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Advance method</span>
                                <span><?= e(($order['method'] ?? '') === 'card' ? 'Bank card' : humanize($order['method'] ?? '—')) ?></span>
                                <?php if (!empty($order['card_brand']) && !empty($order['card_last4'])): ?>
                                    <span class="d-block text-secondary"><?= e($order['card_brand']) ?> •••• <?= e($order['card_last4']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Refund</span>
                                <?= status_badge($order['refund_status'], humanize($order['refund_status'])) ?>
                            </div>
                        </div>

                        <?php if ($inspectionStatus === 'rejected'): ?>
                            <div class="alert alert-warning mt-3 mb-0">
                                <strong><i class="bi bi-arrow-counterclockwise me-1"></i>Refund <?= e(humanize((string) $order['refund_status'])) ?></strong>
                                <p class="small mb-0">
                                    <?= e(format_price($order['advance_amount'])) ?> is pending refund processing
                                    <?php if (!empty($order['refund_due_at'])): ?>with a target of <strong><?= e(format_datetime($order['refund_due_at'])) ?></strong><?php else: ?>with a target of <?= payment_refund_days() ?> business days<?php endif; ?>.
                                    Transport-fee refunds follow carrier terms and dispatch status.
                                </p>
                            </div>
                        <?php elseif ($order['status'] === 'pending' && !$advanceConfirmed): ?>
                            <div class="alert alert-light border mt-3 mb-0 small">
                                <i class="bi bi-hourglass-split me-1"></i>
                                The advance payment is awaiting confirmation. Your bike stays reserved once the advance is confirmed.
                                <?php if (($order['method'] ?? '') === 'bank_transfer'): ?>
                                    Transfer <?= e(format_price($order['advance_amount'])) ?> plus carrier fee <?= e(format_price($order['delivery_fee'])) ?> using your order number as the reference.
                                <?php endif; ?>
                            </div>
                        <?php elseif ($order['status'] === 'confirmed' && $advanceConfirmed && $arrivalStatus === 'pending'): ?>
                            <div class="alert alert-info mt-3 mb-0 small">
                                <i class="bi bi-truck me-1"></i>
                                Your advance is held in escrow. The bike is being transported to the carrier office in
                                <strong><?= e($order['delivery_city']) ?></strong>. Once it arrives, you can inspect it, accept it, and pay the remaining
                                <strong><?= e(format_price($balanceDue)) ?></strong> into escrow.
                            </div>
                        <?php elseif ($inspectionStatus === 'pending' && $arrivalStatus === 'arrived' && $order['status'] === 'confirmed' && $advanceConfirmed): ?>
                            <div class="alert alert-light border mt-3 mb-0">
                                <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
                                    <div>
                                        <strong><i class="bi bi-search me-1"></i>The bike has arrived — inspect it now</strong>
                                        <p class="small text-secondary mb-0">
                                            Collect and inspect the bike at <strong><?= e($order['pickup_location'] ?: $order['delivery_city'] . ' carrier office') ?></strong>.
                                            Accepting records your approval and unlocks the remaining balance payment of
                                            <strong><?= e(format_price($balanceDue)) ?></strong> into escrow. The order completes after the admin team verifies the balance and releases the seller payout.
                                            If you decline, the advance refund is processed under the marketplace policy; transport refunds depend on the carrier terms.
                                        </p>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <form method="post" action="orders.php">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="accept_delivery">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <button class="btn btn-success btn-sm text-nowrap" type="submit" data-confirm="Confirm that you inspected and accepted this bike? The remaining balance will then be payable into escrow."><i class="bi bi-check2-circle me-1"></i>Accept bike</button>
                                        </form>
                                        <form method="post" action="orders.php">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="reject_delivery">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <button class="btn btn-outline-danger btn-sm text-nowrap" type="submit" data-confirm="Decline this bike and request a refund of the advance? The delivery fee will be retained."><i class="bi bi-arrow-counterclockwise me-1"></i>Decline &amp; refund</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php elseif ($inspectionStatus === 'accepted' && in_array($escrowStatus, ['released'], true)): ?>
                            <div class="alert alert-success mt-3 mb-0 small">
                                <i class="bi bi-check-circle me-1"></i>
                                Order complete. The admin team verified your payment and released the seller payout.
                                <?php if ($receiptNumber !== ''): ?>
                                    Your receipt <strong><?= e($receiptNumber) ?></strong> is available —
                                    <a class="alert-link" href="receipt.php?order_id=<?= (int) $order['id'] ?>">view receipt</a>.
                                <?php endif; ?>
                            </div>
                        <?php elseif ($inspectionStatus === 'accepted' && $balanceStatus === 'paid'): ?>
                            <div class="alert alert-success mt-3 mb-0 small">
                                <i class="bi bi-shield-check me-1"></i>
                                Bike accepted and the remaining balance of <strong><?= e(format_price($balanceDue)) ?></strong> is paid and held in escrow.
                                <?php if ($receiptNumber !== ''): ?>
                                    Receipt <strong><?= e($receiptNumber) ?></strong> was issued<?= !empty($order['payment_receipt_issued_at'] ?? $order['receipt_issued_at'] ?? null) ? ' on ' . e(format_datetime($order['payment_receipt_issued_at'] ?? $order['receipt_issued_at'])) : '' ?> —
                                    <a class="alert-link" href="receipt.php?order_id=<?= (int) $order['id'] ?>">view receipt</a>.
                                <?php endif; ?>
                                The admin team is verifying the payment records and will release the seller's net payout minus commission.
                                <?php if (!empty($order['released_at'])): ?>
                                    Payout released <?= e(format_datetime($order['released_at'])) ?>.
                                <?php endif; ?>
                            </div>
                        <?php elseif ($inspectionStatus === 'accepted' && $balanceStatus === 'submitted'): ?>
                            <div class="alert alert-info mt-3 mb-0 small">
                                <i class="bi bi-hourglass-split me-1"></i>
                                <?php if (($order['balance_gateway'] ?? '') === 'safepay'): ?>
                                    Your card checkout for the remaining <strong><?= e(format_price($balanceDue)) ?></strong> is awaiting Safepay confirmation. Refresh this page after payment.
                                <?php else: ?>
                                    Your bank transfer reference <span class="font-monospace"><?= e($order['balance_reference'] ?: '—') ?></span> for the remaining
                                    <strong><?= e(format_price($balanceDue)) ?></strong> was submitted and is awaiting admin verification. Your receipt will be issued once the funds are verified and held in escrow.
                                <?php endif; ?>
                            </div>
                        <?php elseif ($inspectionStatus === 'accepted' && $balancePayable): ?>
                            <div class="alert alert-warning mt-3 mb-0">
                                <strong><i class="bi bi-credit-card me-1"></i>Pay the remaining balance into escrow</strong>
                                <p class="small mb-0">
                                    Pay <strong><?= e(format_price($balanceDue)) ?></strong> to complete your purchase. The funds are held by Bike Bazaar, verified by the admin team, and released to the seller minus commission. A receipt is issued after payment is verified.
                                </p>
                            </div>
                            <div class="row g-3 mt-1">
                                <div class="col-lg-6">
                                    <div class="card h-100 border">
                                        <div class="card-header bg-transparent"><h3 class="h6 mb-0"><i class="bi bi-bank me-1"></i>Bank transfer</h3></div>
                                        <div class="card-body small">
                                            <p class="mb-1">Bank: <strong><?= e(config('payments.bank_name', 'Meezan Bank')) ?></strong></p>
                                            <p class="mb-1">Account title: <strong><?= e(config('payments.bank_title', 'Bike Bazaar Marketplace')) ?></strong></p>
                                            <p class="mb-1">Account / IBAN: <strong><?= e(config('payments.bank_account', '')) ?></strong></p>
                                            <p class="text-secondary">Transfer <strong><?= e(format_price($balanceDue)) ?></strong> and enter the bank reference number below. Admin verifies the amount and reference before the receipt is issued.</p>
                                            <form method="post" action="orders.php" class="row g-2">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="submit_balance_transfer">
                                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                <div class="col-12">
                                                    <label class="form-label" for="balance-reference-<?= (int) $order['id'] ?>">Bank transfer reference</label>
                                                    <input class="form-control form-control-sm" id="balance-reference-<?= (int) $order['id'] ?>" name="balance_reference" maxlength="100" minlength="4" placeholder="e.g. MZN-8849201" required autocomplete="off">
                                                </div>
                                                <div class="col-12">
                                                    <button class="btn btn-sm btn-dark w-100" type="submit"><i class="bi bi-send me-1"></i>Submit transfer reference</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="card h-100 border">
                                        <div class="card-header bg-transparent"><h3 class="h6 mb-0"><i class="bi bi-credit-card-2-front me-1"></i>Bank card</h3></div>
                                        <div class="card-body small">
                                            <?php if (payment_gateway_mode() === 'safepay' && payment_safepay_configured()): ?>
                                                <p class="text-secondary">Pay securely on Safepay's hosted checkout. Bike Bazaar never receives or stores your card number or security code.</p>
                                                <form method="post" action="orders.php">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="pay_balance_card">
                                                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                    <button class="btn btn-sm btn-danger w-100" type="submit" data-confirm="Continue to Safepay to pay <?= e(format_price($balanceDue)) ?>?"><i class="bi bi-lock me-1"></i>Pay <?= e(format_price($balanceDue)) ?> with card</button>
                                                </form>
                                            <?php elseif (payment_gateway_mode() === 'demo'): ?>
                                                <p class="text-secondary">Demo card payment only — no real charge is made. Only the card brand and last four digits are stored.</p>
                                                <form method="post" action="orders.php" class="row g-2" id="balance-card-form-<?= (int) $order['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="pay_balance_card">
                                                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                    <div class="col-12">
                                                        <label class="form-label" for="balance-card-name-<?= (int) $order['id'] ?>">Cardholder name</label>
                                                        <input class="form-control form-control-sm" id="balance-card-name-<?= (int) $order['id'] ?>" name="card_name" value="<?= e(current_user_name()) ?>" maxlength="120" autocomplete="cc-name" required>
                                                    </div>
                                                    <div class="col-12">
                                                        <label class="form-label" for="balance-card-number-<?= (int) $order['id'] ?>">Card number</label>
                                                        <input class="form-control form-control-sm" id="balance-card-number-<?= (int) $order['id'] ?>" name="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="4242 4242 4242 4242" data-card-number required>
                                                    </div>
                                                    <div class="col-4">
                                                        <label class="form-label" for="balance-expiry-month-<?= (int) $order['id'] ?>">Month</label>
                                                        <select class="form-select form-select-sm" id="balance-expiry-month-<?= (int) $order['id'] ?>" name="expiry_month" autocomplete="cc-exp-month" required>
                                                            <option value="">MM</option>
                                                            <?php for ($month = 1; $month <= 12; $month++): ?>
                                                                <option value="<?= $month ?>"><?= str_pad((string) $month, 2, '0', STR_PAD_LEFT) ?></option>
                                                            <?php endfor; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-4">
                                                        <label class="form-label" for="balance-expiry-year-<?= (int) $order['id'] ?>">Year</label>
                                                        <select class="form-select form-select-sm" id="balance-expiry-year-<?= (int) $order['id'] ?>" name="expiry_year" autocomplete="cc-exp-year" required>
                                                            <option value="">YYYY</option>
                                                            <?php for ($year = (int) date('Y'); $year <= (int) date('Y') + 12; $year++): ?>
                                                                <option value="<?= $year ?>"><?= $year ?></option>
                                                            <?php endfor; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-4">
                                                        <label class="form-label" for="balance-cvv-<?= (int) $order['id'] ?>">CVV</label>
                                                        <input class="form-control form-control-sm" id="balance-cvv-<?= (int) $order['id'] ?>" name="cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc" placeholder="123" required>
                                                    </div>
                                                    <div class="col-12">
                                                        <button class="btn btn-sm btn-danger w-100" type="submit" data-confirm="Pay <?= e(format_price($balanceDue)) ?> into escrow by card (demo)?"><i class="bi bi-lock me-1"></i>Pay <?= e(format_price($balanceDue)) ?></button>
                                                    </div>
                                                </form>
                                            <?php else: ?>
                                                <p class="text-secondary mb-0">Online card payment is not configured. Use bank transfer or contact support.</p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php elseif ($inspectionStatus === 'accepted'): ?>
                            <div class="alert alert-light border mt-3 mb-0 small">
                                <i class="bi bi-check-circle me-1"></i>Bike accepted after inspection. The order is awaiting balance payment, admin verification, and seller payout release.
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($isBuyer && $order['status'] === 'completed'): ?>
                        <hr>
                        <?php if ($order['feedback_id'] !== null): ?>
                            <div class="alert alert-success mb-0 d-flex flex-wrap align-items-center gap-2">
                                <i class="bi bi-check-circle"></i>
                                <span>You rated this order <?= rating_stars((float) $order['feedback_rating']) ?></span>
                            </div>
                        <?php else: ?>
                            <form method="post" action="orders.php" class="row g-2 align-items-end bb-feedback-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="feedback">
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <div class="col-md-3">
                                    <label class="form-label small" for="rating-<?= (int) $order['id'] ?>">Rate the seller</label>
                                    <select class="form-select form-select-sm" id="rating-<?= (int) $order['id'] ?>" name="rating" required>
                                        <option value="5">★★★★★ Excellent</option>
                                        <option value="4">★★★★ Good</option>
                                        <option value="3">★★★ Okay</option>
                                        <option value="2">★★ Poor</option>
                                        <option value="1">★ Bad</option>
                                    </select>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small" for="comment-<?= (int) $order['id'] ?>">Review</label>
                                    <input class="form-control form-control-sm" id="comment-<?= (int) $order['id'] ?>" name="comment" maxlength="2000" placeholder="How was the bike and the handover?">
                                </div>
                                <div class="col-md-2">
                                    <button class="btn btn-sm btn-danger w-100" type="submit">Submit review</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
