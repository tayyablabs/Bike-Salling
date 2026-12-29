<?php

declare(strict_types=1);

/**
 * City-to-city transport quotes for bikes collected by buyers at the carrier office.
 */

function delivery_city_key(string $city): string
{
    $city = preg_replace('/\s+/u', ' ', trim($city)) ?? trim($city);

    return mb_strtolower($city, 'UTF-8');
}

function delivery_quote_is_expired(array $quote): bool
{
    $quotedAt = strtotime((string) ($quote['quoted_at'] ?? ''));
    $validDays = max(1, min(30, (int) config('marketplace.delivery_quote_valid_days', 7)));

    return $quotedAt === false || $quotedAt < time() - ($validDays * 86400);
}

/**
 * @param list<array<string, mixed>> $items
 * @return array<int, array<string, mixed>>
 */
function delivery_quotes_for_cart(int $buyerId, array $items, bool $forUpdate = false): array
{
    $bikeIds = array_values(array_unique(array_map(
        static fn (array $item): int => (int) $item['id'],
        $items
    )));

    if ($bikeIds === []) {
        return [];
    }

    $placeholders = [];
    $parameters = ['buyer_id' => $buyerId];

    foreach ($bikeIds as $index => $bikeId) {
        $placeholder = 'bike_' . $index;
        $placeholders[] = ':' . $placeholder;
        $parameters[$placeholder] = $bikeId;
    }

    $sql = 'SELECT * FROM bb_delivery_quotes
            WHERE buyer_id = :buyer_id AND bike_id IN (' . implode(', ', $placeholders) . ')';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $statement = db()->prepare($sql);
    $statement->execute($parameters);
    $quotes = [];

    foreach ($statement->fetchAll() as $quote) {
        $quotes[(int) $quote['bike_id']] = $quote;
    }

    return $quotes;
}

/**
 * Create or refresh quote requests for every eligible bike in the cart.
 *
 * @param list<array<string, mixed>> $items
 */
function delivery_request_cart_quotes(int $buyerId, array $items, string $destinationCity): int
{
    $destinationCity = trim($destinationCity);
    if (mb_strlen($destinationCity) < 2 || mb_strlen($destinationCity) > 100) {
        throw new RuntimeException('Enter a valid destination city.');
    }

    $pdo = db();
    $created = 0;
    $pdo->beginTransaction();

    try {
        $find = $pdo->prepare(
            'SELECT * FROM bb_delivery_quotes
             WHERE buyer_id = :buyer_id AND bike_id = :bike_id
             LIMIT 1 FOR UPDATE'
        );
        $insert = $pdo->prepare(
            "INSERT INTO bb_delivery_quotes
                (buyer_id, bike_id, seller_id, origin_city, destination_city, status)
             VALUES (:buyer_id, :bike_id, :seller_id, :origin_city, :destination_city, 'requested')"
        );
        $refresh = $pdo->prepare(
            "UPDATE bb_delivery_quotes
             SET seller_id = :seller_id,
                 origin_city = :origin_city,
                 destination_city = :destination_city,
                 status = 'requested',
                 fee = NULL,
                 carrier_name = NULL,
                 pickup_location = NULL,
                 quote_note = NULL,
                 order_id = NULL,
                 quoted_at = NULL,
                 accepted_at = NULL
             WHERE id = :id"
        );

        foreach ($items as $item) {
            if (
                ($item['status'] ?? '') !== 'available'
                || ($item['listing_type'] ?? '') !== 'fixed'
                || (int) $item['seller_id'] === $buyerId
            ) {
                continue;
            }

            $bikeId = (int) $item['id'];
            $originCity = trim((string) ($item['city'] ?? ''));
            if ($originCity === '') {
                throw new RuntimeException('A seller city is missing for one of the bikes.');
            }

            $find->execute(['buyer_id' => $buyerId, 'bike_id' => $bikeId]);
            $existing = $find->fetch();

            if (!$existing) {
                $insert->execute([
                    'buyer_id'        => $buyerId,
                    'bike_id'         => $bikeId,
                    'seller_id'       => (int) $item['seller_id'],
                    'origin_city'     => $originCity,
                    'destination_city'=> $destinationCity,
                ]);
                $created++;
                continue;
            }

            if ($existing['status'] === 'paid') {
                continue;
            }

            $routeChanged = delivery_city_key((string) $existing['origin_city']) !== delivery_city_key($originCity)
                || delivery_city_key((string) $existing['destination_city']) !== delivery_city_key($destinationCity)
                || (in_array($existing['status'], ['quoted', 'accepted'], true) && delivery_quote_is_expired($existing));

            if ($routeChanged || $existing['status'] === 'cancelled') {
                $refresh->execute([
                    'seller_id'        => (int) $item['seller_id'],
                    'origin_city'      => $originCity,
                    'destination_city' => $destinationCity,
                    'id'               => (int) $existing['id'],
                ]);
                $created++;
            }
        }

        $pdo->commit();

        return $created;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}

/**
 * Return null until every cart bike has an accepted quote for this destination.
 *
 * @param list<array<string, mixed>> $items
 * @param array<int, array<string, mixed>> $quotes
 */
function delivery_quotes_total(array $items, array $quotes, string $destinationCity): ?float
{
    $total = 0.0;

    foreach ($items as $item) {
        $bikeId = (int) $item['id'];
        $quote = $quotes[$bikeId] ?? null;

        if (
            !is_array($quote)
            || $quote['status'] !== 'accepted'
            || delivery_city_key((string) $quote['origin_city']) !== delivery_city_key((string) $item['city'])
            || delivery_city_key((string) $quote['destination_city']) !== delivery_city_key($destinationCity)
            || delivery_quote_is_expired($quote)
        ) {
            return null;
        }

        $total += (float) $quote['fee'];
    }

    return round($total, 2);
}
