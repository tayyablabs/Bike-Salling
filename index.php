<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

settle_expired_auctions();

$pdo = db();

$brand = trim((string) ($_GET['brand'] ?? ''));
$budget = trim((string) ($_GET['budget'] ?? ''));
$type = trim((string) ($_GET['type'] ?? ''));

if (!in_array($type, ['fixed', 'auction'], true)) {
    $type = '';
}

$brands = $pdo
    ->query("SELECT DISTINCT brand FROM bb_bikes WHERE status = 'available' ORDER BY brand")
    ->fetchAll(PDO::FETCH_COLUMN);

$listingCounts = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(listing_type = 'fixed') AS fixed_count,
        SUM(listing_type = 'auction') AS auction_count
     FROM bb_bikes
     WHERE status = 'available'"
)->fetch();

$listingTabUrl = static function (?string $listingType) use ($brand, $budget): string {
    $params = [];

    if ($brand !== '') {
        $params['brand'] = $brand;
    }

    if ($budget !== '') {
        $params['budget'] = $budget;
    }

    if ($listingType !== null) {
        $params['type'] = $listingType;
    }

    return 'index.php' . ($params !== [] ? '?' . http_build_query($params) : '') . '#bikes';
};

$sql = "SELECT b.*, u.full_name AS seller_name, u.verification_status
        FROM bb_bikes b
        INNER JOIN bb_users u ON u.id = b.seller_id
        WHERE b.status = 'available'";

$params = [];

if ($brand !== '' && in_array($brand, $brands, true)) {
    $sql .= ' AND b.brand = :brand';
    $params['brand'] = $brand;
}

if ($type !== '') {
    $sql .= ' AND b.listing_type = :listing_type';
    $params['listing_type'] = $type;
}

switch ($budget) {
    case 'low':
        $sql .= ' AND b.price < 200000';
        break;

    case 'medium':
        $sql .= ' AND b.price BETWEEN 200000 AND 400000';
        break;

    case 'high':
        $sql .= ' AND b.price > 400000';
        break;
}

$countSql = 'SELECT COUNT(*) FROM bb_bikes b INNER JOIN bb_users u ON u.id = b.seller_id WHERE b.status = \'available\'';

if (isset($params['brand'])) {
    $countSql .= ' AND b.brand = :brand';
}

if (isset($params['listing_type'])) {
    $countSql .= ' AND b.listing_type = :listing_type';
}

switch ($budget) {
    case 'low':
        $countSql .= ' AND b.price < 200000';
        break;

    case 'medium':
        $countSql .= ' AND b.price BETWEEN 200000 AND 400000';
        break;

    case 'high':
        $countSql .= ' AND b.price > 400000';
        break;
}

$countStatement = $pdo->prepare($countSql);
$countStatement->execute($params);
$totalBikes = (int) $countStatement->fetchColumn();

$perPage = 12;
$totalPages = max(1, (int) ceil($totalBikes / $perPage));
$page = max(1, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql .= " ORDER BY CASE WHEN b.listing_type = 'auction' THEN 0 ELSE 1 END, b.created_at DESC LIMIT :limit OFFSET :offset";

$statement = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $statement->bindValue(':' . $key, $value);
}

$statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
$statement->execute();
$bikes = $statement->fetchAll();

$showingFrom = $totalBikes > 0 ? $offset + 1 : 0;
$showingTo = min($offset + count($bikes), $totalBikes);

$pageUrl = static function (int $targetPage) use ($brand, $budget, $type): string {
    $params = [];

    if ($brand !== '') {
        $params['brand'] = $brand;
    }

    if ($budget !== '') {
        $params['budget'] = $budget;
    }

    if ($type !== '') {
        $params['type'] = $type;
    }

    $params['page'] = $targetPage;

    return 'index.php?' . http_build_query($params) . '#bikes';
};

$pageStart = max(1, $page - 2);
$pageEnd = min($totalPages, $page + 2);

$userId = current_user_id();

