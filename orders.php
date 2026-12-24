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
                    ? 'Handover accepted. The order is complete and the seller payout can be processed.'
                    : 'Bike rejected at inspection. Your refund request is recorded; the delivery fee is retained.'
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

            if (mb_strlen($comment) > 2000) {
                throw new RuntimeException('Your review must be 2000 characters or fewer.');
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
        buyer.full_name AS buyer_name,
        seller.full_name AS seller_name,
        p.method,
        p.status AS payment_status,
        p.advance_amount AS paid_advance,
        p.delivery_fee AS paid_delivery_fee,
        p.balance_due AS payment_balance_due,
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
                            </div>
                            <h2 class="h5 mb-1"><a class="text-dark text-decoration-none" href="bike.php?id=<?= (int) $order['bike_id'] ?>"><?= e($order['title']) ?></a></h2>
                            <p class="small text-secondary mb-1"><?= e($source) ?> · <?= e($order['order_number']) ?> · <?= e(format_datetime($order['created_at'])) ?></p>
                            <p class="small text-secondary mb-0">
                                <?= $isBuyer ? 'Seller: ' . e($order['seller_name']) : 'Buyer: ' . e($order['buyer_name']) ?>
                                <?php if (!empty($order['method'])): ?> · <?= e(humanize($order['method'])) ?><?php endif; ?>
                            </p>
                        </div>
                        <div class="col-12 col-lg-4 text-lg-end">
                            <strong class="fs-4 text-danger d-block"><?= e(format_price($order['amount'])) ?></strong>
                            <div class="small text-secondary mb-2">Seller: <?= e($order['seller_name']) ?></div>
                            <div class="d-flex flex-wrap justify-content-lg-end gap-2">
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
                                <span class="text-secondary d-block">Delivery fee</span>
                                <strong><?= e(format_price($order['delivery_fee'])) ?></strong>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Balance at inspection</span>
                                <strong><?= e(format_price($order['balance_due'])) ?></strong>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Inspection</span>
                                <?= status_badge($order['inspection_status'], $order['inspection_status'] === 'pending' ? 'Awaiting delivery' : ucfirst($order['inspection_status'])) ?>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Payment method</span>
                                <span><?= e($order['method'] === 'card' ? 'Bank card' : humanize($order['method'])) ?></span>
                            </div>
                            <div class="col-6 col-lg-2">
                                <span class="text-secondary d-block">Refund</span>
                                <?= status_badge($order['refund_status'], humanize($order['refund_status'])) ?>
                            </div>
                        </div>

                        <?php if ($order['inspection_status'] === 'pending' && in_array($order['status'], ['pending', 'confirmed'], true) && in_array($order['payment_status'], ['advance_paid', 'paid'], true)): ?>
                            <div class="alert alert-light border mt-3 mb-0">
                                <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
                                    <div>
                                        <strong><i class="bi bi-search me-1"></i>After you inspect the bike</strong>
                                        <p class="small text-secondary mb-0">Accept it to pay the remaining <?= e(format_price($order['balance_due'])) ?> at handover, or decline it to return the bike and request your advance refund. The delivery fee is retained either way.</p>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <form method="post" action="orders.php">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="accept_delivery">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <button class="btn btn-success btn-sm" type="submit" data-confirm="Confirm that you inspected and accepted this bike? The order will be completed."><i class="bi bi-check2-circle me-1"></i>Accept bike</button>
                                        </form>
                                        <form method="post" action="orders.php">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="reject_delivery">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Decline this bike and request a refund of the advance? The delivery fee will be retained."><i class="bi bi-arrow-counterclockwise me-1"></i>Decline & refund</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php elseif ($order['inspection_status'] === 'rejected'): ?>
                            <div class="alert alert-warning mt-3 mb-0">
                                <strong><i class="bi bi-arrow-counterclockwise me-1"></i>Refund <?= e(humanize($order['refund_status'])) ?></strong>
                                <p class="small mb-0">
                                    <?= e(format_price($order['advance_amount'])) ?> will be refunded to your original payment method
                                    <?php if (!empty($order['refund_due_at'])): ?>by <strong><?= e(format_datetime($order['refund_due_at'])) ?></strong><?php else: ?>within <?= payment_refund_days() ?> business days<?php endif; ?>.
                                    The <?= e(format_price($order['delivery_fee'])) ?> delivery fee is retained.
                                </p>
                            </div>
                        <?php elseif ($order['inspection_status'] === 'accepted'): ?>
                            <div class="alert alert-success mt-3 mb-0 small">
                                <i class="bi bi-check-circle me-1"></i>Bike accepted after inspection. The order is complete.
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
