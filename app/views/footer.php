<?php

declare(strict_types=1);

$contact = config('contact', []);
$social = config('social', []);
$footerIsAdmin = is_logged_in() && is_admin();
$footerIsSeller = is_logged_in() && is_seller();
$footerIsBuyer = is_logged_in() && can_use_buyer_area();
$footerMapLat = (float) ($contact['map_lat'] ?? 32.1605);
$footerMapLng = (float) ($contact['map_lng'] ?? 74.1830);
$footerMapZoom = max(1, min(19, (int) ($contact['map_zoom'] ?? 15)));
$footerMapLink = 'https://www.openstreetmap.org/?mlat=' . $footerMapLat
    . '&mlon=' . $footerMapLng
    . '#map=' . $footerMapZoom . '/' . $footerMapLat . '/' . $footerMapLng;
$footerMapLongitudeOffset = min(170, 360 * 800 / (2 * 256 * (2 ** $footerMapZoom)));
$footerMapLatitudeOffset = min(
    80,
    max(0.003, $footerMapLongitudeOffset * cos(deg2rad($footerMapLat)) * 0.45)
);
$footerMapEmbedUrl = 'https://www.openstreetmap.org/export/embed.html?' . http_build_query([
    'bbox' => implode(',', [
        $footerMapLng - $footerMapLongitudeOffset,
        $footerMapLat - $footerMapLatitudeOffset,
        $footerMapLng + $footerMapLongitudeOffset,
        $footerMapLat + $footerMapLatitudeOffset,
    ]),
    'layer' => 'mapnik',
    'marker' => $footerMapLat . ',' . $footerMapLng,
], '', '&', PHP_QUERY_RFC3986);

