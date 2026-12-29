<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$bikeId = filter_input(INPUT_POST, 'bike_id', FILTER_VALIDATE_INT);
$back = $bikeId ? 'bike.php?id=' . (int) $bikeId : 'index.php';

if (!is_logged_in()) {
    flash('Please log in to place a bid.', 'error');
    redirect('login.php?next=' . rawurlencode($back));
}

verify_csrf();

if (!$bikeId) {
    flash('Invalid bike selection.', 'error');
    redirect('index.php');
}

$rawAmount = trim((string) ($_POST['amount'] ?? ''));
$amount = filter_var($rawAmount, FILTER_VALIDATE_FLOAT);

if (
    preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $rawAmount) !== 1
    || $amount === false
    || $amount === null
    || !is_finite((float) $amount)
    || $amount <= 0
    || $amount > 9999999999.99
) {
    flash('Enter a valid bid amount with up to 2 decimal places.', 'error');
    redirect($back);
}

$amount = round((float) $amount, 2);
$userId = (int) current_user_id();
$pdo = db();

try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'SELECT *, TIMESTAMPDIFF(SECOND, NOW(), auction_ends_at) AS seconds_left
         FROM bb_bikes
         WHERE id = :id
         FOR UPDATE'
    );
    $statement->execute(['id' => (int) $bikeId]);
    $bike = $statement->fetch();

    if (!$bike) {
        throw new RuntimeException('That bike could not be found.');
    }

    if (!is_auction($bike)) {
        throw new RuntimeException('This listing is not an auction.');
    }

    if ($bike['status'] !== 'available') {
        throw new RuntimeException('This auction is no longer open.');
    }

    if ((int) $bike['seller_id'] === $userId) {
        throw new RuntimeException('You cannot bid on your own listing.');
    }

    $secondsLeft = (int) ($bike['seconds_left'] ?? 0);

    if ($secondsLeft <= 0 || empty($bike['auction_ends_at'])) {
        throw new RuntimeException('This auction has already ended.');
    }

    $minimum = auction_minimum_bid($bike);

    if ($amount < $minimum) {
        throw new RuntimeException(
            'Your bid is too low. The minimum next bid is ' . format_price($minimum) . '.'
        );
    }

    $previousBidder = $pdo->prepare(
        'SELECT user_id FROM bb_bids
         WHERE bike_id = :bike_id
         ORDER BY amount DESC, created_at ASC, id ASC
         LIMIT 1'
    );
    $previousBidder->execute(['bike_id' => (int) $bikeId]);
    $previousBidderId = (int) ($previousBidder->fetchColumn() ?: 0);

    $insert = $pdo->prepare(
        'INSERT INTO bb_bids (bike_id, user_id, amount, status)
         VALUES (:bike_id, :user_id, :amount, \'active\')'
    );
    $insert->execute([
        'bike_id' => (int) $bikeId,
        'user_id' => $userId,
        'amount'  => $amount,
    ]);

    $extended = $secondsLeft <= 120;

    $update = $pdo->prepare(
        'UPDATE bb_bikes
         SET current_bid = :amount,
             bid_count = bid_count + 1,
             auction_ends_at = CASE
                 WHEN :extend = 1 THEN DATE_ADD(auction_ends_at, INTERVAL 2 MINUTE)
                 ELSE auction_ends_at
             END
         WHERE id = :id'
    );
    $update->execute([
        'amount' => $amount,
        'extend' => $extended ? 1 : 0,
        'id'     => (int) $bikeId,
    ]);

    $pdo->commit();

    if ($previousBidderId > 0 && $previousBidderId !== $userId) {
        notify_user(
            $previousBidderId,
            'You have been outbid',
            'Another bidder is now leading “' . $bike['title'] . '” at ' . format_price($amount)
                . '. Place a higher bid before the auction ends.',
            'warning',
            'bike.php?id=' . (int) $bikeId
        );
    }

    flash(
        'Your bid of ' . format_price($amount) . ' was placed.'
        . ($extended ? ' The auction was extended by 2 minutes.' : '')
    );
} catch (RuntimeException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    flash($exception->getMessage(), 'error');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Bid placement failed: ' . $exception->getMessage());
    flash('Could not place your bid. Please try again.', 'error');
}

redirect($back);
