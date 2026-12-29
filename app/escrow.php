<?php

declare(strict_types=1);

/**
 * Escrow-style settlement: advance held, arrival at the buyer-city carrier
 * office, balance payment held by the marketplace, admin verification,
 * buyer receipt, and seller release net of commission.
 */

/**
 * Validate a bank-transfer / release reference code.
 */
function escrow_valid_reference(string $value, int $minLength = 3, int $maxLength = 100): bool
{
    $value = normalize_single_line($value);

    return $value !== ''
        && !text_has_control_chars($value)
        && mb_strlen($value) >= $minLength
        && mb_strlen($value) <= $maxLength
        && preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._#\/:-]*$/', $value) === 1;
}

/**
 * Whether a seller has complete, verified bank details for a payout.
 *
 * @param array<string, mixed> $seller
 */
function seller_bank_ready(array $seller): bool
{
    return (string) ($seller['bank_verification_status'] ?? '') === 'verified'
        && trim((string) ($seller['bank_name'] ?? '')) !== ''
        && trim((string) ($seller['bank_account_title'] ?? '')) !== ''
        && trim((string) ($seller['bank_account_number'] ?? '')) !== '';
}

/**
 * Record one immutable escrow event.
 *
 * @param array<string, mixed> $order
 */
function escrow_log_event(
    PDO $pdo,
    array $order,
    string $eventType,
    string $status,
    float $amount,
    ?string $method = null,
    ?string $reference = null,
    ?string $note = null,
    ?int $paymentId = null,
    ?int $createdBy = null
): void {
    if (!in_array($eventType, ['advance', 'balance', 'receipt', 'release', 'refund'], true)) {
        throw new InvalidArgumentException('Invalid escrow event type.');
    }

    if (!in_array($status, ['pending', 'confirmed', 'released', 'refunded', 'failed'], true)) {
        throw new InvalidArgumentException('Invalid escrow event status.');
    }

    $statement = $pdo->prepare(
        'INSERT INTO bb_escrow_events
            (order_id, payment_id, buyer_id, seller_id, event_type, status, amount, method, reference, note, created_by)
         VALUES
            (:order_id, :payment_id, :buyer_id, :seller_id, :event_type, :status, :amount, :method, :reference, :note, :created_by)'
    );
    $statement->execute([
        'order_id'   => (int) $order['id'],
        'payment_id' => $paymentId ?? (isset($order['payment_id']) && $order['payment_id'] !== null ? (int) $order['payment_id'] : null),
        'buyer_id'   => (int) $order['buyer_id'],
        'seller_id'  => (int) $order['seller_id'],
        'event_type' => $eventType,
        'status'     => $status,
        'amount'     => round(max(0.0, $amount), 2),
        'method'     => $method !== null && trim($method) !== '' ? mb_substr(trim($method), 0, 40) : null,
        'reference'  => $reference !== null && trim($reference) !== '' ? mb_substr(trim($reference), 0, 120) : null,
        'note'       => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
        'created_by' => $createdBy,
    ]);
}

/**
 * Lock and fetch an order together with its bike and payment rows.
 *
 * @return array<string, mixed>
 */
