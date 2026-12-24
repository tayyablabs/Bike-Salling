<?php

declare(strict_types=1);

/**
 * Auction helpers and the settlement worker.
 *
 * Auctions are stored on the bike row (listing_type, starting_bid, current_bid,
 * bid_count, bid_increment, auction_ends_at). Individual bids live in
 * bb_bids. When an auction passes its end time, settle_expired_auctions()
 * creates the winning order and reserves the bike.
 */

function is_auction(array $bike): bool
{
    return ($bike['listing_type'] ?? 'fixed') === 'auction';
}

/**
 * The smallest amount the next bidder may submit.
 */
function auction_minimum_bid(array $bike): float
{
    $increment = max(1.0, (float) ($bike['bid_increment'] ?? 1));
    $current = $bike['current_bid'] ?? null;

    if ($current !== null && (float) $current > 0) {
        return (float) $current + $increment;
    }

    return (float) ($bike['starting_bid'] ?? $bike['price'] ?? 0);
}

/**
 * Whether an auction can still accept bids.
 */
function auction_is_live(array $bike): bool
{
    return is_auction($bike)
        && ($bike['status'] ?? '') === 'available'
        && !empty($bike['auction_ends_at'])
        && strtotime((string) $bike['auction_ends_at']) > time();
}

/**
 * Human-readable time remaining, for example "2 days, 4 hours".
 */
function time_remaining(?string $endsAt): string
{
    if ($endsAt === null || $endsAt === '') {
        return '—';
    }

    $seconds = strtotime($endsAt) - time();

    if ($seconds <= 0) {
        return 'Ended';
    }

    $days    = intdiv($seconds, 86400);
    $hours   = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);

    if ($days > 0) {
        return $days . ' day' . ($days === 1 ? '' : 's') . ', ' . $hours . ' hr';
    }

    if ($hours > 0) {
        return $hours . ' hr, ' . $minutes . ' min';
    }

    return max(1, $minutes) . ' min';
}

/**
 * Hide most of a bidder's name in public bid history.
 */
function mask_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

    if ($parts === []) {
        return 'Bidder';
    }

    $first = $parts[0];
    $last = count($parts) > 1 ? end($parts) : '';

    return $last === '' ? $first : $first . ' ' . mb_substr($last, 0, 1) . '.';
}

/**
 * Settle auctions whose end time has passed.
 *
 * Safe to call on normal page requests: a small lock file limits the worker to
 * once every 30 seconds so it cannot add meaningful overhead. Returns the
 * number of auctions settled during this call.
 */
function settle_expired_auctions(): int
{
    // A small lock file in the system temp directory limits the worker to once
    // every 30 seconds without requiring a writable project folder.
    $lockFile = sys_get_temp_dir() . '/bike_bazaar_auctions.lock';
    $lastRun = is_file($lockFile) ? (int) @filemtime($lockFile) : 0;

    if ($lastRun > 0 && (time() - $lastRun) < 30) {
        return 0;
    }

    @touch($lockFile);

    $pdo = db();
    $settled = 0;

    $expired = $pdo->query(
        "SELECT id
         FROM bb_bikes
         WHERE listing_type = 'auction'
           AND status = 'available'
           AND auction_ends_at IS NOT NULL
           AND auction_ends_at <= NOW()
         ORDER BY auction_ends_at ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    foreach ($expired as $bikeId) {
        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare(
                "SELECT *
                 FROM bb_bikes
                 WHERE id = :id
                   AND listing_type = 'auction'
                   AND status = 'available'
                   AND auction_ends_at <= NOW()
                 FOR UPDATE"
            );
            $lock->execute(['id' => (int) $bikeId]);
            $bike = $lock->fetch();

            if (!$bike) {
                $pdo->rollBack();
                continue;
            }

            $winnerStatement = $pdo->prepare(
                'SELECT id, user_id, amount
                 FROM bb_bids
                 WHERE bike_id = :bike_id
                 ORDER BY amount DESC, created_at ASC, id ASC
                 LIMIT 1'
            );
            $winnerStatement->execute(['bike_id' => (int) $bikeId]);
            $winningBid = $winnerStatement->fetch();

            if (!$winningBid) {
                $update = $pdo->prepare(
                    "UPDATE bb_bikes SET status = 'expired' WHERE id = :id"
                );
                $update->execute(['id' => (int) $bikeId]);
                $pdo->commit();
                $settled++;
                continue;
            }

            $orderNumber = 'BB-A-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $money = commission_context((int) $bike['seller_id'], (float) $winningBid['amount']);

            $order = $pdo->prepare(
                "INSERT INTO bb_orders
                    (order_number, bike_id, buyer_id, seller_id, amount, status, source,
                     commission_rate, commission_amount, seller_payout, agreement_id, winning_bid_id)
                 VALUES
                    (:order_number, :bike_id, :buyer_id, :seller_id, :amount, 'pending', 'auction',
                     :commission_rate, :commission_amount, :seller_payout, :agreement_id, :bid_id)"
            );
            $order->execute([
                'order_number'      => $orderNumber,
                'bike_id'           => (int) $bikeId,
                'buyer_id'          => (int) $winningBid['user_id'],
                'seller_id'         => (int) $bike['seller_id'],
                'amount'           => (float) $winningBid['amount'],
                'commission_rate'   => $money['rate'],
                'commission_amount' => $money['commission'],
                'seller_payout'     => $money['payout'],
                'agreement_id'      => $money['agreement_id'],
                'bid_id'            => (int) $winningBid['id'],
            ]);

            $orderId = (int) $pdo->lastInsertId();

            $payment = $pdo->prepare(
                "INSERT INTO bb_payments (order_id, method, amount, status)
                 VALUES (:order_id, 'cash_on_delivery', :amount, 'pending')"
            );
            $payment->execute([
                'order_id' => $orderId,
                'amount'   => (float) $winningBid['amount'],
            ]);

            $reserve = $pdo->prepare(
                "UPDATE bb_bikes
                 SET status = 'reserved', current_bid = :amount
                 WHERE id = :id"
            );
            $reserve->execute([
                'amount' => (float) $winningBid['amount'],
                'id'     => (int) $bikeId,
            ]);

            $markBids = $pdo->prepare(
                "UPDATE bb_bids
                 SET status = CASE WHEN id = :winner_id THEN 'won' ELSE 'lost' END
                 WHERE bike_id = :bike_id AND status = 'active'"
            );
            $markBids->execute([
                'winner_id' => (int) $winningBid['id'],
                'bike_id'   => (int) $bikeId,
            ]);

            $pdo->commit();

            notify_user(
                (int) $bike['seller_id'],
                'Auction won',
                'Your auction “' . $bike['title'] . '” was won for ' . format_price($winningBid['amount'])
                    . '. The order is awaiting confirmation.',
                'success',
                'seller.php?tab=orders'
            );
            notify_user(
                (int) $winningBid['user_id'],
                'You won an auction',
                'You won “' . $bike['title'] . '” for ' . format_price($winningBid['amount'])
                    . '. Complete the handover from your orders page.',
                'success',
                'orders.php'
            );

            $settled++;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Auction settlement failed for bike ' . (int) $bikeId . ': ' . $exception->getMessage());
        }
    }

    @touch($lockFile);

    return $settled;
}
