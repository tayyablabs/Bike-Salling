<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

$contact = config('contact', []);
$refundDays = payment_refund_days();
$advanceRate = (float) config('marketplace.advance_rate', 5);
$advanceMin = (float) config('marketplace.advance_min', 2000);
$examplePrice = 250000.0;
$exampleAdvance = payment_advance_amount($examplePrice);
$exampleBalance = $examplePrice - $exampleAdvance;
$updated = '3 November 2026';

$pageTitle = 'Refund & inspection policy';
$pageDescription = 'How the refundable advance, city-to-city carrier quote, inspection decision, and refund timeline work.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small">
                        <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Refund & inspection policy</li>
                    </ol>
                </nav>

                <div class="card bb-card border-0">
                    <div class="card-body p-4 p-lg-5">
                        <span class="bb-eyebrow text-danger">LEGAL</span>
                        <h1 class="fw-bold mb-2">Refund &amp; inspection policy</h1>
                        <p class="bb-policy-meta mb-4">Last updated <?= e($updated) ?></p>

                        <div class="bb-policy">
                            <p>
                                Every fixed-price bike is sold inspection-first. You pay a refundable advance online to
                                reserve it, inspect it at delivery, and only then decide whether to pay the balance or
                                return it. This page explains exactly what is refundable, what is not, and when money
                                moves.
                            </p>

                            <div class="row g-3 my-4">
                                <div class="col-md-4">
                                    <div class="card h-100 border-0 bg-light">
                                        <div class="card-body">
                                            <span class="bb-trust-icon mb-2"><i class="bi bi-credit-card-2-front"></i></span>
                                            <strong class="d-block">Refundable advance</strong>
                                            <p class="small text-secondary mb-0">
                                                <?= e(rtrim(rtrim(number_format($advanceRate, 2, '.', ''), '0'), '.')) ?>% of the bike price,
                                                minimum <?= e(format_price($advanceMin)) ?>. Refunded if you decline at inspection.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card h-100 border-0 bg-light">
                                        <div class="card-body">
                                            <span class="bb-trust-icon mb-2"><i class="bi bi-truck"></i></span>
                                            <strong class="d-block">Delivery fee</strong>
                                            <p class="small text-secondary mb-0">
                                                A route-specific transport quote is shown before payment. You collect the bike from the carrier office in your destination city; home delivery is not included.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card h-100 border-0 bg-light">
                                        <div class="card-body">
                                            <span class="bb-trust-icon mb-2"><i class="bi bi-cash-coin"></i></span>
                                            <strong class="d-block">Balance at handover</strong>
                                            <p class="small text-secondary mb-0">
                                                Paid only after you inspect and accept the bike.                                                 No bike balance is due if you decline; carrier return terms may apply.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <h2>1. What you pay online</h2>
                            <p>
                                At checkout you pay the refundable advance plus the carrier fee quoted for the route. The bike
                                balance is never collected online or before inspection.
                            </p>
                            <div class="table-responsive my-3">
                                <table class="table table-sm align-middle">
                                    <caption class="small text-secondary">Example only, using a <?= e(format_price($examplePrice)) ?> bike.</caption>
                                    <thead>
                                        <tr><th scope="col">Item</th><th scope="col" class="text-end">Amount</th><th scope="col">Refundable?</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td>Refundable advance</td>
                                            <td class="text-end"><?= e(format_price($exampleAdvance)) ?></td>
                                            <td><span class="badge text-bg-success">Yes, if declined</span></td>
                                        </tr>
                                        <tr>
                                            <td>Carrier transport fee</td>
                                            <td class="text-end">Route quote shown at checkout</td>
                                            <td><span class="badge text-bg-secondary">Carrier terms</span></td>
                                        </tr>
                                        <tr class="fw-semibold">
                                            <td>Paid online now</td>
                                            <td class="text-end">Advance + accepted route quote</td>
                                            <td></td>
                                        </tr>
                                        <tr>
                                            <td>Balance at inspection</td>
                                            <td class="text-end"><?= e(format_price($exampleBalance)) ?></td>
                                            <td><span class="badge text-bg-light text-dark border">Only if you accept</span></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <h2>2. If you accept the bike</h2>
                            <ol>
                                <li>Inspect the bike, documents, chassis and engine numbers, and condition at delivery.</li>
                                <li>Confirm acceptance on your orders page.</li>
                                <li>Pay the remaining balance at handover by the method agreed with the delivery team.</li>
                                <li>The order is marked complete and the seller payout is processed.</li>
                            </ol>
                            <p>The advance is treated as part of the bike price. The carrier fee follows the accepted quote and is handled under the carrier terms; if the bike has already been dispatched, it is not refunded by the marketplace.</p>

                            <h2>3. If you decline the bike</h2>
                            <ol>
                                <li>Follow the carrier's return process and record the decline on your orders page.</li>
                                <li>The order is cancelled and the listing returns to the marketplace.</li>
                                <li>The advance is queued for refund; any transport-fee refund follows the carrier's terms and dispatch status.</li>
                            </ol>
                            <p>
                                The refund is due within <strong><?= e((string) $refundDays) ?> business days</strong> of the
                                decline being recorded. Your orders page shows the due date. Bank processing can add a
                                few business days depending on your bank.
                            </p>

                            <h2>4. Cancellations before dispatch</h2>
                            <ul>
                                <li>If the bike has not been dispatched, contact support to cancel. The advance is refunded to the original payment method.</li>
                                <li>The delivery fee may be waived if no dispatch has occurred.</li>
                                <li>Once the bike is dispatched, the inspection and decline rules above apply.</li>
                            </ul>

                            <h2>5. Bank transfer payments</h2>
                            <p>
                                If you paid by manual bank transfer, the refund is sent back to the account you transferred
                                from. You may be asked to confirm the account details before the refund is released. The
                                same <?= e((string) $refundDays) ?> business day target applies once the decline is recorded
                                and the bank details are confirmed.
                            </p>

                            <h2>6. Card payments</h2>
                            <p>
                                Card checkout uses Safepay-hosted checkout when merchant credentials are configured; card
                                details are entered on Safepay and are not stored by Bike Bazaar. Otherwise card checkout
                                remains unavailable (except when a developer explicitly enables local demo mode).
                            </p>

                            <h2>7. What is not refundable</h2>
                            <ul>
                                <li>The carrier transport fee, once the bike has been dispatched, subject to carrier terms.</li>
                                <li>Any amount paid directly to the seller for the bike balance at handover, which is handled under the seller's own terms and applicable law.</li>
                                <li>Amounts connected to a fraudulent claim, a false report, or misuse of the service.</li>
                            </ul>

                            <h2>8. Disputes</h2>
                            <p>
                                If a refund does not arrive within the stated period, or the amount is wrong, report the
                                order from your orders page or contact support. Include the order number and the payment
                                reference. We will investigate with the payment provider and update the refund status on
                                the order.
                            </p>

                            <h2>9. Contact</h2>
                            <p class="mb-0">
                                Email: <a href="mailto:<?= e($contact['email'] ?? '') ?>"><?= e($contact['email'] ?? '') ?></a><br>
                                Phone: <a href="tel:<?= e($contact['phone_href'] ?? '') ?>"><?= e($contact['phone'] ?? '') ?></a><br>
                                Address: <?= e($contact['address'] ?? '') ?>
                            </p>
                        </div>

                        <hr class="my-4">
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-outline-dark btn-sm" href="privacy-policy.php"><i class="bi bi-shield-lock me-1"></i>Privacy policy</a>
                            <a class="btn btn-outline-dark btn-sm" href="terms-conditions.php"><i class="bi bi-file-earmark-text me-1"></i>Terms & conditions</a>
                            <a class="btn btn-outline-secondary btn-sm" href="index.php">Back to marketplace</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
