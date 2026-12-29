<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_login();

$pdo = db();
$userId = (int) current_user_id();

$reportedUserId = (int) ($_GET['user_id'] ?? $_POST['reported_user_id'] ?? 0);
$bikeId = (int) ($_GET['bike_id'] ?? $_POST['bike_id'] ?? 0);
$orderId = (int) ($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
$returnTo = safe_local_path((string) ($_GET['return_to'] ?? $_POST['return_to'] ?? ''), 'index.php');

$reportedUser = null;
$bike = null;
$order = null;

if ($bikeId > 0) {
    $statement = $pdo->prepare(
        'SELECT b.*, u.full_name AS seller_name, u.email AS seller_email
         FROM bb_bikes b INNER JOIN bb_users u ON u.id = b.seller_id
         WHERE b.id = :id LIMIT 1'
    );
    $statement->execute(['id' => $bikeId]);
    $bike = $statement->fetch() ?: null;

    if ($bike) {
        $reportedUserId = (int) $bike['seller_id'];
    }
}

if ($orderId > 0) {
    $statement = $pdo->prepare(
        'SELECT o.*, b.title, seller.full_name AS seller_name, seller.email AS seller_email
         FROM bb_orders o
         INNER JOIN bb_bikes b ON b.id = o.bike_id
         INNER JOIN bb_users seller ON seller.id = o.seller_id
         WHERE o.id = :id AND (o.buyer_id = :buyer_id OR o.seller_id = :seller_id) LIMIT 1'
    );
    $statement->execute([
        'id'        => $orderId,
        'buyer_id'  => $userId,
        'seller_id' => $userId,
    ]);
    $order = $statement->fetch() ?: null;

    if ($order) {
        $bikeId = (int) $order['bike_id'];
        $reportedUserId = (int) $order['seller_id'];
    }
}

if ($reportedUserId > 0) {
    $statement = $pdo->prepare('SELECT * FROM bb_users WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $reportedUserId]);
    $reportedUser = $statement->fetch() ?: null;
}

if (!$reportedUser) {
    flash('Choose a seller, listing, or order to report.', 'error');
    redirect('index.php');
}

if ($reportedUserId === $userId) {
    flash('You cannot report your own account.', 'error');
    redirect($returnTo);
}

$categories = [
    'spam'         => 'Spam or misleading listing',
    'fraud'        => 'Fraud or scam',
    'abuse'        => 'Abusive behaviour',
    'fake_listing' => 'Fake listing',
    'non_delivery' => 'Bike not delivered',
    'other'        => 'Something else',
];

$form = [
    'category' => 'spam',
    'details'  => '',
];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $form['category'] = (string) ($_POST['category'] ?? 'spam');
    $form['details'] = trim((string) ($_POST['details'] ?? ''));

    if (!array_key_exists($form['category'], $categories)) {
        $error = 'Choose a valid report category.';
    } elseif (mb_strlen($form['details']) < 15 || mb_strlen($form['details']) > 3000 || !valid_multiline_text($form['details'], 3000)) {
        $error = 'Describe the problem in 15 to 3000 characters without control characters.';
    } else {
        try {
            $insert = $pdo->prepare(
                'INSERT INTO bb_reports (reporter_id, reported_user_id, bike_id, order_id, category, details, status)
                 VALUES (:reporter_id, :reported_user_id, :bike_id, :order_id, :category, :details, :status)'
            );
            $insert->execute([
                'reporter_id'      => $userId,
                'reported_user_id' => $reportedUserId,
                'bike_id'          => $bikeId > 0 ? $bikeId : null,
                'order_id'         => $orderId > 0 ? $orderId : null,
                'category'         => $form['category'],
                'details'          => $form['details'],
                'status'           => 'open',
            ]);

            notify_admins(
                'New marketplace report',
                'A new ' . $categories[$form['category']] . ' report was filed against '
                    . $reportedUser['full_name'] . '. Review it in the admin console.',
                'danger',
                'admin.php?tab=reports'
            );

            flash('Thanks. Your report was sent to the admin team for review.');
            redirect($returnTo);
        } catch (Throwable $exception) {
            error_log('Report creation failed: ' . $exception->getMessage());
            $error = 'Your report could not be submitted. Please try again.';
        }
    }
}

$pageTitle = 'Report a problem';
$pageDescription = 'Report a spam, fraud, or safety problem to Bike Bazaar.';

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell">
    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-lg-8 col-xl-7">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-4">
                    <div>
                        <span class="bb-eyebrow text-danger">SAFETY &amp; TRUST</span>
                        <h1 class="fw-bold mb-1">Report a problem</h1>
                        <p class="text-secondary mb-0">The admin team reviews every report. False reports can affect your account.</p>
                    </div>
                    <a class="btn btn-outline-dark" href="<?= e($returnTo) ?>">Go back</a>
                </div>

                <div class="card bb-card border-0">
                    <div class="card-body">
                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                        <?php endif; ?>

                        <div class="alert alert-light border">
                            <strong><i class="bi bi-person-exclamation me-1"></i>Reporting:</strong>
                            <?= e($reportedUser['full_name']) ?>
                            <span class="text-secondary">(<?= e($reportedUser['email']) ?>)</span>
                            <?php if ($bike): ?>
                                <div class="small mt-1">Listing: <a href="bike.php?id=<?= (int) $bike['id'] ?>"><?= e($bike['title']) ?></a></div>
                            <?php endif; ?>
                            <?php if ($order): ?>
                                <div class="small mt-1">Order: <?= e($order['order_number']) ?> · <?= e($order['title']) ?></div>
                            <?php endif; ?>
                        </div>

                        <form method="post" action="report.php" class="row g-3">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="reported_user_id" value="<?= (int) $reportedUserId ?>">
                            <input type="hidden" name="bike_id" value="<?= (int) $bikeId ?>">
                            <input type="hidden" name="order_id" value="<?= (int) $orderId ?>">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">

                            <div class="col-12">
                                <label class="form-label" for="category">What happened?</label>
                                <select class="form-select" id="category" name="category" required>
                                    <?php foreach ($categories as $value => $label): ?>
                                        <option value="<?= e($value) ?>" <?= $form['category'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="details">Details</label>
                                <textarea class="form-control" id="details" name="details" rows="6" minlength="15" maxlength="3000" required placeholder="Explain what happened, include dates and any payment or delivery details."><?= e($form['details']) ?></textarea>
                                <div class="form-text">Do not include bank passwords or card numbers.</div>
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <button class="btn btn-danger" type="submit"><i class="bi bi-flag me-1"></i>Send report</button>
                                <a class="btn btn-outline-secondary" href="<?= e($returnTo) ?>">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require VIEW_PATH . '/footer.php'; ?>
