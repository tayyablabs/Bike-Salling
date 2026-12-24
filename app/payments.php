<?php

declare(strict_types=1);

/**
 * Payment and inspection-first delivery rules.
 *
 * The demo gateway in this file only approves card details locally. It never
 * stores or logs a full card number or CVV. Replace demo_payment_capture()
 * and demo_payment_refund() with a real payment-service-provider adapter
 * before taking live payments. The database stores only the brand, last four
 * digits, amount, status, and gateway reference.
 */

function payment_delivery_fee(): float
{
    return max(0.0, round((float) config('marketplace.delivery_fee', 1500), 2));
}

function payment_refund_days(): int
{
    return max(1, min(30, (int) config('marketplace.refund_days', 5)));
}

/**
 * Refundable reservation advance for one bike.
 *
 * The advance is a percentage of the bike price, with a sensible minimum and
 * a cap so it never exceeds the bike price itself.
 */
function payment_advance_amount(float $bikeAmount): float
{
    $bikeAmount = max(0.0, round($bikeAmount, 2));
    $rate = max(0.0, min(50.0, (float) config('marketplace.advance_rate', 5)));
    $minimum = max(0.0, (float) config('marketplace.advance_min', 2000));
    $advance = max($bikeAmount * ($rate / 100), $minimum);

    return round(min($bikeAmount, $advance), 2);
}

/**
 * Totals for a set of bike prices.
 *
 * @param list<float|int|string> $prices
 * @return array{count: int, bike_total: float, delivery_fee: float, advance_total: float, balance_total: float, payable_now: float}
 */
function payment_checkout_totals(array $prices): array
{
    $bikeTotal = 0.0;
    $advanceTotal = 0.0;

    foreach ($prices as $price) {
        $value = max(0.0, round((float) $price, 2));
        $bikeTotal += $value;
        $advanceTotal += payment_advance_amount($value);
    }

    $count = count($prices);
    $deliveryFee = $count > 0 ? payment_delivery_fee() : 0.0;

    return [
        'count'         => $count,
        'bike_total'    => round($bikeTotal, 2),
        'delivery_fee'  => round($deliveryFee, 2),
        'advance_total' => round($advanceTotal, 2),
        'balance_total' => round(max(0, $bikeTotal - $advanceTotal), 2),
        'payable_now'   => round($advanceTotal + $deliveryFee, 2),
    ];
}

function payment_reference(string $prefix, int $orderId = 0): string
{
    return $prefix . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(5)))
        . ($orderId > 0 ? '-' . $orderId : '');
}

/**
 * Luhn check used as one layer of card validation. It is not proof that a
 * card exists; the real gateway performs the authoritative check.
 */
function payment_luhn_valid(string $number): bool
{
    $digits = preg_replace('/\D+/', '', $number) ?? '';

    if (strlen($digits) < 13 || strlen($digits) > 19) {
        return false;
    }

    $sum = 0;
    $alternate = false;

    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $digit = (int) $digits[$i];

        if ($alternate) {
            $digit *= 2;

            if ($digit > 9) {
                $digit -= 9;
            }
        }

        $sum += $digit;
        $alternate = !$alternate;
    }

    return $sum % 10 === 0;
}

function payment_card_brand(string $number): string
{
    $digits = preg_replace('/\D+/', '', $number) ?? '';

    return match (true) {
        str_starts_with($digits, '4') => 'Visa',
        preg_match('/^5[1-5]/', $digits) === 1 => 'Mastercard',
        preg_match('/^3[47]/', $digits) === 1 => 'American Express',
        preg_match('/^3(?:0[0-5]|[68])/', $digits) === 1 => 'Diners Club',
        preg_match('/^6(?:011|5)/', $digits) === 1 => 'Discover',
        str_starts_with($digits, '35') => 'JCB',
        default => 'Card',
    };
}

/**
 * Validate card form input. Returns only non-sensitive card metadata.
 *
 * @param array<string, mixed> $input
 * @return array{ok: bool, errors: list<string>, brand: string, last4: string}
 */
