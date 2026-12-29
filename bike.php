<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

settle_expired_auctions();

$pdo = db();
$bikeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$statement = $pdo->prepare(
    "SELECT b.*, u.full_name AS seller_name, u.phone AS seller_phone,
            u.verification_status, u.business_name, u.city AS seller_city, u.seller_bio
     FROM bb_bikes b
     INNER JOIN bb_users u ON u.id = b.seller_id
     WHERE b.id = :id"
);
$statement->execute(['id' => $bikeId ?: 0]);
$bike = $statement->fetch();

if (!$bike) {
    http_response_code(404);
    $pageTitle = 'Bike not found';

    require VIEW_PATH . '/header.php';
    ?>
    <main id="main-content" class="container py-5">
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-bicycle text-secondary" style="font-size: 3rem;"></i>
                <h1 class="h3 mt-3">Bike not found</h1>
                <p class="text-secondary">This listing may have been removed.</p>
                <a class="btn btn-dark" href="index.php">Back home</a>
            </div>
        </div>
    </main>
    <?php
    require VIEW_PATH . '/footer.php';
    exit;
}

$galleryImages = bike_gallery_images_for((int) $bike['id'], (string) ($bike['image_path'] ?? ''));
$galleryPayload = array_map(
    static fn (array $image): array => [
        'url'    => image_url($image['path']),
        'sample' => (bool) $image['sample'],
    ],
    $galleryImages
);

$auction = is_auction($bike);
$live = $auction && auction_is_live($bike);
$userId = current_user_id();
$isOwner = $userId !== null && $userId === (int) $bike['seller_id'];
$minimumBid = $auction ? auction_minimum_bid($bike) : 0.0;

$bids = [];

if ($auction) {
    $bidStatement = $pdo->prepare(
        "SELECT b.id, b.amount, b.status, b.created_at, u.full_name
         FROM bb_bids b
         INNER JOIN bb_users u ON u.id = b.user_id
         WHERE b.bike_id = :bike_id
         ORDER BY b.amount DESC, b.created_at ASC
         LIMIT 12"
    );
    $bidStatement->execute(['bike_id' => (int) $bike['id']]);
    $bids = $bidStatement->fetchAll();
}

