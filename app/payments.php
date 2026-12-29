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

/**
 * Payment gateway mode. "demo" allows local fake approval, while "safepay"
 * uses hosted checkout and server-side payment verification.
 */
function payment_gateway_mode(): string
{
    return strtolower(trim((string) config('payments.mode', 'demo')));
}

function payment_safepay_configured(): bool
{
    $apiKey = trim((string) config('payments.safepay_api_key', ''));
    $secret = trim((string) config('payments.safepay_v1_secret', ''));

    return $apiKey !== ''
        && $secret !== ''
        && !str_starts_with($apiKey, 'CHANGE_ME')
        && !str_starts_with($secret, 'CHANGE_ME');
}

/**
 * Create a Safepay hosted-card checkout link. Card data never passes through this site.
 */
function payment_safepay_checkout_url(string $reference, float $amount, string $successUrl, string $cancelUrl): string
{
    if (!payment_safepay_configured()) {
        throw new RuntimeException('Card checkout is not configured. Choose bank transfer or contact support.');
    }

    if (!function_exists('curl_init')) {
        throw new RuntimeException('Card checkout is unavailable because the PHP cURL extension is missing.');
    }

    $environment = strtolower(trim((string) config('payments.safepay_environment', 'sandbox')));
    if (!in_array($environment, ['sandbox', 'production'], true)) {
        throw new RuntimeException('Card checkout has an invalid Safepay environment setting.');
    }

    $apiBase = $environment === 'sandbox'
        ? 'https://sandbox.api.getsafepay.com'
        : 'https://api.getsafepay.com';
    $requestBody = json_encode([
        'environment' => $environment,
        // Safepay expects amounts in the currency's smallest unit (paisa for PKR).
        'amount'      => (int) round($amount * 100),
        'currency'    => 'PKR',
        'client'      => (string) config('payments.safepay_api_key'),
    ], JSON_THROW_ON_ERROR);

    $curl = curl_init($apiBase . '/order/v1/init');
    if ($curl === false) {
        throw new RuntimeException('Could not start the Safepay checkout request.');
    }

    curl_setopt_array($curl, [
        CURLOPT_POST            => true,
        CURLOPT_POSTFIELDS      => $requestBody,
        CURLOPT_HTTPHEADER      => ['Accept: application/json', 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER  => true,
        CURLOPT_CONNECTTIMEOUT  => 8,
        CURLOPT_TIMEOUT         => 20,
        CURLOPT_SSL_VERIFYPEER  => true,
        CURLOPT_SSL_VERIFYHOST  => 2,
    ]);

    $responseBody = curl_exec($curl);
    $curlError = curl_error($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    if (!is_string($responseBody)) {
        error_log('Safepay checkout request failed: ' . $curlError);
        throw new RuntimeException('The card checkout provider could not be reached. Please try again or use bank transfer.');
    }

    $response = json_decode($responseBody, true);
    if (
        $httpStatus < 200
        || $httpStatus >= 300
        || !is_array($response)
        || ($response['status']['message'] ?? '') !== 'success'
        || !is_string($response['data']['token'] ?? null)
        || $response['data']['token'] === ''
    ) {
        error_log('Safepay checkout rejected request (HTTP ' . $httpStatus . ').');
        throw new RuntimeException('The card checkout provider rejected the request. Please try again or use bank transfer.');
    }

    $checkoutBase = $environment === 'sandbox'
        ? 'https://sandbox.api.getsafepay.com/checkout/pay'
        : 'https://getsafepay.com/checkout/pay';

    return $checkoutBase . '?' . http_build_query([
        'env'          => $environment,
        'beacon'       => $response['data']['token'],
        'source'       => 'custom',
        'order_id'     => $reference,
        'redirect_url' => $successUrl,
        'cancel_url'   => $cancelUrl,
        'webhooks'     => 'false',
    ], '', '&', PHP_QUERY_RFC3986);
}

function payment_safepay_signature_valid(string $tracker, string $signature): bool
{
    $secret = (string) config('payments.safepay_v1_secret', '');
    $tracker = trim($tracker);
    $signature = strtolower(trim($signature));

    if ($secret === '' || $tracker === '' || preg_match('/^[a-f0-9]{64}$/', $signature) !== 1) {
        return false;
    }

    return hash_equals(hash_hmac('sha256', $tracker, $secret), $signature);
}

function payment_safepay_verify_payment(string $tracker, string $reference, float $expectedAmount): void
{
    if (!payment_safepay_configured() || !function_exists('curl_init')) {
        throw new RuntimeException('Safepay payment verification is unavailable.');
    }

    if (preg_match('/^track_[A-Za-z0-9-]{20,}$/', $tracker) !== 1) {
        throw new RuntimeException('Safepay returned an invalid payment tracker.');
    }

    $environment = strtolower(trim((string) config('payments.safepay_environment', 'sandbox')));
    if (!in_array($environment, ['sandbox', 'production'], true)) {
        throw new RuntimeException('Card checkout has an invalid Safepay environment setting.');
    }

    $apiBase = $environment === 'sandbox'
        ? 'https://sandbox.api.getsafepay.com'
        : 'https://api.getsafepay.com';
    $curl = curl_init($apiBase . '/reporter/api/v2/payments/' . rawurlencode($tracker));
    if ($curl === false) {
        throw new RuntimeException('Could not start Safepay payment verification.');
    }

    curl_setopt_array($curl, [
        CURLOPT_HTTPGET          => true,
        CURLOPT_HTTPHEADER       => ['Accept: application/json', 'X-SFPY-MERCHANT-SECRET: ' . (string) config('payments.safepay_v1_secret')],
        CURLOPT_RETURNTRANSFER   => true,
        CURLOPT_CONNECTTIMEOUT   => 8,
        CURLOPT_TIMEOUT          => 20,
        CURLOPT_SSL_VERIFYPEER   => true,
        CURLOPT_SSL_VERIFYHOST   => 2,
    ]);

    $responseBody = curl_exec($curl);
    $curlError = curl_error($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    if (!is_string($responseBody)) {
        error_log('Safepay status request failed: ' . $curlError);
        throw new RuntimeException('Safepay could not confirm this payment. Contact support before retrying.');
    }

    $response = json_decode($responseBody, true);
    $payment = is_array($response) ? ($response['data'] ?? null) : null;
    $providerOrderId = is_array($payment)
        ? ($payment['metadata']['order_id']['value'] ?? null)
        : null;
    $capture = is_array($payment) ? ($payment['charge']['capture'] ?? null) : null;
    $amount = is_array($payment) ? ($payment['charge']['amount'] ?? null) : null;
    $expectedMinorAmount = (int) round($expectedAmount * 100);

    if (
        $httpStatus < 200
        || $httpStatus >= 300
        || !is_array($payment)
        || ($response['status']['message'] ?? '') !== 'success'
        || ($payment['token'] ?? null) !== $tracker
        || ($payment['is_success'] ?? false) !== true
        || !is_array($capture)
        || !is_array($amount)
        || ($amount['currency'] ?? null) !== 'PKR'
        || !is_numeric($amount['amount'] ?? null)
        || (int) $amount['amount'] !== $expectedMinorAmount
        || !is_string($providerOrderId)
        || !hash_equals($reference, $providerOrderId)
    ) {
        error_log('Safepay payment verification did not match the pending order (HTTP ' . $httpStatus . ').');
        throw new RuntimeException('Safepay could not confirm the expected payment. Contact support before retrying.');
    }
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
    // Route fees are added after quotes are accepted at checkout.
    $deliveryFee = 0.0;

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
 * Inspect-first handover: the buyer inspects the bike at the destination
 * carrier office and accepts (then pays the remaining balance into escrow) or
 * rejects it (advance refund request). Accepting never settles the order by
 * itself: admin escrow verification and payout release complete the sale.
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
                    p.id AS payment_id, p.method AS payment_method, p.status AS payment_status,
                    p.balance_status AS payment_balance_status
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

        if ((string) $order['arrival_status'] !== 'arrived') {
            throw new RuntimeException('Inspection is available once the bike reaches the carrier office in your city.');
        }

        if ((string) $order['inspection_status'] !== 'pending') {
            throw new RuntimeException('The inspection decision for this order is already recorded.');
        }

        if (!in_array((string) $order['payment_status'], ['advance_paid', 'paid'], true)) {
            throw new RuntimeException('The advance payment has not been confirmed for this order yet.');
        }

        if ($decision === 'accepted') {
            if ((string) ($order['payment_balance_status'] ?? 'pending') === 'paid') {
                throw new RuntimeException('The balance payment for this order is already recorded.');
            }

            $updateOrder = $pdo->prepare(
                "UPDATE bb_orders
                 SET inspection_status = 'accepted',
                     refund_status = 'not_required',
                     escrow_status = CASE WHEN escrow_status = 'pending' THEN 'advance_held' ELSE escrow_status END
                 WHERE id = :id AND status = 'confirmed'"
            );
            $updateOrder->execute(['id' => $orderId]);

            if ($updateOrder->rowCount() !== 1) {
                throw new RuntimeException('Confirm the advance payment before accepting the bike.');
            }

            if (!empty($order['payment_id'])) {
                $updatePayment = $pdo->prepare(
                    "UPDATE bb_payments
                     SET escrow_status = CASE WHEN escrow_status = 'pending' THEN 'advance_held' ELSE escrow_status END
                     WHERE id = :payment_id"
                );
                $updatePayment->execute(['payment_id' => (int) $order['payment_id']]);
            }

            $pdo->commit();

            $balanceDue = round((float) $order['balance_due'], 2);

            notify_user(
                $buyerId,
                'Bike accepted — pay the remaining balance',
                'You accepted “' . $order['title'] . '” at inspection. Pay the remaining '
                    . format_price($balanceDue) . ' into escrow on your order page. The funds are held by the marketplace, '
                    . 'verified by the admin team, and released to the seller minus commission. Your receipt is issued after payment.',
                'success',
                'orders.php'
            );
            notify_user(
                (int) $order['seller_id'],
                'Buyer accepted the bike',
                'The buyer accepted “' . $order['title'] . '” at inspection. They will now pay the remaining '
                    . format_price($balanceDue) . ' into escrow. Order ' . $order['order_number']
                    . ' completes after the admin team verifies the balance and releases your payout.',
                'info',
                'seller.php?tab=orders'
            );
            notify_admins(
                'Bike accepted — awaiting balance payment',
                'The buyer accepted order ' . $order['order_number'] . ' at inspection. Remaining balance '
                    . format_price($balanceDue) . ' is due into escrow.',
                'info',
                'admin.php?tab=orders'
            );

            return;
        }

        if ((string) ($order['payment_balance_status'] ?? 'pending') === 'paid') {
            throw new RuntimeException('The balance payment is already held in escrow. Contact support to resolve a refund.');
        }

        $refundable = round((float) $order['advance_amount'], 2);
        $refundDueAt = date('Y-m-d H:i:s', strtotime('+' . payment_refund_days() . ' days'));

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders
             SET status = 'cancelled',
                 inspection_status = 'rejected',
                 refund_status = 'pending',
                 escrow_status = 'refund_pending',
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
                     escrow_status = 'refund_pending',
                     refund_status = 'pending',
                     refund_due_at = :refund_due_at,
                     refunded_amount = :refunded_amount
                 WHERE id = :payment_id"
            );
            $updatePayment->execute([
                'refund_due_at'   => $refundDueAt,
                'refunded_amount' => $refundable,
                'payment_id'      => (int) $order['payment_id'],
            ]);
        }

        $order['balance_due'] = 0;
        escrow_log_event(
            $pdo,
            $order,
            'refund',
            'pending',
            $refundable,
            (string) ($order['payment_method'] ?? ''),
            null,
            'Buyer rejected the bike at inspection; advance refund request recorded.'
        );

        $pdo->commit();

        notify_user(
            $buyerId,
            'Refund requested',
            'You rejected “' . $order['title'] . '” at inspection. ' . format_price($refundable)
                . ' is now pending refund processing. The carrier fee is handled under the carrier terms and dispatch status.',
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
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