function payment_validate_card(array $input): array
{
    $name = trim((string) ($input['card_name'] ?? ''));
    $number = preg_replace('/[\s-]+/', '', (string) ($input['card_number'] ?? '')) ?? '';
    $month = (int) ($input['expiry_month'] ?? 0);
    $year = (int) ($input['expiry_year'] ?? 0);
    $cvv = preg_replace('/\D+/', '', (string) ($input['cvv'] ?? '')) ?? '';
    $errors = [];

    if (mb_strlen($name) < 3 || mb_strlen($name) > 120 || preg_match("/^[A-Za-z][A-Za-z .'-]*$/", $name) !== 1) {
        $errors[] = 'Enter the cardholder name exactly as it appears on the card.';
    }

    if (!preg_match('/^\d{13,19}$/', $number) || !payment_luhn_valid($number)) {
        $errors[] = 'Enter a valid card number.';
    }

    $currentYear = (int) date('Y');
    $currentMonth = (int) date('n');

    if ($month < 1 || $month > 12 || $year < $currentYear || $year > $currentYear + 20) {
        $errors[] = 'Enter a valid expiry month and year.';
    } elseif ($year === $currentYear && $month < $currentMonth) {
        $errors[] = 'That card has expired.';
    }

    if (!preg_match('/^\d{3,4}$/', $cvv)) {
        $errors[] = 'Enter the 3 or 4 digit security code.';
    }

    return [
        'ok'     => $errors === [],
        'errors' => $errors,
        'brand'  => $number !== '' ? payment_card_brand($number) : '',
        'last4'  => $number !== '' ? substr($number, -4) : '',
    ];
}

/**
 * Demo card capture. Real implementations must send card data directly to the
 * PSP using their hosted fields or tokenisation SDK, never through this app.
 *
 * @return array{status: string, gateway: string, reference: string, brand: string, last4: string, paid_at: string}
 */
function demo_payment_capture(string $brand, string $last4, float $amount, string $idempotencyKey): array
{
    // The idempotency key is intentionally part of the reference so a retry
    // can be reconciled by the future gateway adapter.
    $reference = payment_reference('DEMO-CARD');

    return [
        'status'    => 'paid',
        'gateway'   => 'demo_card',
        'reference' => $reference . '-' . substr(hash('sha256', $idempotencyKey), 0, 8),
        'brand'     => $brand,
        'last4'     => $last4,
        'paid_at'   => date('Y-m-d H:i:s'),
    ];
}

/**
 * Demo refund. A real adapter should be idempotent and return the gateway's
 * refund identifier and status.
 *
 * @return array{status: string, gateway: string, reference: string, refunded_at: string}
 */
function demo_payment_refund(string $paymentReference, float $amount): array
{
    return [
        'status'      => 'refunded',
        'gateway'     => 'demo_card',
        'reference'   => payment_reference('DEMO-REFUND'),
        'refunded_at' => date('Y-m-d H:i:s'),
    ];
}

/**
 * Create a fresh idempotency token for the checkout form.
 */
function new_payment_intent(): string
{
    $token = bin2hex(random_bytes(24));
    $_SESSION['payment_intent'] = [
        'token'      => $token,
        'created_at' => time(),
    ];

    return $token;
}

function payment_intent_valid(string $token): bool
{
    $intent = $_SESSION['payment_intent'] ?? null;

    if (!is_array($intent) || !isset($intent['token'], $intent['created_at'])) {
        return false;
    }

    if (!hash_equals((string) $intent['token'], $token)) {
        return false;
    }

    return (time() - (int) $intent['created_at']) <= 3600;
}

function clear_payment_intent(): void
{
    unset($_SESSION['payment_intent']);
}

/**
 * Inspect-first handover: accept the bike and pay the balance, or reject it
 * and request a refund of the online advance. The delivery fee is retained.
 */