function escrow_lock_order(PDO $pdo, int $orderId, ?int $buyerId = null): array
{
    $sql = "SELECT o.*, b.title, b.image_path, b.city AS origin_city, b.status AS bike_status,
                   dq.carrier_name, dq.pickup_location,
                   p.id AS payment_id, p.method AS payment_method, p.status AS payment_status,
                   p.payment_option, p.amount AS payment_amount, p.advance_amount AS payment_advance,
                   p.delivery_fee AS payment_delivery_fee, p.balance_due AS payment_balance_due,
                   p.balance_status AS payment_balance_status, p.balance_method AS payment_balance_method,
                   p.balance_gateway AS payment_balance_gateway, p.balance_reference AS payment_balance_reference,
                   p.balance_paid_at AS payment_balance_paid_at, p.escrow_status AS payment_escrow_status,
                   p.receipt_number AS payment_receipt_number, p.receipt_issued_at AS payment_receipt_issued_at,
                   p.released_at AS payment_released_at, p.release_reference AS payment_release_reference,
                   p.release_note AS payment_release_note, p.refund_status AS payment_refund_status,
                   p.refund_due_at AS payment_refund_due_at, p.refunded_amount AS payment_refunded_amount,
                   p.gateway AS payment_gateway, p.gateway_reference AS payment_gateway_reference,
                   p.card_brand AS payment_card_brand, p.card_last4 AS payment_card_last4
            FROM bb_orders o
            INNER JOIN bb_bikes b ON b.id = o.bike_id
            LEFT JOIN bb_payments p ON p.order_id = o.id
            LEFT JOIN bb_delivery_quotes dq ON dq.order_id = o.id
            WHERE o.id = :id";

    $parameters = ['id' => $orderId];

    if ($buyerId !== null) {
        $sql .= ' AND o.buyer_id = :buyer_id';
        $parameters['buyer_id'] = $buyerId;
    }

    $sql .= ' LIMIT 1 FOR UPDATE';
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $order = $statement->fetch();

    if (!$order) {
        throw new RuntimeException('That order could not be found.');
    }

    return $order;
}

/**
 * Ensure an order is ready for the buyer to pay the remaining balance.
 *
 * @param array<string, mixed> $order
 */
function escrow_assert_balance_payable(array $order): void
{
    if (in_array((string) $order['status'], ['completed', 'cancelled'], true)) {
        throw new RuntimeException('This order has already been closed.');
    }

    if ((string) $order['status'] !== 'confirmed') {
        throw new RuntimeException('The order is not confirmed yet.');
    }

    if ((string) $order['arrival_status'] !== 'arrived') {
        throw new RuntimeException('The balance can be paid once the bike reaches the carrier office in your city.');
    }

    if ((string) $order['inspection_status'] !== 'accepted') {
        throw new RuntimeException('Accept the bike after inspection before paying the remaining balance.');
    }

    if (
        empty($order['payment_id'])
        || !in_array((string) $order['payment_status'], ['advance_paid', 'paid'], true)
    ) {
        throw new RuntimeException('The advance payment has not been confirmed for this order yet.');
    }

    if (
        (string) $order['escrow_status'] === 'balance_held'
        || (string) $order['escrow_status'] === 'released'
        || (string) $order['payment_balance_status'] === 'paid'
    ) {
        throw new RuntimeException('The balance for this order has already been paid into escrow.');
    }

    if (in_array((string) $order['payment_refund_status'], ['pending', 'processing'], true) || in_array((string) $order['escrow_status'], ['refund_pending', 'refunded'], true)) {
        throw new RuntimeException('This order is in the refund process.');
    }

    if ((float) $order['balance_due'] <= 0.01) {
        throw new RuntimeException('This order has no remaining balance to pay.');
    }
}

/**
 * Create the buyer receipt number for an order (called while the order row is locked).
 *
 * @param array<string, mixed> $order
 */
