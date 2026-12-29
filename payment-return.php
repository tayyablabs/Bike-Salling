<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Invalid payment return request.');
}

$reference = trim((string) ($_GET['ref'] ?? ''));
$tracker = trim((string) ($_POST['tracker'] ?? ''));
$signature = trim((string) ($_POST['sig'] ?? ''));

if (
    preg_match('/^(BBPAY|BBAL)-\d{6}-[A-F0-9]{32}$/', $reference) !== 1
    || !payment_safepay_signature_valid($tracker, $signature)
) {
    http_response_code(400);
    exit('Payment could not be verified. Contact support before retrying.');
}

$pdo = db();

if (str_starts_with($reference, 'BBAL-')) {
    try {
        $confirmed = escrow_confirm_balance_safepay($reference, $tracker);
    } catch (Throwable $exception) {
        error_log('Safepay balance return processing failed: ' . $exception->getMessage());

        http_response_code(400);
        exit('The balance payment could not be confirmed. Contact support before retrying.');
    }

    if ($confirmed === null) {
        $already = $pdo->prepare(
            "SELECT COUNT(*) FROM bb_payments
             WHERE balance_gateway = 'safepay'
               AND balance_status = 'paid'
               AND (balance_reference = :reference OR balance_reference = :tracker)"
        );
        $already->execute([
            'reference' => $reference,
            'tracker'   => $tracker,
        ]);

        if ((int) $already->fetchColumn() > 0) {
            flash('This balance payment was already confirmed.', 'info');
            redirect(current_user_id() !== null ? 'orders.php' : 'login.php?next=orders.php');
        }

        flash('No pending balance payment matches this checkout session. Check your orders before trying again.', 'error');
        redirect(current_user_id() !== null ? 'orders.php' : 'login.php?next=orders.php');
    }

    foreach ($confirmed as $order) {
        $orderId = (int) $order['id'];
        $receipt = (string) $order['receipt_number'];

        notify_user(
            (int) $order['buyer_id'],
            'Balance paid into escrow — receipt ' . $receipt,
            'Your card payment of ' . format_price((float) $order['balance_due']) . ' for order '
                . $order['order_number'] . ' was verified by Safepay and is held in escrow. Receipt: ' . $receipt . '.',
            'success',
            'receipt.php?order_id=' . $orderId
        );
        notify_user(
            (int) $order['seller_id'],
            'Buyer balance held in escrow',
            'The buyer paid the remaining ' . format_price((float) $order['balance_due']) . ' on order '
                . $order['order_number'] . '. The admin team will verify the records and release your net payout.',
            'info',
            'seller.php?tab=orders'
        );
        notify_admins(
            'Safepay balance held in escrow',
            'Order ' . $order['order_number'] . ' has the remaining ' . format_price((float) $order['balance_due'])
                . ' held in escrow after server-side Safepay verification (tracker ' . $tracker . '). Verify amounts and release the seller payout.',
            'warning',
            'admin.php?tab=orders'
        );
    }

    $last = $confirmed[count($confirmed) - 1];
    flash(
        'Balance payment confirmed and held in escrow. Receipt ' . $last['receipt_number'] . ' was issued.',
        'success'
    );
    redirect('orders.php');
}

