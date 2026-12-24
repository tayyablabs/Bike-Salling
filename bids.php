<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_login();
settle_expired_auctions();

$pdo = db();
$userId = (int) current_user_id();

$statement = $pdo->prepare(
    "SELECT
        b.*,
        u.full_name AS seller_name,
        stats.my_bid,
        stats.my_status,
        high.highest_bid
     FROM bb_bikes b
     INNER JOIN bb_users u ON u.id = b.seller_id
     INNER JOIN (
         SELECT
             bike_id,
             MAX(amount) AS my_bid,
             SUBSTRING_INDEX(
                 GROUP_CONCAT(status ORDER BY amount DESC, created_at ASC),
                 ',',
                 1
             ) AS my_status
         FROM bb_bids
         WHERE user_id = :user_id
         GROUP BY bike_id
     ) stats ON stats.bike_id = b.id
     INNER JOIN (
         SELECT bike_id, MAX(amount) AS highest_bid
         FROM bb_bids
         GROUP BY bike_id
     ) high ON high.bike_id = b.id
     WHERE b.listing_type = 'auction'
     ORDER BY b.auction_ends_at ASC"
);
$statement->execute(['user_id' => $userId]);
$auctions = $statement->fetchAll();

$pageTitle = 'My bids';
$pageDescription = 'Track the auctions you have joined.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-lg-row align-items-lg-end justify-content-between gap-3 mb-4">
        <div>
            <span class="bb-eyebrow text-danger">AUCTION ACTIVITY</span>
            <h1 class="fw-bold mb-1">My bids</h1>
            <p class="text-secondary mb-0">See whether you are winning, outbid, or waiting for an auction to close.</p>
        </div>
        <a class="btn btn-outline-dark" href="index.php?type=auction#bikes">
            <i class="bi bi-hammer me-1"></i>Browse auctions
        </a>
    </div>

    <?php if (!$auctions): ?>
        <div class="card bb-card border-0 text-center py-5">
            <div class="card-body">
                <i class="bi bi-hammer text-secondary" style="font-size: 3rem;"></i>
                <h2 class="h4 mt-3">You have not placed any bids yet</h2>
                <p class="text-secondary">Join a live auction and your bids will appear here.</p>
                <a class="btn btn-danger" href="index.php?type=auction#bikes">Explore live auctions</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4">
            <?php foreach ($auctions as $auction): ?>
                <?php
                $live = auction_is_live($auction);
                $isHighest = (float) $auction['my_bid'] >= (float) $auction['highest_bid'];

                if ($auction['my_status'] === 'won') {
                    $state = 'Won';
                    $stateClass = 'success';
                } elseif ($auction['my_status'] === 'lost') {
                    $state = 'Lost';
                    $stateClass = 'secondary';
                } elseif ($live && $isHighest) {
                    $state = 'Highest bidder';
                    $stateClass = 'success';
                } elseif ($live) {
                    $state = 'Outbid';
                    $stateClass = 'warning';
                } else {
                    $state = humanize($auction['status']);
                    $stateClass = 'secondary';
                }
                ?>
                <div class="col">
                    <article class="card bb-card border-0 h-100 overflow-hidden">
                        <a href="bike.php?id=<?= (int) $auction['id'] ?>" class="ratio ratio-4x3 bg-body-secondary d-block overflow-hidden">
                            <img class="w-100 h-100 object-fit-cover" src="<?= e(image_url($auction['image_path'])) ?>" alt="<?= e($auction['title']) ?>" loading="lazy">
                        </a>
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <span class="small text-secondary"><?= e($auction['brand']) ?> · <?= e($auction['model_year']) ?></span>
                                <span class="badge text-bg-<?= e($stateClass) ?>"><?= e($state) ?></span>
                            </div>
                            <h2 class="h5 mb-1">
                                <a class="text-dark text-decoration-none" href="bike.php?id=<?= (int) $auction['id'] ?>"><?= e($auction['title']) ?></a>
                            </h2>
                            <p class="small text-secondary mb-3">
                                <i class="bi bi-geo-alt me-1"></i><?= e($auction['city']) ?>
                                <span aria-hidden="true">·</span> <?= e($auction['seller_name']) ?>
                            </p>

                            <dl class="row small mb-3">
                                <dt class="col-6 text-secondary fw-normal">Your bid</dt>
                                <dd class="col-6 text-end fw-semibold mb-1"><?= e(format_price($auction['my_bid'])) ?></dd>
                                <dt class="col-6 text-secondary fw-normal"><?= $live ? 'Current bid' : 'Winning bid' ?></dt>
                                <dd class="col-6 text-end fw-semibold mb-1"><?= e(format_price($auction['highest_bid'])) ?></dd>
                                <dt class="col-6 text-secondary fw-normal"><?= $live ? 'Ends in' : 'Ended' ?></dt>
                                <dd class="col-6 text-end mb-0">
                                    <?php if ($live): ?>
                                        <span data-countdown="<?= e(datetime_iso($auction['auction_ends_at'])) ?>">
                                            <?= e(time_remaining($auction['auction_ends_at'])) ?>
                                        </span>
                                    <?php else: ?>
                                        <?= e(format_datetime($auction['auction_ends_at'])) ?>
                                    <?php endif; ?>
                                </dd>
                            </dl>

                            <div class="d-flex gap-2 mt-auto">
                                <a class="btn btn-sm <?= $live ? 'btn-danger' : 'btn-outline-dark' ?> flex-fill" href="bike.php?id=<?= (int) $auction['id'] ?>">
                                    <?= $live ? 'Increase bid' : 'View listing' ?>
                                </a>
                                <?php if ($auction['my_status'] === 'won'): ?>
                                    <a class="btn btn-sm btn-dark" href="orders.php">View order</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
