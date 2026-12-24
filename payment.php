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
    'payment_option'   => 'card',
    'delivery_phone'   => (string) ($user['phone'] ?? ''),
    'delivery_address' => (string) ($user['business_address'] ?? ''),
    'delivery_city'    => (string) ($user['city'] ?? 'Gujranwala'),
    'delivery_notes'   => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach (array_keys($form) as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? $form[$field]));
    }

    $paymentOption = $form['payment_option'];
    $intent = (string) ($_POST['payment_intent'] ?? '');

    if (!$hasItems) {
        $error = 'Your cart has no available bikes. Add a bike and try again.';
    } elseif (!in_array($paymentOption, ['card', 'bank_transfer'], true)) {
        $error = 'Choose bank card or bank transfer.';
    } elseif (!payment_intent_valid($intent)) {
        $error = 'This checkout session expired. Refresh the page and try again.';
    } elseif (mb_strlen($form['delivery_phone']) < 7 || mb_strlen($form['delivery_phone']) > 30) {
        $error = 'Enter a valid delivery phone number.';
    } elseif (mb_strlen($form['delivery_address']) < 10 || mb_strlen($form['delivery_address']) > 255) {
        $error = 'Enter a complete delivery address (at least 10 characters).';
    } elseif (mb_strlen($form['delivery_city']) < 2 || mb_strlen($form['delivery_city']) > 100) {
        $error = 'Enter the delivery city.';
    } elseif (mb_strlen($form['delivery_notes']) > 500) {
        $error = 'Delivery notes must be 500 characters or fewer.';
    } else {
        $cardResult = null;

        if ($paymentOption === 'card') {
            $cardResult = payment_validate_card($_POST);

            if (!$cardResult['ok']) {
                $error = implode(' ', $cardResult['errors']);
            }
        }
    }

    if ($error === '') {
        $createdOrders = [];
        $deliveryFeeRemaining = $totals['delivery_fee'];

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
            $lockedItems = $lockStatement->fetchAll();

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
                $deliveryFee = $deliveryFeeRemaining;
                $deliveryFeeRemaining = 0.0;
                $payableNow = round($advance + $deliveryFee, 2);
                $balanceDue = round(max(0, $price - $advance), 2);
                $orderNumber = 'BB-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
                $money = commission_context((int) $bike['seller_id'], $price);

                $order = $pdo->prepare(
                    "INSERT INTO bb_orders
                        (order_number, bike_id, buyer_id, seller_id, amount, status, source,
                         commission_rate, commission_amount, seller_payout, agreement_id,
                         payment_option, delivery_fee, advance_amount, balance_due,
                         inspection_status, refund_status, delivery_phone, delivery_address,
                         delivery_city, delivery_notes)
                     VALUES
                        (:order_number, :bike_id, :buyer_id, :seller_id, :amount, 'pending', 'purchase',
                         :commission_rate, :commission_amount, :seller_payout, :agreement_id,
                         :payment_option, :delivery_fee, :advance_amount, :balance_due,
                         'pending', 'not_required', :delivery_phone, :delivery_address,
                         :delivery_city, :delivery_notes)"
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
                    'delivery_address'  => $form['delivery_address'],
                    'delivery_city'     => $form['delivery_city'],
                    'delivery_notes'    => $form['delivery_notes'] !== '' ? $form['delivery_notes'] : null,
                ]);

                $orderId = (int) $pdo->lastInsertId();

                if ($paymentOption === 'card') {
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
                    $method = 'card';
                } else {
                    $paymentStatus = 'pending';
                    $paidAt = null;
                    $gateway = 'manual_bank_transfer';
                    $gatewayReference = 'BT-' . $orderNumber;
                    $method = 'bank_transfer';
                }

                $payment = $pdo->prepare(
                    "INSERT INTO bb_payments
                        (order_id, method, payment_option, amount, advance_amount, delivery_fee,
                         balance_due, status, gateway, gateway_reference, card_brand, card_last4,
                         reference_code, paid_at, idempotency_key)
                     VALUES
                        (:order_id, :method, :payment_option, :amount, :advance_amount, :delivery_fee,
                         :balance_due, :status, :gateway, :gateway_reference, :card_brand, :card_last4,
                         :reference_code, :paid_at, :idempotency_key)"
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
                ]);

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
                    'balance'    => $balanceDue,
                    'reference'  => $gatewayReference,
                ];
            }

            if ($createdOrders === []) {
                throw new RuntimeException('No bikes in your cart were available. Nothing was charged.');
            }

            $pdo->commit();
            clear_payment_intent();

            foreach ($createdOrders as $created) {
                $message = $paymentOption === 'card'
                    ? 'A buyer paid the refundable advance for “' . $created['title'] . '”. Balance due at inspection: '
                        . format_price($created['balance']) . ' (' . $created['number'] . ').'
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
$pageDescription = 'Pay a refundable advance by bank card or bank transfer. Pay the bike balance only after inspection.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container-fluid px-3 px-xl-4 py-4">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
        <div>
            <span class="bb-eyebrow text-danger">SECURE CHECKOUT</span>
            <h1 class="fw-bold mb-1">Payment</h1>
            <p class="text-secondary mb-0">Only the refundable advance and delivery fee are paid online. The bike balance is paid after inspection.</p>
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
                                    <input class="form-control" id="delivery_city" name="delivery_city" value="<?= e($form['delivery_city']) ?>" maxlength="100" autocomplete="address-level2" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="delivery_address">Delivery address</label>
                                    <input class="form-control" id="delivery_address" name="delivery_address" value="<?= e($form['delivery_address']) ?>" maxlength="255" autocomplete="street-address" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="delivery_notes">Notes for the delivery team <span class="text-secondary fw-normal">(optional)</span></label>
                                    <textarea class="form-control" id="delivery_notes" name="delivery_notes" rows="2" maxlength="500" placeholder="Landmark, preferred time, or access instructions"><?= e($form['delivery_notes']) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card bb-card border-0">
                        <div class="card-header bg-transparent"><h2 class="h5 mb-0">2. Payment method</h2></div>
                        <div class="card-body">
                            <div class="vstack gap-3">
                                <label class="bb-payment-method p-3 d-flex gap-3 align-items-start">
                                    <input class="form-check-input mt-1" type="radio" name="payment_option" value="card" <?= $form['payment_option'] === 'card' ? 'checked' : '' ?>>
                                    <span>
                                        <strong class="d-block"><i class="bi bi-credit-card-2-front me-1"></i>Bank card</strong>
                                        <span class="small text-secondary">Visa, Mastercard, or another supported card. Demo mode: no real charge is made.</span>
                                    </span>
                                </label>
                                <label class="bb-payment-method p-3 d-flex gap-3 align-items-start">
                                    <input class="form-check-input mt-1" type="radio" name="payment_option" value="bank_transfer" <?= $form['payment_option'] === 'bank_transfer' ? 'checked' : '' ?>>
                                    <span>
                                        <strong class="d-block"><i class="bi bi-bank me-1"></i>Bank transfer</strong>
                                        <span class="small text-secondary">Transfer the advance manually. The bike is held after payment is confirmed.</span>
                                    </span>
                                </label>
                            </div>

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
                        <button class="btn btn-danger btn-lg px-4" type="submit" data-confirm="Pay the refundable advance and place this order?">
                            <i class="bi bi-lock me-1"></i>Pay <?= e(format_price($totals['payable_now'])) ?>
                        </button>
                    </div>
                </form>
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
                            <div class="d-flex justify-content-between"><span class="text-secondary">Delivery & inspection</span><span><?= e(format_price($totals['delivery_fee'])) ?></span></div>
                            <div class="d-flex justify-content-between border-top pt-2"><span class="fw-semibold">Pay now</span><strong class="text-danger fs-4"><?= e(format_price($totals['payable_now'])) ?></strong></div>
                            <div class="d-flex justify-content-between small"><span class="text-secondary">Balance at inspection</span><span><?= e(format_price($totals['balance_total'])) ?></span></div>
                        </div>
                    </div>
                </div>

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
                        <p class="small text-secondary mb-0"><i class="bi bi-info-circle me-1"></i>If you decline the bike at inspection, the delivery fee is retained and the advance is refunded to your original payment method within <?= payment_refund_days() ?> business days.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