function escrow_issue_receipt_locked(PDO $pdo, array $order): string
{
    $existing = trim((string) ($order['receipt_number'] ?? ''));

    if ($existing !== '') {
        if (!empty($order['payment_id']) && empty($order['payment_receipt_number'])) {
            $sync = $pdo->prepare(
                'UPDATE bb_payments
                 SET receipt_number = :receipt, receipt_issued_at = COALESCE(receipt_issued_at, NOW())
                 WHERE id = :payment_id AND (receipt_number IS NULL OR receipt_number = \'\')'
            );
            $sync->execute([
                'receipt'    => $existing,
                'payment_id' => (int) $order['payment_id'],
            ]);
        }

        return $existing;
    }

    $receipt = 'BBRCPT-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
    $updateOrder = $pdo->prepare(
        'UPDATE bb_orders
         SET receipt_number = COALESCE(receipt_number, :receipt)
         WHERE id = :id'
    );
    $updateOrder->execute([
        'receipt' => $receipt,
        'id'      => (int) $order['id'],
    ]);

    $receipt = (string) $pdo->query(
        'SELECT receipt_number FROM bb_orders WHERE id = ' . (int) $order['id'] . ' LIMIT 1'
    )->fetchColumn();

    if (!empty($order['payment_id'])) {
        $updatePayment = $pdo->prepare(
            'UPDATE bb_payments
             SET receipt_number = :receipt,
                 receipt_issued_at = COALESCE(receipt_issued_at, NOW())
             WHERE id = :payment_id'
        );
        $updatePayment->execute([
            'receipt'    => $receipt,
            'payment_id' => (int) $order['payment_id'],
        ]);
    }

    $totalCollected = round(
        (float) $order['advance_amount'] + (float) $order['delivery_fee'] + (float) $order['balance_due'],
        2
    );
    escrow_log_event(
        $pdo,
        $order,
        'receipt',
        'confirmed',
        $totalCollected,
        (string) ($order['payment_balance_method'] ?? $order['payment_option'] ?? ''),
        $receipt,
        'Buyer receipt issued for order ' . $order['order_number'] . '.'
    );

    return $receipt;
}

/**
 * Mark an order as arrived at the transport company office in the buyer's city.
 */
function escrow_mark_order_arrived(int $orderId, int $adminId, string $note = ''): void
{
    $note = trim($note);

    if (!valid_multiline_text($note, 500)) {
        throw new RuntimeException('The arrival note must be 500 characters or fewer.');
    }

    if ($orderId < 1) {
        throw new RuntimeException('That order could not be found.');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $order = escrow_lock_order($pdo, $orderId);

        if (in_array((string) $order['status'], ['completed', 'cancelled'], true) || in_array((string) $order['escrow_status'], ['released', 'refund_pending', 'refunded'], true)) {
            throw new RuntimeException('This order is already closed.');
        }

        if ((string) $order['arrival_status'] === 'arrived') {
            throw new RuntimeException('This order is already marked as arrived at the carrier office.');
        }

        if (
            (string) $order['status'] !== 'confirmed'
            || empty($order['payment_id'])
            || !in_array((string) $order['payment_status'], ['advance_paid', 'paid'], true)
        ) {
            throw new RuntimeException('Confirm the advance payment before marking the bike as arrived.');
        }

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders
             SET arrival_status = 'arrived',
                 arrived_at = NOW(),
                 escrow_status = CASE WHEN escrow_status = 'pending' THEN 'advance_held' ELSE escrow_status END
             WHERE id = :id"
        );
        $updateOrder->execute(['id' => $orderId]);

        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments
             SET escrow_status = CASE WHEN escrow_status = 'pending' THEN 'advance_held' ELSE escrow_status END
             WHERE id = :payment_id"
        );
        $updatePayment->execute(['payment_id' => (int) $order['payment_id']]);

        log_admin_activity(
            $adminId,
            'order_arrived',
            'order',
            $orderId,
            $order['order_number'] . ' arrived at ' . (string) ($order['delivery_city'] ?? 'buyer city')
                . ($note !== '' ? ' · ' . $note : '')
        );

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    $pickup = trim((string) ($order['pickup_location'] ?? ''));
    $destination = trim((string) ($order['delivery_city'] ?? ''));
    $arrivalPlace = trim(($order['carrier_name'] ?? '') . ($pickup !== '' ? ' — ' . $pickup : ''));
    $arrivalText = $arrivalPlace !== '' ? $arrivalPlace : ($destination !== '' ? $destination . ' carrier office' : 'the carrier office');
    $balanceDue = (float) $order['balance_due'];

    notify_user(
        (int) $order['buyer_id'],
        'Bike arrived at carrier office',
        '“' . $order['title'] . '” has reached ' . $arrivalText . '. Inspect it and accept the bike, then pay the remaining '
            . format_price($balanceDue) . ' into escrow. Order ' . $order['order_number'] . '.',
        'success',
        'orders.php'
    );
    notify_user(
        (int) $order['seller_id'],
        'Bike arrived at destination carrier office',
        'Order ' . $order['order_number'] . ' for “' . $order['title'] . '” has arrived at the carrier office in '
            . ($destination !== '' ? $destination : 'the buyer city') . '. The buyer will inspect and pay the balance into escrow.',
        'info',
        'seller.php?tab=orders'
    );
}