$socialLinks = [
    'facebook'  => ['Facebook', 'bi-facebook'],
    'instagram' => ['Instagram', 'bi-instagram'],
    'youtube'   => ['YouTube', 'bi-youtube'],
    'tiktok'    => ['TikTok', 'bi-tiktok'],
    'whatsapp'  => ['WhatsApp', 'bi-whatsapp'],
];
?>
<footer class="bb-footer mt-auto pt-5 pb-4">
    <div class="container-fluid px-3 px-xl-4">
        <?php if ($footerIsAdmin): ?>
            <div class="row g-4 align-items-start">
                <div class="col-lg-5">
                    <a class="d-inline-flex align-items-center text-decoration-none" href="admin.php" aria-label="Admin console home">
                        <span class="bb-logo-wrap bb-logo-wrap-footer"><img src="assets/images/logo.png" alt="" width="130" height="51" class="bb-logo"></span>
                    </a>
                    <p class="text-white-50 mt-3 mb-2">Administrator workspace. Seller and buyer tools are intentionally kept out of this console.</p>
                    <p class="small text-white-50 mb-0"><i class="bi bi-shield-check me-2"></i>Actions are recorded in the audit trail.</p>
                </div>
                <div class="col-6 col-lg-2">
                    <h2 class="h6 text-uppercase text-white-50 bb-footer-heading">Operations</h2>
                    <ul class="list-unstyled small d-grid gap-2">
                        <li><a href="admin.php?tab=sellers">Sellers</a></li>
                        <li><a href="admin.php?tab=buyers">Buyers</a></li>
                        <li><a href="admin.php?tab=orders">Orders & profit</a></li>
                        <li><a href="admin.php?tab=reports">Reports</a></li>
                    </ul>
                </div>
                <div class="col-6 col-lg-2">
                    <h2 class="h6 text-uppercase text-white-50 bb-footer-heading">Finance</h2>
                    <ul class="list-unstyled small d-grid gap-2">
                        <li><a href="admin.php?tab=agreements">Agreements</a></li>
                        <li><a href="admin.php?tab=payouts">Payouts</a></li>
                        <li><a href="admin.php?tab=notifications">Notifications</a></li>
                        <li><a href="admin.php?tab=activity">Audit log</a></li>
                    </ul>
                </div>
                <div class="col-lg-3">
                    <h2 class="h6 text-uppercase text-white-50 bb-footer-heading">Legal & support</h2>
                    <ul class="list-unstyled small d-grid gap-2">
                        <li><a href="privacy-policy.php">Privacy policy</a></li>
                        <li><a href="terms-conditions.php">Terms & conditions</a></li>
                        <li><a href="refund-policy.php">Refund & inspection policy</a></li>
                        <li><a href="mailto:<?= e($contact['email'] ?? '') ?>">Contact support</a></li>
                    </ul>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <div class="col-lg-4 col-xl-3">
                    <a class="d-inline-flex align-items-center text-decoration-none mb-3" href="index.php" aria-label="Marketplace home">
                        <span class="bb-logo-wrap bb-logo-wrap-footer"><img src="assets/images/logo.png" alt="" width="130" height="51" class="bb-logo"></span>
                    </a>
                    <p class="text-white-50 mb-2"><?= e(config('app.tagline', 'Buy, Sell, Bid, Ride Better')) ?></p>
                    <p class="text-white-50 small mb-2"><i class="bi bi-geo-alt me-2"></i><?= e($contact['address'] ?? 'Rana Colony, Gujranwala, Pakistan') ?></p>
                    <p class="text-white-50 small mb-3"><i class="bi bi-clock me-2"></i><?= e($contact['hours'] ?? '') ?></p>
                    <div class="d-flex flex-wrap gap-2" aria-label="Social media">
                        <?php foreach ($socialLinks as $key => [$label, $icon]): ?>
                            <?php $url = (string) ($social[$key] ?? ''); ?>
                            <?php if ($url !== ''): ?>
                                <a class="bb-social-link" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($label) ?>" title="<?= e($label) ?>">
                                    <i class="bi <?= e($icon) ?>"></i>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-6 col-lg-2">
                    <h2 class="h6 text-uppercase text-white-50 bb-footer-heading">Marketplace</h2>
                    <ul class="list-unstyled small d-grid gap-2">
                        <li><a href="index.php#bikes">Buy a bike</a></li>
                        <li><a href="index.php?type=auction#bikes">Live auctions</a></li>
                        <?php if (!$footerIsSeller): ?>
                            <li><a href="sell.php">Sell your bike</a></li>
                        <?php endif; ?>
                        <li><a href="index.php#how-it-works">How it works</a></li>
                    </ul>
                </div>

                <div class="col-6 col-lg-2">
                    <h2 class="h6 text-uppercase text-white-50 bb-footer-heading">Your account</h2>
                    <ul class="list-unstyled small d-grid gap-2">
                        <?php if ($footerIsSeller): ?>
                            <li><a href="seller.php">Seller dashboard</a></li>
                            <li><a href="seller.php?tab=listings">My listings</a></li>
                            <li><a href="seller.php?tab=orders">Orders</a></li>
                            <li><a href="seller.php?tab=finance">Earnings</a></li>
                            <?php if ($footerIsBuyer): ?>
                                <li><a href="cart.php">My cart</a></li>
                                <li><a href="orders.php">My purchases</a></li>
                            <?php endif; ?>
                        <?php elseif ($footerIsBuyer): ?>
                            <li><a href="bids.php">My bids</a></li>
                            <li><a href="orders.php">My orders</a></li>
                            <li><a href="cart.php">My cart</a></li>
                            <li><a href="notifications.php">Notifications</a></li>
                        <?php else: ?>
                            <li><a href="login.php">Log in</a></li>
                            <li><a href="signup.php">Create account</a></li>
                            <li><a href="sell.php">Become a seller</a></li>
                            <li><a href="report.php">Report a problem</a></li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="col-lg-4 col-xl-2">
                    <h2 class="h6 text-uppercase text-white-50 bb-footer-heading">Policies</h2>
                    <ul class="list-unstyled small d-grid gap-2">
                        <li><a href="privacy-policy.php">Privacy policy</a></li>
                        <li><a href="terms-conditions.php">Terms & conditions</a></li>
                        <li><a href="refund-policy.php">Refund & inspection</a></li>
                        <li><a href="report.php">Report a listing</a></li>
                    </ul>
                </div>

                <div class="col-lg-12 col-xl-3">
                    <h2 class="h6 text-uppercase text-white-50 bb-footer-heading">Contact</h2>
                    <ul class="list-unstyled small d-grid gap-2 mb-3">
                        <li><a href="tel:<?= e($contact['phone_href'] ?? '') ?>"><i class="bi bi-telephone me-2"></i><?= e($contact['phone'] ?? '') ?></a></li>
                        <li><a href="mailto:<?= e($contact['email'] ?? '') ?>"><i class="bi bi-envelope me-2"></i><?= e($contact['email'] ?? '') ?></a></li>
                        <li><a href="<?= e($footerMapLink) ?>" target="_blank" rel="noopener"><i class="bi bi-map me-2"></i>Open office map</a></li>
                    </ul>
                    <div class="bb-payment-strip" aria-label="Accepted online payment methods">
                        <span class="bb-payment-pill"><i class="bi bi-credit-card-2-front me-1"></i>Bank card</span>
                        <span class="bb-payment-pill"><i class="bi bi-bank me-1"></i>Bank transfer</span>
                    </div>
                </div>
            </div>
            <div class="row mt-4">
                <div class="col-12">
                    <section class="bb-map" aria-labelledby="bb-footer-map-heading">
                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-2">
                            <div>
                                <h2 class="h6 text-uppercase text-white-50 bb-footer-heading mb-1" id="bb-footer-map-heading">Bike Bazaar location</h2>
                                <p class="small text-white-50 mb-0"><?= e($contact['address'] ?? 'Rana Colony, Gujranwala, Pakistan') ?></p>
                            </div>
                            <a class="small" href="<?= e($footerMapLink) ?>" target="_blank" rel="noopener noreferrer">
                                <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Open interactive map
                            </a>
                        </div>
                        <iframe
                            src="<?= e($footerMapEmbedUrl) ?>"
                            title="Interactive OpenStreetMap showing Bike Bazaar's location"
                            loading="lazy"
                            referrerpolicy="no-referrer"
                            allowfullscreen
                        ></iframe>
                    </section>
                </div>
            </div>
        <?php endif; ?>

        <hr class="border-secondary my-4">

        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 small text-white-50">
            <p class="mb-0">&copy; <?= date('Y') ?>. All rights reserved.</p>
            <p class="mb-0 d-flex flex-wrap align-items-center gap-2">
                <span><i class="bi bi-shield-check me-1"></i>Inspection-first delivery</span>
                <span aria-hidden="true">·</span>
                <span>Refundable advance</span>
                <span aria-hidden="true">·</span>
                <span>Secure checkout</span>
            </p>
        </div>
    </div>