$pageTitle = 'Buy, Sell, Bid, Ride Better';
$pageDescription = 'Explore fixed-price motorcycles and live auctions from local sellers across Pakistan.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content">
    <section class="bb-hero text-white">
        <div class="container-fluid px-3 px-xl-4 py-5">
            <div class="row align-items-center g-4 py-lg-4">
                <div class="col-lg-8 col-xl-7">
                    <span class="badge text-bg-danger mb-3 bb-eyebrow-badge"><i class="bi bi-geo-alt me-1"></i>GUJRANWALA · PAKISTAN</span>
                    <h1 class="display-4 fw-bold lh-1 mb-3">Find your next ride.<br><span class="text-danger">Buy it or bid for it.</span></h1>
                    <p class="lead text-white-50 mb-4">Browse fixed-price motorcycles, join live auctions, or list your own bike. Clear details, verified documents, and a local team that knows riders.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-light btn-lg px-4" href="#bikes">Explore bikes <i class="bi bi-arrow-down ms-1"></i></a>
                        <a class="btn btn-outline-light btn-lg px-4" href="index.php?type=auction#bikes"><i class="bi bi-hammer me-1"></i>Live auctions</a>
                    </div>
                </div>
                <div class="col-lg-4 col-xl-5">
                    <div class="row g-3">
                        <div class="col-6"><div class="bb-hero-stat"><strong><?= (int) ($listingCounts['fixed_count'] ?? 0) ?></strong><span>Fixed price</span></div></div>
                        <div class="col-6"><div class="bb-hero-stat"><strong><?= (int) ($listingCounts['auction_count'] ?? 0) ?></strong><span>Auctions</span></div></div>
                        <div class="col-6"><div class="bb-hero-stat"><strong><?= (int) ($listingCounts['total'] ?? 0) ?></strong><span>Available now</span></div></div>
                        <div class="col-6"><div class="bb-hero-stat"><strong><i class="bi bi-shield-check"></i></strong><span>Inspection first</span></div></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="bg-white border-bottom py-4" aria-label="How buying works">
        <div class="container-fluid px-3 px-xl-4">
            <div class="row g-3 text-center text-lg-start">
                <div class="col-lg-4">
                    <div class="d-flex align-items-center gap-3 justify-content-center justify-content-lg-start">
                        <span class="bb-trust-icon"><i class="bi bi-search"></i></span>
                        <div><strong class="d-block">Inspect before you pay</strong><span class="small text-secondary">Check the bike, documents, and condition at delivery.</span></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="d-flex align-items-center gap-3 justify-content-center justify-content-lg-start">
                        <span class="bb-trust-icon"><i class="bi bi-credit-card-2-front"></i></span>
                        <div><strong class="d-block">Only a refundable advance online</strong><span class="small text-secondary">Pay the balance only after you accept the bike.</span></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="d-flex align-items-center gap-3 justify-content-center justify-content-lg-start">
                        <span class="bb-trust-icon"><i class="bi bi-arrow-counterclockwise"></i></span>
                        <div><strong class="d-block">Changed your mind?</strong><span class="small text-secondary">Pay the delivery fee and get your advance back.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="container-fluid px-3 px-xl-4 py-5" id="bikes">
        <p id="marketplace-ajax-status" class="visually-hidden" aria-live="polite"></p>
        <div class="d-flex flex-column flex-lg-row align-items-lg-end justify-content-between gap-3 mb-4">
            <div>
                <span class="bb-eyebrow text-danger">THE MARKETPLACE</span>
                <h2 class="display-6 fw-bold mb-1">Available motorcycles</h2>
                <p class="text-secondary mb-0">Fixed-price listings and live auctions, updated directly from our sellers.</p>
            </div>
            <a class="btn btn-danger px-3" href="sell.php"><i class="bi bi-plus-lg me-1"></i>List a bike</a>
        </div>

        <ul class="nav nav-pills flex-wrap gap-2 mb-3" aria-label="Filter listings by sale type">
            <li class="nav-item">
                <a class="nav-link <?= $type === '' ? 'active' : '' ?>" href="<?= e($listingTabUrl(null)) ?>">
                    All bikes <span class="badge text-bg-light text-dark ms-1"><?= (int) $listingCounts['total'] ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $type === 'fixed' ? 'active' : '' ?>" href="<?= e($listingTabUrl('fixed')) ?>">
                    Fixed price <span class="badge text-bg-light text-dark ms-1"><?= (int) $listingCounts['fixed_count'] ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $type === 'auction' ? 'active' : '' ?>" href="<?= e($listingTabUrl('auction')) ?>">
                    Auctions only <span class="badge text-bg-light text-dark ms-1"><?= (int) $listingCounts['auction_count'] ?></span>
                </a>
            </li>
        </ul>

        <form id="marketplace-filter-form" class="card bb-card border-0 mb-4" method="get" action="index.php#bikes">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4 col-lg-3">
                        <label class="form-label" for="filter-brand">Brand</label>
                        <select class="form-select" id="filter-brand" name="brand">
                            <option value="">All brands</option>
                            <?php foreach ($brands as $bikeBrand): ?>
                                <option value="<?= e($bikeBrand) ?>" <?= $brand === $bikeBrand ? 'selected' : '' ?>><?= e($bikeBrand) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 col-lg-3">
                        <label class="form-label" for="filter-budget">Budget</label>
                        <select class="form-select" id="filter-budget" name="budget">
                            <option value="">Any price</option>
                            <option value="low" <?= $budget === 'low' ? 'selected' : '' ?>>Under PKR 200,000</option>
                            <option value="medium" <?= $budget === 'medium' ? 'selected' : '' ?>>PKR 200,000–400,000</option>
                            <option value="high" <?= $budget === 'high' ? 'selected' : '' ?>>Over PKR 400,000</option>
                        </select>
                    </div>
                    <input type="hidden" name="type" value="<?= e($type) ?>">
                    <div class="col-md-4 col-lg-3 d-flex gap-2">
                        <button class="btn btn-dark flex-fill" type="submit">Apply</button>
                        <a class="btn btn-outline-secondary" href="index.php#bikes">Reset</a>
                    </div>
                    <div class="col-lg-3 text-lg-end text-secondary small">
                        <?= $totalBikes ?> bike<?= $totalBikes === 1 ? '' : 's' ?> found<?php if ($totalBikes > 0): ?> · showing <?= $showingFrom ?>–<?= $showingTo ?><?php endif; ?>
                    </div>
                </div>
            </div>
        </form>

        <?php if (!$bikes): ?>
            <div class="card bb-card border-0 text-center py-5">
                <div class="card-body">
                    <i class="bi bi-bicycle text-secondary" style="font-size: 3rem;"></i>
                    <h3 class="h4 mt-3">No bikes match those filters</h3>
                    <p class="text-secondary">Try resetting the filters or check again later.</p>
                    <a class="btn btn-dark" href="index.php#bikes">Reset filters</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xxl-4 g-4">
                <?php foreach ($bikes as $bike): ?>
                    <?php
                    $auction = is_auction($bike);
                    $live = $auction && auction_is_live($bike);
                    $displayPrice = $auction
                        ? ($bike['current_bid'] !== null ? $bike['current_bid'] : $bike['starting_bid'])
                        : $bike['price'];
                    $bikeGallery = bike_gallery_images_for((int) $bike['id'], (string) ($bike['image_path'] ?? ''));
                    $bikeGalleryPayload = array_map(
                        static fn (array $image): array => [
                            'url'    => image_url($image['path']),
                            'sample' => (bool) $image['sample'],
                        ],
                        $bikeGallery
                    );
                    $coverImage = $bikeGallery[0] ?? ['path' => (string) $bike['image_path'], 'sample' => false];
                    ?>
                    <div class="col">
                        <article class="card bb-bike-card border-0 h-100 overflow-hidden">
                            <div class="bg-body-secondary overflow-hidden bb-bike-card-media">
                                <button
                                    type="button"
                                    class="bb-gallery-open-btn"
                                    data-bike-gallery-open
                                    data-gallery-title="<?= e($bike['title']) ?>"
                                    data-gallery-url="bike.php?id=<?= (int) $bike['id'] ?>"
                                    data-gallery-images="<?= e(json_encode($bikeGalleryPayload, JSON_UNESCAPED_SLASHES)) ?>"
                                    aria-label="Open photo gallery for <?= e($bike['title']) ?> (<?= count($bikeGallery) ?> photos)"
                                >
                                    <img class="w-100 h-100 object-fit-cover" src="<?= e(image_url($coverImage['path'])) ?>" alt="<?= e($bike['title']) ?>" loading="lazy">
                                </button>
                                <?php if ($coverImage['sample']): ?>
                                    <span class="badge text-bg-dark bb-gallery-sample-badge">Sample photo</span>
                                <?php endif; ?>
                                <span class="badge text-bg-dark bb-gallery-count-badge" aria-hidden="true"><i class="bi bi-images me-1"></i><?= count($bikeGallery) ?></span>
                            </div>
                            <div class="card-body d-flex flex-column">
                                <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
                                    <span class="small text-secondary"><?= e($bike['brand']) ?> · <?= e($bike['model_year']) ?></span>
                                    <?= $auction
                                        ? status_badge($live ? 'available' : 'expired', $live ? 'Live auction' : 'Auction ended')
                                        : status_badge('available', 'Fixed price') ?>
                                </div>
                                <h3 class="h5 mb-1"><a class="text-dark text-decoration-none stretched-link-title" href="bike.php?id=<?= (int) $bike['id'] ?>"><?= e($bike['title']) ?></a></h3>
                                <p class="small text-secondary mb-2">
                                    <?= $bike['engine_cc'] !== null ? e($bike['engine_cc']) . ' cc' : '— cc' ?>
                                    <span aria-hidden="true">·</span> <?= number_format((int) $bike['mileage_km']) ?> km
                                    <span aria-hidden="true">·</span> <?= e($bike['city']) ?>
                                </p>
                                <div class="d-flex align-items-center gap-2 mb-3">
                                    <?= verification_badge($bike['verification_status']) ?>
                                </div>
                                <div class="mt-auto">
                                    <span class="small text-secondary d-block"><?= $auction ? ($bike['current_bid'] !== null ? 'Current bid' : 'Starting bid') : 'Price' ?></span>
                                    <strong class="fs-4 text-danger d-block"><?= e(format_price($displayPrice)) ?></strong>
                                    <?php if ($auction): ?>
                                        <p class="small text-secondary mb-2">
                                            <?= (int) $bike['bid_count'] ?> bid<?= (int) $bike['bid_count'] === 1 ? '' : 's' ?>
                                            <?php if ($live): ?>
                                                · ends in <span data-countdown="<?= e(datetime_iso($bike['auction_ends_at'])) ?>"><?= e(time_remaining($bike['auction_ends_at'])) ?></span>
                                            <?php endif; ?>
                                        </p>
                                    <?php else: ?>
                                        <p class="small text-secondary mb-2">Ready to buy now</p>
                                    <?php endif; ?>
                                    <div class="d-flex gap-2">
                                        <a class="btn btn-sm btn-dark flex-fill" href="bike.php?id=<?= (int) $bike['id'] ?>"><?= $auction ? 'View &amp; bid' : 'View details' ?></a>
                                        <?php if (!$auction && $userId !== null && $userId !== (int) $bike['seller_id']): ?>
                                            <form action="cart.php" method="post">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="add">
                                                <input type="hidden" name="bike_id" value="<?= (int) $bike['id'] ?>">
                                                <button class="btn btn-sm btn-outline-dark" type="submit" aria-label="Add <?= e($bike['title']) ?> to cart"><i class="bi bi-cart-plus"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="mt-5" aria-label="Motorcycle listing pages">
                    <ul class="pagination bb-pagination justify-content-center flex-wrap mb-2">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $page <= 1 ? '#' : e($pageUrl($page - 1)) ?>" aria-label="Previous page">
                                <i class="bi bi-chevron-left" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Previous</span>
                            </a>
                        </li>
                        <?php if ($pageStart > 1): ?>
                            <li class="page-item"><a class="page-link" href="<?= e($pageUrl(1)) ?>">1</a></li>
                            <?php if ($pageStart > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                        <?php endif; ?>
                        <?php for ($pageNumber = $pageStart; $pageNumber <= $pageEnd; $pageNumber++): ?>
                            <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e($pageUrl($pageNumber)) ?>"<?= $pageNumber === $page ? ' aria-current="page"' : '' ?>><?= $pageNumber ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($pageEnd < $totalPages): ?>
                            <?php if ($pageEnd < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                            <li class="page-item"><a class="page-link" href="<?= e($pageUrl($totalPages)) ?>"><?= $totalPages ?></a></li>
                        <?php endif; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $page >= $totalPages ? '#' : e($pageUrl($page + 1)) ?>" aria-label="Next page">
                                <span class="d-none d-sm-inline me-1">Next</span><i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </a>
                        </li>
                    </ul>
                    <p class="text-center small text-secondary mb-0">Page <?= $page ?> of <?= $totalPages ?> · showing <?= $showingFrom ?>–<?= $showingTo ?> of <?= $totalBikes ?> bikes</p>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="bg-white border-top border-bottom py-5" id="how-it-works">
        <div class="container-fluid px-3 px-xl-4">
            <div class="row g-4 text-center text-lg-start">
                <div class="col-lg-4">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="bb-step-number">01</span>
                        <div><h3 class="h5">Choose and reserve</h3><p class="text-secondary mb-0">Pick a fixed-price bike, pay a refundable advance, and choose card or bank transfer.</p></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="bb-step-number">02</span>
                        <div><h3 class="h5">Inspect at delivery</h3><p class="text-secondary mb-0">Check the bike and documents before paying the remaining balance.</p></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="bb-step-number">03</span>
                        <div><h3 class="h5">Keep it or return it</h3><p class="text-secondary mb-0">If you decline, pay only the delivery fee and your advance is refunded within <?= payment_refund_days() ?> business days.</p></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="container-fluid px-3 px-xl-4 py-5">
        <div class="card border-0 bg-dark text-white overflow-hidden">
            <div class="card-body p-4 p-lg-5">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8">
                        <span class="text-danger text-uppercase small fw-semibold">Ready when you are</span>
                        <h2 class="display-6 fw-bold mt-1">Have a bike to sell?</h2>
                        <p class="text-white-50 mb-0">List it at a fixed price or let buyers compete in a timed auction. It only takes a few minutes.</p>
                    </div>
                    <div class="col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
                        <a class="btn btn-light" href="sell.php">Sell your bike</a>
                        <a class="btn btn-outline-light" href="index.php?type=auction#bikes">See live auctions</a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
