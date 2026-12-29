<?php

declare(strict_types=1);

/**
 * Marketplace business rules: seller agreements, commission, verification,
 * feedback, notifications, payouts, and the admin audit trail.
 */

function default_commission_rate(): float
{
    return max(0.0, min(50.0, (float) config('marketplace.commission_rate', 3.0)));
}

/**
 * The newest active agreement for a seller, or null when none is running.
 *
 * @return array<string, mixed>|null
 */
function active_seller_agreement(int $sellerId): ?array
{
    $statement = db()->prepare(
        "SELECT *
         FROM bb_seller_agreements
         WHERE seller_id = :seller_id
           AND status = 'active'
           AND (starts_at IS NULL OR starts_at <= CURDATE())
           AND (ends_at IS NULL OR ends_at >= CURDATE())
         ORDER BY created_at DESC, id DESC
         LIMIT 1"
    );
    $statement->execute(['seller_id' => $sellerId]);
    $agreement = $statement->fetch();

    return $agreement ?: null;
}

/**
 * Commission rate that applies to the seller's next order.
 */
function seller_commission_rate(int $sellerId): float
{
    $agreement = active_seller_agreement($sellerId);

    if ($agreement === null) {
        return default_commission_rate();
    }

    return max(0.0, min(50.0, (float) $agreement['commission_rate']));
}

/**
 * Commission context used when an order is created.
 *
 * @return array{rate: float, commission: float, payout: float, agreement_id: int|null}
 */
function commission_context(int $sellerId, float $amount): array
{
    $agreement = active_seller_agreement($sellerId);
    $rate = $agreement === null ? default_commission_rate() : (float) $agreement['commission_rate'];
    $rate = max(0.0, min(50.0, $rate));
    $commission = round($amount * ($rate / 100), 2);

    return [
        'rate'         => $rate,
        'commission'   => $commission,
        'payout'       => round($amount - $commission, 2),
        'agreement_id' => $agreement !== null ? (int) $agreement['id'] : null,
    ];
}

/**
 * Send one in-app notification.
 */
function notify_user(
    int $userId,
    string $title,
    string $message,
    string $type = 'info',
    ?string $link = null,
    ?int $createdBy = null
): void {
    if ($userId < 1) {
        return;
    }

    if (!in_array($type, ['info', 'success', 'warning', 'danger'], true)) {
        $type = 'info';
    }

    if ($link !== null) {
        $link = safe_local_path($link, '');
        $link = $link !== '' ? $link : null;
    }

    $statement = db()->prepare(
        'INSERT INTO bb_notifications (user_id, title, message, type, link, created_by)
         VALUES (:user_id, :title, :message, :type, :link, :created_by)'
    );
    $statement->execute([
        'user_id'    => $userId,
        'title'      => mb_substr($title, 0, 180),
        'message'    => $message,
        'type'       => $type,
        'link'       => $link,
        'created_by' => $createdBy,
    ]);
}

/**
 * Notify every administrator.
 */
function notify_admins(string $title, string $message, string $type = 'info', ?string $link = null): void
{
    $admins = db()->query("SELECT id FROM bb_users WHERE role = 'admin' AND status = 'active'")
        ->fetchAll(PDO::FETCH_COLUMN);

    foreach ($admins as $adminId) {
        notify_user((int) $adminId, $title, $message, $type, $link);
    }
}

/**
 * Send a broadcast to one or more roles. Returns the number of recipients.
 */
function notify_audience(string $audience, string $title, string $message, string $type = 'info'): int
{
    $where = match ($audience) {
        'sellers' => "role IN ('seller', 'both') AND status = 'active'",
        'buyers'  => "role IN ('buyer', 'both') AND status = 'active'",
        'verified_sellers' => "role IN ('seller', 'both') AND status = 'active' AND verification_status = 'verified'",
        'pending_sellers' => "role IN ('seller', 'both') AND status = 'active' AND verification_status = 'pending'",
        default   => "status = 'active'",
    };

    $users = db()->query('SELECT id FROM bb_users WHERE ' . $where)->fetchAll(PDO::FETCH_COLUMN);

    foreach ($users as $userId) {
        notify_user((int) $userId, $title, $message, $type);
    }

    return count($users);
}

function cart_item_count(int $userId): int
{
    $statement = db()->prepare('SELECT COUNT(*) FROM bb_cart_items WHERE user_id = :user_id');
    $statement->execute(['user_id' => $userId]);

    return (int) $statement->fetchColumn();
}

function unread_notification_count(int $userId): int
{
    $statement = db()->prepare(
        'SELECT COUNT(*) FROM bb_notifications WHERE user_id = :user_id AND is_read = 0'
    );
    $statement->execute(['user_id' => $userId]);

    return (int) $statement->fetchColumn();
}

