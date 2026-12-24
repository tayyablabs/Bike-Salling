<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_seller();

$pdo = db();
$userId = (int) current_user_id();
$listingId = (int) ($_GET['id'] ?? $_POST['listing_id'] ?? 0);

$statement = $pdo->prepare('SELECT * FROM bb_bikes WHERE id = :id AND seller_id = :seller_id LIMIT 1');
$statement->execute([
    'id'        => $listingId,
    'seller_id' => $userId,
]);
$listing = $statement->fetch();

if (!$listing) {
    flash('That listing could not be found in your account.', 'error');
    redirect('seller.php?tab=listings');
}

$bidCountStatement = $pdo->prepare('SELECT COUNT(*) FROM bb_bids WHERE bike_id = :bike_id');
$bidCountStatement->execute(['bike_id' => $listingId]);
$bidCount = (int) $bidCountStatement->fetchColumn();

$orderStatement = $pdo->prepare('SELECT COUNT(*) FROM bb_orders WHERE bike_id = :bike_id');
$orderStatement->execute(['bike_id' => $listingId]);
$orderCount = (int) $orderStatement->fetchColumn();

$form = [
    'title'          => (string) $listing['title'],
    'brand'          => (string) $listing['brand'],
    'model'          => (string) $listing['model'],
    'model_year'     => (string) $listing['model_year'],
    'engine_cc'      => (string) ($listing['engine_cc'] ?? ''),
    'mileage_km'     => (string) $listing['mileage_km'],
    'bike_condition' => (string) $listing['bike_condition'],
    'description'    => (string) ($listing['description'] ?? ''),
    'price'          => (string) $listing['price'],
    'city'           => (string) $listing['city'],
    'area'           => (string) $listing['area'],
    'starting_bid'   => (string) ($listing['starting_bid'] ?? ''),
    'bid_increment'  => (string) $listing['bid_increment'],
    'auction_end'    => $listing['auction_ends_at'] ? date('Y-m-d\TH:i', strtotime((string) $listing['auction_ends_at'])) : '',
];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach (array_keys($form) as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? $form[$field]));
    }

    $listingType = (string) $listing['listing_type'];
    $year = filter_input(INPUT_POST, 'model_year', FILTER_VALIDATE_INT);
    $mileage = filter_input(INPUT_POST, 'mileage_km', FILTER_VALIDATE_INT);
    $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
    $startingBid = filter_input(INPUT_POST, 'starting_bid', FILTER_VALIDATE_FLOAT);
    $increment = filter_input(INPUT_POST, 'bid_increment', FILTER_VALIDATE_FLOAT);
    $engineInput = $form['engine_cc'];
    $engineCc = null;

    if ($engineInput !== '') {
        $validatedEngine = filter_input(INPUT_POST, 'engine_cc', FILTER_VALIDATE_INT);

        if ($validatedEngine === false || $validatedEngine === null || $validatedEngine < 1) {
            $error = 'Enter a valid engine size in cc.';
        } else {
            $engineCc = $validatedEngine;
        }
    }

    if ($mileage === false || $mileage === null || $mileage < 0) {
        $error = $error !== '' ? $error : 'Enter a valid mileage.';
    }

    if ($error === '') {
        $currentYear = (int) date('Y');

        if ($form['title'] === '' || mb_strlen($form['title']) > 180) {
            $error = 'Enter a listing title up to 180 characters.';
        } elseif ($form['brand'] === '' || mb_strlen($form['brand']) > 80) {
            $error = 'Enter a brand up to 80 characters.';
        } elseif ($form['model'] === '' || mb_strlen($form['model']) > 100) {
            $error = 'Enter a model up to 100 characters.';
        } elseif (!$year || $year < 1950 || $year > $currentYear + 1) {
            $error = 'Enter a model year between 1950 and ' . ($currentYear + 1) . '.';
        } elseif ($engineCc !== null && $engineCc > 65535) {
            $error = 'Engine size is too large.';
        } elseif ($mileage > 4294967295) {
            $error = 'Mileage is too large.';
        } elseif (!in_array($form['bike_condition'], ['new', 'used'], true)) {
            $error = 'Choose a valid bike condition.';
        } elseif (mb_strlen($form['description']) > 5000) {
            $error = 'Description must be 5000 characters or fewer.';
        } elseif ($form['city'] === '' || mb_strlen($form['city']) > 100) {
            $error = 'Enter a city up to 100 characters.';
        } elseif ($form['area'] === '' || mb_strlen($form['area']) > 120) {
            $error = 'Enter an area up to 120 characters.';
        } elseif ($listingType === 'fixed') {
            if ($price === false || $price === null || $price <= 0 || $price > 9999999999.99) {
                $error = 'Enter a valid positive price.';
            }
        } else {
            if ($bidCount === 0 && ($startingBid === false || $startingBid === null || $startingBid <= 0 || $startingBid > 9999999999.99)) {
                $error = 'Enter a valid starting bid.';
            } elseif ($increment === false || $increment === null || $increment < 100 || $increment > 10000000) {
                $error = 'The bid increment must be between PKR 100 and PKR 10,000,000.';
            } elseif ($form['auction_end'] === '') {
                $error = 'Choose when the auction should end.';
            }
        }
    }

    $auctionEnd = null;

    if ($error === '' && $listingType === 'auction') {
        $parsedEnd = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $form['auction_end']);

        if ($parsedEnd === false) {
            $parsedEnd = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $form['auction_end']);
        }

        if ($parsedEnd === false) {
            $error = 'Enter a valid auction end date and time.';
        } else {
            $now = new DateTimeImmutable();
            $maximumEnd = $now->modify('+60 days');

            if ($parsedEnd <= $now) {
                $error = 'The auction end must be in the future.';
            } elseif ($parsedEnd > $maximumEnd) {
                $error = 'Auctions can run for a maximum of 60 days.';
            } else {
                $auctionEnd = $parsedEnd->format('Y-m-d H:i:s');
            }
        }
    }

    $storedImage = null;

    if ($error === '' && isset($_FILES['bike_image'])) {
        try {
            $storedImage = store_uploaded_image($_FILES['bike_image']);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }

    if ($error === '') {
        try {
            $imagePath = $storedImage ?? $listing['image_path'];
            $salePrice = $listingType === 'auction'
                ? ($bidCount > 0 ? (float) $listing['price'] : (float) $startingBid)
                : (float) $price;

            $update = $pdo->prepare(
                'UPDATE bb_bikes
                 SET title = :title,
                     brand = :brand,
                     model = :model,
                     model_year = :model_year,
                     engine_cc = :engine_cc,
                     mileage_km = :mileage_km,
                     bike_condition = :bike_condition,
                     description = :description,
                     price = :price,
                     city = :city,
                     area = :area,
                     image_path = :image_path,
                     starting_bid = :starting_bid,
                     bid_increment = :bid_increment,
                     auction_ends_at = :auction_ends_at
                 WHERE id = :id AND seller_id = :seller_id'
            );
            $update->execute([
                'title'           => $form['title'],
                'brand'           => $form['brand'],
                'model'           => $form['model'],
                'model_year'      => $year,
                'engine_cc'       => $engineCc,
                'mileage_km'      => $mileage,
                'bike_condition'  => $form['bike_condition'],
                'description'     => $form['description'] !== '' ? $form['description'] : null,
                'price'           => $salePrice,
                'city'            => $form['city'],
                'area'            => $form['area'],
                'image_path'      => $imagePath,
                'starting_bid'    => $listingType === 'auction'
                    ? ($bidCount > 0 ? $listing['starting_bid'] : $startingBid)
                    : null,
                'bid_increment'   => $listingType === 'auction' ? $increment : 1000,
                'auction_ends_at' => $listingType === 'auction' ? $auctionEnd : null,
                'id'              => $listingId,
                'seller_id'       => $userId,
            ]);

            if ($storedImage !== null && (
                str_starts_with((string) $listing['image_path'], 'uploads/')
                || str_starts_with((string) $listing['image_path'], 'bikes/uploads/')
            )) {
                $oldImage = PUBLIC_PATH . '/'
                    . (str_starts_with((string) $listing['image_path'], 'uploads/')
                        ? 'bikes/' . $listing['image_path']
                        : $listing['image_path']);
                if (is_file($oldImage)) {
                    @unlink($oldImage);
                }
            }

            flash('Listing “' . $form['title'] . '” was updated.');
            redirect('seller.php?tab=listings');
        } catch (Throwable $exception) {
            if ($storedImage !== null) {
                @unlink(PUBLIC_PATH . '/' . $storedImage);
            }

            error_log('Listing update failed: ' . $exception->getMessage());
            $error = 'The listing could not be updated. Please try again.';
        }
    }
}

