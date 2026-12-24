<?php

declare(strict_types=1);

$flash = take_flash();
$pageTitle = $pageTitle ?? 'Buy, Sell, Bid, Ride Better';
$pageDescription = $pageDescription ?? 'Buy, sell, and auction motorcycles across Pakistan.';
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$currentTab = (string) ($_GET['tab'] ?? '');
$loggedIn = is_logged_in();
$isAdmin = $loggedIn && is_admin();
$isSellerAccount = $loggedIn && is_seller();
$isBuyerAccount = $loggedIn && can_use_buyer_area();
$unreadNotifications = $loggedIn ? unread_notification_count((int) current_user_id()) : 0;

$link = static function (string $href, string $label, bool $active = false, string $classes = ''): string {
    return '<li class="nav-item"><a class="nav-link' . ($active ? ' active' : '') . ($classes !== '' ? ' ' . $classes : '')
        . '" href="' . e($href) . '"' . ($active ? ' aria-current="page"' : '') . '>' . e($label) . '</a></li>';
};

$adminTabActive = static fn (string $tab): bool => $currentPage === 'admin.php' && $currentTab === $tab;
?>
<!doctype html>
<html lang="en" class="h-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="#b91c1c">
    <title><?= e($pageTitle) ?></title>

    <link rel="stylesheet" href="assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/site-shell.css">
    <link rel="stylesheet" href="assets/css/checkout.css">
    <link rel="stylesheet" href="assets/css/responsive.css">
    <link rel="stylesheet" href="assets/css/accessibility.css">
    <script src="assets/vendor/jquery/jquery-3.7.1.min.js"></script>
</head>
<body class="d-flex flex-column min-vh-100 bg-body-tertiary<?= $isAdmin ? ' bb-admin-body' : '' ?>">
<a class="visually-hidden-focusable bb-skip-link" href="#main-content">Skip to content</a>
<div class="bb-accessibility">
    <button
        class="bb-accessibility-toggle"
        type="button"
        aria-label="Open accessibility options"
        aria-expanded="false"
        aria-controls="bb-accessibility-panel"
    >
        <i class="bi bi-universal-access" aria-hidden="true"></i>
    </button>
    <section
        class="bb-accessibility-panel"
        id="bb-accessibility-panel"
        aria-labelledby="bb-accessibility-heading"
        hidden
    >
        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
            <h2 class="h6 fw-bold mb-0" id="bb-accessibility-heading">Accessibility options</h2>
            <button class="btn-close bb-accessibility-close" type="button" aria-label="Close accessibility options"></button>
        </div>
        <div class="mb-3" role="group" aria-label="Text size">
            <span class="form-label d-block mb-2">Text size</span>
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-outline-secondary flex-fill" type="button" data-a11y-text="decrease" aria-label="Decrease text size">A−</button>
                <output class="bb-a11y-state small" data-a11y-text-output aria-live="polite">100%</output>
                <button class="btn btn-outline-secondary flex-fill" type="button" data-a11y-text="increase" aria-label="Increase text size">A+</button>
                <button class="btn btn-outline-secondary" type="button" data-a11y-text="reset">Reset</button>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="bb-a11y-theme">Color theme</label>
            <select class="form-select" id="bb-a11y-theme" data-a11y-theme>
                <option value="system">System preference</option>
                <option value="light">Light</option>
                <option value="dark">Dark</option>
                <option value="modern">Modern animated</option>
                <option value="dark-modern">Dark modern</option>
            </select>
        </div>
        <button class="btn btn-danger w-100 mb-3" type="button" data-a11y-preset="reading">
            <i class="bi bi-universal-access me-2" aria-hidden="true"></i>Apply accessible reading preset
        </button>
        <button class="btn btn-outline-dark w-100 text-start mb-2" type="button" data-a11y-toggle="highContrast" aria-pressed="false">
            <i class="bi bi-circle-half me-2" aria-hidden="true"></i>High contrast
        </button>
        <button class="btn btn-outline-dark w-100 text-start mb-2" type="button" data-a11y-toggle="underlineLinks" aria-pressed="false">
                <i class="bi bi-link-45deg me-2" aria-hidden="true"></i>Underline links
        </button>
        <button class="btn btn-outline-dark w-100 text-start mb-2" type="button" data-a11y-toggle="readableFont" aria-pressed="false">
                <i class="bi bi-fonts me-2" aria-hidden="true"></i>Readable font
        </button>
        <button class="btn btn-outline-dark w-100 text-start mb-2" type="button" data-a11y-toggle="textSpacing" aria-pressed="false">
                <i class="bi bi-text-paragraph me-2" aria-hidden="true"></i>Increase text spacing
        </button>
        <button class="btn btn-outline-dark w-100 text-start mb-3" type="button" data-a11y-toggle="reduceMotion" aria-pressed="false">
            <i class="bi bi-pause-circle me-2" aria-hidden="true"></i>Reduce motion
        </button>
        <button class="btn btn-outline-dark w-100 text-start mb-3" type="button" data-a11y-toggle="focusHighlight" aria-pressed="false">
            <i class="bi bi-bullseye me-2" aria-hidden="true"></i>Emphasize keyboard focus
        </button>
        <button class="btn btn-outline-danger w-100" type="button" data-a11y-reset>Reset all options</button>
        <p class="small text-secondary mt-2 mb-0" data-a11y-status aria-live="polite">Preferences are saved in this browser.</p>
    </section>
