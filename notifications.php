<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_login();

$pdo = db();
$userId = (int) current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'read') {
        $notificationId = (int) ($_POST['notification_id'] ?? 0);
        if (mark_notification_read($notificationId, $userId)) {
            flash('Notification marked as read.');
        }
    } elseif ($action === 'read_all') {
        $count = mark_all_notifications_read($userId);
        flash($count > 0 ? $count . ' notification(s) marked as read.' : 'Nothing left to read.');
    }

    redirect('notifications.php');
}

$statement = $pdo->prepare(
    'SELECT * FROM bb_notifications WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 100'
);
$statement->execute(['user_id' => $userId]);
$notifications = $statement->fetchAll();

$pageTitle = 'Notifications';
$pageDescription = 'Your latest alerts from Bike Bazaar.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell">
    <div class="container py-4">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
            <div>
                <span class="bb-eyebrow text-danger">INBOX</span>
                <h1 class="fw-bold mb-1">Notifications</h1>
                <p class="text-secondary mb-0">Orders, bids, verification, reports, and seller updates.</p>
            </div>
            <div class="d-flex gap-2">
                <form method="post" action="notifications.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="read_all">
                    <button class="btn btn-outline-dark" type="submit"><i class="bi bi-check2-all me-1"></i>Mark all read</button>
                </form>
                <a class="btn btn-outline-dark" href="<?= is_seller() ? 'seller.php' : (is_admin() ? 'admin.php' : 'index.php') ?>">Back to dashboard</a>
            </div>
        </div>

        <?php if (!$notifications): ?>
            <div class="card bb-card border-0 text-center py-5">
                <div class="card-body">
                    <i class="bi bi-bell text-secondary" style="font-size: 2.5rem;"></i>
                    <h3 class="mt-3">All caught up</h3>
                    <p class="text-secondary mb-0">You have no notifications right now.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($notifications as $notification): ?>
                    <article class="card bb-card border-0 <?= $notification['is_read'] ? '' : 'border-start border-3 border-danger' ?>">
                        <div class="card-body d-flex flex-column flex-lg-row align-items-lg-center gap-3">
                            <div class="bb-avatar bb-avatar-sm flex-shrink-0 text-bg-<?= e(status_badge_class($notification['type'])) ?>">
                                <i class="bi bi-bell"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
                                    <div>
                                        <h5 class="mb-1"><?= e($notification['title']) ?></h5>
                                        <p class="mb-2 mb-md-0 text-secondary"><?= nl2br(e($notification['message'])) ?></p>
                                    </div>
                                    <div class="text-secondary small text-nowrap"><?= e(format_datetime($notification['created_at'])) ?></div>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                                    <?= status_badge($notification['type'], humanize($notification['type'])) ?>
                                    <?php if (!$notification['is_read']): ?>
                                        <?= status_badge('pending', 'Unread') ?>
                                    <?php endif; ?>
                                    <?php $notificationLink = safe_local_path((string) ($notification['link'] ?? ''), ''); ?>
                                    <?php if ($notificationLink !== ''): ?>
                                        <a class="btn btn-sm btn-outline-dark" href="<?= e($notificationLink) ?>">Open</a>
                                    <?php endif; ?>
                                    <?php if (!$notification['is_read']): ?>
                                        <form method="post" action="notifications.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="read">
                                            <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Mark read</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require VIEW_PATH . '/footer.php'; ?>