</footer>

<button class="bb-back-to-top" type="button" aria-label="Back to top" title="Back to top" hidden>
    <i class="bi bi-arrow-up" aria-hidden="true"></i>
</button>

<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<!-- Shared helpers (must load before the feature modules). -->
<script src="assets/js/modules/utils.js"></script>

<!-- Global UI behaviour -->
<script src="assets/js/modules/flash.js"></script>
<script src="assets/js/modules/confirm-actions.js"></script>

<!-- Marketplace forms -->
<script src="assets/js/modules/sell-form.js"></script>
<script src="assets/js/modules/image-preview.js"></script>
<script src="assets/js/modules/unsaved-guard.js"></script>
<script src="assets/js/modules/char-counter.js"></script>

<!-- Authentication -->
<script src="assets/js/modules/password-toggle.js"></script>
<script src="assets/js/modules/password-strength.js"></script>
<script src="assets/js/modules/password-match.js"></script>
<script src="assets/js/modules/caps-lock.js"></script>

<!-- Auctions -->
<script src="assets/js/modules/countdown.js"></script>
<script src="assets/js/modules/bid-form.js"></script>
<script src="assets/js/modules/copy-link.js"></script>

<!-- Payments -->
<script src="assets/js/modules/payment-card.js"></script>

<!-- Seller profile -->
<script src="assets/js/modules/cnic-format.js"></script>

<!-- Admin console -->
<script src="assets/js/modules/table-search.js"></script>

<script src="assets/js/modules/marketplace-ajax.js"></script>
<script src="assets/js/modules/feedback-ajax.js"></script>
<script src="assets/js/modules/accessibility.js"></script>
<script src="assets/js/modules/scroll-to-top.js"></script>
</body>
</html>
