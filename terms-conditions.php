<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

$contact = config('contact', []);
$refundDays = payment_refund_days();
$advanceRate = (float) config('marketplace.advance_rate', 5);
$advanceMin = (float) config('marketplace.advance_min', 2000);
$commissionRate = (float) config('marketplace.commission_rate', 3);
$updated = '3 November 2026';

$pageTitle = 'Terms & conditions';
$pageDescription = 'The rules for buying, selling, bidding, paying, and inspecting a bike on the marketplace.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small">
                        <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Terms & conditions</li>
                    </ol>
                </nav>

                <div class="card bb-card border-0">
                    <div class="card-body p-4 p-lg-5">
                        <span class="bb-eyebrow text-danger">LEGAL</span>
                        <h1 class="fw-bold mb-2">Terms &amp; conditions</h1>
                        <p class="bb-policy-meta mb-4">Last updated <?= e($updated) ?></p>

                        <div class="bb-policy">
                            <p>
                                These terms govern your use of the marketplace. By creating an account, listing a bike,
                                placing a bid, or placing an order, you agree to them. If you do not agree, please do
                                not use the service.
                            </p>

                            <h2>1. Who can use the marketplace</h2>
                            <p>
                                You must be at least 18 years old and able to enter into a binding contract. You must
                                provide accurate account details, keep your password confidential, and accept
                                responsibility for activity carried out through your account.
                            </p>

                            <h2>2. Accounts and roles</h2>
                            <ul>
                                <li><strong>Buyer:</strong> can browse, add bikes to a cart, pay the refundable advance, and confirm or decline a bike at inspection.</li>
                                <li><strong>Seller:</strong> can create listings, manage orders and earnings, and must complete verification before selling.</li>
                                <li><strong>Buyer &amp; seller:</strong> can use both sets of tools with one account.</li>
                                <li><strong>Administrator:</strong> manages verification, agreements, orders, refunds, reports, and payouts. Administrators do not use buyer or seller tools.</li>
                            </ul>

                            <h2>3. Listings</h2>
                            <ul>
                                <li>You must own the bike or be authorised to sell it.</li>
                                <li>Photos, descriptions, mileage, model year, documents, and condition must be accurate and not misleading.</li>
                                <li>You must disclose known faults, accident history, outstanding finance, and any legal restriction on the bike.</li>
                                <li>Stolen bikes, bikes with cloned documents, and listings created to defraud buyers are prohibited and will be reported.</li>
                                <li>We may pause or remove a listing that breaches these terms or is the subject of a credible report.</li>
                            </ul>

                            <h2>4. Auctions and bids</h2>
                            <ul>
                                <li>A bid is a binding offer to buy at that amount while the auction is live.</li>
                                <li>Bids cannot be withdrawn once placed, except where we agree there was a technical error.</li>
                                <li>The highest valid bid when the auction closes wins. We may cancel an auction where there is fraud, a listing error, or a technical failure.</li>
                                <li>A winning bid creates an order. The winner must complete the inspection-first payment process.</li>
                            </ul>

                            <h2>5. Inspection-first purchase and payment</h2>
                            <p>
                                Fixed-price purchases use inspection-first, city-to-city transport. The carrier fee is
                                quoted for the seller city and buyer destination city and must be accepted before payment.
                                Buyers collect bikes from the named transport-company office; home delivery is not included.
                            </p>
                            <ul>
                                <li><strong>Refundable advance:</strong> <?= e(rtrim(rtrim(number_format($advanceRate, 2, '.', ''), '0'), '.')) ?>% of the bike price, with a minimum of <?= e(format_price($advanceMin)) ?>, capped at the bike price. This reserves the bike.</li>
                                <li><strong>Transport fee:</strong> route-specific carrier quote shown and accepted at checkout. It is handled under the carrier terms and is not refundable by the marketplace after dispatch.</li>
                                <li><strong>Balance:</strong> the bike price minus the advance. The balance is paid only after you inspect and accept the bike at handover.</li>
                            </ul>
                            <p>
                                You may pay the advance by bank card or by manual bank transfer. Card payments use Safepay-hosted checkout when merchant credentials are configured.
                                Otherwise card checkout stays unavailable unless local demo mode is explicitly enabled.
                                Bank transfers are confirmed by an administrator, and the bike is held once the transfer is verified.
                            </p>

                            <h2>6. Inspection, acceptance, and decline</h2>
                            <ul>
                                <li>Collect the bike at the transport-company office shown in your order, then inspect the bike, its documents, chassis and engine numbers, and its condition.</li>
                                <li>If you accept, you pay the remaining balance at handover and the order is completed.</li>
                                <li>If you decline, follow the carrier's return process; the advance refund is recorded for processing, with a target of <?= e((string) $refundDays) ?> business days.</li>
                                <li>The carrier fee is not adjusted against the bike price. Refunds of that fee are subject to the carrier terms and dispatch status.</li>
                                <li>Inspection decisions must be recorded through your orders page so that the refund and seller payout can be processed correctly.</li>
                            </ul>
                            <p>
                                Full details are in the <a href="refund-policy.php">refund &amp; inspection policy</a>.
                            </p>

                            <h2>7. Seller obligations and commission</h2>
                            <ul>
                                <li>Sellers must make the bike available for delivery and inspection at the agreed time and place.</li>
                                <li>A commission of <?= e(rtrim(rtrim(number_format($commissionRate, 2, '.', ''), '0'), '.')) ?>% applies to completed orders unless an active agreement sets a different rate.</li>
                                <li>Commission is calculated on the bike price, excluding the delivery fee.</li>
                                <li>Payouts are released after the buyer accepts the bike, minus commission and any adjustments.</li>
                                <li>If the buyer declines at inspection, the order is cancelled, the listing returns to the marketplace, and no commission is charged.</li>
                            </ul>

                            <h2>8. Cancellations and refunds</h2>
                            <ul>
                                <li>You may ask to cancel before dispatch. If the bike has not been dispatched, the advance is refunded and the delivery fee may be waived.</li>
                                <li>After dispatch, the inspection and decline rules above apply.</li>
                                <li>Approved refunds are sent to the original payment method. Bank timing can add a few business days beyond our stated period.</li>
                                <li>We may refuse a refund where there is evidence of fraud, misuse, or a false claim about the bike.</li>
                            </ul>

                            <h2>9. Prohibited conduct</h2>
                            <ul>
                                <li>Posting false, misleading, or stolen listings.</li>
                                <li>Bidding without the intention or ability to pay.</li>
                                <li>Circumventing the marketplace to avoid fees or verification.</li>
                                <li>Harassing other users, or submitting false reports.</li>
                                <li>Attempting to access another account, admin area, or restricted data.</li>
                            </ul>

                            <h2>10. Suspension and termination</h2>
                            <p>
                                We may suspend or close an account, pause listings, cancel orders, or withhold a payout
                                while we investigate a breach, a report, or suspected fraud. Where possible, we will
                                explain the reason and give you a chance to respond.
                            </p>

                            <h2>11. Disclaimers and liability</h2>
                            <p>
                                The marketplace connects buyers and sellers and provides the payment and inspection
                                workflow. The seller is responsible for the bike, its condition, and its documents. To the
                                extent permitted by law, we are not liable for indirect or consequential loss, or for
                                loss caused by a party's breach of these terms. Nothing in these terms excludes liability
                                that cannot lawfully be excluded.
                            </p>

                            <h2>12. Changes to these terms</h2>
                            <p>
                                We may update these terms to reflect changes in the service or the law. The date at the
                                top of the page shows the latest revision. Continued use after a change means you accept
                                the updated terms.
                            </p>

                            <h2>13. Contact</h2>
                            <p class="mb-0">
                                Email: <a href="mailto:<?= e($contact['email'] ?? '') ?>"><?= e($contact['email'] ?? '') ?></a><br>
                                Phone: <a href="tel:<?= e($contact['phone_href'] ?? '') ?>"><?= e($contact['phone'] ?? '') ?></a><br>
                                Address: <?= e($contact['address'] ?? '') ?>
                            </p>
                        </div>

                        <hr class="my-4">
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-outline-dark btn-sm" href="privacy-policy.php"><i class="bi bi-shield-lock me-1"></i>Privacy policy</a>
                            <a class="btn btn-outline-dark btn-sm" href="refund-policy.php"><i class="bi bi-arrow-counterclockwise me-1"></i>Refund & inspection policy</a>
                            <a class="btn btn-outline-secondary btn-sm" href="index.php">Back to marketplace</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
