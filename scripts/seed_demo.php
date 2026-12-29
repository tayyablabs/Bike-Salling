<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

try {
    require_once __DIR__ . '/../app/bootstrap.php';
    $pdo = db();
    $images = glob(PUBLIC_PATH . '/bikes/50_pakistani_bikes/*') ?: [];
    $images = array_values(array_filter($images, static function (string $path): bool {
        $image = @getimagesize($path);

        return $image !== false && in_array($image['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true);
    }));
    natsort($images);
    $images = array_values($images);

    if ($images === []) {
        throw new RuntimeException('No valid bike images were found under public/bikes/50_pakistani_bikes/.');
    }

    $existingBikes = (int) $pdo->query('SELECT COUNT(*) FROM bb_bikes')->fetchColumn();
    if ($existingBikes > 0) {
        echo "Found {$existingBikes} existing listings. No database rows were changed.\n";
        echo count($images) . " bike image(s) are available under public/bikes/50_pakistani_bikes/.\n";
        exit(0);
    }

    $pdo->beginTransaction();

    $email = 'sample.seller@bikebazaar.test';
    $sellerQuery = $pdo->prepare('SELECT id, role, status FROM bb_users WHERE email = :email LIMIT 1');
    $sellerQuery->execute(['email' => $email]);
    $seller = $sellerQuery->fetch();
    $generatedPassword = null;

    if ($seller === false) {
        $generatedPassword = rtrim(strtr(base64_encode(random_bytes(24)), '+/', 'AZ'), '=');
        $createSeller = $pdo->prepare(
            "INSERT INTO bb_users (full_name, email, password_hash, role, status, verification_status, email_verified_at)
             VALUES ('Demo Bike Seller', :email, :password_hash, 'seller', 'active', 'verified', NOW())"
        );
        $createSeller->execute([
            'email' => $email,
            'password_hash' => password_hash($generatedPassword, PASSWORD_DEFAULT),
        ]);
        $sellerId = (int) $pdo->lastInsertId();
    } else {
        if (!in_array($seller['role'], ['seller', 'both'], true) || $seller['status'] !== 'active') {
            throw new RuntimeException('The sample seller account exists but is not an active seller.');
        }
        $sellerId = (int) $seller['id'];
    }

    $models = [
        ['Honda', 'CG 125', 125, 235000],
        ['Honda', 'CD 70', 70, 145000],
        ['Yamaha', 'YBR 125', 125, 275000],
        ['Suzuki', 'GS 150', 150, 345000],
        ['United', 'US 70', 70, 92000],
        ['Road Prince', 'RP 70', 70, 108000],
        ['Honda', 'CB 150F', 150, 385000],
        ['Yamaha', 'YBR 125G', 125, 315000],
    ];
    $insertBike = $pdo->prepare(
        "INSERT INTO bb_bikes
            (seller_id, title, brand, model, model_year, engine_cc, mileage_km,
             bike_condition, description, price, city, area, image_path, listing_type,
             bid_increment, status)
         VALUES
            (:seller_id, :title, :brand, :model, :model_year, :engine_cc, :mileage_km,
             'used', :description, :price, 'Gujranwala', 'Satellite Town', :image_path,
             'fixed', 1000, 'available')"
    );

    foreach ($images as $index => $image) {
        [$brand, $model, $engineCc, $basePrice] = $models[$index % count($models)];
        $number = $index + 1;
        $filename = basename($image);
        $insertBike->execute([
            'seller_id' => (int) $sellerId,
            'title' => $brand . ' ' . $model . ' — Demo listing ' . $number,
            'brand' => $brand,
            'model' => $model,
            'model_year' => 2017 + ($index % 10),
            'engine_cc' => $engineCc,
            'mileage_km' => 1200 + (($index * 731) % 65000),
            'description' => 'Sample listing for local development. Inspect the bike and verify its documents before purchase.',
            'price' => $basePrice + (($index % 7) * 2500),
            'image_path' => 'bikes/50_pakistani_bikes/' . $filename,
        ]);
    }

    $pdo->commit();
    echo count($images) . " demo listings created with image paths from public/bikes/50_pakistani_bikes/.\n";
    if ($generatedPassword !== null) {
        echo "Demo seller: {$email}\n";
        echo "Generated password (shown once): {$generatedPassword}\n";
    }
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'Demo data was not created: ' . $exception->getMessage() . "\n");
    exit(1);
}
