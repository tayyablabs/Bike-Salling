<?php

declare(strict_types=1);

$contact = config('contact', []);
$social = config('social', []);
$footerIsAdmin = is_logged_in() && is_admin();
$footerIsSeller = is_logged_in() && is_seller();
$footerIsBuyer = is_logged_in() && can_use_buyer_area();
$footerPhone = trim((string) ($contact['phone'] ?? ''));
$footerPhoneHref = trim((string) ($contact['phone_href'] ?? ''));
$footerPhoneHref = $footerPhoneHref !== '' ? $footerPhoneHref : preg_replace('/[^\d+]/', '', $footerPhone);
$footerEmail = trim((string) ($contact['email'] ?? ''));
$footerAddress = trim((string) ($contact['address'] ?? 'Rana Colony, Gujranwala, Punjab, Pakistan'));
$footerHours = trim((string) ($contact['hours'] ?? ''));
$footerMapLat = (float) ($contact['map_lat'] ?? 32.1605);
$footerMapLng = (float) ($contact['map_lng'] ?? 74.1830);
$footerMapZoom = max(1, min(19, (int) ($contact['map_zoom'] ?? 15)));
$footerMapLink = 'https://www.openstreetmap.org/?mlat=' . $footerMapLat
    . '&mlon=' . $footerMapLng
    . '#map=' . $footerMapZoom . '/' . $footerMapLat . '/' . $footerMapLng;