$isAuction = $listing['listing_type'] === 'auction';
$minimumAuctionEnd = date('Y-m-d\TH:i', time() + 3600);
$maximumAuctionEnd = date('Y-m-d\TH:i', time() + 60 * 86400);

$pageTitle = 'Edit ' . $listing['title'];
$pageDescription = 'Edit your Bike Bazaar listing.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell">
    <div class="container py-4">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
            <div>
                <span class="bb-eyebrow text-danger">SELLER LISTING</span>
                <h1 class="fw-bold mb-1">Edit listing</h1>
                <p class="text-secondary mb-0"><?= e($listing['title']) ?> · <?= status_badge($listing['status']) ?></p>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-outline-dark" href="bike.php?id=<?= (int) $listing['id'] ?>">View listing</a>
                <a class="btn btn-outline-secondary" href="seller.php?tab=listings">Back to listings</a>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card bb-card border-0">
                    <div class="card-body">
                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                        <?php endif; ?>

                        <?php if ($orderCount > 0): ?>
                            <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i>This bike has an order. Changing the price does not change the existing order.</div>
                        <?php endif; ?>

                        <form method="post" action="edit-listing.php?id=<?= (int) $listing['id'] ?>" enctype="multipart/form-data" class="row g-3" data-guard-unsaved>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">

                            <div class="col-12">
                                <label class="form-label" for="title">Listing title</label>
                                <input class="form-control" id="title" name="title" maxlength="180" required value="<?= e($form['title']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="brand">Brand</label>
                                <input class="form-control" id="brand" name="brand" maxlength="80" required value="<?= e($form['brand']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="model">Model</label>
                                <input class="form-control" id="model" name="model" maxlength="100" required value="<?= e($form['model']) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="model_year">Model year</label>
                                <input class="form-control" type="number" id="model_year" name="model_year" min="1950" max="<?= (int) date('Y') + 1 ?>" required value="<?= e($form['model_year']) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="engine_cc">Engine (cc)</label>
                                <input class="form-control" type="number" id="engine_cc" name="engine_cc" min="1" max="65535" value="<?= e($form['engine_cc']) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="mileage_km">Mileage (km)</label>
                                <input class="form-control" type="number" id="mileage_km" name="mileage_km" min="0" max="4294967295" value="<?= e($form['mileage_km']) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="bike_condition">Condition</label>
                                <select class="form-select" id="bike_condition" name="bike_condition">
                                    <option value="used" <?= $form['bike_condition'] === 'used' ? 'selected' : '' ?>>Used</option>
                                    <option value="new" <?= $form['bike_condition'] === 'new' ? 'selected' : '' ?>>New</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="city">City</label>
                                <input class="form-control" id="city" name="city" maxlength="100" required value="<?= e($form['city']) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="area">Area</label>
                                <input class="form-control" id="area" name="area" maxlength="120" required value="<?= e($form['area']) ?>">
                            </div>

                            <?php if ($isAuction): ?>
                                <div class="col-md-6">
                                    <label class="form-label" for="starting_bid">Starting bid (PKR)</label>
                                    <input class="form-control" type="number" id="starting_bid" name="starting_bid" min="0.01" max="9999999999.99" step="0.01" value="<?= e($form['starting_bid']) ?>" <?= $bidCount > 0 ? 'readonly' : '' ?>>
                                    <?php if ($bidCount > 0): ?><div class="form-text">Starting bid is locked because bidding has started.</div><?php endif; ?>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="bid_increment">Minimum bid increment (PKR)</label>
                                    <input class="form-control" type="number" id="bid_increment" name="bid_increment" min="100" max="10000000" step="100" value="<?= e($form['bid_increment']) ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="auction_end">Auction ends</label>
                                    <input class="form-control" type="datetime-local" id="auction_end" name="auction_end" min="<?= e($minimumAuctionEnd) ?>" max="<?= e($maximumAuctionEnd) ?>" value="<?= e($form['auction_end']) ?>">
                                </div>
                            <?php else: ?>
                                <div class="col-md-6">
                                    <label class="form-label" for="price">Price (PKR)</label>
                                    <input class="form-control" type="number" id="price" name="price" min="0.01" max="9999999999.99" step="0.01" value="<?= e($form['price']) ?>">
                                </div>
                            <?php endif; ?>

                            <div class="col-12">
                                <label class="form-label" for="description">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="5" maxlength="5000"><?= e($form['description']) ?></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="bike_image">Replace photo</label>
                                <input class="form-control" type="file" id="bike_image" name="bike_image" accept="image/jpeg,image/png,image/webp" data-image-preview="#bike-image-preview" data-max-size="5242880">
                                <div class="form-text">JPG, PNG, or WebP, maximum 5 MB. Leave empty to keep the current photo.</div>
                                <div class="bb-image-preview d-none" id="bike-image-preview"></div>
                            </div>

                            <div class="col-12 d-flex flex-wrap gap-2 pt-2">
                                <button class="btn btn-danger" type="submit"><i class="bi bi-save me-1"></i>Save changes</button>
                                <a class="btn btn-outline-secondary" href="seller.php?tab=listings">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card bb-card border-0 mb-4">
                    <img class="card-img-top bb-listing-image" src="<?= e(image_url($listing['image_path'])) ?>" alt="<?= e($listing['title']) ?>">
                    <div class="card-body">
                        <h2 class="h5"><?= e($listing['title']) ?></h2>
                        <p class="text-secondary small mb-2"><?= e($listing['brand']) ?> · <?= e($listing['model']) ?> · <?= e($listing['model_year']) ?></p>
                        <div class="d-flex flex-wrap gap-2">
                            <?= status_badge($listing['listing_type'], $isAuction ? 'Auction' : 'Fixed price') ?>
                            <?= status_badge($listing['status']) ?>
                        </div>
                    </div>
                </div>

                <div class="card bb-card border-0">
                    <div class="card-body">
                        <h2 class="h5">Listing activity</h2>
                        <dl class="row small mb-0">
                            <dt class="col-7 text-secondary fw-normal">Bids received</dt>
                            <dd class="col-5 text-end"><?= $bidCount ?></dd>
                            <dt class="col-7 text-secondary fw-normal">Current bid</dt>
                            <dd class="col-5 text-end"><?= $isAuction && $listing['current_bid'] !== null ? e(format_price($listing['current_bid'])) : '—' ?></dd>
                            <dt class="col-7 text-secondary fw-normal">Orders</dt>
                            <dd class="col-5 text-end"><?= $orderCount ?></dd>
                            <dt class="col-7 text-secondary fw-normal">Listed</dt>
                            <dd class="col-5 text-end"><?= e(format_datetime($listing['created_at'])) ?></dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require VIEW_PATH . '/footer.php'; ?>
