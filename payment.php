<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_buyer_area();

$pdo = db();
$userId = (int) current_user_id();

$userStatement = $pdo->prepare('SELECT * FROM bb_users WHERE id = :id LIMIT 1');
$userStatement->execute(['id' => $userId]);
$user = $userStatement->fetch() ?: [];

$itemStatement = $pdo->prepare(
    "SELECT b.*
     FROM bb_cart_items c
     INNER JOIN bb_bikes b ON b.id = c.bike_id
     WHERE c.user_id = :user_id
     ORDER BY c.created_at DESC"
);
$itemStatement->execute(['user_id' => $userId]);
$cartItems = $itemStatement->fetchAll();

$available = [];
$prices = [];

foreach ($cartItems as $item) {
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
$error = '';

$form = [
    'payment_option'   => payment_gateway_mode() === 'demo' || payment_safepay_configured() ? 'card' : 'bank_transfer',
    'delivery_phone'   => (string) ($user['phone'] ?? ''),
    'delivery_city'    => (string) ($user['city'] ?? 'Gujranwala'),
    'delivery_notes'   => '',
];

$quotes = delivery_quotes_for_cart($userId, $available);
$deliveryFeeTotal = delivery_quotes_total($available, $quotes, $form['delivery_city']);
$quotesReady = $deliveryFeeTotal !== null;
$totals['delivery_fee'] = $deliveryFeeTotal ?? 0.0;
$totals['payable_now'] = round($totals['advance_total'] + $totals['delivery_fee'], 2);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');

    foreach (array_keys($form) as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? $form[$field]));
    }

    $form['delivery_city'] = normalize_single_line($form['delivery_city']);
    $form['delivery_phone'] = normalize_phone($form['delivery_phone']);

    if ($action === 'request_delivery_quote') {
        try {
            if (!$hasItems) {
                throw new RuntimeException('Your cart has no available bikes to quote.');
            }

            if (!valid_place_name($form['delivery_city'], 2, 100)) {
                throw new RuntimeException('Enter a valid destination city using letters and spaces.');
            }

            $created = delivery_request_cart_quotes($userId, $available, $form['delivery_city']);
            if ($created > 0) {
                notify_admins(
                    'City-to-city bike quote requested',
                    current_user_name() . ' requested transport quotes for ' . count($available)
                        . ' bike(s) to ' . $form['delivery_city'] . '. The buyer will collect from the carrier office.',
                    'info',
                    'admin.php?tab=delivery_quotes'
                );
                flash('Your route quote request was sent. We will notify you when the carrier price and collection office are ready.', 'info');
            } else {
                flash('Your current route requests are already being processed or quoted.', 'info');
            }
        } catch (Throwable $exception) {
            if (!($exception instanceof RuntimeException)) {
                error_log('Delivery quote request failed: ' . $exception->getMessage());
            }
            flash(
                $exception instanceof RuntimeException ? $exception->getMessage() : 'We could not request a delivery quote. Please try again.',
                'error'
            );
        }

        redirect('payment.php');
    }

    if ($action === 'accept_delivery_quote') {
        try {
            $quoteId = (int) ($_POST['quote_id'] ?? 0);
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                "SELECT q.*, b.city AS bike_city
                 FROM bb_delivery_quotes q
                 INNER JOIN bb_bikes b ON b.id = q.bike_id
                 INNER JOIN bb_cart_items c ON c.bike_id = q.bike_id AND c.user_id = q.buyer_id
                 WHERE q.id = :id AND q.buyer_id = :buyer_id
                   AND q.status = 'quoted'
                 FOR UPDATE"
            );
            $statement->execute(['id' => $quoteId, 'buyer_id' => $userId]);
            $quote = $statement->fetch();

            if (
                !$quote
                || delivery_city_key((string) $quote['destination_city']) !== delivery_city_key($form['delivery_city'])
                || delivery_city_key((string) $quote['origin_city']) !== delivery_city_key((string) $quote['bike_city'])
            ) {
                throw new RuntimeException('That quote is no longer valid for this bike and destination. Request a fresh quote.');
            }

            $update = $pdo->prepare(
                "UPDATE bb_delivery_quotes
                 SET status = 'accepted', accepted_at = NOW()
                 WHERE id = :id AND buyer_id = :buyer_id AND status = 'quoted'"
            );
            $update->execute(['id' => $quoteId, 'buyer_id' => $userId]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException('That quote has already changed. Refresh the page and try again.');
            }

            $pdo->commit();
            flash('Transport quote accepted. You can continue to payment when all bikes in your cart have accepted route quotes.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!($exception instanceof RuntimeException)) {
                error_log('Delivery quote acceptance failed: ' . $exception->getMessage());
            }
            flash(
                $exception instanceof RuntimeException ? $exception->getMessage() : 'We could not accept that quote. Please try again.',
                'error'
            );
        }

        redirect('payment.php');
    }

    $quotes = delivery_quotes_for_cart($userId, $available);
    $deliveryFeeTotal = delivery_quotes_total($available, $quotes, $form['delivery_city']);
    $quotesReady = $deliveryFeeTotal !== null;
    $totals['delivery_fee'] = $deliveryFeeTotal ?? 0.0;
    $totals['payable_now'] = round($totals['advance_total'] + $totals['delivery_fee'], 2);

    $paymentOption = $form['payment_option'];
    $intent = (string) ($_POST['payment_intent'] ?? '');

    if (!$hasItems) {
        $error = 'Your cart has no available bikes. Add a bike and try again.';
    } elseif (!$quotesReady) {
        $error = 'Request and accept a carrier quote for every bike and destination before payment.';
    } elseif (!in_array($paymentOption, ['card', 'bank_transfer'], true)) {
        $error = 'Choose bank card or bank transfer.';
    } elseif (!payment_intent_valid($intent)) {
        $error = 'This checkout session expired. Refresh the page and try again.';
    } elseif (!valid_phone_number($form['delivery_phone'], true)) {
        $error = 'Enter a valid delivery phone number (7–15 digits).';
    } elseif (!valid_place_name($form['delivery_city'], 2, 100)) {
        $error = 'Enter a valid delivery city.';
    } elseif (!valid_multiline_text($form['delivery_notes'], 500)) {
        $error = 'Delivery notes must be 500 characters or fewer without control characters.';
    } else {
        $cardResult = null;

        if ($paymentOption === 'card') {
            if (payment_gateway_mode() === 'demo') {
                $cardResult = payment_validate_card($_POST);
                if (!$cardResult['ok']) {
                    $error = implode(' ', $cardResult['errors']);
                }
            } elseif (payment_gateway_mode() !== 'safepay' || !payment_safepay_configured()) {
                $error = 'Online card checkout is not configured. Choose bank transfer or contact support.';
            }
        }
    }

    if ($error === '') {
        $createdOrders = [];
        $safepayReference = $paymentOption === 'card' && payment_gateway_mode() === 'safepay'
            ? 'BBPAY-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(16)))
            : null;
        $safepayCheckoutUrl = null;

        try {
            $pdo->beginTransaction();

            $lockStatement = $pdo->prepare(
                "SELECT b.*
                 FROM bb_cart_items c
                 INNER JOIN bb_bikes b ON b.id = c.bike_id
                 WHERE c.user_id = :user_id
                 FOR UPDATE"
            );
            $lockStatement->execute(['user_id' => $userId]);
            $lockedItems = array_values(array_filter(
                $lockStatement->fetchAll(),
                static fn (array $bike): bool => $bike['status'] === 'available'
                    && $bike['listing_type'] === 'fixed'
                    && (int) $bike['seller_id'] !== $userId
            ));
            $lockedQuotes = delivery_quotes_for_cart($userId, $lockedItems, true);
            $lockedDeliveryTotal = delivery_quotes_total($lockedItems, $lockedQuotes, $form['delivery_city']);

            if ($lockedDeliveryTotal === null) {
                throw new RuntimeException('A delivery quote changed before payment. Refresh the page and review your quotes.');
            }

            $totals = payment_checkout_totals(array_map(
                static fn (array $bike): float => (float) $bike['price'],
                $lockedItems
            ));
            $totals['delivery_fee'] = $lockedDeliveryTotal;
            $totals['payable_now'] = round($totals['advance_total'] + $lockedDeliveryTotal, 2);

            foreach ($lockedItems as $bike) {
                if ($bike['status'] !== 'available' || $bike['listing_type'] !== 'fixed') {
                    continue;
                }

                if ((int) $bike['seller_id'] === $userId) {
                    continue;
                }

                $reserve = $pdo->prepare(
                    "UPDATE bb_bikes SET status = 'reserved' WHERE id = :id AND status = 'available'"
                );
                $reserve->execute(['id' => (int) $bike['id']]);

                if ($reserve->rowCount() === 0) {
                    continue;
                }

                $price = round((float) $bike['price'], 2);
                $advance = payment_advance_amount($price);
                $deliveryQuote = $lockedQuotes[(int) $bike['id']];
                $deliveryFee = round((float) $deliveryQuote['fee'], 2);
                $payableNow = round($advance + $deliveryFee, 2);
                $balanceDue = round(max(0, $price - $advance), 2);
                $orderNumber = 'BB-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
                $money = commission_context((int) $bike['seller_id'], $price);
                $deliveryCity = normalize_single_line((string) $deliveryQuote['destination_city']);

                $order = $pdo->prepare(
                    "INSERT INTO bb_orders
                        (order_number, bike_id, buyer_id, seller_id, amount, status, source,
                         commission_rate, commission_amount, seller_payout, agreement_id,
                         payment_option, delivery_fee, advance_amount, balance_due,
                         inspection_status, refund_status, arrival_status, escrow_status,
                         delivery_phone, delivery_address, delivery_city, delivery_notes)
                     VALUES
                        (:order_number, :bike_id, :buyer_id, :seller_id, :amount, 'pending', 'purchase',
                         :commission_rate, :commission_amount, :seller_payout, :agreement_id,
                         :payment_option, :delivery_fee, :advance_amount, :balance_due,
                         'pending', 'not_required', 'pending', 'pending',
                         :delivery_phone, :delivery_address, :delivery_city, :delivery_notes)"
                );
                $order->execute([
                    'order_number'      => $orderNumber,
                    'bike_id'           => (int) $bike['id'],
                    'buyer_id'          => $userId,
                    'seller_id'         => (int) $bike['seller_id'],
                    'amount'            => $price,
                    'commission_rate'   => $money['rate'],
                    'commission_amount' => $money['commission'],
                    'seller_payout'     => $money['payout'],
                    'agreement_id'      => $money['agreement_id'],
                    'payment_option'    => $paymentOption,
                    'delivery_fee'      => $deliveryFee,
                    'advance_amount'    => $advance,
                    'balance_due'       => $balanceDue,
                    'delivery_phone'    => $form['delivery_phone'],
                    'delivery_address'  => (string) $deliveryQuote['pickup_location'],
                    'delivery_city'     => $deliveryCity,
                    'delivery_notes'    => $form['delivery_notes'] !== '' ? $form['delivery_notes'] : null,
                ]);

                $orderId = (int) $pdo->lastInsertId();

                if ($paymentOption === 'card') {
                    if (payment_gateway_mode() === 'demo') {
                        $capture = demo_payment_capture(
                            (string) ($cardResult['brand'] ?? 'Card'),
                            (string) ($cardResult['last4'] ?? ''),
                            $payableNow,
                            $intent . '-' . $orderId
                        );
                        $paymentStatus = 'advance_paid';
                        $paidAt = $capture['paid_at'];
                        $gateway = $capture['gateway'];
                        $gatewayReference = $capture['reference'];
                    } else {
                        $paymentStatus = 'pending';
                        $paidAt = null;
                        $gateway = 'safepay';
                        $gatewayReference = (string) $safepayReference;
                    }
                    $method = 'card';
                } else {
                    $paymentStatus = 'pending';
                    $paidAt = null;
                    $gateway = 'manual_bank_transfer';
                    $gatewayReference = 'BT-' . $orderNumber;
                    $method = 'bank_transfer';
                }

                $paymentEscrowStatus = $paymentStatus === 'advance_paid' ? 'advance_held' : 'pending';
                $payment = $pdo->prepare(
                    "INSERT INTO bb_payments
                        (order_id, method, payment_option, amount, advance_amount, delivery_fee,
                         balance_due, status, gateway, gateway_reference, card_brand, card_last4,
                         reference_code, paid_at, idempotency_key, escrow_status, balance_status)
                     VALUES
                        (:order_id, :method, :payment_option, :amount, :advance_amount, :delivery_fee,
                         :balance_due, :status, :gateway, :gateway_reference, :card_brand, :card_last4,
                         :reference_code, :paid_at, :idempotency_key, :escrow_status, 'pending')"
                );
                $payment->execute([
                    'order_id'           => $orderId,
                    'method'             => $method,
                    'payment_option'     => $paymentOption,
                    'amount'             => $payableNow,
                    'advance_amount'     => $advance,
                    'delivery_fee'       => $deliveryFee,
                    'balance_due'        => $balanceDue,
                    'status'             => $paymentStatus,
                    'gateway'            => $gateway,
                    'gateway_reference'  => $gatewayReference,
                    'card_brand'         => $paymentOption === 'card' ? ($cardResult['brand'] ?? null) : null,
                    'card_last4'         => $paymentOption === 'card' ? ($cardResult['last4'] ?? null) : null,
                    'reference_code'     => $paymentOption === 'bank_transfer' ? $orderNumber : null,
                    'paid_at'            => $paidAt,
                    'idempotency_key'    => substr($intent . '-' . $orderId, 0, 100),
                    'escrow_status'      => $paymentEscrowStatus,
                ]);
                $paymentId = (int) $pdo->lastInsertId();

                if ($paymentStatus === 'advance_paid') {
                    $confirmOrder = $pdo->prepare(
                        "UPDATE bb_orders
                         SET status = 'confirmed', escrow_status = 'advance_held'
                         WHERE id = :id AND status = 'pending'"
                    );
                    $confirmOrder->execute(['id' => $orderId]);

                    escrow_log_event(
                        $pdo,
                        [
                            'id'         => $orderId,
                            'buyer_id'   => $userId,
                            'seller_id'  => (int) $bike['seller_id'],
                            'payment_id' => $paymentId > 0 ? $paymentId : null,
                        ],
                        'advance',
                        'confirmed',
                        $payableNow,
                        $method,
                        $gatewayReference,
                        'Refundable advance and carrier fee confirmed into escrow.'
                    );
                }

                $markQuote = $pdo->prepare(
                    "UPDATE bb_delivery_quotes
                     SET order_id = :order_id
                     WHERE id = :id AND buyer_id = :buyer_id AND status = 'accepted'"
                );
                $markQuote->execute([
                    'order_id' => $orderId,
                    'id'       => (int) $deliveryQuote['id'],
                    'buyer_id' => $userId,
                ]);
                if ($markQuote->rowCount() !== 1) {
                    throw new RuntimeException('A carrier quote changed during checkout. Please try again.');
                }
                if ($paymentOption === 'card' && payment_gateway_mode() === 'demo') {
                    $markQuotePaid = $pdo->prepare(
                        "UPDATE bb_delivery_quotes SET status = 'paid' WHERE id = :id AND order_id = :order_id AND status = 'accepted'"
                    );
                    $markQuotePaid->execute([
                        'id' => (int) $deliveryQuote['id'],
                        'order_id' => $orderId,
                    ]);
                }

                $delete = $pdo->prepare(
                    'DELETE FROM bb_cart_items WHERE user_id = :user_id AND bike_id = :bike_id'
                );
                $delete->execute([
                    'user_id' => $userId,
                    'bike_id' => (int) $bike['id'],
                ]);

                $createdOrders[] = [
                    'id'         => $orderId,
                    'number'     => $orderNumber,
                    'title'      => $bike['title'],
                    'seller_id'  => (int) $bike['seller_id'],
                    'amount'     => $price,
                    'advance'    => $advance,
                    'delivery'   => $deliveryFee,
                    'carrier'    => (string) $deliveryQuote['carrier_name'],
                    'pickup'     => (string) $deliveryQuote['pickup_location'],
                    'balance'    => $balanceDue,
                    'reference'  => $gatewayReference,
                ];
            }

            if ($createdOrders === []) {
                throw new RuntimeException('No bikes in your cart were available. Nothing was charged.');
            }

            if ($safepayReference !== null) {
                $successUrl = app_absolute_url('payment-return.php?ref=' . rawurlencode($safepayReference));
                $cancelUrl = app_absolute_url('payment-cancel.php?ref=' . rawurlencode($safepayReference));
                $safepayCheckoutUrl = payment_safepay_checkout_url(
                    $safepayReference,
                    $totals['payable_now'],
                    $successUrl,
                    $cancelUrl
                );
            }

            $pdo->commit();
            clear_payment_intent();

            if ($safepayCheckoutUrl !== null) {
                redirect($safepayCheckoutUrl);
            }

            foreach ($createdOrders as $created) {
                $message = $paymentOption === 'card'
                    ? 'A buyer paid the refundable advance for “' . $created['title'] . '”. Balance due at inspection: '
                        . format_price($created['balance']) . '. Carrier: ' . $created['carrier']
                        . ', collection office: ' . $created['pickup'] . ' (' . $created['number'] . ').'
                    : 'A buyer chose bank transfer for “' . $created['title'] . '”. Confirm the transfer before dispatch ('
                        . $created['number'] . ').';
                notify_user(
                    $created['seller_id'],
                    'New order received',
                    $message,
                    'success',
                    'seller.php?tab=orders'
                );
            }

            notify_admins(
                'New inspection-first order',
                count($createdOrders) . ' order(s) placed by ' . current_user_name() . '. Payment: ' . humanize($paymentOption)
                    . '. Total online: ' . format_price($totals['payable_now']) . '.',
                'info',
                'admin.php?tab=orders'
            );

            if ($paymentOption === 'card') {
                flash('Payment received. Your refundable advance is confirmed and your bike is reserved. Inspect it at delivery before paying the balance.');
            } else {
                flash('Order placed. Transfer the advance to the bank account shown on your order, then wait for confirmation before dispatch.');
            }

            redirect('orders.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($exception instanceof RuntimeException) {
                $error = $exception->getMessage();
            } else {
                error_log('Payment/order creation failed: ' . $exception->getMessage());
                $error = 'We could not complete the order. No payment was captured. Please try again.';
            }
        }
    }
}