</div>

<?php if ($isAdmin): ?>
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top bb-admin-navbar" aria-label="Administrator navigation">
        <div class="container-fluid px-3 px-xl-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="admin.php" aria-label="Admin console home">
                <span class="bb-logo-wrap"><img src="assets/images/logo.png" alt="" width="108" height="43" class="bb-logo"></span>
                <span class="badge bb-role-badge text-bg-danger">Admin</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#bbAdminNavbar" aria-controls="bbAdminNavbar" aria-expanded="false" aria-label="Toggle administrator navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="bbAdminNavbar">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?= $link('admin.php?tab=overview', 'Overview', $adminTabActive('overview')) ?>
                    <?= $link('admin.php?tab=sellers', 'Sellers', $adminTabActive('sellers')) ?>
                    <?= $link('admin.php?tab=buyers', 'Buyers', $adminTabActive('buyers')) ?>
                    <?= $link('admin.php?tab=orders', 'Orders & profit', $adminTabActive('orders')) ?>
                    <?= $link('admin.php?tab=reports', 'Reports', $adminTabActive('reports')) ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">More</a>
                        <ul class="dropdown-menu shadow-sm">
                            <li><a class="dropdown-item" href="admin.php?tab=listings"><i class="bi bi-bicycle me-2"></i>Listings</a></li>
                            <li><a class="dropdown-item" href="admin.php?tab=agreements"><i class="bi bi-file-earmark-text me-2"></i>Agreements</a></li>
                            <li><a class="dropdown-item" href="admin.php?tab=payouts"><i class="bi bi-cash-stack me-2"></i>Payouts</a></li>
                            <li><a class="dropdown-item" href="admin.php?tab=feedback"><i class="bi bi-star me-2"></i>Feedback</a></li>
                            <li><a class="dropdown-item" href="admin.php?tab=notifications"><i class="bi bi-megaphone me-2"></i>Send notification</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="admin.php?tab=activity"><i class="bi bi-clock-history me-2"></i>Audit log</a></li>
                        </ul>
                    </li>
                </ul>

                <ul class="navbar-nav align-items-lg-center gap-lg-2">
                    <li class="nav-item">
                        <a class="nav-link position-relative" href="notifications.php" aria-label="Administrator notifications">
                            <i class="bi bi-bell fs-5"></i>
                            <?php if ($unreadNotifications > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger">
                                    <?= (int) $unreadNotifications ?><span class="visually-hidden"> unread notifications</span>
                                </span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="index.php" title="Open the public storefront"><i class="bi bi-box-arrow-up-right me-1"></i><span class="d-lg-none">Storefront</span></a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="bb-avatar bb-avatar-sm"><?= e(initials(current_user_name())) ?></span>
                            <span class="d-none d-xl-inline"><?= e(current_user_name()) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><span class="dropdown-item-text small text-secondary">Administrator</span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="admin.php"><i class="bi bi-shield-lock me-2"></i>Admin overview</a></li>
                            <li><a class="dropdown-item" href="notifications.php"><i class="bi bi-bell me-2"></i>Inbox<?= $unreadNotifications ? ' (' . (int) $unreadNotifications . ')' : '' ?></a></li>
                            <li><a class="dropdown-item" href="index.php"><i class="bi bi-shop me-2"></i>View storefront</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="logout.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Log out</button>
                                </form>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
<?php elseif ($isSellerAccount && !$isBuyerAccount): ?>
    <nav class="navbar navbar-expand-lg bg-white sticky-top border-bottom bb-navbar bb-seller-navbar" aria-label="Seller navigation">
        <div class="container-fluid px-3 px-xl-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="seller.php" aria-label="Seller workspace home">
                <span class="bb-logo-wrap"><img src="assets/images/logo.png" alt="" width="108" height="43" class="bb-logo"></span>
                <span class="badge bb-role-badge text-bg-dark">Seller</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#bbSellerNavbar" aria-controls="bbSellerNavbar" aria-expanded="false" aria-label="Toggle seller navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="bbSellerNavbar">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?= $link('seller.php?tab=overview', 'Dashboard', $currentPage === 'seller.php' && ($currentTab === '' || $currentTab === 'overview')) ?>
                    <?= $link('seller.php?tab=listings', 'My listings', $currentPage === 'seller.php' && $currentTab === 'listings') ?>
                    <?= $link('seller.php?tab=orders', 'Orders', $currentPage === 'seller.php' && $currentTab === 'orders') ?>
                    <?= $link('seller.php?tab=finance', 'Earnings', $currentPage === 'seller.php' && $currentTab === 'finance') ?>
                    <?= $link('seller.php?tab=feedback', 'Feedback', $currentPage === 'seller.php' && $currentTab === 'feedback') ?>
                    <?= $link('seller-profile.php', 'Verification', $currentPage === 'seller-profile.php') ?>
                </ul>

                <ul class="navbar-nav align-items-lg-center gap-lg-2">
                    <li class="nav-item"><a class="btn btn-danger btn-sm px-3" href="sell.php"><i class="bi bi-plus-lg me-1"></i>List a bike</a></li>
                    <li class="nav-item">
                        <a class="nav-link position-relative" href="notifications.php" aria-label="Seller notifications">
                            <i class="bi bi-bell fs-5"></i>
                            <?php if ($unreadNotifications > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger">
                                    <?= (int) $unreadNotifications ?><span class="visually-hidden"> unread notifications</span>
                                </span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="bb-avatar bb-avatar-sm"><?= e(initials(current_user_name())) ?></span>
                            <span class="d-none d-xl-inline"><?= e(current_user_name()) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><span class="dropdown-item-text small text-secondary">Seller account</span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="seller.php"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                            <li><a class="dropdown-item" href="seller-profile.php"><i class="bi bi-person-badge me-2"></i>Profile & verification</a></li>
                            <li><a class="dropdown-item" href="notifications.php"><i class="bi bi-bell me-2"></i>Notifications<?= $unreadNotifications ? ' (' . (int) $unreadNotifications . ')' : '' ?></a></li>
                            <li><a class="dropdown-item" href="index.php"><i class="bi bi-shop me-2"></i>View marketplace</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="logout.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Log out</button>
                                </form>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
<?php else: ?>
    <nav class="navbar navbar-expand-lg bg-white sticky-top border-bottom bb-navbar" aria-label="Marketplace navigation">
        <div class="container-fluid px-3 px-xl-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php" aria-label="Marketplace home">
                <span class="bb-logo-wrap"><img src="assets/images/logo.png" alt="" width="108" height="43" class="bb-logo"></span>
                <?php if ($isBuyerAccount): ?><span class="badge bb-role-badge text-bg-dark">Buyer</span><?php endif; ?>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#bbNavbar" aria-controls="bbNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="bbNavbar">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?= $link('index.php', 'Home', $currentPage === 'index.php' && $currentTab === '') ?>
                    <?= $link('index.php#bikes', 'Buy bikes') ?>
                    <?= $link('index.php?type=auction#bikes', 'Auctions') ?>
                    <?php if ($isBuyerAccount): ?>
                        <?= $link('bids.php', 'My bids', $currentPage === 'bids.php') ?>
                        <?= $link('orders.php', 'My orders', $currentPage === 'orders.php') ?>
                    <?php elseif (!$loggedIn): ?>
                        <?= $link('sell.php', 'Sell a bike', $currentPage === 'sell.php') ?>
                    <?php endif; ?>
                </ul>

                <ul class="navbar-nav align-items-lg-center gap-lg-2">
                    <?php if ($isBuyerAccount): ?>
                        <li class="nav-item">
                            <a class="nav-link position-relative" href="cart.php" aria-label="Shopping cart">
                                <i class="bi bi-cart3 fs-5"></i>
                                <span class="d-lg-none ms-1">Cart</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link position-relative" href="notifications.php" aria-label="Notifications">
                                <i class="bi bi-bell fs-5"></i>
                                <span class="d-lg-none ms-1">Notifications</span>
                                <?php if ($unreadNotifications > 0): ?>
                                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger">
                                        <?= (int) $unreadNotifications ?><span class="visually-hidden"> unread notifications</span>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <span class="bb-avatar bb-avatar-sm"><?= e(initials(current_user_name())) ?></span>
                                <span class="d-none d-xl-inline"><?= e(current_user_name()) ?></span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><span class="dropdown-item-text small text-secondary"><?= is_seller() ? 'Buyer & seller account' : 'Buyer account' ?></span></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="bids.php"><i class="bi bi-hammer me-2"></i>My bids</a></li>
                                <li><a class="dropdown-item" href="orders.php"><i class="bi bi-receipt me-2"></i>My orders</a></li>
                                <li><a class="dropdown-item" href="cart.php"><i class="bi bi-cart3 me-2"></i>My cart</a></li>
                                <li><a class="dropdown-item" href="notifications.php"><i class="bi bi-bell me-2"></i>Notifications<?= $unreadNotifications ? ' (' . (int) $unreadNotifications . ')' : '' ?></a></li>
                                <?php if (is_seller()): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="seller.php"><i class="bi bi-shop me-2"></i>Seller dashboard</a></li>
                                    <li><a class="dropdown-item" href="sell.php"><i class="bi bi-plus-circle me-2"></i>List a bike</a></li>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="logout.php" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Log out</button>
                                    </form>
                                </li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link" href="login.php">Log in</a></li>
                        <li class="nav-item"><a class="btn btn-danger px-3" href="signup.php">Create account</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
<?php endif; ?>

<?php if ($flash !== null): ?>
    <div class="container-fluid px-3 px-xl-4 pt-3">
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : e($flash['type']) ?> alert-dismissible fade show" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
            <i class="bi <?= $flash['type'] === 'error' ? 'bi-exclamation-octagon' : ($flash['type'] === 'info' ? 'bi-info-circle' : 'bi-check-circle') ?> me-2"></i>
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    </div>
<?php endif; ?>