/**
 * Buyer submits a manual bank-transfer reference for the remaining balance.
 */
function escrow_submit_balance_transfer(int $orderId, int $buyerId, string $reference): void
{
    $reference = normalize_single_line($reference);

    if (!escrow_valid_reference($reference, 4, 100)) {
        throw new RuntimeException('Enter the bank transfer reference number (4–100 characters, letters and numbers only).');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $order = escrow_lock_order($pdo, $orderId, $buyerId);
        escrow_assert_balance_payable($order);

        if ((string) $order['payment_balance_status'] === 'submitted') {
            throw new RuntimeException('Your bank transfer is already submitted and waiting for admin verification.');
        }

        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments
             SET balance_status = 'submitted',
                 balance_method = 'bank_transfer',
                 balance_gateway = 'manual_bank_transfer',
                 balance_reference = :reference
             WHERE id = :payment_id"
        );
        $updatePayment->execute([
            'reference'  => $reference,
            'payment_id' => (int) $order['payment_id'],
        ]);

        escrow_log_event(
            $pdo,
            $order,
            'balance',
            'pending',
            (float) $order['balance_due'],
            'bank_transfer',
            $reference,
            'Buyer submitted a bank transfer reference for admin verification.'
        );

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    notify_user(
        $buyerId,
        'Balance transfer submitted',
        'Your bank transfer reference ' . $reference . ' for ' . format_price((float) $order['balance_due'])
            . ' on order ' . $order['order_number'] . ' is awaiting admin verification. Your receipt will be issued once verified.',
        'info',
        'orders.php'
    );
    notify_user(
        (int) $order['seller_id'],
        'Buyer submitted balance payment',
        'The buyer submitted a bank transfer reference for the remaining balance on order ' . $order['order_number']
            . '. The admin team will verify the funds before releasing your payout.',
        'info',
        'seller.php?tab=orders'
    );
    notify_admins(
        'Verify buyer balance transfer',
        'Buyer submitted reference ' . $reference . ' for ' . format_price((float) $order['balance_due'])
            . ' on order ' . $order['order_number'] . ' (“' . $order['title'] . '”).',
        'warning',
        'admin.php?tab=orders'
    );
}

/**
 * Capture a demo card balance payment into escrow and issue the receipt.
 *
 * @return array{receipt_number: string, reference: string}
 */
function escrow_complete_balance_card_demo(
    int $orderId,
    int $buyerId,
    string $brand,
    string $last4,
    string $idempotencyKey
): array {
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $order = escrow_lock_order($pdo, $orderId, $buyerId);
        escrow_assert_balance_payable($order);

        if ((string) $order['payment_balance_status'] === 'submitted') {
            throw new RuntimeException('A balance payment is already awaiting verification for this order.');
        }

        $capture = demo_payment_capture($brand, $last4, (float) $order['balance_due'], $idempotencyKey);

        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments
             SET balance_status = 'paid',
                 balance_method = 'card',
                 balance_gateway = :gateway,
                 balance_reference = :reference,
                 balance_paid_at = NOW(),
                 escrow_status = 'balance_held',
                 status = 'paid'
             WHERE id = :payment_id"
        );
        $updatePayment->execute([
            'gateway'    => $capture['gateway'],
            'reference'  => $capture['reference'],
            'payment_id' => (int) $order['payment_id'],
        ]);

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders
             SET escrow_status = 'balance_held',
                 balance_paid_at = NOW()
             WHERE id = :id"
        );
        $updateOrder->execute(['id' => $orderId]);

        escrow_log_event(
            $pdo,
            $order,
            'balance',
            'confirmed',
            (float) $order['balance_due'],
            'card',
            $capture['reference'],
            'Card balance payment captured into escrow (demo gateway).'
        );

        $order['payment_balance_method'] = 'card';
        $order['receipt_number'] = null;
        $order['payment_receipt_number'] = null;
        $receipt = escrow_issue_receipt_locked($pdo, $order);

        $order['receipt_number'] = $receipt;
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    notify_user(
        $buyerId,
        'Balance paid into escrow — receipt ' . $receipt,
        'We received ' . format_price((float) $order['balance_due']) . ' for order ' . $order['order_number']
            . '. The funds are held in escrow until the admin team verifies them and releases the seller payout. Receipt: '
            . $receipt . '.',
        'success',
        'orders.php'
    );
    notify_user(
        (int) $order['seller_id'],
        'Buyer paid balance into escrow',
        'The buyer paid the remaining ' . format_price((float) $order['balance_due']) . ' on order '
            . $order['order_number'] . '. The admin team will verify the payment and release your net payout.',
        'info',
        'seller.php?tab=orders'
    );
    notify_admins(
        'Balance held in escrow',
        'Order ' . $order['order_number'] . ' has ' . format_price((float) $order['balance_due'])
            . ' held in escrow via ' . $capture['gateway'] . ' (reference ' . $capture['reference']
            . '). Verify the amounts and release the net seller payout.',
        'warning',
        'admin.php?tab=orders'
    );

    return [
        'receipt_number' => $receipt,
        'reference'      => $capture['reference'],
    ];
}

