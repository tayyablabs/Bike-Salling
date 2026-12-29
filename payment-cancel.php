<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

$reference = trim((string) ($_GET['ref'] ?? ''));
if (preg_match('/^(BBPAY|BBAL)-\d{6}-[A-F0-9]{32}$/', $reference) !== 1) {
    http_response_code(400);
    exit('Invalid payment session.');
}

$pdo = db();

if (str_starts_with($reference, 'BBAL-')) {
    $pdo->beginTransaction();

    try {
        $statement = $pdo->prepare(
            "SELECT p.id AS payment_id, p.order_id, p.balance_due,
                    o.buyer_id, o.seller_id, o.order_number
             FROM bb_payments p
             INNER JOIN bb_orders o ON o.id = p.order_id
             WHERE p.balance_gateway = 'safepay'
               AND p.balance_reference = :reference
               AND p.balance_status = 'submitted'
               AND o.status = 'confirmed'
             FOR UPDATE"
        );
        $statement->execute(['reference' => $reference]);
        $payments = $statement->fetchAll();

        if ($payments === []) {
            $pdo->commit();
            flash('This card checkout is no longer pending. Check your orders before trying again.', 'info');
            redirect(current_user_id() !== null ? 'orders.php' : 'login.php?next=orders.php');
        }

        foreach ($payments as $payment) {
            $updatePayment = $pdo->prepare(
                "UPDATE bb_payments
                 SET balance_status = 'pending',
                     balance_method = NULL,
                     balance_gateway = NULL,
                     balance_reference = NULL
                 WHERE id = :id AND balance_status = 'submitted'"
            );
            $updatePayment->execute(['id' => (int) $payment['payment_id']]);

            escrow_log_event(
                $pdo,
                [
                    'id'         => (int) $payment['order_id'],
                    'buyer_id'   => (int) $payment['buyer_id'],
                    'seller_id'  => (int) $payment['seller_id'],
                    'payment_id' => (int) $payment['payment_id'],
                ],
                'balance',
                'failed',
                (float) $payment['balance_due'],
                'card',
                $reference,
                'Buyer cancelled the Safepay balance checkout. No balance payment was confirmed.'
            );
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Safepay balance cancellation processing failed: ' . $exception->getMessage());
        http_response_code(500);
        exit('The balance checkout could not be reset. Contact support before retrying.');
    }

    flash('Card balance checkout was cancelled. You can pay the remaining balance again from your order.', 'info');
    redirect(current_user_id() !== null ? 'orders.php' : 'login.php?next=orders.php');
}

$pdo->beginTransaction();

try {
    $statement = $pdo->prepare(
        "SELECT p.id AS payment_id, p.order_id, p.amount AS payment_amount,
                o.buyer_id, o.bike_id, o.order_number, o.seller_id
         FROM bb_payments p
         INNER JOIN bb_orders o ON o.id = p.order_id
         WHERE p.gateway = 'safepay'
           AND p.gateway_reference = :reference
           AND p.status = 'pending'
           AND o.status = 'pending'
         FOR UPDATE"
    );
    $statement->execute(['reference' => $reference]);
    $payments = $statement->fetchAll();

    if ($payments === []) {
        $pdo->commit();
        flash('This checkout session is no longer pending. Check your orders before trying again.', 'info');
        redirect(current_user_id() !== null ? 'orders.php' : 'login.php?next=orders.php');
    }

    foreach ($payments as $payment) {
        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments SET status = 'failed'
             WHERE id = :id AND status = 'pending'"
        );
        $updatePayment->execute(['id' => (int) $payment['payment_id']]);

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders SET status = 'cancelled'
             WHERE id = :id AND status = 'pending'"
        );
        $updateOrder->execute(['id' => (int) $payment['order_id']]);

        $updateBike = $pdo->prepare(
            "UPDATE bb_bikes SET status = 'available'
             WHERE id = :id AND status = 'reserved'"
        );
        $updateBike->execute(['id' => (int) $payment['bike_id']]);

        $restoreCart = $pdo->prepare(
            'INSERT IGNORE INTO bb_cart_items (user_id, bike_id) VALUES (:user_id, :bike_id)'
        );
        $restoreCart->execute([
            'user_id' => (int) $payment['buyer_id'],
            'bike_id' => (int) $payment['bike_id'],
        ]);

        $restoreQuote = $pdo->prepare(
            "UPDATE bb_delivery_quotes
             SET status = 'accepted', order_id = NULL
             WHERE order_id = :order_id AND status = 'accepted'"
        );
        $restoreQuote->execute(['order_id' => (int) $payment['order_id']]);

        escrow_log_event(
            $pdo,
            [
                'id'         => (int) $payment['order_id'],
                'buyer_id'   => (int) $payment['buyer_id'],
                'seller_id'  => (int) $payment['seller_id'],
                'payment_id' => (int) $payment['payment_id'],
            ],
            'advance',
            'failed',
            (float) $payment['payment_amount'],
            'card',
            $reference,
            'Buyer cancelled the Safepay advance checkout. No payment was confirmed.'
        );
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Safepay cancellation processing failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('The order could not be restored. Contact support before retrying.');
}

flash('Card payment was cancelled. Your bikes are back in your cart; no payment was confirmed.', 'info');
redirect(current_user_id() !== null ? 'cart.php' : 'login.php?next=cart.php');