function mark_notification_read(int $notificationId, int $userId): bool
{
    $statement = db()->prepare(
        'UPDATE bb_notifications SET is_read = 1
         WHERE id = :id AND user_id = :user_id'
    );
    $statement->execute([
        'id'      => $notificationId,
        'user_id' => $userId,
    ]);

    return $statement->rowCount() > 0;
}

function mark_all_notifications_read(int $userId): int
{
    $statement = db()->prepare(
        'UPDATE bb_notifications SET is_read = 1 WHERE user_id = :user_id AND is_read = 0'
    );
    $statement->execute(['user_id' => $userId]);

    return $statement->rowCount();
}

/**
 * Average visible rating and number of reviews for a seller.
 *
 * @return array{average: float, count: int}
 */
function seller_rating(int $sellerId): array
{
    $statement = db()->prepare(
        "SELECT COALESCE(AVG(rating), 0) AS average, COUNT(*) AS review_count
         FROM bb_feedback
         WHERE seller_id = :seller_id AND status = 'visible'"
    );
    $statement->execute(['seller_id' => $sellerId]);
    $row = $statement->fetch() ?: ['average' => 0, 'review_count' => 0];

    return [
        'average' => round((float) $row['average'], 2),
        'count'   => (int) $row['review_count'],
    ];
}

/**
 * Build the ordered gallery image list for a bike.
 *
 * Real uploaded images are used first. When a listing has only its cover photo,
 * sample placeholder photos are appended until real gallery photos are added.
 *
 * @return list<array{path: string, sample: bool}>
 */
function bike_gallery_images_for(int $bikeId, ?string $primaryPath, bool $includeSampleFallback = true): array
{
    $images = [];
    $seen = [];
    $primaryPath = trim((string) $primaryPath);

    if ($primaryPath !== '' && bike_gallery_path_exists($primaryPath)) {
        $images[] = [
            'path'   => $primaryPath,
            'sample' => str_starts_with($primaryPath, 'bikes/50_pakistani_bikes/'),
        ];
        $seen[$primaryPath] = true;
    }

    try {
        $statement = db()->prepare(
            'SELECT image_path, is_placeholder
             FROM bb_bike_images
             WHERE bike_id = :bike_id
             ORDER BY sort_order, id'
        );
        $statement->execute(['bike_id' => $bikeId]);

        foreach ($statement->fetchAll() as $row) {
            $path = trim((string) $row['image_path']);
            if ($path === '' || isset($seen[$path]) || !bike_gallery_path_exists($path)) {
                continue;
            }

            $images[] = [
                'path'   => $path,
                'sample' => (bool) $row['is_placeholder']
                    || str_starts_with($path, 'bikes/50_pakistani_bikes/'),
            ];
            $seen[$path] = true;
        }
    } catch (Throwable $exception) {
        error_log('Bike gallery lookup failed: ' . $exception->getMessage());
    }

    if ($includeSampleFallback && count($images) < 2) {
        $samplePaths = glob(PUBLIC_PATH . '/bikes/50_pakistani_bikes/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
        shuffle($samplePaths);

        foreach ($samplePaths as $sampleFile) {
            $relative = 'bikes/50_pakistani_bikes/' . basename($sampleFile);
            if (isset($seen[$relative])) {
                continue;
            }

            $images[] = ['path' => $relative, 'sample' => true];
            $seen[$relative] = true;

            if (count($images) >= 4) {
                break;
            }
        }
    }

    return $images;
}

/**
 * Confirm a stored bike image path resolves to a real local image file.
 */
function bike_gallery_path_exists(string $path): bool
{
    $path = trim($path);
    if (
        $path === ''
        || str_contains($path, '..')
        || str_starts_with($path, '/')
        || preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)
    ) {
        return false;
    }

    if (!preg_match('#^(?:assets/images|bikes)/[A-Za-z0-9._/-]+$#', $path)
        && !preg_match('#^uploads/[A-Za-z0-9._/-]+$#', $path)) {
        return false;
    }

    $filePath = str_starts_with($path, 'uploads/')
        ? PUBLIC_PATH . '/bikes/' . $path
        : PUBLIC_PATH . '/' . $path;

    return is_file($filePath);
}

/**
 * Seller money summary. Commission is counted for every non-cancelled order;
 * net earnings and paid-out amounts are based on completed orders and payouts.
 *
 * @return array{gross: float, commission: float, net: float, paid_out: float, pending: float, completed_orders: int, open_orders: int}
 */
