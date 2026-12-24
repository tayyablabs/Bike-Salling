<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_login();

$pdo = db();
$userId = (int) current_user_id();
$error = '';

$form = [
    'title'          => '',
    'brand'          => '',
    'model'          => '',
    'model_year'     => '',
    'engine_cc'      => '',
    'mileage_km'     => '0',
    'price'          => '',
    'bike_condition' => 'used',
    'description'    => '',
    'city'           => 'Gujranwala',
    'area'           => 'Rana Colony',
    'listing_type'   => 'fixed',
    'starting_bid'   => '',
    'bid_increment'  => '1000',
    'auction_end'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach (array_keys($form) as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? $form[$field]));
    }

    $title = $form['title'];
    $brand = $form['brand'];
    $model = $form['model'];
    $condition = $form['bike_condition'];
    $description = $form['description'];
    $city = $form['city'];
    $area = $form['area'];
    $listingType = $form['listing_type'];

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

    if ($mileage === false || $mileage === null) {
        $error = $error !== '' ? $error : 'Enter a valid mileage.';
    } elseif ($mileage < 0) {
        $error = $error !== '' ? $error : 'Mileage cannot be negative.';
    }

    if ($error === '') {
        $currentYear = (int) date('Y');

        if ($title === '' || mb_strlen($title) > 180) {
            $error = 'Enter a listing title up to 180 characters.';
        } elseif ($brand === '' || mb_strlen($brand) > 80) {
            $error = 'Enter a brand up to 80 characters.';
        } elseif ($model === '' || mb_strlen($model) > 100) {
            $error = 'Enter a model up to 100 characters.';
        } elseif (!$year || $year < 1950 || $year > $currentYear + 1) {
            $error = 'Enter a model year between 1950 and ' . ($currentYear + 1) . '.';
        } elseif ($engineCc !== null && $engineCc > 65535) {
            $error = 'Engine size is too large.';
        } elseif ($mileage > 4294967295) {
            $error = 'Mileage is too large.';
        } elseif (!in_array($condition, ['new', 'used'], true)) {
            $error = 'Choose a valid bike condition.';
        } elseif (mb_strlen($description) > 5000) {
            $error = 'Description must be 5000 characters or fewer.';
        } elseif ($city === '' || mb_strlen($city) > 100) {
            $error = 'Enter a city up to 100 characters.';
        } elseif ($area === '' || mb_strlen($area) > 120) {
            $error = 'Enter an area up to 120 characters.';
        } elseif (!in_array($listingType, ['fixed', 'auction'], true)) {
            $error = 'Choose a valid listing type.';
        } elseif ($listingType === 'fixed') {
            if ($price === false || $price === null || $price <= 0 || $price > 9999999999.99) {
                $error = 'Enter a valid positive price.';
            }
        } else {
            if ($startingBid === false || $startingBid === null || $startingBid <= 0 || $startingBid > 9999999999.99) {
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
            $minimumEnd = $now->modify('+1 hour');
            $maximumEnd = $now->modify('+60 days');

            if ($parsedEnd <= $minimumEnd) {
                $error = 'The auction must run for at least one hour.';
            } elseif ($parsedEnd > $maximumEnd) {
                $error = 'Auctions can run for a maximum of 60 days.';
            } else {
                $auctionEnd = $parsedEnd->format('Y-m-d H:i:s');
            }
        }
    }

    $storedImage = null;

    if ($error === '') {
        try {
            $storedImage = store_uploaded_image($_FILES['bike_image'] ?? []);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }

    if ($error === '') {
        try {
            $salePrice = $listingType === 'auction' ? (float) $startingBid : (float) $price;

            $statement = $pdo->prepare(
                "INSERT INTO bb_bikes
                    (seller_id, title, brand, model, model_year, engine_cc, mileage_km,
                     bike_condition, description, price, city, area, image_path,
                     listing_type, starting_bid, current_bid, bid_count, bid_increment,
                     auction_ends_at, status)
                 VALUES
                    (:seller_id, :title, :brand, :model, :model_year, :engine_cc, :mileage_km,
                     :bike_condition, :description, :price, :city, :area, :image_path,
                     :listing_type, :starting_bid, NULL, 0, :bid_increment,
                     :auction_ends_at, 'available')"
            );

            $statement->execute([
                'seller_id'       => $userId,
                'title'           => $title,
                'brand'           => $brand,
                'model'           => $model,
                'model_year'      => $year,
                'engine_cc'       => $engineCc,
                'mileage_km'      => $mileage,
                'bike_condition'  => $condition,
                'description'     => $description !== '' ? $description : null,
                'price'           => $salePrice,
                'city'            => $city,
                'area'            => $area,
                'image_path'      => $storedImage,
                'listing_type'    => $listingType,
                'starting_bid'    => $listingType === 'auction' ? $startingBid : null,
                'bid_increment'   => $listingType === 'auction' ? $increment : 1000,
                'auction_ends_at' => $auctionEnd,
            ]);

            $newId = (int) $pdo->lastInsertId();

            flash(
                $listingType === 'auction'
                    ? 'Your auction is live. Bidding closes ' . format_datetime($auctionEnd) . '.'
                    : 'Your bike listing is now live.'
            );
            redirect('bike.php?id=' . $newId);
        } catch (Throwable $exception) {
            if ($storedImage !== null) {
                @unlink(PUBLIC_PATH . '/' . $storedImage);
            }

            error_log('Listing creation failed: ' . $exception->getMessage());
            $error = 'Could not publish your listing. Please try again.';
        }
    }
}

$pageTitle = 'Sell a bike';
$pageDescription = 'List a motorcycle for sale or start an auction on Bike Bazaar.';

$minimumAuctionEnd = date('Y-m-d\TH:i', time() + 3600);
$maximumAuctionEnd = date('Y-m-d\TH:i', time() + 60 * 86400);

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="container py-4 py-lg-5">
    <div class="row g-4 g-lg-5">
        <div class="col-lg-8">
            <div class="mb-4">
                <span class="bb-eyebrow text-danger">SELL ON THE MARKETPLACE</span>
                <h1 class="fw-bold mb-1">List your bike</h1>
                <p class="text-secondary mb-0">Publish a fixed-price listing or let buyers compete in a timed auction.</p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="bi bi-exclamation-octagon me-1"></i><?= e($error) ?>
                </div>
            <?php endif; ?>

            <form class="card bb-card border-0" method="post" action="sell.php" enctype="multipart/form-data" data-guard-unsaved>
                <div class="card-body p-3 p-md-4">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="mb-4">
                        <label class="form-label" for="listing-type">How do you want to sell?</label>
                        <select class="form-select form-select-lg" id="listing-type" name="listing_type" data-listing-type>
                            <option value="fixed" <?= $form['listing_type'] === 'fixed' ? 'selected' : '' ?>>
                                Fixed price — sell immediately
                            </option>
                            <option value="auction" <?= $form['listing_type'] === 'auction' ? 'selected' : '' ?>>
                                Auction — accept bids until the deadline
                            </option>
                        </select>
                    </div>

                    <h2 class="h5 border-top pt-4">Bike details</h2>
                    <div class="mb-3">
                        <label class="form-label" for="listing-title">Listing title</label>
                        <input
                            class="form-control"
                            id="listing-title"
                            name="title"
                            maxlength="180"
                            required
                            placeholder="Honda CG 125 2023"
                            value="<?= e($form['title']) ?>"
                        >
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="listing-brand">Brand</label>
                            <input class="form-control" id="listing-brand" name="brand" maxlength="80" required value="<?= e($form['brand']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="listing-model">Model</label>
                            <input class="form-control" id="listing-model" name="model" maxlength="100" required value="<?= e($form['model']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="listing-year">Model year</label>
                            <input
                                class="form-control"
                                type="number"
                                id="listing-year"
                                name="model_year"
                                min="1950"
                                max="<?= (int) date('Y') + 1 ?>"
                                required
                                value="<?= e($form['model_year']) ?>"
                            >
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="listing-engine">Engine (cc)</label>
                            <input class="form-control" type="number" id="listing-engine" name="engine_cc" min="1" max="65535" value="<?= e($form['engine_cc']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="listing-mileage">Mileage (km)</label>
                            <input class="form-control" type="number" id="listing-mileage" name="mileage_km" min="0" max="4294967295" value="<?= e($form['mileage_km']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="listing-condition">Condition</label>
                            <select class="form-select" id="listing-condition" name="bike_condition">
                                <option value="used" <?= $form['bike_condition'] === 'used' ? 'selected' : '' ?>>Used</option>
                                <option value="new" <?= $form['bike_condition'] === 'new' ? 'selected' : '' ?>>New</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="listing-city">City</label>
                            <input class="form-control" id="listing-city" name="city" maxlength="100" required value="<?= e($form['city']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="listing-area">Area</label>
                            <input class="form-control" id="listing-area" name="area" maxlength="120" required value="<?= e($form['area']) ?>">
                        </div>
                    </div>

                    <h2 class="h5 border-top pt-4 mt-4">Pricing</h2>

                    <div class="bb-sale-fields" data-sale-fields="fixed">
                        <label class="form-label" for="listing-price">Price (PKR)</label>
                        <div class="input-group">
                            <span class="input-group-text">PKR</span>
                            <input
                                class="form-control"
                                type="number"
                                id="listing-price"
                                name="price"
                                min="0.01"
                                max="9999999999.99"
                                step="0.01"
                                value="<?= e($form['price']) ?>"
                            >
                        </div>
                        <div class="form-text">Buyers can add a fixed-price bike to their cart and check out immediately.</div>
                    </div>

                    <div class="bb-sale-fields" data-sale-fields="auction">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="listing-starting-bid">Starting bid (PKR)</label>
                                <div class="input-group">
                                    <span class="input-group-text">PKR</span>
                                    <input
                                        class="form-control"
                                        type="number"
                                        id="listing-starting-bid"
                                        name="starting_bid"
                                        min="0.01"
                                        max="9999999999.99"
                                        step="0.01"
                                        value="<?= e($form['starting_bid']) ?>"
                                    >
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="listing-increment">Minimum bid increment (PKR)</label>
                                <div class="input-group">
                                    <span class="input-group-text">PKR</span>
                                    <input
                                        class="form-control"
                                        type="number"
                                        id="listing-increment"
                                        name="bid_increment"
                                        min="100"
                                        max="10000000"
                                        step="100"
                                        value="<?= e($form['bid_increment']) ?>"
                                    >
                                </div>
                            </div>
                        </div>

                        <div class="mt-3">
                            <label class="form-label" for="listing-auction-end">Auction ends</label>
                            <input
                                class="form-control"
                                type="datetime-local"
                                id="listing-auction-end"
                                name="auction_end"
                                min="<?= e($minimumAuctionEnd) ?>"
                                max="<?= e($maximumAuctionEnd) ?>"
                                value="<?= e($form['auction_end']) ?>"
                            >
                        </div>

                        <div class="alert alert-info mt-3 mb-0">
                            <i class="bi bi-info-circle me-1"></i>
                            Bids are binding. A bid in the final two minutes extends the auction by two minutes.
                            The winning bid creates an order automatically.
                        </div>
                    </div>

                    <h2 class="h5 border-top pt-4 mt-4">Description &amp; photo</h2>
                    <div class="mb-3">
                        <label class="form-label" for="listing-description">Description</label>
                        <textarea class="form-control" id="listing-description" name="description" rows="5" maxlength="5000" placeholder="Condition, documents, accessories, and anything a buyer should know."><?= e($form['description']) ?></textarea>
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="listing-image">Bike photo</label>
                        <input class="form-control" type="file" id="listing-image" name="bike_image" accept="image/jpeg,image/png,image/webp" data-image-preview="#listing-image-preview" data-max-size="5242880">
                        <div class="form-text">JPG, PNG, or WebP. Maximum 5 MB.</div>
                        <div class="bb-image-preview d-none" id="listing-image-preview"></div>
                    </div>

                    <button class="btn btn-danger btn-lg w-100" type="submit">
                        <i class="bi <?= $form['listing_type'] === 'auction' ? 'bi-hammer' : 'bi-upload' ?> me-1"></i><span class="bb-submit-label"><?= $form['listing_type'] === 'auction' ? 'Start auction' : 'Publish listing' ?></span>
                    </button>
                </div>
            </form>
        </div>

        <div class="col-lg-4">
            <div class="card bb-card border-0 mb-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">Listing tips</h2>
                    <ul class="list-unstyled d-grid gap-3 mb-0 small">
                        <li class="d-flex gap-2"><i class="bi bi-check-circle-fill text-success"></i><span>Use a clear, recent photo in daylight.</span></li>
                        <li class="d-flex gap-2"><i class="bi bi-check-circle-fill text-success"></i><span>Mention documents, service history, and any faults.</span></li>
                        <li class="d-flex gap-2"><i class="bi bi-check-circle-fill text-success"></i><span>Set a realistic price based on similar bikes.</span></li>
                        <li class="d-flex gap-2"><i class="bi bi-check-circle-fill text-success"></i><span>For auctions, a one-hour minimum runtime applies.</span></li>
                    </ul>
                </div>
            </div>

            <div class="card border-0 bg-dark text-white">
                <div class="card-body">
                    <h2 class="h5"><i class="bi bi-shield-check me-1 text-danger"></i>Verified sellers sell faster</h2>
                    <p class="text-white-50 small mb-3">Add your CNIC and business details in your seller profile to earn a verified badge.</p>
                    <a class="btn btn-light btn-sm" href="seller-profile.php">Check verification</a>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require VIEW_PATH . '/footer.php'; ?>