/**
 * Start a Safepay hosted checkout for the remaining balance.
 */
function escrow_start_balance_safepay(int $orderId, int $buyerId): string
{
    if (payment_gateway_mode() !== 'safepay' || !payment_safepay_configured()) {
        throw new RuntimeException('Online card checkout is not configured. Choose bank transfer or contact support.');
    }

    $pdo = db();
    $order = null;

    $pdo->beginTransaction();

    try {
        $order = escrow_lock_order($pdo, $orderId, $buyerId);
        escrow_assert_balance_payable($order);

        if ((string) $order['payment_balance_status'] === 'submitted') {
            throw new RuntimeException('A balance payment is already awaiting verification for this order.');
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    $reference = 'BBAL-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(16)));
    $balanceDue = round((float) $order['balance_due'], 2);
    $successUrl = app_absolute_url('payment-return.php?ref=' . rawurlencode($reference));
    $cancelUrl = app_absolute_url('payment-cancel.php?ref=' . rawurlencode($reference));
    $checkoutUrl = payment_safepay_checkout_url($reference, $balanceDue, $successUrl, $cancelUrl);

    $pdo->beginTransaction();

    try {
        $order = escrow_lock_order($pdo, $orderId, $buyerId);
        escrow_assert_balance_payable($order);

        if ((string) $order['payment_balance_status'] === 'submitted') {
            throw new RuntimeException('A balance payment is already awaiting verification for this order.');
        }

        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments
             SET balance_status = 'submitted',
                 balance_method = 'card',
                 balance_gateway = 'safepay',
                 balance_reference = :reference
             WHERE id = :payment_id"
        );
        $updatePayment->execute([
            'reference'  => $reference,
            'payment_id' => (int) $order['payment_id'],
        ]);

        escrow_log_event(
            $pdo,
            $order,
            'balance',
            'pending',
            $balanceDue,
            'card',
            $reference,
            'Buyer started the Safepay hosted checkout for the remaining balance.'
        );

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    return $checkoutUrl;
}

/**
 * Complete a Safepay balance payment after server-side verification.
 *
 * @return array<string, mixed>|null The confirmed order/payment row, or null if no pending match.
 */
function escrow_confirm_balance_safepay(string $reference, string $tracker): ?array
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $lookup = $pdo->prepare(
            "SELECT p.id AS payment_id, p.order_id, p.balance_due AS balance_amount,
                    o.buyer_id, o.seller_id, o.order_number
             FROM bb_payments p
             INNER JOIN bb_orders o ON o.id = p.order_id
             WHERE p.balance_gateway = 'safepay'
               AND p.balance_reference = :reference
               AND p.balance_status = 'submitted'
               AND o.status = 'confirmed'
               AND o.arrival_status = 'arrived'
               AND o.inspection_status = 'accepted'
             FOR UPDATE"
        );
        $lookup->execute(['reference' => $reference]);
        $matches = $lookup->fetchAll();

        if ($matches === []) {
            $pdo->rollBack();
            return null;
        }

        $expectedAmount = round(array_sum(array_map(
            static fn (array $row): float => (float) $row['balance_amount'],
            $matches
        )), 2);

        // Verify before mutating any records. This call is a network request, so
        // it runs before the final updates below; the rows stay locked meanwhile.
        payment_safepay_verify_payment($tracker, $reference, $expectedAmount);

        $confirmed = [];

        foreach ($matches as $match) {
            $order = escrow_lock_order($pdo, (int) $match['order_id'], (int) $match['buyer_id']);
            escrow_assert_balance_payable($order);

            $updatePayment = $pdo->prepare(
                "UPDATE bb_payments
                 SET balance_status = 'paid',
                     balance_method = 'card',
                     balance_gateway = 'safepay',
                     balance_reference = :tracker,
                     balance_paid_at = NOW(),
                     escrow_status = 'balance_held',
                     status = 'paid'
                 WHERE id = :payment_id"
            );
            $updatePayment->execute([
                'tracker'    => $tracker,
                'payment_id' => (int) $order['payment_id'],
            ]);

            $updateOrder = $pdo->prepare(
                "UPDATE bb_orders
                 SET escrow_status = 'balance_held',
                     balance_paid_at = NOW()
                 WHERE id = :id"
            );
            $updateOrder->execute(['id' => (int) $order['id']]);

            escrow_log_event(
                $pdo,
                $order,
                'balance',
                'confirmed',
                (float) $order['balance_due'],
                'card',
                $tracker,
                'Safepay balance payment verified server-side and held in escrow.'
            );

            $order['payment_balance_method'] = 'card';
            $order['receipt_number'] = null;
            $order['payment_receipt_number'] = null;
            $receipt = escrow_issue_receipt_locked($pdo, $order);

            $confirmed[] = array_merge($order, [
                'receipt_number' => $receipt,
                'tracker'        => $tracker,
            ]);
        }

        $pdo->commit();
        return $confirmed;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}

/**
 * Admin verifies a buyer's submitted bank transfer and moves the balance into escrow.
 */
function escrow_verify_balance(int $orderId, int $adminId, string $note = ''): void
{
    $note = trim($note);

    if (!valid_multiline_text($note, 500)) {
        throw new RuntimeException('The verification note must be 500 characters or fewer.');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $order = escrow_lock_order($pdo, $orderId);

        if ((string) $order['arrival_status'] !== 'arrived') {
            throw new RuntimeException('Mark the bike as arrived at the carrier office first.');
        }

        if ((string) $order['inspection_status'] !== 'accepted') {
            throw new RuntimeException('The buyer has not accepted the bike at inspection yet.');
        }

        if (empty($order['payment_id'])) {
            throw new RuntimeException('This order has no payment record.');
        }

        if ((string) $order['payment_balance_status'] === 'paid') {
            throw new RuntimeException('The balance for this order is already marked as paid.');
        }

        if (
            (string) $order['payment_balance_status'] !== 'submitted'
            || (string) $order['payment_balance_method'] !== 'bank_transfer'
        ) {
            throw new RuntimeException('There is no submitted bank transfer to verify for this order.');
        }

        $expected = round((float) $order['balance_due'], 2);

        if ($expected <= 0.01) {
            throw new RuntimeException('This order has no remaining balance to verify.');
        }

        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments
             SET balance_status = 'paid',
                 balance_paid_at = NOW(),
                 escrow_status = 'balance_held',
                 status = 'paid'
             WHERE id = :payment_id"
        );
        $updatePayment->execute(['payment_id' => (int) $order['payment_id']]);

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders
             SET escrow_status = 'balance_held',
                 balance_paid_at = NOW()
             WHERE id = :id"
        );
        $updateOrder->execute(['id' => $orderId]);

        escrow_log_event(
            $pdo,
            $order,
            'balance',
            'confirmed',
            $expected,
            'bank_transfer',
            (string) ($order['payment_balance_reference'] ?? ''),
            'Admin verified the bank transfer of ' . format_price($expected)
                . ($note !== '' ? ' · ' . $note : ''),
            (int) $order['payment_id'],
            $adminId
        );

        $order['payment_balance_method'] = 'bank_transfer';
        $order['receipt_number'] = null;
        $order['payment_receipt_number'] = null;
        $receipt = escrow_issue_receipt_locked($pdo, $order);

        log_admin_activity(
            $adminId,
            'escrow_balance_verified',
            'order',
            $orderId,
            $order['order_number'] . ' · ' . format_price($expected)
                . ' · ref ' . (string) ($order['payment_balance_reference'] ?? '')
        );

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    notify_user(
        (int) $order['buyer_id'],
        'Balance verified — receipt ' . $receipt,
        'Your bank transfer of ' . format_price($expected) . ' for order ' . $order['order_number']
            . ' was verified and is now held in escrow. Receipt: ' . $receipt . '. The admin team will release the seller payout shortly.',
        'success',
        'orders.php'
    );
    notify_user(
        (int) $order['seller_id'],
        'Buyer balance held in escrow',
        'The buyer paid ' . format_price($expected) . ' for order ' . $order['order_number']
            . '. Admin verification is complete; your net payout is ready to be released.',
        'success',
        'seller.php?tab=orders'
    );
}

