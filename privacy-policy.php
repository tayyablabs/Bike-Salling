<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

$contact = config('contact', []);
$updated = '3 November 2026';

$pageTitle = 'Privacy policy';
$pageDescription = 'How the marketplace collects, uses, stores, and protects your personal and payment information.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small">
                        <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Privacy policy</li>
                    </ol>
                </nav>

                <div class="card bb-card border-0">
                    <div class="card-body p-4 p-lg-5">
                        <span class="bb-eyebrow text-danger">LEGAL</span>
                        <h1 class="fw-bold mb-2">Privacy policy</h1>
                        <p class="bb-policy-meta mb-4">Last updated <?= e($updated) ?></p>

                        <div class="bb-policy">
                            <p>
                                This policy explains what information we collect when you browse, buy, sell, or bid on
                                this marketplace, why we need it, how long we keep it, and the choices you have. It
                                applies to every account and every order placed through the platform.
                            </p>

                            <div class="alert alert-light border">
                                <strong><i class="bi bi-shield-lock me-1"></i>Payment data in plain language</strong>
                                <p class="mb-0 small">
                                    We never store your full card number or the security code (CVV). Card payments are
                                    handled by the payment provider, and we keep only the card brand, the last four
                                    digits, the amount, the payment status, and a gateway reference so we can match a
                                    payment to an order and process a refund.
                                </p>
                            </div>

                            <h2>1. Information we collect</h2>
                            <ul>
                                <li><strong>Account details:</strong> name, email address, phone number, password hash, account role, and account status.</li>
                                <li><strong>Seller verification:</strong> business name, address, CNIC or business registration details, and document images you upload for verification.</li>
                                <li><strong>Listing content:</strong> bike details, photos, price, city, and any description you publish.</li>
                                <li><strong>Order and delivery details:</strong> the bikes you buy or sell, delivery phone, address, city, delivery notes, and inspection decisions.</li>
                                <li><strong>Payment records:</strong> method, card brand, last four digits, amounts, advance, delivery fee, balance, status, refund status, and gateway reference. No full card number or CVV is stored.</li>
                                <li><strong>Activity data:</strong> bids, messages, notifications, reports, feedback, and administrative audit records, together with basic technical data such as IP address and timestamps.</li>
                            </ul>

                            <h2>2. Why we use your information</h2>
                            <ul>
                                <li>To create and secure your account and to keep you signed in.</li>
                                <li>To publish your listings, take bids, and process orders.</li>
                                <li>To collect the refundable advance and delivery fee, and to refund the advance when an inspection is declined.</li>
                                <li>To verify sellers, prevent fraud, and investigate reports or disputes.</li>
                                <li>To send transactional notifications about bids, orders, payments, refunds, and account status.</li>
                                <li>To meet legal, tax, and record-keeping obligations.</li>
                            </ul>

                            <h2>3. Legal basis</h2>
                            <p>
                                We process account, order, and payment data to perform the contract you enter into when
                                you use the marketplace. We process verification, fraud-prevention, and audit data for
                                our legitimate interest in keeping the marketplace safe, and we retain certain records
                                where the law requires it. Where consent is required, you can withdraw it at any time.
                            </p>

                            <h2>4. Who can see your information</h2>
                            <ul>
                                <li><strong>Sellers and buyers in a transaction</strong> see the details needed to complete that transaction, such as name, contact number, and delivery address.</li>
                                <li><strong>Administrators</strong> see verification documents, order records, payment records, reports, and audit logs for support and safety purposes.</li>
                                <li><strong>Payment and delivery providers</strong> receive only what is needed to process a payment or deliver a bike.</li>
                                <li><strong>Authorities</strong> receive information where we are legally required to disclose it, or where a report involves a serious safety or fraud concern.</li>
                            </ul>
                            <p>We do not sell personal information, and we do not share it for third-party advertising.</p>

                            <h2>5. Cookies and sessions</h2>
                            <p>
                                We use a session cookie to keep you logged in, to protect forms against cross-site request
                                forgery, and to remember short-lived checkout state. We do not use advertising or
                                cross-site tracking cookies. Disabling cookies will prevent you from logging in.
                            </p>

                            <h2>6. How long we keep information</h2>
                            <ul>
                                <li>Account and listing data is kept while your account is active and for a short period afterwards to resolve disputes.</li>
                                <li>Order, payment, refund, and payout records are kept for the period required for accounting and tax purposes.</li>
                                <li>Verification documents are kept while the seller account is active and for the period needed to meet our compliance obligations.</li>
                                <li>Audit and security logs are kept for a limited period and then deleted or anonymised.</li>
                            </ul>

                            <h2>7. Security</h2>
                            <p>
                                Passwords are stored as one-way hashes. Forms are protected with CSRF tokens. Access to
                                administrative screens is restricted by role. Payment data is minimised as described
                                above. No system is completely secure, so please use a unique password and tell us
                                immediately if you suspect unauthorised access to your account.
                            </p>

                            <h2>8. Your choices and rights</h2>
                            <ul>
                                <li>You can review and update your profile details from your account.</li>
                                <li>You can ask for a copy of the personal data we hold about you.</li>
                                <li>You can ask us to correct inaccurate information.</li>
                                <li>You can ask us to delete information that we are not required to keep.</li>
                                <li>You can object to a particular use, or withdraw consent where consent is the basis.</li>
                            </ul>
                            <p>
                                To make a request, contact us using the details below. We may need to confirm your
                                identity before acting on the request.
                            </p>

                            <h2>9. Children</h2>
                            <p>
                                The marketplace is intended for people aged 18 and over. We do not knowingly collect
                                personal information from children. If you believe a child has created an account,
                                contact us and we will remove it.
                            </p>

                            <h2>10. Changes to this policy</h2>
                            <p>
                                We may update this policy to reflect changes in the service or the law. The date at the
                                top of the page shows the latest revision. Material changes will be announced through
                                your notifications.
                            </p>

                            <h2>11. Contact</h2>
                            <p class="mb-1">
                                Email: <a href="mailto:<?= e($contact['email'] ?? '') ?>"><?= e($contact['email'] ?? '') ?></a><br>
                                Phone: <a href="tel:<?= e($contact['phone_href'] ?? '') ?>"><?= e($contact['phone'] ?? '') ?></a><br>
                                Address: <?= e($contact['address'] ?? '') ?>
                            </p>
                        </div>

                        <hr class="my-4">
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-outline-dark btn-sm" href="terms-conditions.php"><i class="bi bi-file-earmark-text me-1"></i>Terms & conditions</a>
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
