<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../app/bootstrap.php';

$pdo = db();

if ((int) $pdo->query('SELECT COUNT(*) FROM bb_bikes')->fetchColumn() > 0) {
    echo "Listings already exist; no changes were made.\n";
    exit(0);
}

$buyerIds = array_map('intval', $pdo->query("SELECT id FROM bb_users WHERE role = 'buyer' AND status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
$sellerIds = array_map('intval', $pdo->query("SELECT id FROM bb_users WHERE role IN ('seller','both') AND status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
$adminIds = array_map('intval', $pdo->query("SELECT id FROM bb_users WHERE role = 'admin' AND status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));

if (count($buyerIds) < 12 || count($sellerIds) < 1 || count($adminIds) < 1) {
    fwrite(STDERR, "Seed 100 buyers, 100 sellers, and 2 admins first.\n");
    exit(1);
}

$now = time();
$dt = static fn(int $offsetSeconds): string => date('Y-m-d H:i:s', $now + $offsetSeconds);
$adminId = $adminIds[0];

$models = [
    ['Honda', 'CG 125', 125, 235000],
    ['Honda', 'CD 70', 70, 145000],
    ['Honda', 'CG 125 Special Edition', 125, 285000],
    ['Honda', 'CD 70 Dream', 70, 168000],
    ['Honda', 'Pridor', 100, 155000],
    ['Honda', 'CB 150F', 150, 385000],
    ['Honda', 'CBR 150R', 150, 625000],
    ['Honda', 'CB 125F', 125, 295000],
    ['Yamaha', 'YBR 125', 125, 275000],
    ['Yamaha', 'YBR 125G', 125, 315000],
    ['Yamaha', 'YBZ 125Z', 125, 245000],
    ['Yamaha', 'XTZ 125', 125, 410000],
    ['Suzuki', 'GS 150', 150, 345000],
    ['Suzuki', 'GD 110S', 110, 265000],
    ['Suzuki', 'GR 150', 150, 375000],
    ['Suzuki', 'GSX 125', 125, 285000],
    ['Unique', 'Xtreme 100', 100, 118000],
    ['Road Prince', 'RP 70 Passion', 70, 108000],
    ['United', 'US 70', 70, 92000],
    ['Super Power', 'SP 100', 100, 128000],
];
$cities = ['Gujranwala', 'Lahore', 'Sialkot', 'Islamabad', 'Faisalabad', 'Rawalpindi', 'Wazirabad', 'Kamoke'];
$areas = ['Rana Colony', 'Satellite Town', 'Model Town', 'DC Colony', 'Wapda Town', 'Gulberg', 'Cantt', 'G-11'];

/* Agreements for every seeded seller. */
$insertAgreement = $pdo->prepare(
    "INSERT INTO bb_seller_agreements
        (seller_id, title, terms, commission_rate, status, starts_at, ends_at, created_by, created_at)
     VALUES
        (:seller_id, :title, :terms, :rate, 'active', DATE_SUB(CURDATE(), INTERVAL 30 DAY),
         DATE_ADD(CURDATE(), INTERVAL 335 DAY), :created_by, :created_at)"
);
$agreementBySeller = [];
$rateBySeller = [];
foreach ($sellerIds as $index => $sellerId) {
    $rate = 3.00;
    if ($index % 10 === 0) {
        $rate = 2.50;
    } elseif ($index % 7 === 0) {
        $rate = 3.50;
    }
    $insertAgreement->execute([
        'seller_id' => $sellerId,
        'title' => 'Seller Partner ' . str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT) . ' — standard agreement',
        'terms' => 'Platform commission is deducted from each completed sale. Bank payouts are processed within three working days.',
        'rate' => $rate,
        'created_by' => $adminId,
        'created_at' => $dt(-30 * 86400),
    ]);
    $agreementBySeller[$sellerId] = (int) $pdo->lastInsertId();
    $rateBySeller[$sellerId] = $rate;
}

$insertBike = $pdo->prepare(
    "INSERT INTO bb_bikes
        (seller_id, title, brand, model, model_year, engine_cc, mileage_km,
         bike_condition, description, price, city, area, image_path, listing_type,
         starting_bid, current_bid, bid_count, bid_increment, auction_ends_at, status,
         created_at, updated_at)
     VALUES
        (:seller_id, :title, :brand, :model, :model_year, :engine_cc, :mileage_km,
         :bike_condition, :description, :price, :city, :area, :image_path, :listing_type,
         :starting_bid, NULL, 0, :bid_increment, :auction_ends_at, :status,
         :created_at, :updated_at)"
);
$insertBid = $pdo->prepare(
    "INSERT INTO bb_bids (bike_id, user_id, amount, status, created_at)
     VALUES (:bike_id, :user_id, :amount, :status, :created_at)"
);

$bikeIds = [];
$bikeSeller = [];
$bikePrice = [];
$bikeCity = [];
$auctionInfo = [];

for ($i = 1; $i <= 50; $i++) {
    [$brand, $model, $engineCc, $basePrice] = $models[($i - 1) % count($models)];
    $sellerId = $sellerIds[($i - 1) % count($sellerIds)];
    $isAuction = $i >= 41;
    $price = $basePrice + (($i - 1) % 7) * 2500;
    $year = 2018 + ($i % 7);
    $mileage = 900 + (($i * 1379) % 46000);
    $city = $cities[($i - 1) % count($cities)];
    $area = $areas[($i - 1) % count($areas)];
    $status = 'available';
    if ($i === 48) {
        $status = 'sold';
    } elseif ($i === 49) {
        $status = 'reserved';
    } elseif ($i === 50) {
        $status = 'expired';
    }
    $startingBid = $isAuction ? $price : null;
    $increment = $isAuction ? (($i % 2 === 0) ? 5000 : 2500) : 1000;
    $auctionEnds = null;
    if ($isAuction) {
        $auctionEnds = $i <= 47
            ? date('Y-m-d H:i:s', $now + ((($i - 40) * 20) + 10) * 3600)
            : date('Y-m-d H:i:s', $now - (($i - 40) * 18) * 3600);
    }

    $insertBike->execute([
        'seller_id' => $sellerId,
        'title' => $brand . ' ' . $model . ' ' . $year . ' — Listing ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'brand' => $brand,
        'model' => $model,
        'model_year' => $year,
        'engine_cc' => $engineCc,
        'mileage_km' => $mileage,
        'bike_condition' => $i % 9 === 0 ? 'new' : 'used',
        'description' => 'Demo listing with complete documents, clean bodywork, and recent service. Inspection welcome before purchase.',
        'price' => $price,
        'city' => $city,
        'area' => $area,
        'image_path' => 'bikes/50_pakistani_bikes/bike_' . $i . '.png',
        'listing_type' => $isAuction ? 'auction' : 'fixed',
        'starting_bid' => $startingBid,
        'bid_increment' => $increment,
        'auction_ends_at' => $auctionEnds,
        'status' => $status,
        'created_at' => $dt(-(60 - $i) * 86400),
        'updated_at' => $dt(-(60 - $i) * 86400),
    ]);

    $bikeId = (int) $pdo->lastInsertId();
    $bikeIds[$i] = $bikeId;
    $bikeSeller[$i] = $sellerId;
    $bikePrice[$i] = (float) $price;
    $bikeCity[$i] = $city;

    if ($isAuction) {
        $bidCount = 2 + ($i % 4);
        $bidAmount = (float) $price;
        $lastBidId = null;
        $lastBidder = null;
        $ended = $i >= 48;
        for ($b = 1; $b <= $bidCount; $b++) {
            $bidAmount += $increment;
            $bidder = $buyerIds[($i + $b) % count($buyerIds)];
            $bidStatus = 'active';
            if ($ended) {
                $bidStatus = ($b === $bidCount) ? 'won' : 'lost';
            }
            $insertBid->execute([
                'bike_id' => $bikeId,
                'user_id' => $bidder,
                'amount' => $bidAmount,
                'status' => $bidStatus,
                'created_at' => $dt(-($i * 3600 + ($bidCount - $b) * 900)),
            ]);
            $lastBidId = (int) $pdo->lastInsertId();
            $lastBidder = $bidder;
        }
        $pdo->prepare('UPDATE bb_bikes SET current_bid = :amount, bid_count = :count WHERE id = :id')
            ->execute(['amount' => $bidAmount, 'count' => $bidCount, 'id' => $bikeId]);
        $auctionInfo[$i] = ['bid_id' => $lastBidId, 'winner' => $lastBidder, 'amount' => $bidAmount];
    }

    seed_placeholder_images_for_bike($pdo, $bikeId, 'bikes/50_pakistani_bikes/bike_' . $i . '.png', 3);
}

$createOrder = static function (array $o) use ($pdo): int {
    $stmt = $pdo->prepare(
        "INSERT INTO bb_orders
            (order_number, bike_id, buyer_id, seller_id, amount, status, source,
             commission_rate, commission_amount, seller_payout, payout_status, agreement_id,
             payment_option, delivery_fee, advance_amount, balance_due, inspection_status,
             arrival_status, arrived_at, escrow_status, released_at, receipt_number,
             refund_status, refund_due_at, delivery_phone, delivery_address, delivery_city,
             balance_paid_at, winning_bid_id, created_at, updated_at)
         VALUES
            (:order_number, :bike_id, :buyer_id, :seller_id, :amount, :status, :source,
             :commission_rate, :commission_amount, :seller_payout, :payout_status, :agreement_id,
             'bank_transfer', :delivery_fee, :advance_amount, :balance_due, :inspection_status,
             :arrival_status, :arrived_at, :escrow_status, :released_at, :receipt_number,
             :refund_status, :refund_due_at, :delivery_phone, :delivery_address, :delivery_city,
             :balance_paid_at, :winning_bid_id, :created_at, :updated_at)"
    );
    $row = array_merge([
        'order_number' => '',
        'bike_id' => 0,
        'buyer_id' => 0,
        'seller_id' => 0,
        'amount' => 0,
        'status' => 'pending',
        'source' => 'purchase',
        'commission_rate' => 3.00,
        'commission_amount' => 0,
        'seller_payout' => 0,
        'payout_status' => 'pending',
        'agreement_id' => null,
        'delivery_fee' => 1500.00,
        'advance_amount' => 0,
        'balance_due' => 0,
        'inspection_status' => 'pending',
        'arrival_status' => 'pending',
        'arrived_at' => null,
        'escrow_status' => 'pending',
        'released_at' => null,
        'receipt_number' => null,
        'refund_status' => 'not_required',
        'refund_due_at' => null,
        'delivery_phone' => null,
        'delivery_address' => null,
        'delivery_city' => null,
        'balance_paid_at' => null,
        'winning_bid_id' => null,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ], $o);
    $stmt->execute($row);

    return (int) $pdo->lastInsertId();
};

$createPayment = static function (array $o) use ($pdo): int {
    $stmt = $pdo->prepare(
        "INSERT INTO bb_payments
            (order_id, method, payment_option, amount, advance_amount, delivery_fee, balance_due,
             status, balance_status, balance_method, balance_reference, balance_paid_at,
             escrow_status, receipt_number, receipt_issued_at, released_at, refund_status,
             refund_due_at, refunded_amount, refunded_at, reference_code, paid_at, created_at)
         VALUES
            (:order_id, 'bank_transfer', 'bank_transfer', :amount, :advance_amount, :delivery_fee, :balance_due,
             :status, :balance_status, :balance_method, :balance_reference, :balance_paid_at,
             :escrow_status, :receipt_number, :receipt_issued_at, :released_at, :refund_status,
             :refund_due_at, :refunded_amount, :refunded_at, :reference_code, :paid_at, :created_at)"
    );
    $row = array_merge([
        'order_id' => 0,
        'amount' => 0,
        'advance_amount' => 0,
        'delivery_fee' => 1500.00,
        'balance_due' => 0,
        'status' => 'pending',
        'balance_status' => 'pending',
        'balance_method' => null,
        'balance_reference' => null,
        'balance_paid_at' => null,
        'escrow_status' => 'pending',
        'receipt_number' => null,
        'receipt_issued_at' => null,
        'released_at' => null,
        'refund_status' => 'not_required',
        'refund_due_at' => null,
        'refunded_amount' => 0,
        'refunded_at' => null,
        'reference_code' => null,
        'paid_at' => null,
        'created_at' => date('Y-m-d H:i:s'),
    ], $o);
    $stmt->execute($row);

    return (int) $pdo->lastInsertId();
};

$addEscrow = static function (
    int $orderId,
    int $paymentId,
    int $buyerId,
    int $sellerId,
    string $type,
    string $status,
    float $amount,
    string $reference,
    string $note,
    ?int $createdBy,
    string $createdAt
) use ($pdo): void {
    $stmt = $pdo->prepare(
        "INSERT INTO bb_escrow_events
            (order_id, payment_id, buyer_id, seller_id, event_type, status, amount,
             method, reference, note, created_by, created_at)
         VALUES
            (:order_id, :payment_id, :buyer_id, :seller_id, :event_type, :status, :amount,
             'bank_transfer', :reference, :note, :created_by, :created_at)"
    );
    $stmt->execute([
        'order_id' => $orderId,
        'payment_id' => $paymentId,
        'buyer_id' => $buyerId,
        'seller_id' => $sellerId,
        'event_type' => $type,
        'status' => $status,
        'amount' => $amount,
        'reference' => $reference,
        'note' => $note,
        'created_by' => $createdBy,
        'created_at' => $createdAt,
    ]);
};

$pdo->beginTransaction();

try {
    $orderIds = [];
    $paymentIds = [];

    /* Order 1: completed fixed-price purchase of bike 1. */
    $b = 1;
    $amount = $bikePrice[$b];
    $seller = $bikeSeller[$b];
    $buyer = $buyerIds[0];
    $rate = $rateBySeller[$seller] ?? 3.00;
    $commission = round($amount * $rate / 100, 2);
    $payout = round($amount - $commission, 2);
    $advance = max(2000.0, round($amount * 0.05, 2));
    $delivery = 1500.0;
    $balance = round($amount - $advance, 2);
    $orderIds[1] = $createOrder([
        'order_number' => 'BB-' . date('Ymd', $now - 12 * 86400) . '-0001',
        'bike_id' => $bikeIds[$b],
        'buyer_id' => $buyer,
        'seller_id' => $seller,
        'amount' => $amount,
        'status' => 'completed',
        'source' => 'purchase',
        'commission_rate' => $rate,
        'commission_amount' => $commission,
        'seller_payout' => $payout,
        'payout_status' => 'paid',
        'agreement_id' => $agreementBySeller[$seller] ?? null,
        'delivery_fee' => $delivery,
        'advance_amount' => $advance,
        'balance_due' => 0,
        'inspection_status' => 'accepted',
        'arrival_status' => 'arrived',
        'arrived_at' => $dt(-11 * 86400),
        'escrow_status' => 'released',
        'released_at' => $dt(-11 * 86400),
        'receipt_number' => 'BBRCPT-DEMO-0001',
        'refund_status' => 'not_required',
        'delivery_phone' => '+92 300 5550001',
        'delivery_address' => 'House 12, Satellite Town',
        'delivery_city' => 'Gujranwala',
        'balance_paid_at' => $dt(-11 * 86400),
        'created_at' => $dt(-12 * 86400),
        'updated_at' => $dt(-11 * 86400),
    ]);
    $paymentIds[1] = $createPayment([
        'order_id' => $orderIds[1],
        'amount' => $advance + $delivery,
        'advance_amount' => $advance,
        'delivery_fee' => $delivery,
        'balance_due' => 0,
        'status' => 'paid',
        'balance_status' => 'paid',
        'balance_method' => 'bank_transfer',
        'balance_reference' => 'BBAL-DEMO-0001',
        'balance_paid_at' => $dt(-11 * 86400),
        'escrow_status' => 'released',
        'receipt_number' => 'BBRCPT-DEMO-0001',
        'receipt_issued_at' => $dt(-11 * 86400),
        'released_at' => $dt(-11 * 86400),
        'refund_status' => 'not_required',
        'refunded_amount' => 0,
        'reference_code' => 'TXN-DEMO-0001',
        'paid_at' => $dt(-11 * 86400),
        'created_at' => $dt(-12 * 86400),
    ]);
    $addEscrow($orderIds[1], $paymentIds[1], $buyer, $seller, 'advance', 'confirmed', $advance, 'TXN-DEMO-0001', 'Advance payment held in escrow.', null, $dt(-12 * 86400));
    $addEscrow($orderIds[1], $paymentIds[1], $buyer, $seller, 'balance', 'confirmed', $balance, 'BBAL-DEMO-0001', 'Balance payment verified by admin.', $adminId, $dt(-11 * 86400));
    $addEscrow($orderIds[1], $paymentIds[1], $buyer, $seller, 'release', 'released', $payout, 'PAY-DEMO-0001', 'Seller payout released after commission deduction.', $adminId, $dt(-11 * 86400));
    $pdo->prepare("UPDATE bb_bikes SET status = 'sold' WHERE id = :id")->execute(['id' => $bikeIds[1]]);

    /* Order 2: cancelled purchase of bike 2 with refunded advance. */
    $b = 2;
    $amount = $bikePrice[$b];
    $seller = $bikeSeller[$b];
    $buyer = $buyerIds[1];
    $rate = $rateBySeller[$seller] ?? 3.00;
    $commission = round($amount * $rate / 100, 2);
    $payout = round($amount - $commission, 2);
    $advance = max(2000.0, round($amount * 0.05, 2));
    $balance = round($amount - $advance, 2);
    $orderIds[2] = $createOrder([
        'order_number' => 'BB-' . date('Ymd', $now - 8 * 86400) . '-0002',
        'bike_id' => $bikeIds[$b],
        'buyer_id' => $buyer,
        'seller_id' => $seller,
        'amount' => $amount,
        'status' => 'cancelled',
        'source' => 'purchase',
        'commission_rate' => $rate,
        'commission_amount' => $commission,
        'seller_payout' => $payout,
        'payout_status' => 'pending',
        'agreement_id' => $agreementBySeller[$seller] ?? null,
        'delivery_fee' => $delivery,
        'advance_amount' => $advance,
        'balance_due' => 0,
        'inspection_status' => 'rejected',
        'arrival_status' => 'arrived',
        'arrived_at' => $dt(-7 * 86400),
        'escrow_status' => 'refunded',
        'refund_status' => 'refunded',
        'refund_due_at' => $dt(-7 * 86400),
        'delivery_phone' => '+92 300 5550002',
        'delivery_address' => 'House 8, Model Town',
        'delivery_city' => 'Lahore',
        'created_at' => $dt(-8 * 86400),
        'updated_at' => $dt(-7 * 86400),
    ]);
    $paymentIds[2] = $createPayment([
        'order_id' => $orderIds[2],
        'amount' => $advance + $delivery,
        'advance_amount' => $advance,
        'delivery_fee' => $delivery,
        'balance_due' => 0,
        'status' => 'refunded',
        'balance_status' => 'refunded',
        'escrow_status' => 'refunded',
        'refund_status' => 'refunded',
        'refund_due_at' => $dt(-7 * 86400),
        'refunded_amount' => $advance,
        'refunded_at' => $dt(-7 * 86400),
        'reference_code' => 'TXN-DEMO-0002',
        'paid_at' => $dt(-7 * 86400),
        'created_at' => $dt(-8 * 86400),
    ]);
    $addEscrow($orderIds[2], $paymentIds[2], $buyer, $seller, 'refund', 'refunded', $advance, 'REF-DEMO-0002', 'Advance refunded after inspection rejection.', $adminId, $dt(-7 * 86400));

    /* Order 3: pending purchase of bike 3. */
    $b = 3;
    $amount = $bikePrice[$b];
    $seller = $bikeSeller[$b];
    $buyer = $buyerIds[2];
    $rate = $rateBySeller[$seller] ?? 3.00;
    $commission = round($amount * $rate / 100, 2);
    $payout = round($amount - $commission, 2);
    $advance = max(2000.0, round($amount * 0.05, 2));
    $balance = round($amount - $advance, 2);
    $orderIds[3] = $createOrder([
        'order_number' => 'BB-' . date('Ymd', $now - 2 * 86400) . '-0003',
        'bike_id' => $bikeIds[$b],
        'buyer_id' => $buyer,
        'seller_id' => $seller,
        'amount' => $amount,
        'status' => 'pending',
        'source' => 'purchase',
        'commission_rate' => $rate,
        'commission_amount' => $commission,
        'seller_payout' => $payout,
        'payout_status' => 'pending',
        'agreement_id' => $agreementBySeller[$seller] ?? null,
        'delivery_fee' => $delivery,
        'advance_amount' => $advance,
        'balance_due' => $balance,
        'delivery_phone' => '+92 300 5550003',
        'delivery_address' => 'House 4, Wapda Town',
        'delivery_city' => 'Sialkot',
        'created_at' => $dt(-2 * 86400),
        'updated_at' => $dt(-1 * 86400),
    ]);
    $paymentIds[3] = $createPayment([
        'order_id' => $orderIds[3],
        'amount' => $advance + $delivery,
        'advance_amount' => $advance,
        'delivery_fee' => $delivery,
        'balance_due' => $balance,
        'status' => 'pending',
        'balance_status' => 'pending',
        'escrow_status' => 'pending',
        'reference_code' => 'TXN-DEMO-0003',
        'created_at' => $dt(-2 * 86400),
    ]);

    /* Order 4: confirmed purchase of bike 4 with advance held. */
    $b = 4;
    $amount = $bikePrice[$b];
    $seller = $bikeSeller[$b];
    $buyer = $buyerIds[3];
    $rate = $rateBySeller[$seller] ?? 3.00;
    $commission = round($amount * $rate / 100, 2);
    $payout = round($amount - $commission, 2);
    $advance = max(2000.0, round($amount * 0.05, 2));
    $balance = round($amount - $advance, 2);
    $orderIds[4] = $createOrder([
        'order_number' => 'BB-' . date('Ymd', $now - 4 * 86400) . '-0004',
        'bike_id' => $bikeIds[$b],
        'buyer_id' => $buyer,
        'seller_id' => $seller,
        'amount' => $amount,
        'status' => 'confirmed',
        'source' => 'purchase',
        'commission_rate' => $rate,
        'commission_amount' => $commission,
        'seller_payout' => $payout,
        'payout_status' => 'pending',
        'agreement_id' => $agreementBySeller[$seller] ?? null,
        'delivery_fee' => $delivery,
        'advance_amount' => $advance,
        'balance_due' => $balance,
        'escrow_status' => 'advance_held',
        'delivery_phone' => '+92 300 5550004',
        'delivery_address' => 'House 21, Gulberg',
        'delivery_city' => 'Lahore',
        'created_at' => $dt(-4 * 86400),
        'updated_at' => $dt(-3 * 86400),
    ]);
    $paymentIds[4] = $createPayment([
        'order_id' => $orderIds[4],
        'amount' => $advance + $delivery,
        'advance_amount' => $advance,
        'delivery_fee' => $delivery,
        'balance_due' => $balance,
        'status' => 'advance_paid',
        'balance_status' => 'pending',
        'escrow_status' => 'advance_held',
        'reference_code' => 'TXN-DEMO-0004',
        'paid_at' => $dt(-3 * 86400),
        'created_at' => $dt(-4 * 86400),
    ]);
    $addEscrow($orderIds[4], $paymentIds[4], $buyer, $seller, 'advance', 'confirmed', $advance, 'TXN-DEMO-0004', 'Advance payment held in escrow.', null, $dt(-3 * 86400));

    /* Order 5: confirmed auction win for reserved bike 49. */
    $b = 49;
    $amount = $auctionInfo[$b]['amount'];
    $seller = $bikeSeller[$b];
    $buyer = $auctionInfo[$b]['winner'];
    $rate = $rateBySeller[$seller] ?? 3.00;
    $commission = round($amount * $rate / 100, 2);
    $payout = round($amount - $commission, 2);
    $advance = max(2000.0, round($amount * 0.05, 2));
    $balance = round($amount - $advance, 2);
    $orderIds[5] = $createOrder([
        'order_number' => 'BB-' . date('Ymd', $now - 1 * 86400) . '-0005',
        'bike_id' => $bikeIds[$b],
        'buyer_id' => $buyer,
        'seller_id' => $seller,
        'amount' => $amount,
        'status' => 'confirmed',
        'source' => 'auction',
        'commission_rate' => $rate,
        'commission_amount' => $commission,
        'seller_payout' => $payout,
        'payout_status' => 'pending',
        'agreement_id' => $agreementBySeller[$seller] ?? null,
        'delivery_fee' => $delivery,
        'advance_amount' => $advance,
        'balance_due' => $balance,
        'escrow_status' => 'advance_held',
        'delivery_phone' => '+92 300 5550005',
        'delivery_address' => 'House 17, Cantt',
        'delivery_city' => 'Islamabad',
        'winning_bid_id' => $auctionInfo[$b]['bid_id'],
        'created_at' => $dt(-1 * 86400),
        'updated_at' => $dt(-1 * 86400),
    ]);
    $paymentIds[5] = $createPayment([
        'order_id' => $orderIds[5],
        'amount' => $advance + $delivery,
        'advance_amount' => $advance,
        'delivery_fee' => $delivery,
        'balance_due' => $balance,
        'status' => 'advance_paid',
        'balance_status' => 'pending',
        'escrow_status' => 'advance_held',
        'reference_code' => 'TXN-DEMO-0005',
        'paid_at' => $dt(-1 * 86400),
        'created_at' => $dt(-1 * 86400),
    ]);
    $addEscrow($orderIds[5], $paymentIds[5], $buyer, $seller, 'advance', 'confirmed', $advance, 'TXN-DEMO-0005', 'Advance payment held in escrow.', null, $dt(-1 * 86400));

    /* Order 6: completed auction win for sold bike 48. */
    $b = 48;
    $amount = $auctionInfo[$b]['amount'];
    $seller = $bikeSeller[$b];
    $buyer = $auctionInfo[$b]['winner'];
    $rate = $rateBySeller[$seller] ?? 3.00;
    $commission = round($amount * $rate / 100, 2);
    $payout = round($amount - $commission, 2);
    $advance = max(2000.0, round($amount * 0.05, 2));
    $balance = round($amount - $advance, 2);
    $orderIds[6] = $createOrder([
        'order_number' => 'BB-' . date('Ymd', $now - 3 * 86400) . '-0006',
        'bike_id' => $bikeIds[$b],
        'buyer_id' => $buyer,
        'seller_id' => $seller,
        'amount' => $amount,
        'status' => 'completed',
        'source' => 'auction',
        'commission_rate' => $rate,
        'commission_amount' => $commission,
        'seller_payout' => $payout,
        'payout_status' => 'paid',
        'agreement_id' => $agreementBySeller[$seller] ?? null,
        'delivery_fee' => $delivery,
        'advance_amount' => $advance,
        'balance_due' => 0,
        'inspection_status' => 'accepted',
        'arrival_status' => 'arrived',
        'arrived_at' => $dt(-2 * 86400),
        'escrow_status' => 'released',
        'released_at' => $dt(-2 * 86400),
        'receipt_number' => 'BBRCPT-DEMO-0006',
        'refund_status' => 'not_required',
        'delivery_phone' => '+92 300 5550006',
        'delivery_address' => 'House 3, F-11',
        'delivery_city' => 'Islamabad',
        'balance_paid_at' => $dt(-2 * 86400),
        'winning_bid_id' => $auctionInfo[$b]['bid_id'],
        'created_at' => $dt(-3 * 86400),
        'updated_at' => $dt(-2 * 86400),
    ]);
    $paymentIds[6] = $createPayment([
        'order_id' => $orderIds[6],
        'amount' => $advance + $delivery,
        'advance_amount' => $advance,
        'delivery_fee' => $delivery,
        'balance_due' => 0,
        'status' => 'paid',
        'balance_status' => 'paid',
        'balance_method' => 'bank_transfer',
        'balance_reference' => 'BBAL-DEMO-0006',
        'balance_paid_at' => $dt(-2 * 86400),
        'escrow_status' => 'released',
        'receipt_number' => 'BBRCPT-DEMO-0006',
        'receipt_issued_at' => $dt(-2 * 86400),
        'released_at' => $dt(-2 * 86400),
        'refund_status' => 'not_required',
        'refunded_amount' => 0,
        'reference_code' => 'TXN-DEMO-0006',
        'paid_at' => $dt(-2 * 86400),
        'created_at' => $dt(-3 * 86400),
    ]);
    $addEscrow($orderIds[6], $paymentIds[6], $buyer, $seller, 'advance', 'confirmed', $advance, 'TXN-DEMO-0006', 'Advance payment held in escrow.', null, $dt(-3 * 86400));
    $addEscrow($orderIds[6], $paymentIds[6], $buyer, $seller, 'balance', 'confirmed', $balance, 'BBAL-DEMO-0006', 'Balance payment verified by admin.', $adminId, $dt(-2 * 86400));
    $addEscrow($orderIds[6], $paymentIds[6], $buyer, $seller, 'release', 'released', $payout, 'PAY-DEMO-0006', 'Seller payout released after commission deduction.', $adminId, $dt(-2 * 86400));

    /* Cart items. */
    $insertCart = $pdo->prepare('INSERT INTO bb_cart_items (user_id, bike_id, created_at) VALUES (:user_id, :bike_id, :created_at)');
    for ($i = 0; $i < 10; $i++) {
        $insertCart->execute([
            'user_id' => $buyerIds[$i],
            'bike_id' => $bikeIds[5 + $i],
            'created_at' => $dt(-($i + 1) * 86400),
        ]);
    }

    /* Delivery quotes. */
    $insertQuote = $pdo->prepare(
        "INSERT INTO bb_delivery_quotes
            (buyer_id, bike_id, seller_id, origin_city, destination_city, status, fee,
             carrier_name, pickup_location, quote_note, order_id, quoted_at, accepted_at, created_at, updated_at)
         VALUES
            (:buyer_id, :bike_id, :seller_id, :origin_city, :destination_city, :status, :fee,
             :carrier_name, :pickup_location, :quote_note, :order_id, :quoted_at, :accepted_at, :created_at, :updated_at)"
    );
    $quoteRows = [
        [$buyerIds[0], 1, $orderIds[1], 'paid', 1500.00, 'Daewoo Express Cargo', $dt(-12 * 86400), $dt(-12 * 86400)],
        [$buyerIds[3], 4, $orderIds[4], 'accepted', 1500.00, 'TCS Cargo', $dt(-3 * 86400), $dt(-3 * 86400)],
        [$auctionInfo[49]['winner'], 49, $orderIds[5], 'paid', 1500.00, 'NLC Cargo', $dt(-1 * 86400), $dt(-1 * 86400)],
        [$auctionInfo[48]['winner'], 48, $orderIds[6], 'paid', 1500.00, 'Daewoo Express Cargo', $dt(-3 * 86400), $dt(-3 * 86400)],
        [$buyerIds[4], 5, null, 'quoted', 2500.00, 'Leopards Cargo', $dt(-1 * 86400), null],
        [$buyerIds[5], 6, null, 'requested', null, null, null, null],
    ];
    foreach ($quoteRows as [$qBuyer, $bikeNo, $orderId, $qStatus, $fee, $carrier, $quotedAt, $acceptedAt]) {
        $insertQuote->execute([
            'buyer_id' => $qBuyer,
            'bike_id' => $bikeIds[$bikeNo],
            'seller_id' => $bikeSeller[$bikeNo],
            'origin_city' => $bikeCity[$bikeNo],
            'destination_city' => 'Lahore',
            'status' => $qStatus,
            'fee' => $fee,
            'carrier_name' => $carrier,
            'pickup_location' => $carrier !== null ? $carrier . ' Office, ' . $bikeCity[$bikeNo] : null,
            'quote_note' => $qStatus === 'requested' ? 'Buyer requested a delivery quote.' : 'Quote valid for 7 days.',
            'order_id' => $orderId,
            'quoted_at' => $quotedAt,
            'accepted_at' => $acceptedAt,
            'created_at' => $quotedAt ?? $dt(-1 * 86400),
            'updated_at' => $acceptedAt ?? $quotedAt ?? $dt(-1 * 86400),
        ]);
    }

    /* Feedback. */
    $insertFeedback = $pdo->prepare(
        'INSERT INTO bb_feedback (order_id, seller_id, reviewer_id, rating, comment, status, created_at)
         VALUES (:order_id, :seller_id, :reviewer_id, :rating, :comment, :status, :created_at)'
    );
    $insertFeedback->execute([
        'order_id' => $orderIds[1],
        'seller_id' => $bikeSeller[1],
        'reviewer_id' => $buyerIds[0],
        'rating' => 5,
        'comment' => 'Bike matched the listing exactly and the transfer paperwork was completed the same day.',
        'status' => 'visible',
        'created_at' => $dt(-10 * 86400),
    ]);
    $insertFeedback->execute([
        'order_id' => $orderIds[6],
        'seller_id' => $bikeSeller[48],
        'reviewer_id' => $auctionInfo[48]['winner'],
        'rating' => 5,
        'comment' => 'Auction handover was smooth and the documents were ready when promised.',
        'status' => 'visible',
        'created_at' => $dt(-1 * 86400),
    ]);
    $insertFeedback->execute([
        'order_id' => null,
        'seller_id' => $bikeSeller[5],
        'reviewer_id' => $buyerIds[9],
        'rating' => 4,
        'comment' => 'Good communication and the bike was clean. Delivery took one extra day.',
        'status' => 'visible',
        'created_at' => $dt(-6 * 86400),
    ]);
    $insertFeedback->execute([
        'order_id' => null,
        'seller_id' => $bikeSeller[6],
        'reviewer_id' => $buyerIds[10],
        'rating' => 2,
        'comment' => 'Seller kept changing the price and did not share the registration book.',
        'status' => 'flagged',
        'created_at' => $dt(-4 * 86400),
    ]);

    /* Reports. */
    $insertReport = $pdo->prepare(
        "INSERT INTO bb_reports
            (reporter_id, reported_user_id, bike_id, order_id, category, details, status, admin_note, handled_by, created_at, updated_at)
         VALUES
            (:reporter_id, :reported_user_id, :bike_id, NULL, :category, :details, :status, :admin_note, :handled_by, :created_at, :updated_at)"
    );
    $insertReport->execute([
        'reporter_id' => $buyerIds[6],
        'reported_user_id' => $bikeSeller[10],
        'bike_id' => $bikeIds[10],
        'category' => 'fake_listing',
        'details' => 'The same bike is listed with a different mileage and the seller asks for an advance payment before inspection.',
        'status' => 'open',
        'admin_note' => null,
        'handled_by' => null,
        'created_at' => $dt(-2 * 86400),
        'updated_at' => $dt(-2 * 86400),
    ]);
    $insertReport->execute([
        'reporter_id' => $buyerIds[7],
        'reported_user_id' => $bikeSeller[20],
        'bike_id' => $bikeIds[20],
        'category' => 'spam',
        'details' => 'Seller sent repeated promotional messages after I only asked one question.',
        'status' => 'reviewing',
        'admin_note' => 'Seller has been asked to stop unsolicited messages.',
        'handled_by' => $adminId,
        'created_at' => $dt(-5 * 86400),
        'updated_at' => $dt(-3 * 86400),
    ]);
    $insertReport->execute([
        'reporter_id' => $buyerIds[8],
        'reported_user_id' => $bikeSeller[30],
        'bike_id' => $bikeIds[30],
        'category' => 'other',
        'details' => 'Delivery was delayed, but the seller kept in touch and the bike was delivered.',
        'status' => 'resolved',
        'admin_note' => 'Resolved after the buyer confirmed delivery.',
        'handled_by' => $adminId,
        'created_at' => $dt(-9 * 86400),
        'updated_at' => $dt(-7 * 86400),
    ]);

    /* Notifications. */
    $insertNotification = $pdo->prepare(
        'INSERT INTO bb_notifications (user_id, title, message, type, link, is_read, created_by, created_at)
         VALUES (:user_id, :title, :message, :type, :link, :is_read, :created_by, :created_at)'
    );
    $notifications = [
        [$buyerIds[0], 'Order completed', 'Your order for ' . $bikeIds[1] . ' is complete. You can leave feedback for the seller.', 'success', 'orders.php', 0, null, $dt(-11 * 86400)],
        [$bikeSeller[1], 'New order received', 'You received an order for a motorcycle listing.', 'success', 'seller.php?tab=orders', 1, null, $dt(-12 * 86400)],
        [$bikeSeller[1], 'Buyer feedback received', 'A buyer rated you 5 stars for a completed sale.', 'info', 'seller.php?tab=feedback', 0, null, $dt(-10 * 86400)],
        [$buyerIds[1], 'Order cancelled', 'Your order was cancelled and the advance payment was refunded.', 'warning', 'orders.php', 0, null, $dt(-7 * 86400)],
        [$buyerIds[3], 'Order confirmed', 'Your order is confirmed. Please wait for the inspection and delivery update.', 'success', 'orders.php', 0, null, $dt(-3 * 86400)],
        [$auctionInfo[49]['winner'], 'You won an auction', 'You won the auction. Complete the handover from your orders page.', 'success', 'orders.php', 0, null, $dt(-1 * 86400)],
        [$auctionInfo[48]['winner'], 'Order completed', 'Your auction order is complete. Thank you for using Bike Bazaar.', 'success', 'orders.php', 0, null, $dt(-2 * 86400)],
        [$bikeSeller[5], 'Seller verification pending', 'Your seller verification is waiting for an admin review.', 'warning', 'seller-profile.php', 0, $adminId, $dt(-4 * 86400)],
        [$adminId, 'New report received', 'A new listing report needs review.', 'danger', 'admin.php?tab=reports', 0, null, $dt(-2 * 86400)],
        [$buyerIds[4], 'Delivery quote ready', 'A delivery quote is ready for your selected bike.', 'info', 'cart.php', 0, null, $dt(-1 * 86400)],
    ];
    foreach ($notifications as [$nUser, $nTitle, $nMessage, $nType, $nLink, $nRead, $nCreator, $nAt]) {
        $insertNotification->execute([
            'user_id' => $nUser,
            'title' => $nTitle,
            'message' => $nMessage,
            'type' => $nType,
            'link' => $nLink,
            'is_read' => $nRead,
            'created_by' => $nCreator,
            'created_at' => $nAt,
        ]);
    }

    /* Payouts. */
    $insertPayout = $pdo->prepare(
        "INSERT INTO bb_payouts
            (seller_id, order_id, amount, commission_amount, method, reference_code,
             bank_name, bank_account_title, bank_account_number, status, note, created_by, created_at, paid_at)
         VALUES
            (:seller_id, :order_id, :amount, :commission_amount, :method, :reference_code,
             :bank_name, :bank_account_title, :bank_account_number, :status, :note, :created_by, :created_at, :paid_at)"
    );
    $insertPayout->execute([
        'seller_id' => $bikeSeller[1],
        'order_id' => $orderIds[1],
        'amount' => round((float) $bikePrice[1] - round($bikePrice[1] * ($rateBySeller[$bikeSeller[1]] ?? 3.00) / 100, 2), 2),
        'commission_amount' => round($bikePrice[1] * ($rateBySeller[$bikeSeller[1]] ?? 3.00) / 100, 2),
        'method' => 'bank_transfer',
        'reference_code' => 'PAY-DEMO-0001',
        'bank_name' => 'Meezan Bank',
        'bank_account_title' => 'Bike Bazaar Seller',
        'bank_account_number' => 'PK-DEMO-PAYOUT-0001',
        'status' => 'paid',
        'note' => 'Payout for completed order.',
        'created_by' => $adminId,
        'created_at' => $dt(-8 * 86400),
        'paid_at' => $dt(-7 * 86400),
    ]);
    $insertPayout->execute([
        'seller_id' => $bikeSeller[48],
        'order_id' => $orderIds[6],
        'amount' => round($auctionInfo[48]['amount'] - round($auctionInfo[48]['amount'] * ($rateBySeller[$bikeSeller[48]] ?? 3.00) / 100, 2), 2),
        'commission_amount' => round($auctionInfo[48]['amount'] * ($rateBySeller[$bikeSeller[48]] ?? 3.00) / 100, 2),
        'method' => 'bank_transfer',
        'reference_code' => 'PAY-DEMO-0006',
        'bank_name' => 'HBL',
        'bank_account_title' => 'Bike Bazaar Seller',
        'bank_account_number' => 'PK-DEMO-PAYOUT-0006',
        'status' => 'paid',
        'note' => 'Auction payout released.',
        'created_by' => $adminId,
        'created_at' => $dt(-2 * 86400),
        'paid_at' => $dt(-2 * 86400),
    ]);
    $insertPayout->execute([
        'seller_id' => $bikeSeller[5],
        'order_id' => null,
        'amount' => 50000.00,
        'commission_amount' => 1500.00,
        'method' => 'jazzcash',
        'reference_code' => 'PAY-DEMO-0002',
        'bank_name' => null,
        'bank_account_title' => null,
        'bank_account_number' => null,
        'status' => 'pending',
        'note' => 'Waiting for admin approval.',
        'created_by' => $adminId,
        'created_at' => $dt(-1 * 86400),
        'paid_at' => null,
    ]);

    /* Admin activity. */
    $insertActivity = $pdo->prepare(
        'INSERT INTO bb_admin_activity (admin_id, action, target_type, target_id, details, created_at)
         VALUES (:admin_id, :action, :target_type, :target_id, :details, :created_at)'
    );
    $activities = [
        [$adminId, 'seller_verified', 'user', $sellerIds[0], 'Approved CNIC and business address.', $dt(-20 * 86400)],
        [$adminId, 'agreement_created', 'seller', $sellerIds[1], 'Created a standard seller agreement.', $dt(-15 * 86400)],
        [$adminId, 'payout_paid', 'seller', $bikeSeller[1], 'Recorded a seller bank payout.', $dt(-7 * 86400)],
        [$adminId, 'report_reviewed', 'report', null, 'Reviewed a seller report.', $dt(-3 * 86400)],
        [$adminIds[1] ?? $adminId, 'admin_login', 'admin', $adminId, 'Signed in to the admin panel.', $dt(-1 * 86400)],
    ];
    foreach ($activities as [$aAdmin, $aAction, $aType, $aTarget, $aDetails, $aAt]) {
        $insertActivity->execute([
            'admin_id' => $aAdmin,
            'action' => $aAction,
            'target_type' => $aType,
            'target_id' => $aTarget,
            'details' => $aDetails,
            'created_at' => $aAt,
        ]);
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Seeding failed: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo "Demo content created successfully.\n";
$tables = [
    'bb_users', 'bb_bikes', 'bb_bike_images', 'bb_bids', 'bb_cart_items',
    'bb_orders', 'bb_payments', 'bb_escrow_events', 'bb_delivery_quotes',
    'bb_seller_agreements', 'bb_notifications', 'bb_feedback', 'bb_reports',
    'bb_payouts', 'bb_admin_activity', 'bb_schema_meta',
];
foreach ($tables as $table) {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    echo str_pad($table, 24) . $count . "\n";
}