function settle_order_inspection(int $orderId, int $buyerId, string $decision): void
{
    if (!in_array($decision, ['accepted', 'rejected'], true)) {
        throw new RuntimeException('Choose a valid inspection decision.');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $statement = $pdo->prepare(
            "SELECT o.*, b.title, o.source AS bike_source, b.id AS bike_id,
                    p.id AS payment_id, p.method AS payment_method, p.status AS payment_status
             FROM bb_orders o
             INNER JOIN bb_bikes b ON b.id = o.bike_id
             LEFT JOIN bb_payments p ON p.order_id = o.id
             WHERE o.id = :id AND o.buyer_id = :buyer_id
             FOR UPDATE"
        );
        $statement->execute([
            'id'       => $orderId,
            'buyer_id' => $buyerId,
        ]);
        $order = $statement->fetch();

        if (!$order) {
            throw new RuntimeException('That order was not found in your purchases.');
        }

        if (in_array($order['status'], ['completed', 'cancelled'], true)) {
            throw new RuntimeException('This order has already been closed.');
        }

        if ((string) $order['inspection_status'] !== 'pending') {
            throw new RuntimeException('The inspection decision for this order is already recorded.');
        }

        if (!in_array((string) $order['payment_status'], ['advance_paid', 'paid'], true)) {
            throw new RuntimeException('The advance payment has not been confirmed for this order yet.');
        }

        if ($decision === 'accepted') {
            $updateOrder = $pdo->prepare(
                "UPDATE bb_orders
                 SET status = 'completed',
                     inspection_status = 'accepted',
                     refund_status = 'not_required',
                     balance_due = 0,
                     balance_paid_at = NOW()
                 WHERE id = :id"
            );
            $updateOrder->execute(['id' => $orderId]);

            $updateBike = $pdo->prepare("UPDATE bb_bikes SET status = 'sold' WHERE id = :id");
            $updateBike->execute(['id' => (int) $order['bike_id']]);

            if (!empty($order['payment_id'])) {
                $updatePayment = $pdo->prepare(
                    "UPDATE bb_payments
                     SET status = 'paid',
                         balance_due = 0,
                         paid_at = COALESCE(paid_at, NOW())
                     WHERE order_id = :order_id"
                );
                $updatePayment->execute(['order_id' => $orderId]);
            }

            $pdo->commit();

            notify_user(
                (int) $order['seller_id'],
                'Handover accepted',
                'The buyer accepted “' . $order['title'] . '” at inspection. Order '
                    . $order['order_number'] . ' is complete.',
                'success',
                'seller.php?tab=orders'
            );
            notify_user($buyerId, 'Bike accepted', 'Thanks for confirming the handover. Your seller payout is now being processed.', 'success', 'orders.php');
            notify_admins('Order completed after inspection', 'Order ' . $order['order_number'] . ' was accepted at delivery.', 'info', 'admin.php?tab=orders');

            return;
        }

        $refundable = round((float) $order['advance_amount'], 2);
        $refundDueAt = date('Y-m-d H:i:s', strtotime('+' . payment_refund_days() . ' days'));

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders
             SET status = 'cancelled',
                 inspection_status = 'rejected',
                 refund_status = 'pending',
                 refund_due_at = :refund_due_at,
                 balance_due = 0
             WHERE id = :id"
        );
        $updateOrder->execute([
            'refund_due_at' => $refundDueAt,
            'id'            => $orderId,
        ]);

        $bikeStatus = $order['bike_source'] === 'auction' ? 'expired' : 'available';
        $updateBike = $pdo->prepare('UPDATE bb_bikes SET status = :status WHERE id = :id');
        $updateBike->execute([
            'status' => $bikeStatus,
            'id'     => (int) $order['bike_id'],
        ]);

        if (!empty($order['payment_id'])) {
            $updatePayment = $pdo->prepare(
                "UPDATE bb_payments
                 SET status = 'refund_pending',
                     refund_status = 'pending',
                     refund_due_at = :refund_due_at,
                     refunded_amount = :refunded_amount
                 WHERE order_id = :order_id"
            );
            $updatePayment->execute([
                'refund_due_at'   => $refundDueAt,
                'refunded_amount' => $refundable,
                'order_id'        => $orderId,
            ]);
        }

        $pdo->commit();

        notify_user(
            $buyerId,
            'Refund requested',
            'You rejected “' . $order['title'] . '” at inspection. ' . format_price($refundable)
                . ' will be refunded to your original payment method within ' . payment_refund_days()
                . ' business days. The delivery fee is retained.',
            'warning',
            'orders.php'
        );
        notify_user(
            (int) $order['seller_id'],
            'Order cancelled at inspection',
            'Order ' . $order['order_number'] . ' for “' . $order['title']
                . '” was rejected at delivery. The listing is available again.',
            'warning',
            'seller.php?tab=orders'
        );
        notify_admins(
            'Refund due after inspection',
            'Order ' . $order['order_number'] . ' was rejected. Refund ' . format_price($refundable)
                . ' is due by ' . format_datetime($refundDueAt) . '.',
            'warning',
            'admin.php?tab=orders'
        );
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}