$pageTitle = $bike['title'];
$pageDescription = $bike['brand'] . ' ' . $bike['model'] . ' for sale in ' . $bike['city'] . '.';
$loginNext = 'login.php?next=' . rawurlencode('bike.php?id=' . (int) $bike['id']);
$reportUrl = 'report.php?bike_id=' . (int) $bike['id'] . '&return_to=' . rawurlencode('bike.php?id=' . (int) $bike['id']);

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container-fluid px-3 px-xl-4 py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="index.php">Marketplace</a></li>
            <li class="breadcrumb-item"><a href="index.php?brand=<?= rawurlencode($bike['brand']) ?>#bikes"><?= e($bike['brand']) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= e($bike['title']) ?></li>
        </ol>
    </nav>

    <div class="row g-4">
        <div class="col-lg-7 col-xl-8">
            <div
                class="carousel slide bb-bike-gallery card bb-card border-0 overflow-hidden mb-4"
                id="bike-gallery"
                role="region"
                aria-label="Photos of <?= e($bike['title']) ?>"
                aria-roledescription="carousel"
            >
                <div class="carousel-inner">
                    <?php foreach ($galleryImages as $index => $image): ?>
                        <div
                            class="carousel-item<?= $index === 0 ? ' active' : '' ?>"
                            role="group"
                            aria-roledescription="slide"
                            aria-label="Photo <?= $index + 1 ?> of <?= count($galleryImages) ?>"
                        >
                            <button
                                type="button"
                                class="bb-gallery-open-btn"
                                data-bike-gallery-open
                                data-gallery-source="#bike-gallery-data"
                                data-gallery-title="<?= e($bike['title']) ?>"
                                data-gallery-start="<?= $index ?>"
                                data-gallery-hide-detail-link="1"
                                aria-label="Open photo <?= $index + 1 ?> of <?= count($galleryImages) ?> in full-screen gallery"
                            >
                                <img
                                    class="d-block w-100 bb-detail-image"
                                    src="<?= e(image_url($image['path'])) ?>"
                                    alt="<?= $image['sample'] ? 'Example motorcycle photo ' . ($index + 1) : e($bike['title']) . ($index > 0 ? ', photo ' . ($index + 1) : '') ?>"
                                    <?= $index > 0 ? 'loading="lazy"' : 'fetchpriority="high"' ?>
                                >
                            </button>
                            <?php if ($image['sample']): ?>
                                <div class="carousel-caption">
                                    <span class="badge text-bg-dark">Sample photo</span>
                                </div>
                            <?php endif; ?>
                            <span class="badge text-bg-dark bb-gallery-count-badge" aria-hidden="true"><i class="bi bi-images me-1"></i><?= $index + 1 ?> / <?= count($galleryImages) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <script type="application/json" id="bike-gallery-data"><?= json_encode($galleryPayload, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

                <?php if (count($galleryImages) > 1): ?>
                    <div class="carousel-indicators">
                        <?php foreach ($galleryImages as $index => $_image): ?>
                            <button
                                type="button"
                                data-bs-target="#bike-gallery"
                                data-bs-slide-to="<?= $index ?>"
                                <?= $index === 0 ? 'class="active" aria-current="true"' : '' ?>
                                aria-label="Show photo <?= $index + 1 ?> of <?= count($galleryImages) ?>"
                            ></button>
                        <?php endforeach; ?>
                    </div>
                    <button class="carousel-control-prev" type="button" data-bs-target="#bike-gallery" data-bs-slide="prev" aria-label="Previous photo">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#bike-gallery" data-bs-slide="next" aria-label="Next photo">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                    </button>
                    <p class="visually-hidden" aria-live="polite" data-bike-gallery-status>Showing photo 1 of <?= count($galleryImages) ?></p>
                <?php endif; ?>
            </div>

            <?php if ($auction): ?>
                <div class="card bb-card border-0">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <h2 class="h5 mb-0">Bid history</h2>
                        <span class="badge text-bg-dark"><?= (int) $bike['bid_count'] ?> bid<?= (int) $bike['bid_count'] === 1 ? '' : 's' ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (!$bids): ?>
                            <p class="text-secondary mb-0">No bids yet. Be the first to bid.</p>
                        <?php else: ?>
                            <ol class="list-unstyled mb-0">
                                <?php foreach ($bids as $index => $bid): ?>
                                    <li class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1 <?= $index === 0 ? 'fw-semibold' : '' ?> border-bottom py-2">
                                        <span>
                                            <?php if ($index === 0): ?><i class="bi bi-trophy-fill text-warning me-1"></i><?php endif; ?>
                                            <?= e(mask_name((string) $bid['full_name'])) ?>
                                        </span>
                                        <span class="text-danger"><?= e(format_price($bid['amount'])) ?></span>
                                        <time class="small text-secondary" datetime="<?= e(datetime_iso($bid['created_at'])) ?>"><?= e(format_datetime($bid['created_at'])) ?></time>
                                        <?php if ($bid['status'] === 'won'): ?><?= status_badge('won', 'Won') ?><?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-5 col-xl-4">
            <div class="card bb-card border-0 mb-4">
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <span class="badge text-bg-danger"><?= e($bike['brand']) ?></span>
                        <?= status_badge($bike['listing_type'], $auction ? 'Auction' : 'Buy now') ?>
                        <?= status_badge($bike['status']) ?>
                    </div>
                    <h1 class="h2 fw-bold"><?= e($bike['title']) ?></h1>
                    <div class="mb-3 d-flex flex-wrap align-items-center gap-2">
                        <?= verification_badge($bike['verification_status']) ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-copy-url><i class="bi bi-link-45deg me-1"></i>Copy link</button>
                    </div>

                    <?php if ($auction): ?>
                        <div class="row g-2 text-center mb-3">
                            <div class="col-4"><div class="border rounded p-2 h-100"><span class="small text-secondary d-block"><?= $bike['current_bid'] !== null ? 'Current' : 'Starting' ?></span><strong class="text-danger"><?= e(format_price($bike['current_bid'] ?? $bike['starting_bid'])) ?></strong></div></div>
                            <div class="col-4"><div class="border rounded p-2 h-100"><span class="small text-secondary d-block">Starting</span><strong><?= e(format_price($bike['starting_bid'])) ?></strong></div></div>
                            <div class="col-4"><div class="border rounded p-2 h-100"><span class="small text-secondary d-block">Bids</span><strong><?= (int) $bike['bid_count'] ?></strong></div></div>
                        </div>
                        <p class="alert <?= $live ? 'alert-success' : 'alert-secondary' ?> py-2">
                            <?php if ($live): ?>
                                Ends in <strong data-countdown="<?= e(datetime_iso($bike['auction_ends_at'])) ?>" data-countdown-reload><?= e(time_remaining($bike['auction_ends_at'])) ?></strong>
                                <span class="d-block small"><?= e(format_datetime($bike['auction_ends_at'])) ?></span>
                            <?php else: ?>
                                Auction ended <?= e(format_datetime($bike['auction_ends_at'])) ?>
                            <?php endif; ?>
                        </p>
                    <?php else: ?>
                        <p class="display-5 fw-bold text-danger mb-3"><?= e(format_price($bike['price'])) ?></p>
                    <?php endif; ?>

                    <p class="text-secondary"><?= $bike['description'] !== null && trim((string) $bike['description']) !== '' ? nl2br(e($bike['description'])) : 'No description was provided for this listing.' ?></p>

                    <dl class="row small border-top pt-3">
                        <dt class="col-5 text-secondary fw-normal">Model year</dt><dd class="col-7 text-end"><?= e($bike['model_year']) ?></dd>
                        <dt class="col-5 text-secondary fw-normal">Engine</dt><dd class="col-7 text-end"><?= $bike['engine_cc'] !== null ? e($bike['engine_cc']) . ' cc' : 'Not specified' ?></dd>
                        <dt class="col-5 text-secondary fw-normal">Mileage</dt><dd class="col-7 text-end"><?= number_format((int) $bike['mileage_km']) ?> km</dd>
                        <dt class="col-5 text-secondary fw-normal">Condition</dt><dd class="col-7 text-end"><?= e(humanize($bike['bike_condition'])) ?></dd>
                        <dt class="col-5 text-secondary fw-normal">Location</dt><dd class="col-7 text-end"><?= e($bike['area']) ?>, <?= e($bike['city']) ?></dd>
                        <dt class="col-5 text-secondary fw-normal">Listed</dt><dd class="col-7 text-end"><?= e(format_datetime($bike['created_at'])) ?></dd>
                    </dl>

                    <?php if ($isOwner): ?>
                        <div class="alert alert-info mb-0">
                            <i class="bi bi-info-circle me-1"></i>This is your listing. <?= $auction ? 'Bidding is disabled on your own auction.' : '' ?>
                            <a class="alert-link" href="edit-listing.php?id=<?= (int) $bike['id'] ?>">Edit listing</a>
                        </div>
                    <?php elseif ($auction && $live): ?>
                        <?php if ($userId === null): ?>
                            <div class="d-grid gap-2">
                                <p class="text-secondary small mb-0">Log in to place a bid on this auction.</p>
                                <a class="btn btn-danger btn-lg" href="<?= e($loginNext) ?>">Log in to bid</a>
                            </div>
                        <?php else: ?>
                            <form class="vstack gap-2" action="bid.php" method="post" data-bid-form data-min-bid="<?= e((string) $minimumBid) ?>" data-increment="<?= e((string) max(1, (float) $bike['bid_increment'])) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="bike_id" value="<?= (int) $bike['id'] ?>">
                                <label class="form-label" for="bid-amount">Your bid (PKR)</label>
                                <input class="form-control form-control-lg" type="number" id="bid-amount" name="amount" min="<?= e((string) $minimumBid) ?>" step="<?= e((string) max(1, (float) $bike['bid_increment'])) ?>" value="<?= e((string) $minimumBid) ?>" required>
                                <p class="small text-secondary mb-1">Minimum next bid: <strong><?= e(format_price($minimumBid)) ?></strong> · increment <?= e(format_price($bike['bid_increment'])) ?></p>
                                <button class="btn btn-danger btn-lg" type="submit"><i class="bi bi-hammer me-1"></i>Place bid</button>
                                <p class="small text-secondary mb-0">Bids are binding. A bid in the final two minutes extends the auction by two minutes.</p>
                            </form>
                        <?php endif; ?>
                    <?php elseif ($auction): ?>
                        <div class="alert alert-secondary mb-0">
                            <?php if ($bike['status'] === 'expired'): ?>
                                This auction ended without any bids.
                            <?php elseif ($bike['status'] === 'reserved'): ?>
                                This auction has ended and the winning bidder has been contacted.
                            <?php else: ?>
                                This auction is now closed.
                            <?php endif; ?>
                        </div>
                    <?php elseif ($bike['status'] !== 'available'): ?>
                        <div class="alert alert-secondary mb-0">This bike is no longer available.</div>
                    <?php elseif ($userId === null): ?>
                        <a class="btn btn-danger btn-lg w-100" href="<?= e($loginNext) ?>">Log in to buy</a>
                    <?php else: ?>
                        <form action="cart.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="bike_id" value="<?= (int) $bike['id'] ?>">
                            <button class="btn btn-danger btn-lg w-100" type="submit"><i class="bi bi-cart-plus me-1"></i>Add to cart</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card bb-card border-0">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <div class="bb-avatar bb-avatar-lg"><?= e(initials((string) $bike['seller_name'])) ?></div>
                        <div>
                            <h2 class="h5 mb-1"><?= e($bike['seller_name']) ?></h2>
                            <div><?= verification_badge($bike['verification_status']) ?></div>
                        </div>
                    </div>
                    <p class="small text-secondary mb-2">
                        <?= e($bike['business_name'] ?: 'Private seller') ?>
                        <?php if ($bike['seller_city']): ?> · <?= e($bike['seller_city']) ?><?php endif; ?>
                    </p>
                    <?php if (!empty($bike['seller_bio'])): ?>
                        <p class="small"><?= nl2br(e(mb_strimwidth((string) $bike['seller_bio'], 0, 260, '…'))) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($bike['seller_phone'])): ?>
                        <a class="btn btn-sm btn-outline-dark" href="tel:<?= e($bike['seller_phone']) ?>"><i class="bi bi-telephone me-1"></i>Call seller</a>
                    <?php endif; ?>
                    <?php if (!$isOwner && $userId !== null): ?>
                        <a class="btn btn-sm btn-outline-danger" href="<?= e($reportUrl) ?>"><i class="bi bi-flag me-1"></i>Report</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