$footerMapLongitudeOffset = min(170, 360 * 430 / (2 * 256 * (2 ** $footerMapZoom)));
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
$footerYear = date('Y');
?>
<footer class="bb-footer mt-auto">
    <div class="container-fluid px-3 px-xl-4 bb-footer-main">
        <?php if ($footerIsAdmin): ?>
            <div class="row g-4 g-lg-5 align-items-start">
                <div class="col-lg-5 col-xl-4">
                    <a class="d-inline-flex align-items-center text-decoration-none" href="admin.php" aria-label="Admin console home">
                        <span class="bb-logo-wrap bb-logo-wrap-footer"><img src="<?= e(asset_url('assets/images/logo.png')) ?>" alt="" width="130" height="51" class="bb-logo"></span>
                    </a>
                    <p class="bb-footer-brand-copy mt-3 mb-3">Administrator workspace for marketplace operations, seller verification, orders, payouts, and safety reports.</p>
                    <p class="bb-footer-note mb-0"><i class="bi bi-shield-check" aria-hidden="true"></i>Privileged actions are recorded in the audit trail.</p>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Operations</h2>
                    <ul class="bb-footer-links">
                        <li><a href="admin.php?tab=sellers">Sellers</a></li>
                        <li><a href="admin.php?tab=buyers">Buyers</a></li>
                        <li><a href="admin.php?tab=orders">Orders &amp; profit</a></li>
                        <li><a href="admin.php?tab=reports">Reports</a></li>
                    </ul>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Finance</h2>
                    <ul class="bb-footer-links">
                        <li><a href="admin.php?tab=agreements">Agreements</a></li>
                        <li><a href="admin.php?tab=payouts">Payouts</a></li>
                        <li><a href="admin.php?tab=notifications">Notifications</a></li>
                        <li><a href="admin.php?tab=activity">Audit log</a></li>
                    </ul>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Console</h2>
                    <ul class="bb-footer-links">
                        <li><a href="admin.php?tab=listings">Listings</a></li>
                        <li><a href="admin.php?tab=feedback">Feedback</a></li>
                        <li><a href="notifications.php">Admin inbox</a></li>
                        <li><a href="index.php">View storefront</a></li>
                    </ul>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Legal</h2>
                    <ul class="bb-footer-links">
                        <li><a href="privacy-policy.php">Privacy policy</a></li>
                        <li><a href="terms-conditions.php">Terms &amp; conditions</a></li>
                        <li><a href="refund-policy.php">Refund &amp; inspection</a></li>
                        <?php if ($footerEmail !== ''): ?>
                            <li><a href="mailto:<?= e($footerEmail) ?>">Contact support</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4 g-lg-5">
                <div class="col-lg-4">
                    <a class="d-inline-flex align-items-center text-decoration-none mb-3" href="index.php" aria-label="Marketplace home">
                        <span class="bb-logo-wrap bb-logo-wrap-footer"><img src="<?= e(asset_url('assets/images/logo.png')) ?>" alt="" width="130" height="51" class="bb-logo"></span>
                    </a>
                    <p class="bb-footer-brand-copy mb-3">Pakistan's inspection-first motorcycle marketplace. Buy fixed-price bikes, bid in live auctions, or sell with clear terms.</p>

                    <ul class="bb-footer-contact">
                        <?php if ($footerAddress !== ''): ?>
                            <li><i class="bi bi-geo-alt" aria-hidden="true"></i><span><?= e($footerAddress) ?></span></li>
                        <?php endif; ?>
                        <?php if ($footerPhone !== ''): ?>
                            <li><i class="bi bi-telephone" aria-hidden="true"></i><a href="tel:<?= e($footerPhoneHref) ?>"><?= e($footerPhone) ?></a></li>
                        <?php endif; ?>
                        <?php if ($footerEmail !== ''): ?>
                            <li><i class="bi bi-envelope" aria-hidden="true"></i><a href="mailto:<?= e($footerEmail) ?>"><?= e($footerEmail) ?></a></li>
                        <?php endif; ?>
                        <?php if ($footerHours !== ''): ?>
                            <li><i class="bi bi-clock" aria-hidden="true"></i><span><?= e($footerHours) ?></span></li>
                        <?php endif; ?>
                    </ul>

                    <div class="bb-footer-social" aria-label="Social media">
                        <?php foreach ($socialLinks as $key => [$label, $icon]): ?>
                            <?php $url = trim((string) ($social[$key] ?? '')); ?>
                            <?php if ($url !== ''): ?>
                                <a class="bb-social-link" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($label) ?>" title="<?= e($label) ?>">
                                    <i class="bi <?= e($icon) ?>" aria-hidden="true"></i>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Marketplace</h2>
                    <ul class="bb-footer-links">
                        <li><a href="index.php#bikes">Buy a bike</a></li>
                        <li><a href="index.php?type=auction#bikes">Live auctions</a></li>
                        <li><a href="sell.php">Sell your bike</a></li>
                        <li><a href="index.php#how-it-works">How it works</a></li>
                    </ul>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Your account</h2>
                    <ul class="bb-footer-links">
                        <?php if ($footerIsSeller): ?>
                            <li><a href="seller.php">Seller dashboard</a></li>
                            <li><a href="seller.php?tab=listings">My listings</a></li>
                            <li><a href="seller.php?tab=orders">Seller orders</a></li>
                            <li><a href="seller.php?tab=finance">Earnings</a></li>
                            <?php if ($footerIsBuyer): ?>
                                <li><a href="orders.php">My purchases</a></li>
                                <li><a href="cart.php">My cart</a></li>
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

                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Help &amp; legal</h2>
                    <ul class="bb-footer-links">
                        <li><a href="index.php#how-it-works">Buying guide</a></li>
                        <li><a href="privacy-policy.php">Privacy policy</a></li>
                        <li><a href="terms-conditions.php">Terms &amp; conditions</a></li>
                        <li><a href="refund-policy.php">Refund &amp; inspection</a></li>
                        <li><a href="report.php">Report a listing</a></li>
                    </ul>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <h2 class="bb-footer-heading">Visit &amp; pay</h2>
                    <section class="bb-footer-map" aria-labelledby="bb-footer-map-heading">
                        <h3 class="visually-hidden" id="bb-footer-map-heading">Bike Bazaar office map</h3>
                        <iframe
                            src="<?= e($footerMapEmbedUrl) ?>"
                            title="OpenStreetMap showing the Bike Bazaar office location"
                            loading="lazy"
                            referrerpolicy="no-referrer"
                        ></iframe>
                        <a class="bb-footer-map-link" href="<?= e($footerMapLink) ?>" target="_blank" rel="noopener noreferrer">
                            <i class="bi bi-geo-alt" aria-hidden="true"></i>Open in OpenStreetMap
                            <i class="bi bi-box-arrow-up-right ms-auto" aria-hidden="true"></i>
                        </a>
                    </section>
                    <div class="bb-payment-strip mt-3" aria-label="Accepted payment methods">
                        <span class="bb-payment-pill"><i class="bi bi-bank" aria-hidden="true"></i>Bank transfer</span>
                        <?php if (payment_gateway_mode() === 'safepay' && payment_safepay_configured()): ?>
                            <span class="bb-payment-pill"><i class="bi bi-credit-card-2-front" aria-hidden="true"></i>Card via Safepay</span>
                        <?php elseif (payment_gateway_mode() === 'demo'): ?>
                            <span class="bb-payment-pill"><i class="bi bi-credit-card-2-front" aria-hidden="true"></i>Card (demo)</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="bb-footer-trust" aria-label="Marketplace protections">
                <span><i class="bi bi-search" aria-hidden="true"></i>Inspect before you pay</span>
                <span><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Refundable advance</span>
                <span><i class="bi bi-envelope-check" aria-hidden="true"></i>Email-verified accounts</span>
                <span><i class="bi bi-shield-lock" aria-hidden="true"></i>Protected checkout</span>
            </div>
        <?php endif; ?>

        <div class="bb-footer-bottom">
            <p class="mb-0">&copy; <?= e($footerYear) ?> Bike Bazaar. All rights reserved.</p>
            <p class="mb-0 bb-footer-bottom-meta">
                <span>Built for riders in Pakistan</span>
                <span aria-hidden="true">·</span>
                <a href="privacy-policy.php">Privacy</a>
                <span aria-hidden="true">·</span>
                <a href="terms-conditions.php">Terms</a>
                <span aria-hidden="true">·</span>
                <a href="refund-policy.php">Refunds</a>
            </p>
        </div>
    </div>