try {
    $statement = $pdo->prepare(
        "SELECT p.id AS payment_id, p.order_id, p.amount AS payment_amount,
                o.buyer_id, o.seller_id, o.order_number, o.amount, o.balance_due, b.title
         FROM bb_payments p
         INNER JOIN bb_orders o ON o.id = p.order_id
         INNER JOIN bb_bikes b ON b.id = o.bike_id
         WHERE p.gateway = 'safepay'
           AND p.gateway_reference = :reference
           AND p.status = 'pending'
           AND o.status = 'pending'"
    );
    $statement->execute(['reference' => $reference]);
    $payments = $statement->fetchAll();

    if ($payments === []) {
        $alreadyProcessed = $pdo->prepare(
            "SELECT COUNT(*) FROM bb_payments
             WHERE gateway = 'safepay' AND gateway_reference = :tracker
               AND status IN ('advance_paid', 'paid')"
        );
        $alreadyProcessed->execute(['tracker' => $tracker]);

        if ((int) $alreadyProcessed->fetchColumn() > 0) {
            flash('This payment was already confirmed.', 'info');
            redirect(current_user_id() !== null ? 'orders.php' : 'login.php?next=orders.php');
        }

        throw new RuntimeException('No pending Safepay order matches this payment session.');
    }

    $expectedAmount = array_sum(array_map(
        static fn (array $payment): float => (float) $payment['payment_amount'],
        $payments
    ));
    payment_safepay_verify_payment($tracker, $reference, $expectedAmount);

    $pdo->beginTransaction();
    $statement = $pdo->prepare(
        "SELECT p.id AS payment_id, p.order_id, o.buyer_id, o.seller_id, o.order_number,
                o.amount, o.balance_due, b.title, p.amount AS payment_amount
         FROM bb_payments p
         INNER JOIN bb_orders o ON o.id = p.order_id
         INNER JOIN bb_bikes b ON b.id = o.bike_id
         WHERE p.gateway = 'safepay'
           AND p.gateway_reference = :reference
           AND p.status = 'pending'
           AND o.status = 'pending'
         FOR UPDATE"
    );
    $statement->execute(['reference' => $reference]);
    $payments = $statement->fetchAll();

    if ($payments === [] || abs(array_sum(array_map(
        static fn (array $payment): float => (float) $payment['payment_amount'],
        $payments
    )) - $expectedAmount) > 0.01) {
        throw new RuntimeException('The order changed while Safepay was verifying payment.');
    }

    foreach ($payments as $payment) {
        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments
             SET status = 'advance_paid',
                 gateway_reference = :tracker,
                 escrow_status = 'advance_held',
                 paid_at = NOW()
             WHERE id = :id AND status = 'pending'"
        );
        $updatePayment->execute([
            'tracker' => $tracker,
            'id'      => (int) $payment['payment_id'],
        ]);

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders
             SET status = 'confirmed',
                 escrow_status = 'advance_held'
             WHERE id = :id AND status = 'pending'"
        );
        $updateOrder->execute(['id' => (int) $payment['order_id']]);

        escrow_log_event(
            $pdo,
            [
                'id'         => (int) $payment['order_id'],
                'buyer_id'   => (int) $payment['buyer_id'],
                'seller_id'  => (int) $payment['seller_id'],
                'payment_id' => (int) $payment['payment_id'],
            ],
            'advance',
            'confirmed',
            (float) $payment['payment_amount'],
            'card',
            $tracker,
            'Safepay advance and carrier fee verified server-side and held in escrow.'
        );

        $updateQuote = $pdo->prepare(
            "UPDATE bb_delivery_quotes
             SET status = 'paid'
             WHERE order_id = :order_id AND status = 'accepted'"
        );
        $updateQuote->execute(['order_id' => (int) $payment['order_id']]);
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Safepay return processing failed: ' . $exception->getMessage());

    http_response_code(400);
    exit('Payment could not be confirmed. Contact support before retrying.');
}

foreach ($payments as $payment) {
    notify_user(
        (int) $payment['buyer_id'],
        'Card payment confirmed',
        'Your refundable advance and carrier fee for “' . $payment['title'] . '” were confirmed. Order '
            . $payment['order_number'] . ' is ready for transport coordination.',
        'success',
        'orders.php'
    );
    notify_user(
        (int) $payment['seller_id'],
        'Buyer payment confirmed',
        'The buyer paid the advance and carrier fee for “' . $payment['title'] . '”. Prepare the bike for the agreed carrier pickup. Order '
            . $payment['order_number'] . '.',
        'success',
        'seller.php?tab=orders'
    );
    notify_admins(
        'Safepay payment confirmed',
        'Order ' . $payment['order_number'] . ' was confirmed after server-side Safepay payment verification.',
        'success',
        'admin.php?tab=orders'
    );
}

flash('Payment confirmed. Your carrier quote and order are now recorded.');
redirect(current_user_id() !== null ? 'orders.php' : 'login.php?next=orders.php');