/**
 * Admin verifies held escrow funds and releases the seller net payout.
 */
function escrow_release_to_seller(
    int $orderId,
    int $adminId,
    string $method,
    string $reference,
    string $note = ''
): void {
    $method = trim($method);
    $reference = normalize_single_line($reference);
    $note = trim($note);

    if (!in_array($method, ['bank_transfer', 'jazzcash', 'easypaisa', 'cash', 'other'], true)) {
        throw new RuntimeException('Choose a valid payout method.');
    }

    if (!escrow_valid_reference($reference, 4, 100)) {
        throw new RuntimeException('Enter the payout reference sent to the seller (4–100 characters).');
    }

    if (!valid_multiline_text($note, 500)) {
        throw new RuntimeException('The release note must be 500 characters or fewer.');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $order = escrow_lock_order($pdo, $orderId);

        if ((string) $order['escrow_status'] === 'released') {
            throw new RuntimeException('This order escrow has already been released to the seller.');
        }

        if ((string) $order['status'] === 'cancelled' || in_array((string) $order['escrow_status'], ['refund_pending', 'refunded'], true)) {
            throw new RuntimeException('A cancelled or refunded order cannot be released.');
        }

        if (
            (string) $order['arrival_status'] !== 'arrived'
            || (string) $order['inspection_status'] !== 'accepted'
            || (string) $order['escrow_status'] !== 'balance_held'
            || empty($order['payment_id'])
            || (string) $order['payment_balance_status'] !== 'paid'
        ) {
            throw new RuntimeException('The buyer balance must be paid, verified, and held in escrow before release.');
        }

        $existingPayout = $pdo->prepare('SELECT id FROM bb_payouts WHERE order_id = :order_id LIMIT 1 FOR UPDATE');
        $existingPayout->execute(['order_id' => $orderId]);

        if ((int) $existingPayout->fetchColumn() > 0) {
            throw new RuntimeException('A payout is already recorded for this order.');
        }

        $sellerStatement = $pdo->prepare(
            'SELECT id, full_name, email, bank_name, bank_account_title, bank_account_number,
                    bank_verification_status
             FROM bb_users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $sellerStatement->execute(['id' => (int) $order['seller_id']]);
        $seller = $sellerStatement->fetch();

        if (!$seller) {
            throw new RuntimeException('The seller account could not be found.');
        }

        if (!seller_bank_ready($seller)) {
            throw new RuntimeException('Verify the seller bank details in the seller record before releasing payout.');
        }

        $price = round((float) $order['amount'], 2);
        $rate = max(0.0, min(50.0, (float) $order['commission_rate']));
        $commission = round($price * ($rate / 100), 2);
        $payout = round($price - $commission, 2);

        if ($price <= 0 || $payout <= 0) {
            throw new RuntimeException('This order has an invalid settlement amount.');
        }

        $insertPayout = $pdo->prepare(
            "INSERT INTO bb_payouts
                (seller_id, order_id, amount, commission_amount, method, reference_code,
                 bank_name, bank_account_title, bank_account_number, status, note, created_by, paid_at)
             VALUES
                (:seller_id, :order_id, :amount, :commission_amount, :method, :reference,
                 :bank_name, :bank_account_title, :bank_account_number, 'paid', :note, :created_by, NOW())"
        );
        $insertPayout->execute([
            'seller_id'           => (int) $order['seller_id'],
            'order_id'            => $orderId,
            'amount'              => $payout,
            'commission_amount'   => $commission,
            'method'              => $method,
            'reference'           => $reference,
            'bank_name'           => $seller['bank_name'],
            'bank_account_title'  => $seller['bank_account_title'],
            'bank_account_number' => $seller['bank_account_number'],
            'note'                => $note !== '' ? $note : null,
            'created_by'          => $adminId,
        ]);
        $payoutId = (int) $pdo->lastInsertId();

        $updateOrder = $pdo->prepare(
            "UPDATE bb_orders
             SET status = 'completed',
                 payout_status = 'paid',
                 escrow_status = 'released',
                 released_at = NOW(),
                 commission_rate = :commission_rate,
                 commission_amount = :commission_amount,
                 seller_payout = :seller_payout
             WHERE id = :id"
        );
        $updateOrder->execute([
            'commission_rate'   => $rate,
            'commission_amount' => $commission,
            'seller_payout'     => $payout,
            'id'                => $orderId,
        ]);

        $order['commission_amount'] = $commission;
        $order['seller_payout'] = $payout;
        $receipt = escrow_issue_receipt_locked($pdo, $order);

        $updatePayment = $pdo->prepare(
            "UPDATE bb_payments
             SET status = 'paid',
                 escrow_status = 'released',
                 released_at = NOW(),
                 release_reference = :release_reference,
                 release_note = :release_note,
                 receipt_number = COALESCE(receipt_number, :receipt)
             WHERE id = :payment_id"
        );
        $updatePayment->execute([
            'release_reference' => $reference,
            'release_note'      => $note !== '' ? $note : null,
            'receipt'           => $receipt,
            'payment_id'        => (int) $order['payment_id'],
        ]);

        $updateBike = $pdo->prepare("UPDATE bb_bikes SET status = 'sold' WHERE id = :id");
        $updateBike->execute(['id' => (int) $order['bike_id']]);

        escrow_log_event(
            $pdo,
            $order,
            'release',
            'released',
            $payout,
            $method,
            $reference,
            'Admin released net seller payout of ' . format_price($payout)
                . ' (commission ' . format_price($commission) . ')' . ($note !== '' ? ' · ' . $note : ''),
            (int) $order['payment_id'],
            $adminId
        );

        log_admin_activity(
            $adminId,
            'escrow_release',
            'payout',
            $payoutId,
            $order['order_number'] . ' · net ' . format_price($payout)
                . ' · commission ' . format_price($commission) . ' · ref ' . $reference
        );

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    notify_user(
        (int) $order['seller_id'],
        'Escrow payout released',
        'Your net payout of ' . format_price($payout) . ' for order ' . $order['order_number']
            . ' (“' . $order['title'] . '”) was released via ' . humanize($method) . '. Commission '
            . format_price($commission) . ' was deducted. Reference: ' . $reference . '.',
        'success',
        'seller.php?tab=finance'
    );
    notify_user(
        (int) $order['buyer_id'],
        'Order completed — receipt ' . $receipt,
        'The admin team verified your payment for order ' . $order['order_number']
            . ' and released the seller payout. Your receipt ' . $receipt . ' is ready.',
        'success',
        'receipt.php?order_id=' . $orderId
    );
}