$paymentIntent = new_payment_intent();
$card = [
    'name' => (string) ($user['full_name'] ?? ''),
];

$pageTitle = 'Payment';
$pageDescription = 'Review carrier-office transport quotes and pay the refundable advance by card or bank transfer.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container-fluid px-3 px-xl-4 py-4">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
        <div>
            <span class="bb-eyebrow text-danger">SECURE CHECKOUT</span>
            <h1 class="fw-bold mb-1">Payment</h1>
            <p class="text-secondary mb-0">Get and accept the city-to-city carrier quote first. You collect the bike from the carrier office; home delivery is not included.</p>
        </div>
        <a class="btn btn-outline-dark" href="checkout.php"><i class="bi bi-arrow-left me-1"></i>Back to review</a>
    </div>

    <?php if (!$hasItems): ?>
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-cart-x text-secondary" style="font-size: 3rem;"></i>
                <h2 class="h4 mt-3">Nothing to pay for</h2>
                <p class="text-secondary">Add an available fixed-price bike to your cart first.</p>
                <a class="btn btn-dark" href="index.php#bikes">Browse bikes</a>
            </div>
        </div>
    <?php else: ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon me-2"></i><?= e($error) ?></div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-xl-7">
                <?php if (!$quotesReady): ?>
                    <div class="card bb-card border-0">
                        <div class="card-header bg-transparent">
                            <h2 class="h5 mb-1">1. Request route quotes</h2>
                            <p class="small text-secondary mb-0">We need the destination city to request each bike's transport price from the carrier. No home address is required.</p>
                        </div>
                        <div class="card-body">
                            <div class="vstack gap-3 mb-4">
                                <?php foreach ($available as $item): ?>
                                    <?php
                                    $quote = $quotes[(int) $item['id']] ?? null;
                                    $routeMatches = is_array($quote)
                                        && delivery_city_key((string) $quote['origin_city']) === delivery_city_key((string) $item['city'])
                                        && delivery_city_key((string) $quote['destination_city']) === delivery_city_key($form['delivery_city']);
                                    ?>
                                    <div class="border rounded-3 p-3">
                                        <div class="d-flex flex-wrap justify-content-between gap-2">
                                            <strong><?= e($item['title']) ?></strong>
                                            <span class="small text-secondary"><?= e($item['city']) ?> → <?= e($form['delivery_city']) ?></span>
                                        </div>
                                        <?php if (!$routeMatches): ?>
                                            <p class="small text-secondary mt-2 mb-0">A quote is needed for this route.</p>
                                        <?php elseif ($quote['status'] === 'requested'): ?>
                                            <p class="small text-warning-emphasis mt-2 mb-0">Quote requested; waiting for the transport price.</p>
                                        <?php elseif ($quote['status'] === 'quoted'): ?>
                                            <div class="small mt-2">
                                                <strong><?= e(format_price($quote['fee'])) ?></strong>
                                                · <?= e($quote['carrier_name']) ?>
                                                · Collect at <?= e($quote['pickup_location']) ?>
                                                <?php if ($quote['quote_note']): ?><div class="text-secondary"><?= e($quote['quote_note']) ?></div><?php endif; ?>
                                            </div>
                                            <form method="post" action="payment.php" class="mt-2">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="accept_delivery_quote">
                                                <input type="hidden" name="quote_id" value="<?= (int) $quote['id'] ?>">
                                                <input type="hidden" name="delivery_city" value="<?= e($form['delivery_city']) ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Accept this route quote</button>
                                            </form>
                                        <?php elseif ($quote['status'] === 'accepted'): ?>
                                            <p class="small text-success mt-2 mb-0">Accepted: <?= e(format_price($quote['fee'])) ?> · <?= e($quote['carrier_name']) ?> · Collect at <?= e($quote['pickup_location']) ?></p>
                                        <?php else: ?>
                                            <p class="small text-secondary mt-2 mb-0">Request a new quote for this route.</p>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <form method="post" action="payment.php" class="row g-3">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="request_delivery_quote">
                                <div class="col-md-8">
                                    <label class="form-label" for="quote-destination-city">Destination city</label>
                                    <input class="form-control" id="quote-destination-city" name="delivery_city" value="<?= e($form['delivery_city']) ?>" maxlength="100" autocomplete="address-level2" required>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button class="btn btn-danger w-100" type="submit"><i class="bi bi-truck me-1"></i>Request / refresh quotes</button>
                                </div>
                            </form>
                            <p class="small text-secondary mt-3 mb-0">The quote includes transport to the carrier office in your city. You will review and accept each route fee before continuing to payment.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card bb-card border-0 mb-4">
                        <div class="card-header bg-transparent"><h2 class="h5 mb-0">1. Accepted carrier quotes</h2></div>
                        <div class="card-body vstack gap-2">
                            <?php foreach ($available as $item): ?>
                                <?php $quote = $quotes[(int) $item['id']]; ?>
                                <div class="d-flex flex-column flex-md-row justify-content-between gap-2 border-bottom pb-2">
                                    <div>
                                        <strong><?= e($item['title']) ?> · <?= e($quote['origin_city']) ?> → <?= e($quote['destination_city']) ?></strong>
                                        <div class="small text-secondary"><?= e($quote['carrier_name']) ?> · Collect at <?= e($quote['pickup_location']) ?></div>
                                    </div>
                                    <strong class="text-nowrap"><?= e(format_price($quote['fee'])) ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <form method="post" action="payment.php" class="vstack gap-4" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="payment_intent" value="<?= e($paymentIntent) ?>">

                    <div class="card bb-card border-0">
                        <div class="card-header bg-transparent"><h2 class="h5 mb-0">1. Delivery details</h2></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="delivery_phone">Phone number</label>
                                    <input class="form-control" id="delivery_phone" name="delivery_phone" value="<?= e($form['delivery_phone']) ?>" maxlength="30" autocomplete="tel" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="delivery_city">City</label>
                                    <input class="form-control" id="delivery_city" name="delivery_city" value="<?= e($form['delivery_city']) ?>" maxlength="100" autocomplete="address-level2" readonly required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="delivery_notes">Notes for the carrier <span class="text-secondary fw-normal">(optional)</span></label>
                                    <textarea class="form-control" id="delivery_notes" name="delivery_notes" rows="2" maxlength="500" placeholder="Optional collection or contact instructions"><?= e($form['delivery_notes']) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card bb-card border-0">
                        <div class="card-header bg-transparent"><h2 class="h5 mb-0">2. Payment method</h2></div>
                        <div class="card-body">
                            <div class="vstack gap-3">
                                <?php if (payment_gateway_mode() === 'demo' || (payment_gateway_mode() === 'safepay' && payment_safepay_configured())): ?>
                                    <label class="bb-payment-method p-3 d-flex gap-3 align-items-start">
                                        <input class="form-check-input mt-1" type="radio" name="payment_option" value="card" <?= $form['payment_option'] === 'card' ? 'checked' : '' ?>>
                                        <span>
                                            <strong class="d-block"><i class="bi bi-credit-card-2-front me-1"></i>Bank card</strong>
                                            <?php if (payment_gateway_mode() === 'safepay'): ?>
                                                <span class="small text-secondary">Secure Safepay hosted checkout. Card details are entered only on the provider's page.</span>
                                            <?php else: ?>
                                                <span class="small text-secondary">Local demo only: no real charge is made.</span>
                                            <?php endif; ?>
                                        </span>
                                    </label>
                                <?php endif; ?>
                                <label class="bb-payment-method p-3 d-flex gap-3 align-items-start">
                                    <input class="form-check-input mt-1" type="radio" name="payment_option" value="bank_transfer" <?= $form['payment_option'] === 'bank_transfer' ? 'checked' : '' ?>>
                                    <span>
                                        <strong class="d-block"><i class="bi bi-bank me-1"></i>Bank transfer</strong>
                                        <span class="small text-secondary">Transfer the advance manually. The bike is held after payment is confirmed.</span>
                                    </span>
                                </label>
                            </div>

                            <?php if (payment_gateway_mode() === 'demo'): ?>
                                <div class="mt-4" id="bb-card-fields">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="card_name">Cardholder name</label>
                                            <input class="form-control" id="card_name" name="card_name" value="<?= e($card['name']) ?>" maxlength="120" autocomplete="cc-name">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="card_number">Card number</label>
                                            <input class="form-control" id="card_number" name="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="4242 4242 4242 4242" data-card-number>
                                            <div class="form-text">Only the brand and last four digits are stored.</div>
                                        </div>
                                        <div class="col-6 col-md-4">
                                            <label class="form-label" for="expiry_month">Expiry month</label>
                                            <select class="form-select" id="expiry_month" name="expiry_month" autocomplete="cc-exp-month">
                                                <option value="">MM</option>
                                                <?php for ($month = 1; $month <= 12; $month++): ?>
                                                    <option value="<?= $month ?>" <?= (int) ($_POST['expiry_month'] ?? 0) === $month ? 'selected' : '' ?>><?= str_pad((string) $month, 2, '0', STR_PAD_LEFT) ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-4">
                                            <label class="form-label" for="expiry_year">Expiry year</label>
                                            <select class="form-select" id="expiry_year" name="expiry_year" autocomplete="cc-exp-year">
                                                <option value="">YYYY</option>
                                                <?php for ($year = (int) date('Y'); $year <= (int) date('Y') + 12; $year++): ?>
                                                    <option value="<?= $year ?>" <?= (int) ($_POST['expiry_year'] ?? 0) === $year ? 'selected' : '' ?>><?= $year ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-4">
                                            <label class="form-label" for="cvv">Security code</label>
                                            <input class="form-control" id="cvv" name="cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc" placeholder="123">
                                        </div>
                                    </div>
                                    <div class="alert alert-light border small mt-3 mb-0">
                                        <i class="bi bi-shield-lock me-1"></i>
                                        Demo mode only. This form validates locally and stores only the card brand and last four digits. Never enter a real card number in a demo.
                                    </div>
                                </div>
                            <?php elseif (payment_gateway_mode() === 'safepay' && payment_safepay_configured()): ?>
                                <div class="alert alert-info mt-4 mb-0">
                                    <i class="bi bi-shield-lock me-1"></i>
                                    You will be redirected to Safepay to enter card details securely. Bike Bazaar does not receive or store your card number or security code.
                                </div>
                            <?php endif; ?>

                            <div class="mt-4 d-none" id="bb-bank-fields">
                                <div class="alert alert-info mb-0">
                                    <h3 class="h6">Bank transfer details</h3>
                                    <p class="mb-1">Bank: <strong><?= e(config('payments.bank_name', 'Meezan Bank')) ?></strong></p>
                                    <p class="mb-1">Account title: <strong><?= e(config('payments.bank_title', 'Bike Bazaar Marketplace')) ?></strong></p>
                                    <p class="mb-1">Account / IBAN: <strong><?= e(config('payments.bank_account', '')) ?></strong></p>
                                    <p class="small mb-0">Use your order number as the transfer reference. The order stays pending until the admin confirms the transfer.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-column flex-sm-row gap-2 align-items-sm-center justify-content-between">
                        <a class="btn btn-outline-secondary" href="cart.php">Cancel</a>
                        <button class="btn btn-danger btn-lg px-4" type="submit" data-confirm="Continue to payment for the accepted carrier quote and refundable advance?">
                            <i class="bi bi-lock me-1"></i><?= $form['payment_option'] === 'card' && payment_gateway_mode() === 'safepay' ? 'Continue to Safepay' : 'Pay ' . e(format_price($totals['payable_now'])) ?>
                        </button>
                    </div>
                </form>
                <?php endif; ?>
            </div>

            <div class="col-xl-5">
                <div class="card bb-card border-0 bb-checkout-summary mb-4">
                    <div class="card-header bg-transparent"><h2 class="h5 mb-0">Order summary</h2></div>
                    <div class="card-body">
                        <div class="vstack gap-2 mb-3">
                            <?php foreach ($available as $item): ?>
                                <div class="d-flex justify-content-between gap-3">
                                    <span class="small"><?= e($item['title']) ?></span>
                                    <span class="small text-nowrap"><?= e(format_price($item['price'])) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="d-grid gap-2 border-top pt-3">
                            <div class="d-flex justify-content-between"><span class="text-secondary">Bike total</span><span><?= e(format_price($totals['bike_total'])) ?></span></div>
                            <div class="d-flex justify-content-between"><span class="text-secondary">Refundable advance</span><span><?= e(format_price($totals['advance_total'])) ?></span></div>
                            <div class="d-flex justify-content-between"><span class="text-secondary">City-to-city transport</span><span><?= $quotesReady ? e(format_price($totals['delivery_fee'])) : 'Quote pending' ?></span></div>
                            <div class="d-flex justify-content-between border-top pt-2"><span class="fw-semibold"><?= $quotesReady ? 'Pay now' : 'Next step' ?></span><strong class="text-danger fs-4"><?= $quotesReady ? e(format_price($totals['payable_now'])) : 'Accept route quotes' ?></strong></div>
                            <div class="d-flex justify-content-between small"><span class="text-secondary">Balance at inspection</span><span><?= e(format_price($totals['balance_total'])) ?></span></div>
                        </div>
                    </div>
                </div>

                <?php if (payment_gateway_mode() === 'demo'): ?>
                    <div class="card bb-card border-0">
                        <div class="card-body">
                            <div class="bb-card-preview p-3 mb-3" aria-hidden="true">
                                <div class="d-flex justify-content-between align-items-start">
                                    <i class="bi bi-credit-card-2-front fs-3"></i>
                                    <span class="small text-uppercase" data-card-brand>Card</span>
                                </div>
                                <div class="bb-card-number fs-5 mt-4" data-card-preview>•••• •••• •••• ••••</div>
                                <div class="d-flex justify-content-between small mt-3">
                                    <span data-card-name><?= e($card['name'] !== '' ? $card['name'] : 'CARDHOLDER NAME') ?></span>
                                    <span data-card-expiry>MM/YY</span>
                                </div>
                            </div>
                            <p class="small text-secondary mb-0"><i class="bi bi-info-circle me-1"></i>Demo card payments do not move money. In production use the configured hosted Safepay checkout.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