</footer>

<button class="bb-back-to-top" type="button" aria-label="Back to top" title="Back to top" hidden>
    <i class="bi bi-arrow-up" aria-hidden="true"></i>
</button>

<div class="modal fade bb-gallery-modal" id="bb-gallery-modal" tabindex="-1" aria-labelledby="bb-gallery-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0">
            <div class="modal-header border-0">
                <h2 class="modal-title h5" id="bb-gallery-modal-title" data-gallery-title>Bike photo gallery</h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close gallery"></button>
            </div>
            <div class="modal-body p-0">
                <div class="bb-gallery-stage">
                    <img src="" alt="" class="bb-gallery-stage-image" data-gallery-image>
                    <button class="btn btn-light bb-gallery-nav bb-gallery-prev" type="button" data-gallery-prev aria-label="Previous photo">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </button>
                    <button class="btn btn-light bb-gallery-nav bb-gallery-next" type="button" data-gallery-next aria-label="Next photo">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </button>
                    <span class="badge text-bg-dark bb-gallery-sample-note" data-gallery-sample hidden>Sample photo — real photos will be added by the seller</span>
                </div>
                <div class="bb-gallery-thumbs" data-gallery-thumbs role="tablist" aria-label="Gallery photos"></div>
            </div>
            <div class="modal-footer border-0 justify-content-between">
                <span class="small" data-gallery-counter aria-live="polite">Photo 1 of 1</span>
                <a class="btn btn-sm btn-light" href="#" data-gallery-detail-link hidden>Open listing page <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset_url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>" defer></script>

<!-- Shared helpers (must load before the feature modules). -->
<script src="<?= e(asset_url('assets/js/utils.js')) ?>" defer></script>

<!-- Global UI behaviour -->
<script src="<?= e(asset_url('assets/js/flash.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/confirm-actions.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/submit-guard.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/a11y-toolbar.js')) ?>" defer></script>

<!-- Marketplace forms -->
<script src="<?= e(asset_url('assets/js/sell-form.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/image-preview.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/unsaved-guard.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/char-counter.js')) ?>" defer></script>

<!-- Authentication -->
<script src="<?= e(asset_url('assets/js/password-toggle.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/password-strength.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/password-match.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/caps-lock.js')) ?>" defer></script>

<!-- Auctions -->
<script src="<?= e(asset_url('assets/js/countdown.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/bid-form.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/copy-link.js')) ?>" defer></script>

<!-- Payments -->
<script src="<?= e(asset_url('assets/js/payment-card.js')) ?>" defer></script>

<!-- Seller profile -->
<script src="<?= e(asset_url('assets/js/cnic-format.js')) ?>" defer></script>

<!-- Admin console -->
<script src="<?= e(asset_url('assets/js/table-search.js')) ?>" defer></script>

<script src="<?= e(asset_url('assets/js/marketplace-ajax.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/feedback-ajax.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/print-report.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/bike-gallery.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/scroll-to-top.js')) ?>" defer></script>
</body>
</html>
