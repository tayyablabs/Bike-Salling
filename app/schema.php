<?php

declare(strict_types=1);

/**
 * Lightweight schema upgrade helper.
 *
 * Existing installations get the new marketplace tables and columns on their
 * first request. Fresh installations still use database/setup.sql. Set
 * BB_AUTO_MIGRATE=0 to disable this and apply schema changes deliberately.
 */

function schema_table_exists(PDO $pdo, string $table): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
    );
    $statement->execute(['table' => $table]);

    return (int) $statement->fetchColumn() > 0;
}

function schema_column_exists(PDO $pdo, string $table, string $column): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $statement->execute([
        'table'  => $table,
        'column' => $column,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function schema_column_type(PDO $pdo, string $table, string $column): string
{
    $statement = $pdo->prepare(
        'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $statement->execute([
        'table'  => $table,
        'column' => $column,
    ]);

    return (string) ($statement->fetchColumn() ?: '');
}

function schema_index_exists(PDO $pdo, string $table, string $index): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index'
    );
    $statement->execute([
        'table' => $table,
        'index' => $index,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

/**
 * Bring the application schema up to the marketplace release.
 */
function ensure_application_schema(): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    if (!config('app.auto_migrate', true)) {
        return;
    }

    $pdo = db();

    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS bb_schema_meta (
                meta_key VARCHAR(80) NOT NULL PRIMARY KEY,
                meta_value VARCHAR(190) NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $version = (string) $pdo->query(
            "SELECT meta_value FROM bb_schema_meta WHERE meta_key = 'schema_version' LIMIT 1"
        )->fetchColumn();

        if (!schema_column_exists($pdo, 'bb_users', 'google_sub')) {
            $pdo->exec('ALTER TABLE bb_users ADD COLUMN google_sub VARCHAR(191) NULL AFTER email');
        }

        if (!schema_index_exists($pdo, 'bb_users', 'uq_bb_users_google_sub')) {
            $pdo->exec('ALTER TABLE bb_users ADD UNIQUE KEY uq_bb_users_google_sub (google_sub)');
        }

        if ($version === '2026_12_google_auth') {
            return;
        }

        $userColumns = [
            'cnic'                => "ALTER TABLE bb_users ADD COLUMN cnic VARCHAR(20) NULL AFTER phone",
            'business_name'       => "ALTER TABLE bb_users ADD COLUMN business_name VARCHAR(150) NULL AFTER cnic",
            'business_address'    => "ALTER TABLE bb_users ADD COLUMN business_address VARCHAR(255) NULL AFTER business_name",
            'city'                => "ALTER TABLE bb_users ADD COLUMN city VARCHAR(100) NULL AFTER business_address",
            'seller_bio'          => "ALTER TABLE bb_users ADD COLUMN seller_bio TEXT NULL AFTER city",
            'verification_status' => "ALTER TABLE bb_users ADD COLUMN verification_status ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified' AFTER status",
            'verified_at'         => "ALTER TABLE bb_users ADD COLUMN verified_at DATETIME NULL AFTER verification_status",
            'verification_note'   => "ALTER TABLE bb_users ADD COLUMN verification_note VARCHAR(500) NULL AFTER verified_at",
            'trust_status'        => "ALTER TABLE bb_users ADD COLUMN trust_status ENUM('normal','watchlist','reported','blocked') NOT NULL DEFAULT 'normal' AFTER verification_note",
        ];

        foreach ($userColumns as $column => $sql) {
            if (!schema_column_exists($pdo, 'bb_users', $column)) {
                $pdo->exec($sql);
            }
        }

        $statusType = schema_column_type($pdo, 'bb_bikes', 'status');

        if (!str_contains($statusType, "'paused'")) {
            $pdo->exec(
                "ALTER TABLE bb_bikes MODIFY status
                 ENUM('available','paused','reserved','sold','pending','expired')
                 NOT NULL DEFAULT 'available'"
            );
        }

        $orderColumns = [
            'commission_rate'   => "ALTER TABLE bb_orders ADD COLUMN commission_rate DECIMAL(5,2) NOT NULL DEFAULT 3.00 AFTER source",
            'commission_amount' => "ALTER TABLE bb_orders ADD COLUMN commission_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER commission_rate",
            'seller_payout'     => "ALTER TABLE bb_orders ADD COLUMN seller_payout DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER commission_amount",
            'payout_status'     => "ALTER TABLE bb_orders ADD COLUMN payout_status ENUM('pending','paid') NOT NULL DEFAULT 'pending' AFTER seller_payout",
            'agreement_id'      => "ALTER TABLE bb_orders ADD COLUMN agreement_id BIGINT UNSIGNED NULL AFTER payout_status",
            'payment_option'    => "ALTER TABLE bb_orders ADD COLUMN payment_option ENUM('card','bank_transfer') NOT NULL DEFAULT 'bank_transfer' AFTER agreement_id",
            'delivery_fee'      => "ALTER TABLE bb_orders ADD COLUMN delivery_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER payment_option",
            'advance_amount'    => "ALTER TABLE bb_orders ADD COLUMN advance_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER delivery_fee",
            'balance_due'       => "ALTER TABLE bb_orders ADD COLUMN balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER advance_amount",
            'inspection_status' => "ALTER TABLE bb_orders ADD COLUMN inspection_status ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending' AFTER balance_due",
            'refund_status'     => "ALTER TABLE bb_orders ADD COLUMN refund_status ENUM('not_required','pending','processing','refunded') NOT NULL DEFAULT 'not_required' AFTER inspection_status",
            'refund_due_at'     => "ALTER TABLE bb_orders ADD COLUMN refund_due_at DATETIME NULL AFTER refund_status",
            'delivery_phone'    => "ALTER TABLE bb_orders ADD COLUMN delivery_phone VARCHAR(30) NULL AFTER refund_due_at",
            'delivery_address'  => "ALTER TABLE bb_orders ADD COLUMN delivery_address VARCHAR(255) NULL AFTER delivery_phone",
            'delivery_city'     => "ALTER TABLE bb_orders ADD COLUMN delivery_city VARCHAR(100) NULL AFTER delivery_address",
            'delivery_notes'    => "ALTER TABLE bb_orders ADD COLUMN delivery_notes VARCHAR(500) NULL AFTER delivery_city",
            'balance_paid_at'   => "ALTER TABLE bb_orders ADD COLUMN balance_paid_at DATETIME NULL AFTER delivery_notes",
        ];

        foreach ($orderColumns as $column => $sql) {
            if (!schema_column_exists($pdo, 'bb_orders', $column)) {
                $pdo->exec($sql);
            }
        }

        if (!schema_index_exists($pdo, 'bb_orders', 'idx_bb_orders_agreement')) {
            $pdo->exec('ALTER TABLE bb_orders ADD KEY idx_bb_orders_agreement (agreement_id)');
        }

        if (schema_table_exists($pdo, 'bb_payments')) {
            $paymentMethodType = schema_column_type($pdo, 'bb_payments', 'method');

            if (!str_contains($paymentMethodType, "'card'")) {
                $pdo->exec(
                    "ALTER TABLE bb_payments MODIFY method
                     ENUM('cash','bank_transfer','card','jazzcash','easypaisa','cash_on_delivery')
                     NOT NULL DEFAULT 'bank_transfer'"
                );
            }

            $paymentStatusType = schema_column_type($pdo, 'bb_payments', 'status');

            if (!str_contains($paymentStatusType, "'advance_paid'")) {
                $pdo->exec(
                    "ALTER TABLE bb_payments MODIFY status
                     ENUM('pending','advance_paid','paid','failed','refund_pending','refunded')
                     NOT NULL DEFAULT 'pending'"
                );
            }

            $paymentColumns = [
                'payment_option'   => "ALTER TABLE bb_payments ADD COLUMN payment_option ENUM('card','bank_transfer') NOT NULL DEFAULT 'bank_transfer' AFTER method",
                'gateway'          => "ALTER TABLE bb_payments ADD COLUMN gateway VARCHAR(40) NULL AFTER status",
                'gateway_reference'=> "ALTER TABLE bb_payments ADD COLUMN gateway_reference VARCHAR(120) NULL AFTER gateway",
                'card_brand'       => "ALTER TABLE bb_payments ADD COLUMN card_brand VARCHAR(30) NULL AFTER gateway_reference",
                'card_last4'       => "ALTER TABLE bb_payments ADD COLUMN card_last4 CHAR(4) NULL AFTER card_brand",
                'advance_amount'   => "ALTER TABLE bb_payments ADD COLUMN advance_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER amount",
                'delivery_fee'     => "ALTER TABLE bb_payments ADD COLUMN delivery_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER advance_amount",
                'balance_due'      => "ALTER TABLE bb_payments ADD COLUMN balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER delivery_fee",
                'refund_status'    => "ALTER TABLE bb_payments ADD COLUMN refund_status ENUM('not_required','pending','processing','refunded') NOT NULL DEFAULT 'not_required' AFTER balance_due",
                'refund_due_at'    => "ALTER TABLE bb_payments ADD COLUMN refund_due_at DATETIME NULL AFTER refund_status",
                'refunded_amount'  => "ALTER TABLE bb_payments ADD COLUMN refunded_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER refund_due_at",
                'refunded_at'      => "ALTER TABLE bb_payments ADD COLUMN refunded_at DATETIME NULL AFTER refunded_amount",
                'idempotency_key'  => "ALTER TABLE bb_payments ADD COLUMN idempotency_key VARCHAR(100) NULL AFTER refunded_at",
            ];

            foreach ($paymentColumns as $column => $sql) {
                if (!schema_column_exists($pdo, 'bb_payments', $column)) {
                    $pdo->exec($sql);
                }
            }

            if (!schema_index_exists($pdo, 'bb_payments', 'uq_bb_payment_idempotency')) {
                $pdo->exec('ALTER TABLE bb_payments ADD UNIQUE KEY uq_bb_payment_idempotency (idempotency_key)');
            }
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS bb_seller_agreements (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                seller_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                terms TEXT NULL,
                commission_rate DECIMAL(5,2) NOT NULL DEFAULT 3.00,
                status ENUM('draft','pending','active','ended') NOT NULL DEFAULT 'pending',
                starts_at DATE NULL,
                ends_at DATE NULL,
                created_by BIGINT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_bb_agreements_seller (seller_id, status),
                KEY idx_bb_agreements_status (status),
                CONSTRAINT fk_bb_agreements_seller FOREIGN KEY (seller_id) REFERENCES bb_users (id) ON DELETE CASCADE,
                CONSTRAINT fk_bb_agreements_admin FOREIGN KEY (created_by) REFERENCES bb_users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS bb_notifications (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                message TEXT NOT NULL,
                type ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
                link VARCHAR(500) NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_by BIGINT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_bb_notifications_user (user_id, is_read, created_at),
                CONSTRAINT fk_bb_notifications_user FOREIGN KEY (user_id) REFERENCES bb_users (id) ON DELETE CASCADE,
                CONSTRAINT fk_bb_notifications_creator FOREIGN KEY (created_by) REFERENCES bb_users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS bb_feedback (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NULL,
                seller_id BIGINT UNSIGNED NOT NULL,
                reviewer_id BIGINT UNSIGNED NOT NULL,
                rating TINYINT UNSIGNED NOT NULL,
                comment TEXT NULL,
                status ENUM('visible','hidden','flagged','removed') NOT NULL DEFAULT 'visible',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_bb_feedback_order_reviewer (order_id, reviewer_id),
                KEY idx_bb_feedback_seller (seller_id, status),
                CONSTRAINT fk_bb_feedback_order FOREIGN KEY (order_id) REFERENCES bb_orders (id) ON DELETE SET NULL,
                CONSTRAINT fk_bb_feedback_seller FOREIGN KEY (seller_id) REFERENCES bb_users (id) ON DELETE CASCADE,
                CONSTRAINT fk_bb_feedback_reviewer FOREIGN KEY (reviewer_id) REFERENCES bb_users (id) ON DELETE CASCADE,
                CONSTRAINT chk_bb_feedback_rating CHECK (rating BETWEEN 1 AND 5)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS bb_reports (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                reporter_id BIGINT UNSIGNED NULL,
                reported_user_id BIGINT UNSIGNED NOT NULL,
                bike_id BIGINT UNSIGNED NULL,
                order_id BIGINT UNSIGNED NULL,
                category ENUM('spam','fraud','abuse','fake_listing','non_delivery','other') NOT NULL DEFAULT 'other',
                details TEXT NOT NULL,
                status ENUM('open','reviewing','resolved','dismissed','police_reported') NOT NULL DEFAULT 'open',
                admin_note TEXT NULL,
                handled_by BIGINT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_bb_reports_status (status, created_at),
                KEY idx_bb_reports_user (reported_user_id, status),
                CONSTRAINT fk_bb_reports_reporter FOREIGN KEY (reporter_id) REFERENCES bb_users (id) ON DELETE SET NULL,
                CONSTRAINT fk_bb_reports_user FOREIGN KEY (reported_user_id) REFERENCES bb_users (id) ON DELETE CASCADE,
                CONSTRAINT fk_bb_reports_bike FOREIGN KEY (bike_id) REFERENCES bb_bikes (id) ON DELETE SET NULL,
                CONSTRAINT fk_bb_reports_order FOREIGN KEY (order_id) REFERENCES bb_orders (id) ON DELETE SET NULL,
                CONSTRAINT fk_bb_reports_admin FOREIGN KEY (handled_by) REFERENCES bb_users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS bb_payouts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                seller_id BIGINT UNSIGNED NOT NULL,
                amount DECIMAL(12,2) NOT NULL,
                method ENUM('bank_transfer','jazzcash','easypaisa','cash','other') NOT NULL DEFAULT 'bank_transfer',
                reference_code VARCHAR(100) NULL,
                status ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
                note VARCHAR(500) NULL,
                created_by BIGINT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                paid_at DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_bb_payouts_seller (seller_id, status, created_at),
                CONSTRAINT fk_bb_payouts_seller FOREIGN KEY (seller_id) REFERENCES bb_users (id) ON DELETE CASCADE,
                CONSTRAINT fk_bb_payouts_admin FOREIGN KEY (created_by) REFERENCES bb_users (id) ON DELETE SET NULL,
                CONSTRAINT chk_bb_payout_amount CHECK (amount > 0)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS bb_admin_activity (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                admin_id BIGINT UNSIGNED NULL,
                action VARCHAR(80) NOT NULL,
                target_type VARCHAR(40) NULL,
                target_id BIGINT UNSIGNED NULL,
                details TEXT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_bb_admin_activity (created_at),
                CONSTRAINT fk_bb_admin_activity_user FOREIGN KEY (admin_id) REFERENCES bb_users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Existing orders predate commission tracking. Backfill them with the
        // default rate so profit reports are immediately useful.
        $pdo->exec(
            'UPDATE bb_orders
             SET commission_rate = 3.00,
                 commission_amount = ROUND(amount * 0.03, 2),
                 seller_payout = ROUND(amount - (amount * 0.03), 2)
             WHERE commission_amount = 0'
        );

        // Older orders were paid in full at handover. Record a clean
        // inspection state so the new delivery workflow does not re-open them.
        $pdo->exec(
            "UPDATE bb_orders
             SET inspection_status = CASE
                     WHEN status = 'completed' THEN 'accepted'
                     WHEN status = 'cancelled' THEN 'rejected'
                     ELSE 'pending'
                 END,
                 refund_status = CASE
                     WHEN status = 'cancelled' THEN 'pending'
                     ELSE 'not_required'
                 END,
                 balance_due = CASE WHEN status = 'completed' THEN 0 ELSE amount END
             WHERE advance_amount = 0 AND delivery_fee = 0"
        );

        $statement = $pdo->prepare(
            "INSERT INTO bb_schema_meta (meta_key, meta_value)
             VALUES ('schema_version', '2026_12_google_auth')
             ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)"
        );
        $statement->execute();
    } catch (Throwable $exception) {
        error_log('Schema upgrade failed: ' . $exception->getMessage());
        throw $exception;
    }
}
