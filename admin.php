<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

require_admin();
settle_expired_auctions();

$pdo = db();
$adminId = (int) current_user_id();
$tab = (string) ($_GET['tab'] ?? 'overview');
$allowedTabs = ['overview', 'sellers', 'buyers', 'listings', 'orders', 'delivery_quotes', 'agreements', 'payouts', 'reports', 'feedback', 'notifications', 'activity'];

if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'overview';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string) ($_POST['action'] ?? '');
    $returnTab = (string) ($_POST['return_tab'] ?? $tab);

    if (!in_array($returnTab, $allowedTabs, true)) {
        $returnTab = 'overview';
    }

    try {
        if ($action === 'user_status') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');

            if ($targetId === $adminId) {
                throw new RuntimeException('You cannot change your own account status.');
            }

            if ($targetId < 1 || !in_array($status, ['active', 'suspended'], true)) {
                throw new RuntimeException('Choose a valid member and account status.');
            }

            $statement = $pdo->prepare('SELECT full_name, role FROM bb_users WHERE id = :id LIMIT 1');
            $statement->execute(['id' => $targetId]);
            $target = $statement->fetch();

            if (!$target) {
                throw new RuntimeException('That member could not be found.');
            }

            $update = $pdo->prepare('UPDATE bb_users SET status = :status WHERE id = :id');
            $update->execute([
                'status' => $status,
                'id'     => $targetId,
            ]);

            log_admin_activity($adminId, 'user_status', 'user', $targetId, $target['full_name'] . ' → ' . $status);
            notify_user(
                $targetId,
                $status === 'suspended' ? 'Account suspended' : 'Account reactivated',
                $status === 'suspended'
                    ? 'Your account was suspended by the admin team. Contact support if you believe this is a mistake.'
                    : 'Your account is active again. You can use the marketplace normally.',
                $status === 'suspended' ? 'danger' : 'success'
            );
            flash($target['full_name'] . ' is now ' . $status . '.');
        } elseif ($action === 'user_verification') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $verification = (string) ($_POST['verification_status'] ?? '');
            $note = trim((string) ($_POST['verification_note'] ?? ''));

            if ($targetId < 1 || !in_array($verification, ['unverified', 'pending', 'verified', 'rejected'], true)) {
                throw new RuntimeException('Choose a valid seller and verification status.');
            }

            if (!valid_multiline_text($note, 500)) {
                throw new RuntimeException('The verification note must be 500 characters or fewer without control characters.');
            }

            $statement = $pdo->prepare("SELECT full_name FROM bb_users WHERE id = :id AND role IN ('seller', 'both') LIMIT 1");
            $statement->execute(['id' => $targetId]);
            $name = $statement->fetchColumn();

            if ($name === false) {
                throw new RuntimeException('That seller could not be found.');
            }

            $update = $pdo->prepare(
                'UPDATE bb_users
                 SET verification_status = :verification,
                     verified_at = :verified_at,
                     verification_note = :note
                 WHERE id = :id'
            );
            $update->execute([
                'verification' => $verification,
                'verified_at'  => $verification === 'verified' ? date('Y-m-d H:i:s') : null,
                'note'         => $note !== '' ? $note : null,
                'id'           => $targetId,
            ]);

            log_admin_activity($adminId, 'seller_verification', 'user', $targetId, $name . ' → ' . $verification);
            notify_user(
                $targetId,
                $verification === 'verified' ? 'Seller account verified' : 'Verification status updated',
                $verification === 'verified'
                    ? 'Congratulations, your seller account is verified. Buyers will now see your verified badge.'
                    : 'Your seller verification status is now ' . verification_label($verification) . '.'
                        . ($note !== '' ? ' Admin note: ' . $note : ''),
                $verification === 'verified' ? 'success' : ($verification === 'rejected' ? 'warning' : 'info'),
                'seller.php?tab=profile'
            );
            flash($name . ' verification set to ' . verification_label($verification) . '.');
        } elseif ($action === 'user_trust') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $trust = (string) ($_POST['trust_status'] ?? '');

            if ($targetId < 1 || !in_array($trust, ['normal', 'watchlist', 'reported', 'blocked'], true)) {
                throw new RuntimeException('Choose a valid trust status.');
            }

            $statement = $pdo->prepare('SELECT full_name FROM bb_users WHERE id = :id LIMIT 1');
            $statement->execute(['id' => $targetId]);
            $name = $statement->fetchColumn();

            if ($name === false) {
                throw new RuntimeException('That member could not be found.');
            }

            $update = $pdo->prepare('UPDATE bb_users SET trust_status = :trust WHERE id = :id');
            $update->execute([
                'trust' => $trust,
                'id'    => $targetId,
            ]);

            log_admin_activity($adminId, 'member_trust', 'user', $targetId, $name . ' → ' . $trust);

            if (in_array($trust, ['watchlist', 'reported', 'blocked'], true)) {
                notify_user(
                    $targetId,
                    'Account trust status updated',
                    'Your account trust status is now ' . humanize($trust) . '. Contact support if you need help.',
                    $trust === 'blocked' ? 'danger' : 'warning'
                );
            }

            flash($name . ' trust status set to ' . humanize($trust) . '.');
        } elseif ($action === 'listing_status') {
            $listingId = (int) ($_POST['listing_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');

            if ($listingId < 1 || !in_array($status, ['available', 'paused', 'sold', 'expired'], true)) {
                throw new RuntimeException('Choose a valid listing and status.');
            }

            $statement = $pdo->prepare(
                'SELECT b.title, b.seller_id, u.full_name AS seller_name
                 FROM bb_bikes b INNER JOIN bb_users u ON u.id = b.seller_id
                 WHERE b.id = :id LIMIT 1'
            );
            $statement->execute(['id' => $listingId]);
            $listing = $statement->fetch();

            if (!$listing) {
                throw new RuntimeException('That listing could not be found.');
            }

            $update = $pdo->prepare('UPDATE bb_bikes SET status = :status WHERE id = :id');
            $update->execute([
                'status' => $status,
                'id'     => $listingId,
            ]);

            log_admin_activity($adminId, 'listing_status', 'listing', $listingId, $listing['title'] . ' → ' . $status);
            notify_user(
                (int) $listing['seller_id'],
                'Listing status updated',
                'Your listing “' . $listing['title'] . '” is now ' . humanize($status) . '.',
                $status === 'available' ? 'success' : 'info',
                'seller.php?tab=listings'
            );
            flash('Listing “' . $listing['title'] . '” is now ' . humanize($status) . '.');
        } elseif ($action === 'order_update') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $orderStatus = (string) ($_POST['order_status'] ?? '');
            $paymentStatus = (string) ($_POST['payment_status'] ?? '');
            $payoutStatus = (string) ($_POST['payout_status'] ?? 'pending');
            $inspectionStatus = (string) ($_POST['inspection_status'] ?? 'pending');
            $refundStatus = (string) ($_POST['refund_status'] ?? 'not_required');

            if (
                $orderId < 1
                || !in_array($orderStatus, ['pending', 'confirmed', 'completed', 'cancelled'], true)
                || !in_array($paymentStatus, ['pending', 'advance_paid', 'paid', 'refund_pending', 'refunded'], true)
                || !in_array($payoutStatus, ['pending', 'paid'], true)
                || !in_array($inspectionStatus, ['pending', 'accepted', 'rejected'], true)
                || !in_array($refundStatus, ['not_required', 'pending', 'processing', 'refunded'], true)
            ) {
                throw new RuntimeException('Choose valid order, payment, payout, inspection, and refund statuses.');
            }

            if ($refundStatus === 'refunded') {
                $paymentStatus = 'refunded';
                $inspectionStatus = 'rejected';
            }

            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'SELECT o.*, b.title, p.method AS payment_method, p.paid_at AS payment_paid_at,
                        p.balance_status AS payment_balance_status, p.escrow_status AS payment_escrow_status
                 FROM bb_orders o
                 INNER JOIN bb_bikes b ON b.id = o.bike_id
                 LEFT JOIN bb_payments p ON p.order_id = o.id
                 WHERE o.id = :id FOR UPDATE'
            );
            $statement->execute(['id' => $orderId]);
            $order = $statement->fetch();

            if (!$order) {
                throw new RuntimeException('That order could not be found.');
            }

            $currentEscrow = (string) ($order['escrow_status'] ?? 'pending');
            $currentBalanceStatus = (string) ($order['payment_balance_status'] ?? 'pending');

            if ($currentEscrow === 'released' && $orderStatus !== 'completed') {
                throw new RuntimeException('An escrow order that has been released to the seller cannot be reopened or cancelled.');
            }

            if ($orderStatus === 'completed' && $currentEscrow !== 'released') {
                throw new RuntimeException('Use the escrow release action to pay the seller and complete this order.');
            }

            if ($currentEscrow === 'released') {
                if ($refundStatus !== 'not_required') {
                    throw new RuntimeException('A released escrow order cannot be changed to a refund status from manual controls.');
                }

                if ($inspectionStatus !== 'accepted') {
                    throw new RuntimeException('A released escrow order must keep the inspection accepted.');
                }

                if ($paymentStatus !== 'paid') {
                    throw new RuntimeException('A released escrow order must keep its payment marked as paid.');
                }
            }

            if ($orderStatus === 'completed' && $paymentStatus !== 'paid') {
                throw new RuntimeException('A completed order must have its payment marked as paid.');
            }

            if ($orderStatus === 'cancelled' && $paymentStatus === 'paid') {
                throw new RuntimeException('A cancelled order cannot be marked as paid; record the refund status instead.');
            }

            if ($payoutStatus === 'paid' && $orderStatus !== 'completed') {
                throw new RuntimeException('Only a completed order can be marked as payout paid.');
            }

            if (
                $paymentStatus === 'paid'
                && $currentEscrow !== 'released'
                && $currentBalanceStatus !== 'paid'
            ) {
                throw new RuntimeException('Verify the buyer balance payment through escrow before marking the full payment as paid.');
            }

            $commission = [
                'rate'       => (float) $order['commission_rate'],
                'commission' => (float) $order['commission_amount'],
                'payout'     => (float) $order['seller_payout'],
            ];

            if ((float) $order['commission_amount'] <= 0) {
                $money = commission_context((int) $order['seller_id'], (float) $order['amount']);
                $commission = [
                    'rate'       => $money['rate'],
                    'commission' => $money['commission'],
                    'payout'     => $money['payout'],
                ];
            }

            $newEscrowStatus = $currentEscrow;

            if ($refundStatus === 'refunded') {
                $newEscrowStatus = 'refunded';
            } elseif ($orderStatus === 'cancelled') {
                $newEscrowStatus = in_array($refundStatus, ['pending', 'processing'], true)
                    ? 'refund_pending'
                    : $currentEscrow;
            } elseif (
                in_array($paymentStatus, ['advance_paid', 'paid'], true)
                && $currentEscrow === 'pending'
            ) {
                $newEscrowStatus = 'advance_held';
            }

            $updateOrder = $pdo->prepare(
                'UPDATE bb_orders
                 SET status = :status,
                     commission_rate = :commission_rate,
                     commission_amount = :commission_amount,
                     seller_payout = :seller_payout,
                     payout_status = :payout_status,
                     inspection_status = :inspection_status,
                     refund_status = :refund_status,
                     escrow_status = :escrow_status,
                     refund_due_at = CASE WHEN :refund_status_due = \'pending\' AND refund_due_at IS NULL THEN DATE_ADD(NOW(), INTERVAL ' . payment_refund_days() . ' DAY) ELSE refund_due_at END
                 WHERE id = :id'
            );
            $updateOrder->execute([
                'status'            => $orderStatus,
                'commission_rate'   => $commission['rate'],
                'commission_amount' => $commission['commission'],
                'seller_payout'     => $commission['payout'],
                'payout_status'     => $payoutStatus,
                'inspection_status' => $inspectionStatus,
                'refund_status'     => $refundStatus,
                'escrow_status'     => $newEscrowStatus,
                'refund_status_due' => $refundStatus,
                'id'                => $orderId,
            ]);

            $bikeStatus = match ($orderStatus) {
                'completed' => 'sold',
                'cancelled' => $order['source'] === 'auction' ? 'expired' : 'available',
                default     => 'reserved',
            };

            $updateBike = $pdo->prepare('UPDATE bb_bikes SET status = :status WHERE id = :id');
            $updateBike->execute([
                'status' => $bikeStatus,
                'id'     => (int) $order['bike_id'],
            ]);

            $refundAmount = 0.0;
            $refundedAt = null;
            $onlineAmount = (float) $order['advance_amount'] + (float) $order['delivery_fee'];

            if ($onlineAmount <= 0) {
                $onlineAmount = (float) $order['amount'];
            }

            if ($refundStatus === 'refunded') {
                $refundAmount = round((float) $order['advance_amount'], 2);
                $refundedAt = date('Y-m-d H:i:s');
            }

            $paymentEscrowStatus = $newEscrowStatus;
            $paymentBalanceStatus = $refundStatus === 'refunded'
                ? 'refunded'
                : $currentBalanceStatus;

            $payment = $pdo->prepare(
                "INSERT INTO bb_payments
                    (order_id, method, payment_option, amount, advance_amount, delivery_fee,
                     balance_due, status, gateway, gateway_reference, escrow_status, balance_status,
                     refund_status, refund_due_at, refunded_amount, refunded_at, paid_at)
                 VALUES
                    (:order_id, :method, :payment_option, :amount, :advance_amount, :delivery_fee,
                     :balance_due, :status, :gateway, :gateway_reference, :escrow_status, :balance_status,
                     :refund_status, :refund_due_at, :refunded_amount, :refunded_at, :paid_at)
                 ON DUPLICATE KEY UPDATE
                     status = VALUES(status),
                     escrow_status = VALUES(escrow_status),
                     balance_status = VALUES(balance_status),
                     refund_status = VALUES(refund_status),
                     refund_due_at = VALUES(refund_due_at),
                     refunded_amount = VALUES(refunded_amount),
                     refunded_at = VALUES(refunded_at),
                     paid_at = VALUES(paid_at)"
            );
            $payment->execute([
                'order_id'         => $orderId,
                'method'           => (string) ($order['payment_method'] ?: 'bank_transfer'),
                'payment_option'   => (string) ($order['payment_option'] ?: 'bank_transfer'),
                'amount'           => $onlineAmount,
                'advance_amount'   => (float) $order['advance_amount'],
                'delivery_fee'     => (float) $order['delivery_fee'],
                'balance_due'      => (float) $order['balance_due'],
                'status'           => $paymentStatus,
                'gateway'          => 'manual_admin',
                'gateway_reference'=> 'ADMIN-' . $order['order_number'],
                'escrow_status'    => $paymentEscrowStatus,
                'balance_status'   => $paymentBalanceStatus,
                'refund_status'    => $refundStatus,
                'refund_due_at'    => $refundStatus === 'pending'
                    ? ($order['refund_due_at'] ?: date('Y-m-d H:i:s', strtotime('+' . payment_refund_days() . ' days')))
                    : $order['refund_due_at'],
                'refunded_amount'  => $refundAmount,
                'refunded_at'      => $refundedAt,
                'paid_at'          => $paymentStatus === 'paid' || $paymentStatus === 'advance_paid'
                    ? ($order['payment_paid_at'] ?: date('Y-m-d H:i:s'))
                    : null,
            ]);

            if (in_array($paymentStatus, ['paid', 'advance_paid'], true)) {
                $markQuotePaid = $pdo->prepare(
                    "UPDATE bb_delivery_quotes SET status = 'paid'
                     WHERE order_id = :order_id AND status = 'accepted'"
                );
                $markQuotePaid->execute(['order_id' => $orderId]);
            }

            $pdo->commit();

            log_admin_activity($adminId, 'order_update', 'order', $orderId, $order['order_number'] . ' → ' . $orderStatus);
            notify_user(
                (int) $order['buyer_id'],
                'Order updated',
                'Your order ' . $order['order_number'] . ' for “' . $order['title'] . '” is now '
                    . humanize($orderStatus) . '. Payment: ' . humanize($paymentStatus) . '.',
                $orderStatus === 'cancelled' ? 'warning' : 'success',
                'orders.php'
            );
            notify_user(
                (int) $order['seller_id'],
                'Order updated by admin',
                'Order ' . $order['order_number'] . ' is now ' . humanize($orderStatus)
                    . '. Escrow: ' . humanize($newEscrowStatus) . '. Payout status: ' . humanize($payoutStatus) . '.',
                'info',
                'seller.php?tab=orders'
            );
            flash('Order ' . $order['order_number'] . ' updated.');
        } elseif ($action === 'escrow_arrived') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $note = trim((string) ($_POST['arrival_note'] ?? ''));

            if ($orderId < 1) {
                throw new RuntimeException('Choose a valid order.');
            }

            escrow_mark_order_arrived($orderId, $adminId, $note);
            flash('Order marked as arrived at the carrier office. The buyer can now inspect and pay the balance.');
        } elseif ($action === 'escrow_verify_balance') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $note = trim((string) ($_POST['verification_note'] ?? ''));

            if ($orderId < 1) {
                throw new RuntimeException('Choose a valid order.');
            }

            escrow_verify_balance($orderId, $adminId, $note);
            flash('Bank transfer verified. The balance is held in escrow and the buyer receipt was issued.');
        } elseif ($action === 'escrow_release') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $method = (string) ($_POST['method'] ?? 'bank_transfer');
            $reference = trim((string) ($_POST['reference_code'] ?? ''));
            $note = trim((string) ($_POST['release_note'] ?? ''));

            if ($orderId < 1) {
                throw new RuntimeException('Choose a valid order.');
            }

            escrow_release_to_seller($orderId, $adminId, $method, $reference, $note);
            flash('Escrow funds released to the seller with commission deducted. The buyer receipt is ready.');
        } elseif ($action === 'delivery_quote_save') {
            $quoteId = (int) ($_POST['quote_id'] ?? 0);
            $fee = filter_var($_POST['fee'] ?? null, FILTER_VALIDATE_FLOAT);
            $carrier = normalize_single_line((string) ($_POST['carrier_name'] ?? ''));
            $pickupLocation = normalize_single_line((string) ($_POST['pickup_location'] ?? ''));
            $quoteNote = trim((string) ($_POST['quote_note'] ?? ''));

            if ($quoteId < 1 || $fee === false || $fee === null || $fee <= 0) {
                throw new RuntimeException('Enter a valid delivery quote greater than zero.');
            }

            if (!valid_short_text($carrier, 2, 150)) {
                throw new RuntimeException('Enter the transport company name (up to 150 characters).');
            }

            if (!valid_short_text($pickupLocation, 2, 255)) {
                throw new RuntimeException('Enter the carrier collection office (up to 255 characters).');
            }

            if (!valid_multiline_text($quoteNote, 500)) {
                throw new RuntimeException('Quote notes must be 500 characters or fewer without control characters.');
            }

            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT q.*, b.title
                 FROM bb_delivery_quotes q
                 INNER JOIN bb_bikes b ON b.id = q.bike_id
                 WHERE q.id = :id
                 FOR UPDATE'
            );
            $statement->execute(['id' => $quoteId]);
            $quote = $statement->fetch();

            if (!$quote || !in_array($quote['status'], ['requested', 'quoted'], true)) {
                throw new RuntimeException('That delivery quote is no longer awaiting an admin update.');
            }

            $update = $pdo->prepare(
                "UPDATE bb_delivery_quotes
                 SET status = 'quoted',
                     fee = :fee,
                     carrier_name = :carrier_name,
                     pickup_location = :pickup_location,
                     quote_note = :quote_note,
                     quoted_at = NOW()
                 WHERE id = :id"
            );
            $update->execute([
                'fee'             => round((float) $fee, 2),
                'carrier_name'    => $carrier,
                'pickup_location' => $pickupLocation,
                'quote_note'      => $quoteNote !== '' ? $quoteNote : null,
                'id'              => $quoteId,
            ]);
            $pdo->commit();

            log_admin_activity(
                $adminId,
                'delivery_quote',
                'delivery_quote',
                $quoteId,
                $quote['origin_city'] . ' → ' . $quote['destination_city'] . ' · ' . format_price((float) $fee)
            );
            notify_user(
                (int) $quote['buyer_id'],
                'Bike transport quote is ready',
                'The city-to-city transport quote for “' . $quote['title'] . '” is '
                    . format_price((float) $fee) . ' via ' . $carrier
                    . '. Review the collection office and accept the quote before payment.',
                'success',
                'payment.php'
            );
            flash('Delivery quote sent to the buyer.');
        } elseif ($action === 'agreement_save') {
            $agreementId = (int) ($_POST['agreement_id'] ?? 0);
            $sellerId = (int) ($_POST['seller_id'] ?? 0);
            $title = normalize_single_line((string) ($_POST['title'] ?? ''));
            $terms = trim((string) ($_POST['terms'] ?? ''));
            $rate = filter_input(INPUT_POST, 'commission_rate', FILTER_VALIDATE_FLOAT);
            $status = (string) ($_POST['status'] ?? 'pending');
            $startsAt = trim((string) ($_POST['starts_at'] ?? ''));
            $endsAt = trim((string) ($_POST['ends_at'] ?? ''));

            if ($sellerId < 1) {
                throw new RuntimeException('Choose a seller.');
            }

            if (!valid_short_text($title, 2, 180)) {
                throw new RuntimeException('Enter an agreement title up to 180 characters without control characters.');
            }

            if ($rate === false || $rate === null || $rate < 0 || $rate > 50) {
                throw new RuntimeException('Commission rate must be between 0% and 50%.');
            }

            if (!in_array($status, ['draft', 'pending', 'active', 'ended'], true)) {
                throw new RuntimeException('Choose a valid agreement status.');
            }

            if ($startsAt !== '' && !valid_iso_date($startsAt)) {
                throw new RuntimeException('Enter a valid start date.');
            }

            if ($endsAt !== '' && !valid_iso_date($endsAt)) {
                throw new RuntimeException('Enter a valid end date.');
            }

            if ($startsAt !== '' && $endsAt !== '' && $endsAt < $startsAt) {
                throw new RuntimeException('The agreement end date must be after the start date.');
            }

            if (!valid_multiline_text($terms, 5000)) {
                throw new RuntimeException('Agreement terms must be 5000 characters or fewer without control characters.');
            }

            $sellerStatement = $pdo->prepare("SELECT full_name FROM bb_users WHERE id = :id AND role IN ('seller', 'both') LIMIT 1");
            $sellerStatement->execute(['id' => $sellerId]);
            $sellerName = $sellerStatement->fetchColumn();

            if ($sellerName === false) {
                throw new RuntimeException('That seller could not be found.');
            }

            $pdo->beginTransaction();

            if ($status === 'active') {
                $endOthers = $pdo->prepare(
                    "UPDATE bb_seller_agreements SET status = 'ended'
                     WHERE seller_id = :seller_id AND status = 'active' AND id <> :id"
                );
                $endOthers->execute([
                    'seller_id' => $sellerId,
                    'id'        => $agreementId,
                ]);
            }

            if ($agreementId > 0) {
                $update = $pdo->prepare(
                    'UPDATE bb_seller_agreements
                     SET seller_id = :seller_id,
                         title = :title,
                         terms = :terms,
                         commission_rate = :rate,
                         status = :status,
                         starts_at = :starts_at,
                         ends_at = :ends_at
                     WHERE id = :id'
                );
                $update->execute([
                    'seller_id' => $sellerId,
                    'title'     => $title,
                    'terms'     => $terms !== '' ? $terms : null,
                    'rate'      => $rate,
                    'status'    => $status,
                    'starts_at' => $startsAt !== '' ? $startsAt : null,
                    'ends_at'   => $endsAt !== '' ? $endsAt : null,
                    'id'        => $agreementId,
                ]);
                $activityAction = 'agreement_update';
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO bb_seller_agreements
                        (seller_id, title, terms, commission_rate, status, starts_at, ends_at, created_by)
                     VALUES
                        (:seller_id, :title, :terms, :rate, :status, :starts_at, :ends_at, :created_by)'
                );
                $insert->execute([
                    'seller_id'  => $sellerId,
                    'title'      => $title,
                    'terms'      => $terms !== '' ? $terms : null,
                    'rate'       => $rate,
                    'status'     => $status,
                    'starts_at'  => $startsAt !== '' ? $startsAt : null,
                    'ends_at'    => $endsAt !== '' ? $endsAt : null,
                    'created_by' => $adminId,
                ]);
                $agreementId = (int) $pdo->lastInsertId();
                $activityAction = 'agreement_create';
            }

            $pdo->commit();

            log_admin_activity($adminId, $activityAction, 'agreement', $agreementId, $sellerName . ' @ ' . format_percent((float) $rate) . ' · ' . $status);
            notify_user(
                $sellerId,
                'Seller agreement updated',
                'Your agreement “' . $title . '” is now ' . humanize($status)
                    . ' with a ' . format_percent((float) $rate) . ' commission rate.',
                $status === 'active' ? 'success' : 'info',
                'seller.php?tab=finance'
            );
            flash('Agreement saved for ' . $sellerName . '.');
        } elseif ($action === 'agreement_end') {
            $agreementId = (int) ($_POST['agreement_id'] ?? 0);

            $statement = $pdo->prepare(
                'SELECT a.title, a.seller_id, u.full_name
                 FROM bb_seller_agreements a INNER JOIN bb_users u ON u.id = a.seller_id
                 WHERE a.id = :id LIMIT 1'
            );
            $statement->execute(['id' => $agreementId]);
            $agreement = $statement->fetch();

            if (!$agreement) {
                throw new RuntimeException('That agreement could not be found.');
            }

            $update = $pdo->prepare("UPDATE bb_seller_agreements SET status = 'ended' WHERE id = :id");
            $update->execute(['id' => $agreementId]);

            log_admin_activity($adminId, 'agreement_end', 'agreement', $agreementId, $agreement['title']);
            notify_user(
                (int) $agreement['seller_id'],
                'Agreement ended',
                'Your agreement “' . $agreement['title'] . '” has been ended. The default marketplace commission now applies.',
                'warning',
                'seller.php?tab=finance'
            );
            flash('Agreement ended for ' . $agreement['full_name'] . '.');
        } elseif ($action === 'payout_save') {
            $sellerId = (int) ($_POST['seller_id'] ?? 0);
            $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
            $method = (string) ($_POST['method'] ?? 'bank_transfer');
            $reference = trim((string) ($_POST['reference_code'] ?? ''));
            $status = (string) ($_POST['status'] ?? 'pending');
            $note = trim((string) ($_POST['note'] ?? ''));

            if ($sellerId < 1 || $amount === false || $amount === null || $amount <= 0 || $amount > 100000000) {
                throw new RuntimeException('Choose a seller and enter a positive payout amount.');
            }

            if (!in_array($method, ['bank_transfer', 'jazzcash', 'easypaisa', 'cash', 'other'], true)) {
                throw new RuntimeException('Choose a valid payout method.');
            }

            if (!in_array($status, ['pending', 'paid', 'cancelled'], true)) {
                throw new RuntimeException('Choose a valid payout status.');
            }

            if ($status !== 'cancelled' && $status !== 'pending' && !escrow_valid_reference($reference, 4, 100)) {
                throw new RuntimeException('Enter the payout reference sent to the seller (4–100 characters).');
            }

            if ($reference !== '' && !escrow_valid_reference($reference, 3, 100)) {
                throw new RuntimeException('Enter a valid payout reference (3–100 characters).');
            }

            if (!valid_multiline_text($note, 500)) {
                throw new RuntimeException('The payout note must be 500 characters or fewer without control characters.');
            }

            $statement = $pdo->prepare(
                "SELECT full_name, bank_name, bank_account_title, bank_account_number, bank_verification_status
                 FROM bb_users WHERE id = :id AND role IN ('seller', 'both') LIMIT 1"
            );
            $statement->execute(['id' => $sellerId]);
            $seller = $statement->fetch();

            if (!$seller) {
                throw new RuntimeException('That seller could not be found.');
            }

            if ($status !== 'cancelled' && !seller_bank_ready($seller)) {
                throw new RuntimeException('Verify this seller\'s bank details before recording a payout.');
            }

            $sellerName = (string) $seller['full_name'];

            $insert = $pdo->prepare(
                'INSERT INTO bb_payouts
                    (seller_id, amount, commission_amount, method, reference_code, bank_name,
                     bank_account_title, bank_account_number, status, note, created_by, paid_at)
                 VALUES
                    (:seller_id, :amount, 0, :method, :reference, :bank_name,
                     :bank_account_title, :bank_account_number, :status, :note, :created_by, :paid_at)'
            );
            $insert->execute([
                'seller_id'           => $sellerId,
                'amount'              => round((float) $amount, 2),
                'method'              => $method,
                'reference'           => $reference !== '' ? $reference : null,
                'bank_name'           => $seller['bank_name'] ?? null,
                'bank_account_title'  => $seller['bank_account_title'] ?? null,
                'bank_account_number' => $seller['bank_account_number'] ?? null,
                'status'              => $status,
                'note'                => $note !== '' ? $note : null,
                'created_by'          => $adminId,
                'paid_at'             => $status === 'paid' ? date('Y-m-d H:i:s') : null,
            ]);
            $payoutId = (int) $pdo->lastInsertId();

            log_admin_activity($adminId, 'payout_create', 'payout', $payoutId, $sellerName . ' · ' . format_price($amount));
            notify_user(
                $sellerId,
                $status === 'paid' ? 'Payout sent' : 'Payout recorded',
                'A payout of ' . format_price($amount) . ' via ' . humanize($method) . ' is ' . humanize($status) . '.'
                    . ($reference !== '' ? ' Reference: ' . $reference . '.' : ''),
                $status === 'paid' ? 'success' : 'info',
                'seller.php?tab=finance'
            );
            flash('Payout recorded for ' . $sellerName . '.');
        } elseif ($action === 'payout_status') {
            $payoutId = (int) ($_POST['payout_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');
            $reference = trim((string) ($_POST['reference_code'] ?? ''));

            if ($payoutId < 1 || !in_array($status, ['pending', 'paid', 'cancelled'], true)) {
                throw new RuntimeException('Choose a valid payout and status.');
            }

            $statement = $pdo->prepare(
                'SELECT p.*, u.full_name, u.bank_name, u.bank_account_title, u.bank_account_number,
                        u.bank_verification_status
                 FROM bb_payouts p INNER JOIN bb_users u ON u.id = p.seller_id
                 WHERE p.id = :id LIMIT 1 FOR UPDATE'
            );
            $pdo->beginTransaction();
            $statement->execute(['id' => $payoutId]);
            $payout = $statement->fetch();

            if (!$payout) {
                throw new RuntimeException('That payout could not be found.');
            }

            if (!empty($payout['order_id'])) {
                throw new RuntimeException('Escrow release payouts are settled from the escrow record and cannot be edited here.');
            }

            $payoutReference = $reference !== '' ? $reference : (string) ($payout['reference_code'] ?? '');

            if ($status === 'paid') {
                if (!seller_bank_ready($payout)) {
                    throw new RuntimeException('Verify this seller\'s bank details before marking the payout paid.');
                }

                if (!escrow_valid_reference($payoutReference, 4, 100)) {
                    throw new RuntimeException('Enter the payout reference sent to the seller (4–100 characters).');
                }
            } elseif ($payoutReference !== '' && !escrow_valid_reference($payoutReference, 3, 100)) {
                throw new RuntimeException('Enter a valid payout reference (3–100 characters).');
            }

            $update = $pdo->prepare(
                'UPDATE bb_payouts
                 SET status = :status,
                     reference_code = :reference,
                     bank_name = COALESCE(bank_name, :bank_name),
                     bank_account_title = COALESCE(bank_account_title, :bank_account_title),
                     bank_account_number = COALESCE(bank_account_number, :bank_account_number),
                     paid_at = :paid_at
                 WHERE id = :id'
            );
            $update->execute([
                'status'              => $status,
                'reference'           => $payoutReference !== '' ? $payoutReference : null,
                'bank_name'           => $payout['bank_name'] ?? null,
                'bank_account_title'  => $payout['bank_account_title'] ?? null,
                'bank_account_number' => $payout['bank_account_number'] ?? null,
                'paid_at'             => $status === 'paid' ? date('Y-m-d H:i:s') : null,
                'id'                  => $payoutId,
            ]);
            $pdo->commit();

            log_admin_activity($adminId, 'payout_status', 'payout', $payoutId, $payout['full_name'] . ' · ' . $status);
            notify_user(
                (int) $payout['seller_id'],
                'Payout status updated',
                'Your payout of ' . format_price($payout['amount']) . ' is now ' . humanize($status) . '.',
                $status === 'paid' ? 'success' : 'info',
                'seller.php?tab=finance'
            );
            flash('Payout marked ' . humanize($status) . '.');
        } elseif ($action === 'report_update') {
            $reportId = (int) ($_POST['report_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');
            $adminNote = trim((string) ($_POST['admin_note'] ?? ''));
            $enforcement = (string) ($_POST['enforcement'] ?? 'none');

            if ($reportId < 1 || !in_array($status, ['open', 'reviewing', 'resolved', 'dismissed', 'police_reported'], true)) {
                throw new RuntimeException('Choose a valid report and status.');
            }

            if (!in_array($enforcement, ['none', 'watchlist', 'blocked', 'suspend'], true)) {
                throw new RuntimeException('Choose a valid enforcement action.');
            }

            if (!valid_multiline_text($adminNote, 3000)) {
                throw new RuntimeException('The admin note is too long or contains invalid characters.');
            }

            $statement = $pdo->prepare('SELECT * FROM bb_reports WHERE id = :id LIMIT 1');
            $statement->execute(['id' => $reportId]);
            $report = $statement->fetch();

            if (!$report) {
                throw new RuntimeException('That report could not be found.');
            }

            $pdo->beginTransaction();

            $update = $pdo->prepare(
                'UPDATE bb_reports
                 SET status = :status, admin_note = :admin_note, handled_by = :handled_by
                 WHERE id = :id'
            );
            $update->execute([
                'status'     => $status,
                'admin_note' => $adminNote !== '' ? $adminNote : null,
                'handled_by' => $adminId,
                'id'         => $reportId,
            ]);

            $trustStatus = null;
            $userStatus = null;

            if ($enforcement === 'watchlist') {
                $trustStatus = 'watchlist';
            } elseif ($enforcement === 'blocked') {
                $trustStatus = 'blocked';
            } elseif ($enforcement === 'suspend') {
                $userStatus = 'suspended';
            }

            if ($trustStatus !== null) {
                $enforce = $pdo->prepare('UPDATE bb_users SET trust_status = :trust WHERE id = :id');
                $enforce->execute([
                    'trust' => $trustStatus,
                    'id'    => (int) $report['reported_user_id'],
                ]);
            }

            if ($userStatus !== null) {
                $enforce = $pdo->prepare('UPDATE bb_users SET status = :status WHERE id = :id');
                $enforce->execute([
                    'status' => $userStatus,
                    'id'     => (int) $report['reported_user_id'],
                ]);
            }

            $pdo->commit();

            log_admin_activity(
                $adminId,
                'report_update',
                'report',
                $reportId,
                $status . ($enforcement !== 'none' ? ' · ' . $enforcement : '')
            );

            notify_user(
                (int) $report['reported_user_id'],
                'Report review update',
                'A report linked to your account is now ' . humanize($status) . '.'
                    . ($adminNote !== '' ? ' Admin note: ' . $adminNote : ''),
                $status === 'police_reported' ? 'danger' : 'warning'
            );

            if ((int) $report['reporter_id'] > 0) {
                notify_user(
                    (int) $report['reporter_id'],
                    'Your report was reviewed',
                    'Your report is now ' . humanize($status) . '. Thank you for helping keep the marketplace safe.',
                    'info'
                );
            }

            flash('Report #' . $reportId . ' updated.');
        } elseif ($action === 'feedback_status') {
            $feedbackId = (int) ($_POST['feedback_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');

            if ($feedbackId < 1 || !in_array($status, ['visible', 'hidden', 'flagged', 'removed'], true)) {
                throw new RuntimeException('Choose a valid review and status.');
            }

            $update = $pdo->prepare('UPDATE bb_feedback SET status = :status WHERE id = :id');
            $update->execute([
                'status' => $status,
                'id'     => $feedbackId,
            ]);

            log_admin_activity($adminId, 'feedback_status', 'feedback', $feedbackId, $status);
            flash('Review #' . $feedbackId . ' is now ' . humanize($status) . '.');
        } elseif ($action === 'notify_send') {
            $audience = (string) ($_POST['audience'] ?? 'all');
            $title = normalize_single_line((string) ($_POST['title'] ?? ''));
            $message = trim((string) ($_POST['message'] ?? ''));
            $type = (string) ($_POST['type'] ?? 'info');

            if (!in_array($audience, ['all', 'sellers', 'buyers', 'verified_sellers', 'pending_sellers'], true)) {
                throw new RuntimeException('Choose a valid audience.');
            }

            if (!valid_short_text($title, 2, 180)) {
                throw new RuntimeException('Enter a notification title up to 180 characters without control characters.');
            }

            if ($message === '' || !valid_multiline_text($message, 5000)) {
                throw new RuntimeException('Enter a notification message up to 5000 characters without control characters.');
            }

            if (!in_array($type, ['info', 'success', 'warning', 'danger'], true)) {
                throw new RuntimeException('Choose a valid notification type.');
            }

            $recipients = notify_audience($audience, $title, $message, $type);
            log_admin_activity($adminId, 'broadcast', null, null, $audience . ' · ' . $title . ' · ' . $recipients . ' recipients');
            flash('Notification sent to ' . $recipients . ' member(s).');
        } else {
            throw new RuntimeException('Unknown admin action.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if (!($exception instanceof RuntimeException)) {
            error_log('Admin action failed: ' . $exception->getMessage());
        }

        flash(
            $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'That action could not be completed. Please try again.',
            'error'
        );
    }

    redirect('admin.php?tab=' . rawurlencode($returnTab));
}

$metrics = platform_financials();
$adminUserStatement = $pdo->prepare('SELECT * FROM bb_users WHERE id = :id LIMIT 1');
$adminUserStatement->execute(['id' => $adminId]);
$adminUser = $adminUserStatement->fetch() ?: [
    'full_name' => current_user_name(),
    'email'     => current_user_email(),
];

$sellerSql = "SELECT u.*,
        (SELECT COUNT(*) FROM bb_bikes b WHERE b.seller_id = u.id) AS listings,
        (SELECT COUNT(*) FROM bb_orders o WHERE o.seller_id = u.id AND o.status = 'completed') AS completed_orders,
        (SELECT COUNT(*) FROM bb_orders o WHERE o.seller_id = u.id AND o.status <> 'cancelled') AS total_orders,
        (SELECT COALESCE(SUM(o.amount), 0) FROM bb_orders o WHERE o.seller_id = u.id AND o.status <> 'cancelled') AS gross_sales,
        (SELECT COALESCE(SUM(o.commission_amount), 0) FROM bb_orders o WHERE o.seller_id = u.id AND o.status <> 'cancelled') AS commission_total,
        (SELECT COALESCE(SUM(o.seller_payout), 0) FROM bb_orders o WHERE o.seller_id = u.id AND o.status = 'completed') AS seller_net,
        (SELECT COALESCE(AVG(f.rating), 0) FROM bb_feedback f WHERE f.seller_id = u.id AND f.status = 'visible') AS rating_avg,
        (SELECT COUNT(*) FROM bb_feedback f WHERE f.seller_id = u.id AND f.status = 'visible') AS rating_count,
        (SELECT COUNT(*) FROM bb_reports r WHERE r.reported_user_id = u.id AND r.status IN ('open', 'reviewing', 'police_reported')) AS open_reports,
        (SELECT a.commission_rate FROM bb_seller_agreements a
            WHERE a.seller_id = u.id AND a.status = 'active'
              AND (a.starts_at IS NULL OR a.starts_at <= CURDATE())
              AND (a.ends_at IS NULL OR a.ends_at >= CURDATE())
            ORDER BY a.created_at DESC, a.id DESC LIMIT 1) AS active_rate
     FROM bb_users u
     WHERE u.role IN ('seller', 'both')
     ORDER BY commission_total DESC, u.created_at DESC";
$sellers = $pdo->query($sellerSql)->fetchAll();

$buyerSql = "SELECT u.*,
        (SELECT COUNT(*) FROM bb_orders o WHERE o.buyer_id = u.id) AS order_count,
        (SELECT COALESCE(SUM(o.amount), 0) FROM bb_orders o WHERE o.buyer_id = u.id AND o.status <> 'cancelled') AS total_spent,
        (SELECT COUNT(*) FROM bb_reports r WHERE r.reported_user_id = u.id AND r.status IN ('open', 'reviewing', 'police_reported')) AS open_reports
     FROM bb_users u
     WHERE u.role IN ('buyer', 'both')
     ORDER BY total_spent DESC, u.created_at DESC";
$buyers = $pdo->query($buyerSql)->fetchAll();

$listings = $pdo->query(
    "SELECT b.*, u.full_name AS seller_name, u.verification_status,
            (SELECT COUNT(*) FROM bb_reports r WHERE r.bike_id = b.id AND r.status IN ('open', 'reviewing', 'police_reported')) AS open_reports
     FROM bb_bikes b INNER JOIN bb_users u ON u.id = b.seller_id
     ORDER BY b.created_at DESC"
)->fetchAll();

$orders = $pdo->query(
    "SELECT o.*, b.title, b.image_path, b.city AS origin_city,
            buyer.full_name AS buyer_name, buyer.email AS buyer_email,
            seller.full_name AS seller_name, seller.email AS seller_email,
            seller.bank_name AS seller_bank_name,
            seller.bank_account_title AS seller_bank_account_title,
            seller.bank_account_number AS seller_bank_account_number,
            seller.bank_verification_status AS seller_bank_verification_status,
            dq.carrier_name, dq.pickup_location,
            p.method AS payment_method, p.status AS payment_status, p.paid_at AS payment_paid_at,
            p.payment_option, p.advance_amount AS paid_advance,
            p.delivery_fee AS paid_delivery_fee, p.balance_due AS payment_balance_due,
            p.balance_status AS payment_balance_status, p.balance_method AS payment_balance_method,
            p.balance_gateway AS payment_balance_gateway, p.balance_reference AS payment_balance_reference,
            p.balance_paid_at AS payment_balance_paid_at,
            p.escrow_status AS payment_escrow_status,
            p.receipt_number AS payment_receipt_number, p.receipt_issued_at AS payment_receipt_issued_at,
            p.released_at AS payment_released_at, p.release_reference AS payment_release_reference,
            p.release_note AS payment_release_note,
            p.refund_status AS payment_refund_status, p.refund_due_at AS payment_refund_due_at,
            p.refunded_amount, p.refunded_at AS payment_refunded_at
     FROM bb_orders o
     INNER JOIN bb_bikes b ON b.id = o.bike_id
     INNER JOIN bb_users buyer ON buyer.id = o.buyer_id
     INNER JOIN bb_users seller ON seller.id = o.seller_id
     LEFT JOIN bb_payments p ON p.order_id = o.id
     LEFT JOIN bb_delivery_quotes dq ON dq.order_id = o.id
     ORDER BY o.created_at DESC"
)->fetchAll();

$deliveryQuotes = $pdo->query(
    "SELECT q.*, b.title, buyer.full_name AS buyer_name, buyer.email AS buyer_email,
            seller.full_name AS seller_name, o.order_number
     FROM bb_delivery_quotes q
     INNER JOIN bb_bikes b ON b.id = q.bike_id
     INNER JOIN bb_users buyer ON buyer.id = q.buyer_id
     INNER JOIN bb_users seller ON seller.id = q.seller_id
     LEFT JOIN bb_orders o ON o.id = q.order_id
     ORDER BY FIELD(q.status, 'requested', 'quoted', 'accepted', 'paid', 'cancelled'),
              q.created_at DESC"
)->fetchAll();

$agreements = $pdo->query(
    "SELECT a.*, u.full_name AS seller_name, u.email AS seller_email,
            admin.full_name AS admin_name
     FROM bb_seller_agreements a
     INNER JOIN bb_users u ON u.id = a.seller_id
     LEFT JOIN bb_users admin ON admin.id = a.created_by
     ORDER BY a.created_at DESC"
)->fetchAll();

$payouts = $pdo->query(
    "SELECT p.*, u.full_name AS seller_name, admin.full_name AS admin_name
     FROM bb_payouts p
     INNER JOIN bb_users u ON u.id = p.seller_id
     LEFT JOIN bb_users admin ON admin.id = p.created_by
     ORDER BY p.created_at DESC"
)->fetchAll();

$reports = $pdo->query(
    "SELECT r.*, reporter.full_name AS reporter_name, reporter.email AS reporter_email,
            reported.full_name AS reported_name, reported.email AS reported_email,
            reported.role AS reported_role, reported.trust_status, reported.status AS account_status,
            b.title AS bike_title, o.order_number,
            handler.full_name AS handler_name
     FROM bb_reports r
     LEFT JOIN bb_users reporter ON reporter.id = r.reporter_id
     INNER JOIN bb_users reported ON reported.id = r.reported_user_id
     LEFT JOIN bb_bikes b ON b.id = r.bike_id
     LEFT JOIN bb_orders o ON o.id = r.order_id
     LEFT JOIN bb_users handler ON handler.id = r.handled_by
     ORDER BY FIELD(r.status, 'open', 'reviewing', 'police_reported', 'resolved', 'dismissed'), r.created_at DESC"
)->fetchAll();

$feedback = $pdo->query(
    "SELECT f.*, seller.full_name AS seller_name, reviewer.full_name AS reviewer_name,
            o.order_number
     FROM bb_feedback f
     INNER JOIN bb_users seller ON seller.id = f.seller_id
     INNER JOIN bb_users reviewer ON reviewer.id = f.reviewer_id
     LEFT JOIN bb_orders o ON o.id = f.order_id
     ORDER BY f.created_at DESC"
)->fetchAll();

$notifications = $pdo->query(
    "SELECT n.*, u.full_name AS user_name, u.role AS user_role, creator.full_name AS creator_name
     FROM bb_notifications n
     INNER JOIN bb_users u ON u.id = n.user_id
     LEFT JOIN bb_users creator ON creator.id = n.created_by
     ORDER BY n.created_at DESC LIMIT 100"
)->fetchAll();

$activity = $pdo->query(
    "SELECT a.*, u.full_name AS admin_name
     FROM bb_admin_activity a
     LEFT JOIN bb_users u ON u.id = a.admin_id
     ORDER BY a.created_at DESC LIMIT 100"
)->fetchAll();

$bestSellers = array_values(array_filter($sellers, 'seller_is_best'));
usort($bestSellers, static fn (array $a, array $b): int => (float) $b['commission_total'] <=> (float) $a['commission_total']);
$flaggedSellers = array_values(array_filter($sellers, 'seller_is_flagged'));
$pendingVerification = array_values(array_filter($sellers, static fn (array $s): bool => $s['verification_status'] === 'pending'));
$openReports = array_values(array_filter($reports, static fn (array $r): bool => in_array($r['status'], ['open', 'reviewing', 'police_reported'], true)));

$unread = unread_notification_count($adminId);
$pendingDeliveryQuotes = count(array_filter(
    $deliveryQuotes,
    static fn (array $quote): bool => $quote['status'] === 'requested'
));
$dashboardNav = [
    ['label' => 'Overview', 'icon' => 'speedometer2', 'href' => 'admin.php?tab=overview', 'active' => $tab === 'overview'],
    ['label' => 'Sellers', 'icon' => 'shop', 'href' => 'admin.php?tab=sellers', 'active' => $tab === 'sellers', 'badge' => count($pendingVerification) ?: null],
    ['label' => 'Buyers', 'icon' => 'people', 'href' => 'admin.php?tab=buyers', 'active' => $tab === 'buyers'],
    ['label' => 'Listings', 'icon' => 'bicycle', 'href' => 'admin.php?tab=listings', 'active' => $tab === 'listings'],
    ['label' => 'Orders & profit', 'icon' => 'receipt', 'href' => 'admin.php?tab=orders', 'active' => $tab === 'orders'],
    ['label' => 'Delivery quotes', 'icon' => 'truck', 'href' => 'admin.php?tab=delivery_quotes', 'active' => $tab === 'delivery_quotes', 'badge' => $pendingDeliveryQuotes ?: null],
    ['label' => 'Agreements', 'icon' => 'file-earmark-text', 'href' => 'admin.php?tab=agreements', 'active' => $tab === 'agreements'],
    ['label' => 'Payouts', 'icon' => 'cash-stack', 'href' => 'admin.php?tab=payouts', 'active' => $tab === 'payouts'],
    ['label' => 'Reports & police', 'icon' => 'flag', 'href' => 'admin.php?tab=reports', 'active' => $tab === 'reports', 'badge' => count($openReports) ?: null],
    ['label' => 'Feedback', 'icon' => 'star', 'href' => 'admin.php?tab=feedback', 'active' => $tab === 'feedback'],
    ['label' => 'Notifications', 'icon' => 'bell', 'href' => 'admin.php?tab=notifications', 'active' => $tab === 'notifications'],
    ['divider' => true],
    ['label' => 'Inbox', 'icon' => 'envelope', 'href' => 'notifications.php', 'badge' => $unread ?: null],
    ['label' => 'Audit log', 'icon' => 'clock-history', 'href' => 'admin.php?tab=activity', 'active' => $tab === 'activity'],
    ['label' => 'Storefront', 'icon' => 'house', 'href' => 'index.php'],
];

$dashboardTitle = 'Admin console';
$dashboardSubtitle = 'Sellers, money, safety, and platform health.';
$dashboardUser = [
    'name' => (string) $adminUser['full_name'],
    'role' => 'Administrator',
];

$pageTitle = 'Admin console';
$pageDescription = 'Manage sellers, buyers, agreements, profits, reports, and notifications.';
$pageHeading = match ($tab) {
    'sellers'       => 'Sellers & verification',
    'buyers'        => 'Buyers',
    'listings'      => 'All listings',
    'orders'        => 'Orders, profit & commission',
    'delivery_quotes' => 'City-to-city delivery quotes',
    'agreements'    => 'Seller agreements',
    'payouts'       => 'Seller payouts',
    'reports'       => 'Reports & police escalation',
    'feedback'      => 'Feedback moderation',
    'notifications' => 'Notifications',
    'activity'      => 'Admin audit trail',
    default         => 'Platform overview',
};

require VIEW_PATH . '/header.php';
?>
<main id="main-content" class="bb-shell">
    <div class="container-fluid px-3 px-xl-4 py-4">
        <div class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3 mb-4">
            <div>
                <span class="bb-eyebrow text-danger">ADMIN CONSOLE</span>
                <h1 class="fw-bold mb-1"><?= e($pageHeading) ?></h1>
                <p class="text-secondary mb-0">Commission, verification, safety, and every seller relationship in one place.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-dark" href="notifications.php"><i class="bi bi-bell me-1"></i>Inbox<?= $unread ? ' (' . (int) $unread . ')' : '' ?></a>
                <a class="btn btn-danger" href="admin.php?tab=notifications"><i class="bi bi-megaphone me-1"></i>Send notification</a>
            </div>
        </div>

        <div class="row g-4">
            <?php require VIEW_PATH . '/dashboard-sidebar.php'; ?>

            <div class="col-lg-9 col-xl-10">
                <?php if ($tab === 'overview'): ?>
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Commission earned</span>
                                <strong class="bb-stat-value"><?= e(format_price($metrics['commission_earned'] ?? 0)) ?></strong>
                                <span class="bb-stat-meta"><?= e(format_price($metrics['commission_open'] ?? 0)) ?> still open</span>
                            </div></div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Gross marketplace sales</span>
                                <strong class="bb-stat-value"><?= e(format_price($metrics['gross_sales'] ?? 0)) ?></strong>
                                <span class="bb-stat-meta"><?= (int) ($metrics['total_orders'] ?? 0) ?> orders</span>
                            </div></div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Sellers</span>
                                <strong class="bb-stat-value"><?= (int) ($metrics['sellers'] ?? 0) ?></strong>
                                <span class="bb-stat-meta"><?= (int) ($metrics['verified_sellers'] ?? 0) ?> verified · <?= (int) ($metrics['pending_sellers'] ?? 0) ?> pending</span>
                            </div></div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="card bb-stat-card border-0 h-100"><div class="card-body">
                                <span class="bb-stat-label">Open safety reports</span>
                                <strong class="bb-stat-value"><?= (int) ($metrics['open_reports'] ?? 0) ?></strong>
                                <span class="bb-stat-meta"><?= (int) ($metrics['police_reports'] ?? 0) ?> police escalated</span>
                            </div></div>
                        </div>
                    </div>

                    <div class="row g-4">
                        <div class="col-xl-7">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                                    <h2 class="h5 mb-0">Best sellers by commission</h2>
                                    <a class="btn btn-sm btn-outline-dark" href="admin.php?tab=sellers">All sellers</a>
                                </div>
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead><tr><th>Seller</th><th>Rating</th><th>Orders</th><th>Commission</th></tr></thead>
                                        <tbody>
                                            <?php if (!$bestSellers): ?>
                                                <tr><td colspan="4" class="text-center text-secondary py-4">No seller meets the best-seller bar yet.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach (array_slice($bestSellers, 0, 6) as $seller): ?>
                                                <tr>
                                                    <td>
                                                        <a class="fw-semibold text-dark text-decoration-none" href="admin-seller.php?id=<?= (int) $seller['id'] ?>"><?= e($seller['full_name']) ?></a>
                                                        <div class="small text-secondary"><?= e($seller['business_name'] ?: $seller['email']) ?></div>
                                                    </td>
                                                    <td><?= rating_stars((float) $seller['rating_avg'], (int) $seller['rating_count']) ?></td>
                                                    <td><?= (int) $seller['completed_orders'] ?></td>
                                                    <td class="fw-semibold"><?= e(format_price($seller['commission_total'])) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                                    <h2 class="h5 mb-0">Sellers needing attention</h2>
                                    <a class="btn btn-sm btn-outline-dark" href="admin.php?tab=reports">Open reports</a>
                                </div>
                                <div class="card-body">
                                    <?php if (!$pendingVerification && !$flaggedSellers): ?>
                                        <p class="text-secondary mb-0">No pending verification requests or flagged sellers.</p>
                                    <?php endif; ?>
                                    <?php foreach (array_slice($pendingVerification, 0, 4) as $seller): ?>
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom pb-2 mb-2">
                                            <div>
                                                <a class="fw-semibold text-dark text-decoration-none" href="admin-seller.php?id=<?= (int) $seller['id'] ?>"><?= e($seller['full_name']) ?></a>
                                                <div class="small text-secondary">Verification request · <?= e($seller['business_name'] ?: $seller['email']) ?></div>
                                            </div>
                                            <?= verification_badge($seller['verification_status']) ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php foreach (array_slice($flaggedSellers, 0, 4) as $seller): ?>
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom pb-2 mb-2">
                                            <div>
                                                <a class="fw-semibold text-dark text-decoration-none" href="admin-seller.php?id=<?= (int) $seller['id'] ?>"><?= e($seller['full_name']) ?></a>
                                                <div class="small text-secondary"><?= (int) $seller['open_reports'] ?> open report(s) · <?= e($seller['business_name'] ?: $seller['email']) ?></div>
                                            </div>
                                            <?= trust_badge($seller['trust_status']) ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-xl-5">
                            <div class="card bb-card border-0 mb-4">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Money snapshot</h2></div>
                                <div class="card-body">
                                    <dl class="row mb-0 small">
                                        <dt class="col-7 text-secondary fw-normal">Total commission</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($metrics['commission_total'] ?? 0)) ?></dd>
                                        <dt class="col-7 text-secondary fw-normal">Commission earned</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($metrics['commission_earned'] ?? 0)) ?></dd>
                                        <dt class="col-7 text-secondary fw-normal">Seller payouts due</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($metrics['seller_net'] ?? 0)) ?></dd>
                                        <dt class="col-7 text-secondary fw-normal">Payouts sent</dt>
                                        <dd class="col-5 text-end"><?= e(format_price($metrics['paid'] ?? 0)) ?></dd>
                                        <dt class="col-7 fw-semibold">Payouts pending</dt>
                                        <dd class="col-5 text-end fw-semibold"><?= e(format_price($metrics['pending'] ?? 0)) ?></dd>
                                    </dl>
                                    <div class="d-flex gap-2 mt-3">
                                        <a class="btn btn-sm btn-outline-dark flex-fill" href="admin.php?tab=orders">Profit report</a>
                                        <a class="btn btn-sm btn-danger flex-fill" href="admin.php?tab=payouts">Record payout</a>
                                    </div>
                                </div>
                            </div>

                            <div class="card bb-card border-0 mb-4">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Pending verification</h2></div>
                                <div class="card-body">
                                    <?php if (!$pendingVerification): ?>
                                        <p class="text-secondary small mb-0">No seller is waiting for verification.</p>
                                    <?php endif; ?>
                                    <?php foreach (array_slice($pendingVerification, 0, 5) as $seller): ?>
                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                            <span class="small"><?= e($seller['full_name']) ?></span>
                                            <a class="btn btn-sm btn-outline-dark" href="admin-seller.php?id=<?= (int) $seller['id'] ?>">Review</a>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Recent admin activity</h2></div>
                                <div class="list-group list-group-flush">
                                    <?php if (!$activity): ?>
                                        <div class="list-group-item text-secondary small">No admin actions recorded yet.</div>
                                    <?php endif; ?>
                                    <?php foreach (array_slice($activity, 0, 6) as $entry): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between gap-2">
                                                <strong class="small"><?= e(humanize($entry['action'])) ?></strong>
                                                <span class="small text-secondary"><?= e(format_datetime($entry['created_at'])) ?></span>
                                            </div>
                                            <div class="small text-secondary"><?= e($entry['admin_name'] ?: 'System') ?> · <?= e(mb_strimwidth((string) $entry['details'], 0, 80, '…')) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($tab === 'sellers'): ?>
                    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
                        <p class="text-secondary mb-0">Verified and unverified sellers, commission earned, ratings, and safety flags.</p>
                        <div class="d-flex gap-2">
                            <a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=admin_sellers&amp;format=csv"><i class="bi bi-download me-1"></i>CSV</a>
                            <a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=admin_sellers&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a>
                            <span class="badge text-bg-success align-self-center"><?= (int) ($metrics['verified_sellers'] ?? 0) ?> verified</span>
                            <span class="badge text-bg-warning align-self-center"><?= (int) ($metrics['pending_sellers'] ?? 0) ?> pending</span>
                        </div>
                    </div>
                    <div class="card bb-card border-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Seller</th><th>Verification</th><th>Trust</th><th>Sales</th><th>Commission</th><th>Rating</th><th>Agreement</th><th></th></tr></thead>
                                <tbody>
                                    <?php if (!$sellers): ?>
                                        <tr><td colspan="8" class="text-center text-secondary py-4">No sellers yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($sellers as $seller): ?>
                                        <tr>
                                            <td>
                                                <a class="fw-semibold text-dark text-decoration-none" href="admin-seller.php?id=<?= (int) $seller['id'] ?>"><?= e($seller['full_name']) ?></a>
                                                <div class="small text-secondary"><?= e($seller['business_name'] ?: $seller['email']) ?> · <?= e($seller['city'] ?: 'No city') ?></div>
                                                <div class="small text-secondary"><?= (int) $seller['listings'] ?> listings · <?= (int) $seller['completed_orders'] ?> completed</div>
                                            </td>
                                            <td>
                                                <?= verification_badge($seller['verification_status']) ?>
                                                <div class="mt-1"><?= status_badge($seller['bank_verification_status'] ?? 'unverified', bank_verification_label($seller['bank_verification_status'] ?? 'unverified')) ?></div>
                                                <?php if (!empty($seller['bank_account_number'])): ?>
                                                    <div class="small text-secondary font-monospace"><?= e(mask_bank_account($seller['bank_account_number'])) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= trust_badge($seller['trust_status']) ?>
                                                <?php if ((int) $seller['open_reports'] > 0): ?>
                                                    <div class="small text-danger"><?= (int) $seller['open_reports'] ?> report(s)</div>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e(format_price($seller['gross_sales'])) ?></td>
                                            <td class="fw-semibold"><?= e(format_price($seller['commission_total'])) ?></td>
                                            <td><?= rating_stars((float) $seller['rating_avg'], (int) $seller['rating_count']) ?></td>
                                            <td><?= $seller['active_rate'] !== null ? e(format_percent((float) $seller['active_rate'])) : '<span class="text-secondary small">Default ' . e(format_percent(default_commission_rate())) . '</span>' ?></td>
                                            <td>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <a class="btn btn-sm btn-outline-dark" href="admin-seller.php?id=<?= (int) $seller['id'] ?>">Manage</a>
                                                    <form method="post" action="admin.php" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="user_status">
                                                        <input type="hidden" name="return_tab" value="sellers">
                                                        <input type="hidden" name="user_id" value="<?= (int) $seller['id'] ?>">
                                                        <input type="hidden" name="status" value="<?= $seller['status'] === 'active' ? 'suspended' : 'active' ?>">
                                                        <button class="btn btn-sm <?= $seller['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit" data-confirm="Change this seller account status?"><?= $seller['status'] === 'active' ? 'Suspend' : 'Activate' ?></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'buyers'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=admin_buyers&amp;format=csv"><i class="bi bi-download me-1"></i>Download CSV</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=admin_buyers&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a></div>
                    <div class="card bb-card border-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Buyer</th><th>Joined</th><th>Orders</th><th>Spent</th><th>Trust</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php if (!$buyers): ?>
                                        <tr><td colspan="7" class="text-center text-secondary py-4">No buyers yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($buyers as $buyer): ?>
                                        <tr>
                                            <td>
                                                <strong><?= e($buyer['full_name']) ?></strong>
                                                <div class="small text-secondary"><?= e($buyer['email']) ?></div>
                                                <div class="small text-secondary"><?= e($buyer['phone'] ?: 'No phone') ?> · <?= e($buyer['city'] ?: 'No city') ?></div>
                                            </td>
                                            <td class="small"><?= e(format_datetime($buyer['created_at'])) ?></td>
                                            <td><?= (int) $buyer['order_count'] ?></td>
                                            <td><?= e(format_price($buyer['total_spent'])) ?></td>
                                            <td>
                                                <?= trust_badge($buyer['trust_status']) ?>
                                                <?php if ((int) $buyer['open_reports'] > 0): ?><div class="small text-danger"><?= (int) $buyer['open_reports'] ?> report(s)</div><?php endif; ?>
                                            </td>
                                            <td><?= status_badge($buyer['status']) ?></td>
                                            <td>
                                                <div class="d-flex flex-column gap-1">
                                                    <form method="post" action="admin.php" class="d-flex flex-wrap gap-1 align-items-center">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="return_tab" value="buyers">
                                                        <input type="hidden" name="user_id" value="<?= (int) $buyer['id'] ?>">
                                                        <input type="hidden" name="action" value="user_trust">
                                                        <select class="form-select form-select-sm" name="trust_status" aria-label="Trust status for <?= e($buyer['full_name']) ?>">
                                                            <?php foreach (['normal', 'watchlist', 'reported', 'blocked'] as $trust): ?>
                                                                <option value="<?= e($trust) ?>" <?= $buyer['trust_status'] === $trust ? 'selected' : '' ?>><?= e(humanize($trust)) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button class="btn btn-sm btn-outline-dark" type="submit">Trust</button>
                                                    </form>
                                                    <form method="post" action="admin.php">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="return_tab" value="buyers">
                                                        <input type="hidden" name="user_id" value="<?= (int) $buyer['id'] ?>">
                                                        <input type="hidden" name="action" value="user_status">
                                                        <input type="hidden" name="status" value="<?= $buyer['status'] === 'active' ? 'suspended' : 'active' ?>">
                                                        <button class="btn btn-sm w-100 <?= $buyer['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit" data-confirm="Change this buyer's account status?"><?= $buyer['status'] === 'active' ? 'Suspend account' : 'Activate account' ?></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'listings'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=admin_listings&amp;format=csv"><i class="bi bi-download me-1"></i>Download CSV</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=admin_listings&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a></div>
                    <div class="card bb-card border-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Bike</th><th>Seller</th><th>Type</th><th>Price</th><th>Status</th><th>Reports</th><th>Actions</th></tr></thead>
                                <tbody>
                                    <?php if (!$listings): ?>
                                        <tr><td colspan="7" class="text-center text-secondary py-4">No listings yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($listings as $listing): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <img class="bb-thumb" src="<?= e(image_url($listing['image_path'])) ?>" alt="">
                                                    <div>
                                                        <a class="fw-semibold text-dark text-decoration-none" href="bike.php?id=<?= (int) $listing['id'] ?>"><?= e($listing['title']) ?></a>
                                                        <div class="small text-secondary"><?= e($listing['brand']) ?> · <?= e($listing['model_year']) ?> · <?= e($listing['city']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <a class="text-dark text-decoration-none small" href="admin-seller.php?id=<?= (int) $listing['seller_id'] ?>"><?= e($listing['seller_name']) ?></a>
                                                <div><?= verification_badge($listing['verification_status']) ?></div>
                                            </td>
                                            <td><?= status_badge($listing['listing_type'], $listing['listing_type'] === 'auction' ? 'Auction' : 'Fixed') ?></td>
                                            <td><?= e(format_price($listing['listing_type'] === 'auction' && $listing['current_bid'] !== null ? $listing['current_bid'] : $listing['price'])) ?></td>
                                            <td><?= status_badge($listing['status']) ?></td>
                                            <td><?= (int) $listing['open_reports'] > 0 ? status_badge('reported', (string) $listing['open_reports'] . ' open') : '<span class="text-secondary small">None</span>' ?></td>
                                            <td>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <form method="post" action="admin.php" class="d-flex gap-1">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="listing_status">
                                                        <input type="hidden" name="return_tab" value="listings">
                                                        <input type="hidden" name="listing_id" value="<?= (int) $listing['id'] ?>">
                                                        <select class="form-select form-select-sm" name="status" aria-label="Listing status">
                                                            <?php foreach (['available', 'paused', 'sold', 'expired'] as $status): ?>
                                                                <option value="<?= e($status) ?>" <?= $listing['status'] === $status ? 'selected' : '' ?>><?= e(humanize($status)) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button class="btn btn-sm btn-outline-dark" type="submit">Set</button>
                                                    </form>
                                                    <a class="btn btn-sm btn-outline-secondary" href="edit-listing.php?id=<?= (int) $listing['id'] ?>">Edit</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'orders'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=admin_orders&amp;format=csv"><i class="bi bi-download me-1"></i>Download settlements CSV</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=admin_orders&amp;format=print"><i class="bi bi-printer me-1"></i>Print report</a></div>
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Order value</span><strong class="bb-stat-value"><?= e(format_price($metrics['gross_sales'] ?? 0)) ?></strong><span class="bb-stat-meta"><?= (int) ($metrics['total_orders'] ?? 0) ?> orders</span></div></div></div>
                        <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Commission total</span><strong class="bb-stat-value"><?= e(format_price($metrics['commission_total'] ?? 0)) ?></strong><span class="bb-stat-meta">All non-cancelled orders</span></div></div></div>
                        <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Commission earned</span><strong class="bb-stat-value"><?= e(format_price($metrics['commission_earned'] ?? 0)) ?></strong><span class="bb-stat-meta">Completed orders</span></div></div></div>
                        <div class="col-6 col-xl-3"><div class="card bb-stat-card border-0 h-100"><div class="card-body"><span class="bb-stat-label">Seller net due</span><strong class="bb-stat-value"><?= e(format_price($metrics['seller_net'] ?? 0)) ?></strong><span class="bb-stat-meta">Completed orders</span></div></div></div>
                    </div>

                    <div class="card bb-card border-0">
                        <div class="card-header bg-transparent small text-secondary">
                            Record a refund as complete only after processing it with the original payment provider or bank.
                        </div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Order</th><th>Parties</th><th>Amount</th><th>Commission</th><th>Settlement</th></tr></thead>
                                <tbody>
                                    <?php if (!$orders): ?>
                                        <tr><td colspan="5" class="text-center text-secondary py-4">No orders yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($orders as $order): ?>
                                        <tr>
                                            <td>
                                                <a class="fw-semibold text-dark text-decoration-none" href="bike.php?id=<?= (int) $order['bike_id'] ?>"><?= e($order['title']) ?></a>
                                                <div class="small text-secondary"><?= e($order['order_number']) ?> · <?= e(humanize($order['source'])) ?> · <?= e(format_datetime($order['created_at'])) ?></div>
                                                <?php if (!empty($order['carrier_name'])): ?>
                                                    <div class="small text-secondary"><i class="bi bi-truck me-1" aria-hidden="true"></i><?= e($order['origin_city']) ?> → <?= e($order['delivery_city']) ?> · <?= e($order['carrier_name']) ?> · Collect at <?= e($order['pickup_location']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small">
                                                <div><strong>Buyer:</strong> <?= e($order['buyer_name']) ?></div>
                                                <div><strong>Seller:</strong> <?= e($order['seller_name']) ?></div>
                                            </td>
                                            <td>
                                                <div><?= e(format_price($order['amount'])) ?></div>
                                                <div class="small text-secondary">Net <?= e(format_price($order['seller_payout'])) ?></div>
                                            </td>
                                            <td>
                                                <div><?= e(format_price($order['commission_amount'])) ?></div>
                                                <div class="small text-secondary"><?= e(format_percent((float) $order['commission_rate'])) ?> rate</div>
                                            </td>
                                            <td>
                                                <?php
                                                $orderStatusOptions = ['pending', 'confirmed'];
                                                if (($order['escrow_status'] ?? '') === 'released' || $order['status'] === 'completed') {
                                                    $orderStatusOptions[] = 'completed';
                                                }
                                                $orderStatusOptions[] = 'cancelled';

                                                $paymentStatusOptions = ['pending', 'advance_paid'];
                                                if (
                                                    $order['status'] === 'completed'
                                                    || ($order['payment_status'] ?? '') === 'paid'
                                                    || ($order['escrow_status'] ?? '') === 'released'
                                                    || ($order['payment_balance_status'] ?? '') === 'paid'
                                                ) {
                                                    $paymentStatusOptions[] = 'paid';
                                                }
                                                $paymentStatusOptions[] = 'refund_pending';
                                                $paymentStatusOptions[] = 'refunded';
                                                $sellerBankReady = seller_bank_ready([
                                                    'bank_name'                => $order['seller_bank_name'] ?? null,
                                                    'bank_account_title'       => $order['seller_bank_account_title'] ?? null,
                                                    'bank_account_number'      => $order['seller_bank_account_number'] ?? null,
                                                    'bank_verification_status' => $order['seller_bank_verification_status'] ?? null,
                                                ]);
                                                ?>
                                                <div class="d-flex flex-wrap gap-1 mb-2">
                                                    <?= status_badge($order['status'], humanize($order['status'])) ?>
                                                    <?= status_badge($order['inspection_status'], $order['inspection_status'] === 'pending' ? 'Inspection pending' : 'Inspection ' . humanize($order['inspection_status'])) ?>
                                                    <?= status_badge($order['arrival_status'] ?? 'pending', ($order['arrival_status'] ?? 'pending') === 'arrived' ? 'Arrived at carrier' : 'Awaiting arrival') ?>
                                                    <?= status_badge($order['escrow_status'] ?? 'pending', 'Escrow ' . humanize($order['escrow_status'] ?? 'pending')) ?>
                                                    <?= status_badge($order['payment_status'] ?? 'pending', 'Payment ' . humanize($order['payment_status'] ?? 'pending')) ?>
                                                    <?= status_badge($order['payment_balance_status'] ?? 'pending', 'Balance ' . humanize($order['payment_balance_status'] ?? 'pending')) ?>
                                                    <?php if (($order['refund_status'] ?? 'not_required') !== 'not_required'): ?>
                                                        <?= status_badge($order['refund_status'], 'Refund ' . humanize($order['refund_status'])) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if (!empty($order['receipt_number'])): ?>
                                                    <div class="small mb-1">
                                                        <i class="bi bi-receipt me-1"></i>Receipt <strong><?= e($order['receipt_number']) ?></strong>
                                                        · <a href="receipt.php?order_id=<?= (int) $order['id'] ?>" target="_blank" rel="noopener">View receipt</a>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($order['payment_balance_reference'])): ?>
                                                    <div class="small text-secondary mb-1">
                                                        Balance via <?= e(humanize((string) ($order['payment_balance_method'] ?? '—'))) ?>
                                                        · Ref <span class="font-monospace"><?= e($order['payment_balance_reference']) ?></span>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($order['released_at'])): ?>
                                                    <div class="small text-success mb-1">Released <?= e(format_datetime($order['released_at'])) ?> · Ref <?= e($order['payment_release_reference'] ?: '—') ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($order['refund_due_at'])): ?>
                                                    <div class="small text-secondary mb-2">Refund due <?= e(format_datetime($order['refund_due_at'])) ?></div>
                                                <?php endif; ?>

                                                <?php if ($order['status'] === 'confirmed' && ($order['arrival_status'] ?? 'pending') === 'pending' && in_array($order['payment_status'] ?? '', ['advance_paid', 'paid'], true)): ?>
                                                    <form method="post" action="admin.php" class="mb-2">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="escrow_arrived">
                                                        <input type="hidden" name="return_tab" value="orders">
                                                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                        <div class="d-flex gap-1">
                                                            <input class="form-control form-control-sm" name="arrival_note" maxlength="500" placeholder="Carrier arrival note (optional)" aria-label="Carrier arrival note">
                                                            <button class="btn btn-sm btn-info text-nowrap" type="submit"><i class="bi bi-truck me-1"></i>Mark arrived</button>
                                                        </div>
                                                    </form>
                                                <?php elseif (($order['arrival_status'] ?? 'pending') === 'arrived' && $order['inspection_status'] === 'accepted' && ($order['payment_balance_status'] ?? 'pending') === 'submitted'): ?>
                                                    <form method="post" action="admin.php" class="mb-2">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="escrow_verify_balance">
                                                        <input type="hidden" name="return_tab" value="orders">
                                                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                        <div class="small mb-1">Verify bank transfer of <strong><?= e(format_price($order['balance_due'])) ?></strong> (ref <?= e($order['payment_balance_reference'] ?: '—') ?>).</div>
                                                        <div class="d-flex gap-1">
                                                            <input class="form-control form-control-sm" name="verification_note" maxlength="500" placeholder="Verification note (optional)" aria-label="Verification note">
                                                            <button class="btn btn-sm btn-warning text-nowrap" type="submit"><i class="bi bi-check2-circle me-1"></i>Verify balance</button>
                                                        </div>
                                                    </form>
                                                <?php elseif (($order['escrow_status'] ?? '') === 'balance_held' && ($order['payment_balance_status'] ?? '') === 'paid'): ?>
                                                    <?php if ($sellerBankReady): ?>
                                                        <form method="post" action="admin.php" class="mb-2">
                                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                            <input type="hidden" name="action" value="escrow_release">
                                                            <input type="hidden" name="return_tab" value="orders">
                                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                            <div class="small mb-1">
                                                                Held: <strong><?= e(format_price($order['balance_due'])) ?></strong> balance +
                                                                advance <?= e(format_price($order['advance_amount'])) ?>.
                                                                Release to seller: <strong><?= e(format_price($order['seller_payout'])) ?></strong>
                                                                (commission <?= e(format_price($order['commission_amount'])) ?>)
                                                                · <?= e($order['seller_bank_name'] ?: 'Bank') ?> <?= e(mask_bank_account($order['seller_bank_account_number'] ?? '')) ?>.
                                                            </div>
                                                            <div class="row g-1">
                                                                <div class="col-5">
                                                                    <select class="form-select form-select-sm" name="method" aria-label="Release method">
                                                                        <?php foreach (['bank_transfer', 'jazzcash', 'easypaisa', 'cash', 'other'] as $releaseMethod): ?>
                                                                            <option value="<?= e($releaseMethod) ?>"><?= e(humanize($releaseMethod)) ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                                <div class="col-7">
                                                                    <input class="form-control form-control-sm" name="reference_code" maxlength="100" placeholder="Payout reference" required aria-label="Payout reference">
                                                                </div>
                                                                <div class="col-12">
                                                                    <input class="form-control form-control-sm" name="release_note" maxlength="500" placeholder="Release note (optional)" aria-label="Release note">
                                                                </div>
                                                                <div class="col-12">
                                                                    <button class="btn btn-sm btn-success w-100" type="submit" data-confirm="Release the seller net payout and mark this order complete?"><i class="bi bi-cash-coin me-1"></i>Release to seller</button>
                                                                </div>
                                                            </div>
                                                        </form>
                                                    <?php else: ?>
                                                        <div class="alert alert-warning small py-2 mb-2">
                                                            Balance is held in escrow, but this seller's bank details are not verified.
                                                            <a class="alert-link" href="admin-seller.php?id=<?= (int) $order['seller_id'] ?>">Verify seller bank</a> before releasing.
                                                        </div>
                                                    <?php endif; ?>
                                                <?php endif; ?>

                                                <details class="small">
                                                    <summary class="text-secondary mb-2">Manual order status controls</summary>
                                                    <form method="post" action="admin.php" class="row g-1" style="min-width: 260px;">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="order_update">
                                                        <input type="hidden" name="return_tab" value="orders">
                                                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                        <div class="col-6">
                                                            <label class="visually-hidden" for="order-status-<?= (int) $order['id'] ?>">Order status</label>
                                                            <select class="form-select form-select-sm" id="order-status-<?= (int) $order['id'] ?>" name="order_status" aria-label="Order status">
                                                                <?php foreach ($orderStatusOptions as $status): ?>
                                                                    <option value="<?= e($status) ?>" <?= $order['status'] === $status ? 'selected' : '' ?>><?= e(humanize($status)) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="visually-hidden" for="payment-status-<?= (int) $order['id'] ?>">Payment status</label>
                                                            <select class="form-select form-select-sm" id="payment-status-<?= (int) $order['id'] ?>" name="payment_status" aria-label="Payment status">
                                                                <?php foreach ($paymentStatusOptions as $status): ?>
                                                                    <option value="<?= e($status) ?>" <?= ($order['payment_status'] ?? 'pending') === $status ? 'selected' : '' ?>><?= e(humanize($status)) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="visually-hidden" for="inspection-status-<?= (int) $order['id'] ?>">Inspection status</label>
                                                            <select class="form-select form-select-sm" id="inspection-status-<?= (int) $order['id'] ?>" name="inspection_status" aria-label="Inspection status">
                                                                <?php foreach (['pending', 'accepted', 'rejected'] as $status): ?>
                                                                    <option value="<?= e($status) ?>" <?= $order['inspection_status'] === $status ? 'selected' : '' ?>><?= $status === 'pending' ? 'Awaiting inspection' : 'Inspection ' . e(humanize($status)) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="visually-hidden" for="refund-status-<?= (int) $order['id'] ?>">Refund status</label>
                                                            <select class="form-select form-select-sm" id="refund-status-<?= (int) $order['id'] ?>" name="refund_status" aria-label="Refund status">
                                                                <?php foreach (['not_required', 'pending', 'processing', 'refunded'] as $status): ?>
                                                                    <option value="<?= e($status) ?>" <?= ($order['refund_status'] ?? 'not_required') === $status ? 'selected' : '' ?>><?= $status === 'not_required' ? 'No refund' : 'Refund ' . e(humanize($status)) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="visually-hidden" for="payout-status-<?= (int) $order['id'] ?>">Payout status</label>
                                                            <select class="form-select form-select-sm" id="payout-status-<?= (int) $order['id'] ?>" name="payout_status" aria-label="Payout status">
                                                                <option value="pending" <?= $order['payout_status'] === 'pending' ? 'selected' : '' ?>>Payout pending</option>
                                                                <option value="paid" <?= $order['payout_status'] === 'paid' ? 'selected' : '' ?>>Payout paid</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <button class="btn btn-sm btn-dark w-100" type="submit">Update</button>
                                                        </div>
                                                    </form>
                                                </details>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'delivery_quotes'): ?>
                    <div class="card bb-card border-0">
                        <div class="card-header bg-transparent d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                            <div>
                                <h2 class="h5 mb-1">Carrier-office collection quotes</h2>
                                <p class="small text-secondary mb-0">Set a route-specific transport price and the office where the buyer collects the bike.</p>
                            </div>
                            <span class="badge text-bg-warning"><?= $pendingDeliveryQuotes ?> awaiting quote</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Bike & route</th>
                                        <th>Buyer / seller</th>
                                        <th>Status</th>
                                        <th>Carrier quote</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$deliveryQuotes): ?>
                                        <tr><td colspan="4" class="text-center text-secondary py-4">No delivery quotes requested.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($deliveryQuotes as $quote): ?>
                                        <tr>
                                            <td>
                                                <strong class="d-block"><?= e($quote['title']) ?></strong>
                                                <span class="small text-secondary"><?= e($quote['origin_city']) ?> → <?= e($quote['destination_city']) ?></span>
                                                <?php if ($quote['order_number']): ?>
                                                    <div class="small"><a href="admin.php?tab=orders"><?= e($quote['order_number']) ?></a></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small">
                                                <div><strong>Buyer:</strong> <?= e($quote['buyer_name']) ?> <span class="text-secondary">(<?= e($quote['buyer_email']) ?>)</span></div>
                                                <div><strong>Seller:</strong> <?= e($quote['seller_name']) ?></div>
                                            </td>
                                            <td>
                                                <?= status_badge($quote['status'], humanize($quote['status'])) ?>
                                                <?php if ($quote['fee'] !== null): ?>
                                                    <div class="small mt-1"><?= e(format_price($quote['fee'])) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (in_array($quote['status'], ['requested', 'quoted'], true)): ?>
                                                    <form method="post" action="admin.php" class="row g-2" style="min-width: 360px;">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="delivery_quote_save">
                                                        <input type="hidden" name="return_tab" value="delivery_quotes">
                                                        <input type="hidden" name="quote_id" value="<?= (int) $quote['id'] ?>">
                                                        <div class="col-md-4">
                                                            <label class="visually-hidden" for="delivery-fee-<?= (int) $quote['id'] ?>">Delivery fee in PKR</label>
                                                            <input class="form-control form-control-sm" id="delivery-fee-<?= (int) $quote['id'] ?>" name="fee" type="number" min="1" step="0.01" value="<?= e($quote['fee'] ?? '') ?>" placeholder="Fee (PKR)" required>
                                                        </div>
                                                        <div class="col-md-8">
                                                            <label class="visually-hidden" for="delivery-carrier-<?= (int) $quote['id'] ?>">Transport company</label>
                                                            <input class="form-control form-control-sm" id="delivery-carrier-<?= (int) $quote['id'] ?>" name="carrier_name" maxlength="150" value="<?= e($quote['carrier_name'] ?? '') ?>" placeholder="Transport company" required>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="visually-hidden" for="delivery-pickup-<?= (int) $quote['id'] ?>">Carrier collection office</label>
                                                            <input class="form-control form-control-sm" id="delivery-pickup-<?= (int) $quote['id'] ?>" name="pickup_location" maxlength="255" value="<?= e($quote['pickup_location'] ?? '') ?>" placeholder="Collection office in destination city" required>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="visually-hidden" for="delivery-note-<?= (int) $quote['id'] ?>">Quote notes</label>
                                                            <input class="form-control form-control-sm" id="delivery-note-<?= (int) $quote['id'] ?>" name="quote_note" maxlength="500" value="<?= e($quote['quote_note'] ?? '') ?>" placeholder="Optional collection instructions">
                                                        </div>
                                                        <div class="col-12">
                                                            <button class="btn btn-sm btn-danger w-100" type="submit">Send / update quote</button>
                                                        </div>
                                                    </form>
                                                <?php else: ?>
                                                    <div class="small"><?= e($quote['carrier_name'] ?? 'Transport company not recorded') ?></div>
                                                    <div class="small text-secondary"><?= e($quote['pickup_location'] ?? 'Collection office not recorded') ?></div>
                                                    <?php if ($quote['quote_note']): ?><div class="small text-secondary"><?= e($quote['quote_note']) ?></div><?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'agreements'): ?>
                    <div class="row g-4">
                        <div class="col-xl-5">
                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Create or update agreement</h2></div>
                                <div class="card-body">
                                    <form method="post" action="admin.php" class="row g-3">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="agreement_save">
                                        <input type="hidden" name="return_tab" value="agreements">
                                        <div class="col-12">
                                            <label class="form-label" for="agreement-seller">Seller</label>
                                            <select class="form-select" id="agreement-seller" name="seller_id" required>
                                                <option value="">Choose a seller</option>
                                                <?php foreach ($sellers as $seller): ?>
                                                    <option value="<?= (int) $seller['id'] ?>"><?= e($seller['full_name']) ?> — <?= e($seller['business_name'] ?: $seller['email']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="agreement-title">Title</label>
                                            <input class="form-control" id="agreement-title" name="title" maxlength="180" required placeholder="Standard seller agreement 2026">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="commission_rate">Commission %</label>
                                            <input class="form-control" type="number" id="commission_rate" name="commission_rate" min="0" max="50" step="0.01" value="<?= e(number_format(default_commission_rate(), 2, '.', '')) ?>" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="agreement-status">Status</label>
                                            <select class="form-select" id="agreement-status" name="status">
                                                <option value="draft">Draft</option>
                                                <option value="pending">Pending</option>
                                                <option value="active" selected>Active</option>
                                                <option value="ended">Ended</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="starts_at">Starts</label>
                                            <input class="form-control" type="date" id="starts_at" name="starts_at" value="<?= e(date('Y-m-d')) ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="ends_at">Ends</label>
                                            <input class="form-control" type="date" id="ends_at" name="ends_at">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="terms">Terms</label>
                                            <textarea class="form-control" id="terms" name="terms" rows="4" maxlength="5000" placeholder="Commission, payout schedule, listing standards…"></textarea>
                                        </div>
                                        <div class="col-12">
                                            <button class="btn btn-danger w-100" type="submit"><i class="bi bi-file-earmark-plus me-1"></i>Save agreement</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-7">
                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">All agreements</h2></div>
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead><tr><th>Seller</th><th>Agreement</th><th>Rate</th><th>Dates</th><th>Status</th><th></th></tr></thead>
                                        <tbody>
                                            <?php if (!$agreements): ?>
                                                <tr><td colspan="6" class="text-center text-secondary py-4">No agreements yet.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach ($agreements as $agreement): ?>
                                                <tr>
                                                    <td><a class="text-dark text-decoration-none" href="admin-seller.php?id=<?= (int) $agreement['seller_id'] ?>"><?= e($agreement['seller_name']) ?></a></td>
                                                    <td>
                                                        <strong class="small"><?= e($agreement['title']) ?></strong>
                                                        <?php if ($agreement['terms']): ?><div class="small text-secondary"><?= e(mb_strimwidth((string) $agreement['terms'], 0, 80, '…')) ?></div><?php endif; ?>
                                                    </td>
                                                    <td class="fw-semibold"><?= e(format_percent((float) $agreement['commission_rate'])) ?></td>
                                                    <td class="small"><?= $agreement['starts_at'] ? e(format_datetime($agreement['starts_at'])) : 'Any' ?><br><?= $agreement['ends_at'] ? 'to ' . e(format_datetime($agreement['ends_at'])) : 'Open ended' ?></td>
                                                    <td><?= status_badge($agreement['status']) ?></td>
                                                    <td>
                                                        <?php if ($agreement['status'] === 'active'): ?>
                                                            <form method="post" action="admin.php">
                                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                                <input type="hidden" name="action" value="agreement_end">
                                                                <input type="hidden" name="return_tab" value="agreements">
                                                                <input type="hidden" name="agreement_id" value="<?= (int) $agreement['id'] ?>">
                                                                <button class="btn btn-sm btn-outline-danger" type="submit" data-confirm="End this agreement? The default rate will apply.">End</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($tab === 'payouts'): ?>
                    <div class="row g-4">
                        <div class="col-xl-5">
                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Record a seller payout</h2></div>
                                <div class="card-body">
                                    <form method="post" action="admin.php" class="row g-3">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="payout_save">
                                        <input type="hidden" name="return_tab" value="payouts">
                                        <div class="col-12">
                                            <label class="form-label" for="payout-seller">Seller</label>
                                            <select class="form-select" id="payout-seller" name="seller_id" required>
                                                <option value="">Choose a seller</option>
                                                <?php foreach ($sellers as $seller): ?>
                                                    <option value="<?= (int) $seller['id'] ?>"><?= e($seller['full_name']) ?> — due <?= e(format_price(max(0, (float) $seller['seller_net']))) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="payout-amount">Amount (PKR)</label>
                                            <input class="form-control" type="number" id="payout-amount" name="amount" min="1" step="0.01" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="payout-method">Method</label>
                                            <select class="form-select" id="payout-method" name="method">
                                                <?php foreach (['bank_transfer', 'jazzcash', 'easypaisa', 'cash', 'other'] as $method): ?>
                                                    <option value="<?= e($method) ?>"><?= e(humanize($method)) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="payout-status">Status</label>
                                            <select class="form-select" id="payout-status" name="status">
                                                <option value="pending">Pending</option>
                                                <option value="paid" selected>Paid</option>
                                                <option value="cancelled">Cancelled</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="reference_code">Reference</label>
                                            <input class="form-control" id="reference_code" name="reference_code" maxlength="100">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="payout-note">Note</label>
                                            <input class="form-control" id="payout-note" name="note" maxlength="500">
                                        </div>
                                        <div class="col-12">
                                            <div class="alert alert-light border small mb-0">
                                                <i class="bi bi-bank me-1"></i>The seller's bank details must be verified before a payout can be recorded. A paid payout also requires a payout reference; the verified bank snapshot is saved with the payout.
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <button class="btn btn-danger w-100" type="submit"><i class="bi bi-cash-coin me-1"></i>Save payout</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-7">
                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Payout history</h2></div>
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead><tr><th>Seller</th><th>Date</th><th>Method</th><th>Reference</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                                        <tbody>
                                            <?php if (!$payouts): ?>
                                                <tr><td colspan="7" class="text-center text-secondary py-4">No payouts recorded yet.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach ($payouts as $payout): ?>
                                                <tr>
                                                    <td>
                                                        <a class="text-dark text-decoration-none" href="admin-seller.php?id=<?= (int) $payout['seller_id'] ?>"><?= e($payout['seller_name']) ?></a>
                                                        <?php if (!empty($payout['bank_account_number'])): ?>
                                                            <div class="small text-secondary font-monospace"><?= e(trim(($payout['bank_name'] ?? '') . ' · ' . mask_bank_account($payout['bank_account_number']))) ?></div>
                                                        <?php endif; ?>
                                                        <?php if (!empty($payout['order_id'])): ?>
                                                            <div class="small text-secondary">Escrow release · order #<?= (int) $payout['order_id'] ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="small"><?= e(format_datetime($payout['created_at'])) ?></td>
                                                    <td><?= e(humanize($payout['method'])) ?></td>
                                                    <td class="small"><?= e($payout['reference_code'] ?: '—') ?></td>
                                                    <td class="fw-semibold">
                                                        <?= e(format_price($payout['amount'])) ?>
                                                        <?php if ((float) ($payout['commission_amount'] ?? 0) > 0): ?>
                                                            <div class="small text-secondary fw-normal">Commission <?= e(format_price($payout['commission_amount'])) ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= status_badge($payout['status']) ?></td>
                                                    <td>
                                                        <?php if ($payout['status'] === 'pending' && empty($payout['order_id'])): ?>
                                                            <form method="post" action="admin.php" class="d-flex flex-wrap gap-1">
                                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                                <input type="hidden" name="action" value="payout_status">
                                                                <input type="hidden" name="return_tab" value="payouts">
                                                                <input type="hidden" name="payout_id" value="<?= (int) $payout['id'] ?>">
                                                                <input type="hidden" name="status" value="paid">
                                                                <input class="form-control form-control-sm" name="reference_code" maxlength="100" value="<?= e($payout['reference_code'] ?? '') ?>" placeholder="Payout reference" required aria-label="Payout reference for <?= e($payout['seller_name']) ?>">
                                                                <button class="btn btn-sm btn-outline-success" type="submit">Mark paid</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($tab === 'reports'): ?>
                    <div class="alert alert-danger d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
                        <div>
                            <strong><i class="bi bi-shield-exclamation me-1"></i>Safety escalation.</strong>
                            Review reports, apply account restrictions, and mark police-reported cases clearly.
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge text-bg-dark"><?= count($openReports) ?> open</span>
                            <a class="btn btn-sm btn-outline-dark" href="<?= e(app_route_url('admin/reports/export?format=csv')) ?>">
                                <i class="bi bi-download me-1"></i>Download CSV
                            </a>
                            <a class="btn btn-sm btn-outline-dark" href="<?= e(app_route_url('admin/reports/export?format=print')) ?>" target="_blank" rel="noopener">
                                <i class="bi bi-printer me-1"></i>Print / Save PDF
                            </a>
                        </div>
                    </div>

                    <?php if (!$reports): ?>
                        <div class="card bb-card border-0"><div class="card-body text-center py-5">
                            <i class="bi bi-shield-check text-success" style="font-size: 2.5rem;"></i>
                            <h3 class="h5 mt-3">No reports</h3>
                            <p class="text-secondary mb-0">The marketplace has no safety reports yet.</p>
                        </div></div>
                    <?php endif; ?>

                    <?php foreach ($reports as $report): ?>
                        <div class="card bb-card border-0 mb-3">
                            <div class="card-body">
                                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                                    <div class="flex-grow-1">
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <h2 class="h5 mb-0">Report #<?= (int) $report['id'] ?></h2>
                                            <?= status_badge($report['status']) ?>
                                            <span class="badge text-bg-light text-dark"><?= e(humanize($report['category'])) ?></span>
                                        </div>
                                        <p class="text-secondary small mb-2">
                                            Filed <?= e(format_datetime($report['created_at'])) ?> by
                                            <?= e($report['reporter_name'] ?: 'deleted member') ?>
                                            against <a href="admin-seller.php?id=<?= (int) $report['reported_user_id'] ?>"><?= e($report['reported_name']) ?></a>
                                            (<?= e(humanize($report['reported_role'])) ?>).
                                            <?php if ($report['bike_title']): ?> Listing: <a href="bike.php?id=<?= (int) $report['bike_id'] ?>"><?= e($report['bike_title']) ?></a>.<?php endif; ?>
                                            <?php if ($report['order_number']): ?> Order: <?= e($report['order_number']) ?>.<?php endif; ?>
                                        </p>
                                        <p class="mb-2"><?= nl2br(e($report['details'])) ?></p>
                                        <?php if ($report['admin_note']): ?>
                                            <div class="alert alert-light border small mb-0"><strong>Admin note:</strong> <?= nl2br(e($report['admin_note'])) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-lg-end small text-secondary">
                                        <div>Trust: <?= trust_badge($report['trust_status']) ?></div>
                                        <div>Account: <?= status_badge($report['account_status']) ?></div>
                                        <?php if ($report['handler_name']): ?><div>Handled by <?= e($report['handler_name']) ?></div><?php endif; ?>
                                    </div>
                                </div>

                                <form method="post" action="admin.php" class="row g-2 mt-3 pt-3 border-top">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="report_update">
                                    <input type="hidden" name="return_tab" value="reports">
                                    <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
                                    <div class="col-md-3">
                                        <label class="form-label small" for="report-status-<?= (int) $report['id'] ?>">Status</label>
                                        <select class="form-select form-select-sm" id="report-status-<?= (int) $report['id'] ?>" name="status">
                                            <?php foreach (['open', 'reviewing', 'resolved', 'dismissed', 'police_reported'] as $status): ?>
                                                <option value="<?= e($status) ?>" <?= $report['status'] === $status ? 'selected' : '' ?>><?= e(humanize($status)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small" for="report-enforcement-<?= (int) $report['id'] ?>">Action on account</label>
                                        <select class="form-select form-select-sm" id="report-enforcement-<?= (int) $report['id'] ?>" name="enforcement">
                                            <option value="none">No extra action</option>
                                            <option value="watchlist">Watchlist</option>
                                            <option value="blocked">Block trust</option>
                                            <option value="suspend">Suspend account</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small" for="report-note-<?= (int) $report['id'] ?>">Admin note</label>
                                        <input class="form-control form-control-sm" id="report-note-<?= (int) $report['id'] ?>" name="admin_note" maxlength="3000" value="<?= e($report['admin_note'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-2 d-flex align-items-end">
                                        <button class="btn btn-sm btn-dark w-100" type="submit">Save</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>

                <?php elseif ($tab === 'feedback'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=admin_feedback&amp;format=csv"><i class="bi bi-download me-1"></i>Download CSV</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=admin_feedback&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a></div>
                    <div class="card bb-card border-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Seller</th><th>Reviewer</th><th>Rating</th><th>Comment</th><th>Status</th><th>Moderate</th></tr></thead>
                                <tbody>
                                    <?php if (!$feedback): ?>
                                        <tr><td colspan="6" class="text-center text-secondary py-4">No feedback yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($feedback as $review): ?>
                                        <tr>
                                            <td><a class="text-dark text-decoration-none" href="admin-seller.php?id=<?= (int) $review['seller_id'] ?>"><?= e($review['seller_name']) ?></a></td>
                                            <td>
                                                <div><?= e($review['reviewer_name']) ?></div>
                                                <div class="small text-secondary"><?= e($review['order_number'] ?: 'No order') ?> · <?= e(format_datetime($review['created_at'])) ?></div>
                                            </td>
                                            <td><?= rating_stars((float) $review['rating']) ?></td>
                                            <td class="small" style="min-width: 220px;"><?= nl2br(e($review['comment'] ?: '—')) ?></td>
                                            <td><?= status_badge($review['status']) ?></td>
                                            <td>
                                                <form method="post" action="admin.php">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="feedback_status">
                                                    <input type="hidden" name="return_tab" value="feedback">
                                                    <input type="hidden" name="feedback_id" value="<?= (int) $review['id'] ?>">
                                                    <select class="form-select form-select-sm" name="status" aria-label="Review status">
                                                        <?php foreach (['visible', 'hidden', 'flagged', 'removed'] as $status): ?>
                                                            <option value="<?= e($status) ?>" <?= $review['status'] === $status ? 'selected' : '' ?>><?= e(humanize($status)) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button class="btn btn-sm btn-outline-dark w-100 mt-1" type="submit">Update</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php elseif ($tab === 'activity'): ?>
                    <div class="d-flex justify-content-end gap-2 mb-3"><a class="btn btn-sm btn-outline-dark" href="dashboard/export?kind=admin_activity&amp;format=csv"><i class="bi bi-download me-1"></i>Download audit CSV</a><a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="dashboard/export?kind=admin_activity&amp;format=print"><i class="bi bi-printer me-1"></i>Print</a></div>
                    <div class="card bb-card border-0"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>When</th><th>Administrator</th><th>Action</th><th>Target</th><th>Details</th></tr></thead><tbody>
                        <?php if (!$activity): ?><tr><td colspan="5" class="text-center text-secondary py-4">No admin activity recorded yet.</td></tr><?php endif; ?>
                        <?php foreach ($activity as $entry): ?><tr><td><?= e(format_datetime((string) $entry['created_at'])) ?></td><td><?= e($entry['admin_name'] ?: 'Deleted admin') ?></td><td><?= e(humanize((string) $entry['action'])) ?></td><td><?= e($entry['target_type'] ?: '—') ?><?= !empty($entry['target_id']) ? ' #' . (int) $entry['target_id'] : '' ?></td><td><?= e($entry['details'] ?: '—') ?></td></tr><?php endforeach; ?>
                    </tbody></table></div></div>

                <?php elseif ($tab === 'notifications'): ?>
                    <div class="row g-4">
                        <div class="col-xl-5">
                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent"><h2 class="h5 mb-0">Send a notification</h2></div>
                                <div class="card-body">
                                    <form method="post" action="admin.php" class="row g-3">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="notify_send">
                                        <input type="hidden" name="return_tab" value="notifications">
                                        <div class="col-12">
                                            <label class="form-label" for="audience">Audience</label>
                                            <select class="form-select" id="audience" name="audience">
                                                <option value="all">Everyone</option>
                                                <option value="sellers">All sellers</option>
                                                <option value="verified_sellers">Verified sellers</option>
                                                <option value="pending_sellers">Sellers pending verification</option>
                                                <option value="buyers">All buyers</option>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="notification-title">Title</label>
                                            <input class="form-control" id="notification-title" name="title" maxlength="180" required>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="notification-message">Message</label>
                                            <textarea class="form-control" id="notification-message" name="message" rows="5" maxlength="5000" required></textarea>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="notification-type">Type</label>
                                            <select class="form-select" id="notification-type" name="type">
                                                <option value="info">Info</option>
                                                <option value="success">Success</option>
                                                <option value="warning">Warning</option>
                                                <option value="danger">Important alert</option>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <button class="btn btn-danger w-100" type="submit"><i class="bi bi-send me-1"></i>Send notification</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-7">
                            <div class="card bb-card border-0">
                                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                                    <h2 class="h5 mb-0">Recent notifications</h2>
                                    <span class="small text-secondary">Latest 100</span>
                                </div>
                                <div class="list-group list-group-flush bb-scroll-list">
                                    <?php if (!$notifications): ?>
                                        <div class="list-group-item text-secondary">No notifications have been sent yet.</div>
                                    <?php endif; ?>
                                    <?php foreach ($notifications as $notification): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                                <strong class="small"><?= e($notification['title']) ?></strong>
                                                <span class="small text-secondary"><?= e(format_datetime($notification['created_at'])) ?></span>
                                            </div>
                                            <div class="small text-secondary mb-1">To <?= e($notification['user_name']) ?> (<?= e(humanize($notification['user_role'])) ?>)<?= $notification['creator_name'] ? ' · by ' . e($notification['creator_name']) : '' ?></div>
                                            <p class="small mb-1"><?= nl2br(e(mb_strimwidth((string) $notification['message'], 0, 280, '…'))) ?></p>
                                            <div class="d-flex gap-1">
                                                <?= status_badge($notification['type'], humanize($notification['type'])) ?>
                                                <?= $notification['is_read'] ? status_badge('resolved', 'Read') : status_badge('pending', 'Unread') ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php else: ?>
                    <div class="card bb-card border-0">
                        <div class="card-header bg-transparent"><h2 class="h5 mb-0">Admin audit trail</h2></div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Target</th><th>Details</th></tr></thead>
                                <tbody>
                                    <?php if (!$activity): ?>
                                        <tr><td colspan="5" class="text-center text-secondary py-4">No admin activity recorded yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($activity as $entry): ?>
                                        <tr>
                                            <td class="small"><?= e(format_datetime($entry['created_at'])) ?></td>
                                            <td><?= e($entry['admin_name'] ?: 'System') ?></td>
                                            <td><?= status_badge('info', humanize($entry['action'])) ?></td>
                                            <td class="small"><?= e(humanize($entry['target_type'])) ?><?= $entry['target_id'] ? ' #' . (int) $entry['target_id'] : '' ?></td>
                                            <td class="small"><?= nl2br(e($entry['details'] ?: '—')) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php require VIEW_PATH . '/footer.php'; ?>