function seller_financials(int $sellerId): array
{
    $statement = db()->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN o.status <> 'cancelled' THEN o.amount ELSE 0 END), 0) AS gross,
            COALESCE(SUM(CASE WHEN o.status <> 'cancelled' THEN o.commission_amount ELSE 0 END), 0) AS commission,
            COALESCE(SUM(CASE WHEN o.status = 'completed' THEN o.seller_payout ELSE 0 END), 0) AS net,
            COALESCE(SUM(CASE WHEN o.status IN ('pending', 'confirmed') THEN 1 ELSE 0 END), 0) AS open_orders,
            COALESCE(SUM(CASE WHEN o.status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_orders
         FROM bb_orders o
         WHERE o.seller_id = :seller_id"
    );
    $statement->execute(['seller_id' => $sellerId]);
    $row = $statement->fetch() ?: [];

    $payout = db()->prepare(
        "SELECT COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) AS paid,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending
         FROM bb_payouts
         WHERE seller_id = :seller_id"
    );
    $payout->execute(['seller_id' => $sellerId]);
    $payoutRow = $payout->fetch() ?: ['paid' => 0, 'pending' => 0];

    $net = (float) ($row['net'] ?? 0);
    $paidOut = (float) ($payoutRow['paid'] ?? 0);

    return [
        'gross'            => (float) ($row['gross'] ?? 0),
        'commission'       => (float) ($row['commission'] ?? 0),
        'net'              => $net,
        'paid_out'         => $paidOut,
        'pending'          => max(0.0, round($net - $paidOut, 2)),
        'completed_orders' => (int) ($row['completed_orders'] ?? 0),
        'open_orders'      => (int) ($row['open_orders'] ?? 0),
    ];
}

/**
 * Platform-wide money summary.
 *
 * @return array<string, float|int>
 */
function platform_financials(): array
{
    $statement = db()->query(
        "SELECT
            COUNT(*) AS total_orders,
            COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN amount ELSE 0 END), 0) AS gross_sales,
            COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN commission_amount ELSE 0 END), 0) AS commission_total,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN commission_amount ELSE 0 END), 0) AS commission_earned,
            COALESCE(SUM(CASE WHEN status IN ('pending', 'confirmed') THEN commission_amount ELSE 0 END), 0) AS commission_open,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN seller_payout ELSE 0 END), 0) AS seller_net
         FROM bb_orders"
    );
    $orders = $statement->fetch() ?: [];

    $payouts = db()->query(
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending
         FROM bb_payouts"
    )->fetch() ?: [];

    $members = db()->query(
        "SELECT
            COUNT(*) AS total_users,
            SUM(role IN ('seller', 'both')) AS sellers,
            SUM(role IN ('buyer', 'both')) AS buyers,
            SUM(role IN ('seller', 'both') AND verification_status = 'verified') AS verified_sellers,
            SUM(role IN ('seller', 'both') AND verification_status = 'pending') AS pending_sellers,
            SUM(status = 'suspended') AS suspended_users,
            SUM(trust_status IN ('reported', 'blocked')) AS flagged_users
         FROM bb_users"
    )->fetch() ?: [];

    $listings = db()->query(
        "SELECT
            COUNT(*) AS total_listings,
            SUM(status = 'available') AS active_listings,
            SUM(status = 'paused') AS paused_listings,
            SUM(status = 'sold') AS sold_listings
         FROM bb_bikes"
    )->fetch() ?: [];

    $reports = db()->query(
        "SELECT
            COUNT(*) AS total_reports,
            SUM(status IN ('open', 'reviewing')) AS open_reports,
            SUM(status = 'police_reported') AS police_reports
         FROM bb_reports"
    )->fetch() ?: [];

    return array_merge($orders, $payouts, $members, $listings, $reports);
}

/**
 * Record an administrator action for the audit trail.
 */
function log_admin_activity(
    int $adminId,
    string $action,
    ?string $targetType = null,
    ?int $targetId = null,
    string $details = ''
): void {
    $statement = db()->prepare(
        'INSERT INTO bb_admin_activity (admin_id, action, target_type, target_id, details)
         VALUES (:admin_id, :action, :target_type, :target_id, :details)'
    );
    $statement->execute([
        'admin_id'    => $adminId,
        'action'      => mb_substr($action, 0, 80),
        'target_type' => $targetType,
        'target_id'   => $targetId,
        'details'     => $details,
    ]);
}

/**
 * Human-readable verification label.
 */
function verification_label(?string $status): string
{
    return match ((string) $status) {
        'verified' => 'Verified',
        'pending'  => 'Pending review',
        'rejected' => 'Rejected',
        default    => 'Not verified',
    };
}

/**
 * Best-seller flag used by the admin leaderboard.
 */
function seller_is_best(array $seller): bool
{
    return (float) ($seller['rating_avg'] ?? 0) >= 4.5
        && (int) ($seller['rating_count'] ?? 0) >= 2
        && (int) ($seller['completed_orders'] ?? 0) >= 1;
}

/**
 * Whether a seller has unresolved spam/fraud reports.
 */
function seller_is_flagged(array $seller): bool
{
    return (int) ($seller['open_reports'] ?? 0) > 0
        || (string) ($seller['trust_status'] ?? 'normal') !== 'normal';
}
