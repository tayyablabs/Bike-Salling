<?php

declare(strict_types=1);

const SCHEMA_VERSION = '2026_12_escrow_bank';

/**
 * Lightweight schema upgrade helper.
 *
 * Existing installations get the new marketplace tables and columns on their
 * first request. Fresh installations can import database/schema.sql. Set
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

function ensure_bike_image_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bb_bike_images (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bike_id BIGINT UNSIGNED NOT NULL,
            image_path VARCHAR(500) NOT NULL,
            is_placeholder TINYINT(1) NOT NULL DEFAULT 0,
            sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_bb_bike_image_path (bike_id, image_path),
            KEY idx_bb_bike_images_order (bike_id, sort_order, id),
            CONSTRAINT fk_bb_bike_images_bike FOREIGN KEY (bike_id) REFERENCES bb_bikes (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!schema_column_exists($pdo, 'bb_bike_images', 'is_placeholder')) {
        $pdo->exec('ALTER TABLE bb_bike_images ADD COLUMN is_placeholder TINYINT(1) NOT NULL DEFAULT 0 AFTER image_path');
    }
}

function ensure_delivery_quote_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bb_delivery_quotes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            buyer_id BIGINT UNSIGNED NOT NULL,
            bike_id BIGINT UNSIGNED NOT NULL,
            seller_id BIGINT UNSIGNED NOT NULL,
            origin_city VARCHAR(100) NOT NULL,
            destination_city VARCHAR(100) NOT NULL,
            status ENUM('requested','quoted','accepted','paid','cancelled') NOT NULL DEFAULT 'requested',
            fee DECIMAL(12,2) NULL,
            carrier_name VARCHAR(150) NULL,
            pickup_location VARCHAR(255) NULL,
            quote_note VARCHAR(500) NULL,
            order_id BIGINT UNSIGNED NULL,
            quoted_at DATETIME NULL,
            accepted_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_bb_delivery_quote_buyer_bike (buyer_id, bike_id),
            KEY idx_bb_delivery_quote_status (status, created_at),
            KEY idx_bb_delivery_quote_order (order_id),
            CONSTRAINT fk_bb_delivery_quote_buyer FOREIGN KEY (buyer_id) REFERENCES bb_users (id) ON DELETE CASCADE,
            CONSTRAINT fk_bb_delivery_quote_bike FOREIGN KEY (bike_id) REFERENCES bb_bikes (id) ON DELETE CASCADE,
            CONSTRAINT fk_bb_delivery_quote_seller FOREIGN KEY (seller_id) REFERENCES bb_users (id) ON DELETE CASCADE,
            CONSTRAINT fk_bb_delivery_quote_order FOREIGN KEY (order_id) REFERENCES bb_orders (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/**
 * Add email verification and password reset storage. Existing accounts are
 * treated as already verified so the upgrade does not lock anyone out.
 */
function ensure_email_verification_schema(PDO $pdo): void
{
    $emailColumnAdded = false;

    if (!schema_column_exists($pdo, 'bb_users', 'email_verified_at')) {
        $pdo->exec('ALTER TABLE bb_users ADD COLUMN email_verified_at DATETIME NULL AFTER email');
        $emailColumnAdded = true;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bb_user_tokens (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            purpose ENUM('email_verification','password_reset') NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_bb_user_tokens_hash (token_hash),
            KEY idx_bb_user_tokens_user (user_id, purpose, created_at),
            CONSTRAINT fk_bb_user_tokens_user FOREIGN KEY (user_id) REFERENCES bb_users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if ($emailColumnAdded) {
        $pdo->exec(
            'UPDATE bb_users
             SET email_verified_at = COALESCE(created_at, NOW())
             WHERE email_verified_at IS NULL'
        );
    }

    $statement = $pdo->prepare(
        "INSERT INTO bb_schema_meta (meta_key, meta_value)
         VALUES ('schema_version', '2026_12_email_auth')
         ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)"
    );
    $statement->execute();
}

/**
 * Add OTP storage and fixed-window rate limit buckets.
 */
function ensure_otp_security_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bb_otp_codes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            purpose ENUM('email_verification','password_reset') NOT NULL,
            code_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 5,
            used_at DATETIME NULL,
            request_ip VARCHAR(45) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_bb_otp_user_purpose (user_id, purpose, created_at),
            KEY idx_bb_otp_expires (expires_at),
            KEY idx_bb_otp_ip_created (request_ip, created_at),
            CONSTRAINT fk_bb_otp_user FOREIGN KEY (user_id) REFERENCES bb_users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bb_rate_limits (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            action VARCHAR(60) NOT NULL,
            identifier_hash CHAR(64) NOT NULL,
            attempts INT UNSIGNED NOT NULL DEFAULT 0,
            window_started_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_bb_rate_limits_action_identifier (action, identifier_hash),
            KEY idx_bb_rate_limits_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $statement = $pdo->prepare(
        "INSERT INTO bb_schema_meta (meta_key, meta_value)
         VALUES ('schema_version', '2026_12_otp_security')
         ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)"
    );
    $statement->execute();
}

/**
 * Seller payout bank details and bank review state.
 */
function ensure_seller_bank_schema(PDO $pdo): void
{
    $columns = [
        'bank_name'                => "ALTER TABLE bb_users ADD COLUMN bank_name VARCHAR(150) NULL AFTER seller_bio",
        'bank_account_title'       => "ALTER TABLE bb_users ADD COLUMN bank_account_title VARCHAR(150) NULL AFTER bank_name",
        'bank_account_number'      => "ALTER TABLE bb_users ADD COLUMN bank_account_number VARCHAR(64) NULL AFTER bank_account_title",
        'bank_verification_status' => "ALTER TABLE bb_users ADD COLUMN bank_verification_status ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified' AFTER bank_account_number",
        'bank_verified_at'         => "ALTER TABLE bb_users ADD COLUMN bank_verified_at DATETIME NULL AFTER bank_verification_status",
        'bank_verification_note'   => "ALTER TABLE bb_users ADD COLUMN bank_verification_note VARCHAR(500) NULL AFTER bank_verified_at",
    ];

    foreach ($columns as $column => $sql) {
        if (!schema_column_exists($pdo, 'bb_users', $column)) {
            $pdo->exec($sql);
        }
    }
}

/**
 * Escrow arrival/balance-payment tracking, receipts, and release payouts.
 */
function ensure_escrow_schema(PDO $pdo): void
{
    $orderColumns = [
        'arrival_status' => "ALTER TABLE bb_orders ADD COLUMN arrival_status ENUM('pending','arrived') NOT NULL DEFAULT 'pending' AFTER inspection_status",
        'arrived_at'     => "ALTER TABLE bb_orders ADD COLUMN arrived_at DATETIME NULL AFTER arrival_status",
        'escrow_status'  => "ALTER TABLE bb_orders ADD COLUMN escrow_status ENUM('pending','advance_held','balance_held','refund_pending','released','refunded') NOT NULL DEFAULT 'pending' AFTER arrived_at",
        'released_at'    => "ALTER TABLE bb_orders ADD COLUMN released_at DATETIME NULL AFTER escrow_status",
        'receipt_number' => "ALTER TABLE bb_orders ADD COLUMN receipt_number VARCHAR(40) NULL AFTER released_at",
    ];

    foreach ($orderColumns as $column => $sql) {
        if (!schema_column_exists($pdo, 'bb_orders', $column)) {
            $pdo->exec($sql);
        }
    }

    if (!schema_index_exists($pdo, 'bb_orders', 'uq_bb_orders_receipt')) {
        $pdo->exec('ALTER TABLE bb_orders ADD UNIQUE KEY uq_bb_orders_receipt (receipt_number)');
    }

    if (schema_table_exists($pdo, 'bb_payments')) {
        $escrowType = "ENUM('pending','advance_held','balance_held','refund_pending','released','refunded') NOT NULL DEFAULT 'pending'";
        $paymentColumns = [
            'balance_status'    => "ALTER TABLE bb_payments ADD COLUMN balance_status ENUM('pending','submitted','paid','refunded') NOT NULL DEFAULT 'pending' AFTER balance_due",
            'balance_method'    => "ALTER TABLE bb_payments ADD COLUMN balance_method VARCHAR(30) NULL AFTER balance_status",
            'balance_gateway'   => "ALTER TABLE bb_payments ADD COLUMN balance_gateway VARCHAR(40) NULL AFTER balance_method",
            'balance_reference' => "ALTER TABLE bb_payments ADD COLUMN balance_reference VARCHAR(120) NULL AFTER balance_gateway",
            'balance_paid_at'   => "ALTER TABLE bb_payments ADD COLUMN balance_paid_at DATETIME NULL AFTER balance_reference",
            'escrow_status'     => "ALTER TABLE bb_payments ADD COLUMN escrow_status {$escrowType} AFTER balance_paid_at",
            'receipt_number'    => "ALTER TABLE bb_payments ADD COLUMN receipt_number VARCHAR(40) NULL AFTER escrow_status",
            'receipt_issued_at' => "ALTER TABLE bb_payments ADD COLUMN receipt_issued_at DATETIME NULL AFTER receipt_number",
            'released_at'       => "ALTER TABLE bb_payments ADD COLUMN released_at DATETIME NULL AFTER receipt_issued_at",
            'release_reference' => "ALTER TABLE bb_payments ADD COLUMN release_reference VARCHAR(120) NULL AFTER released_at",
            'release_note'      => "ALTER TABLE bb_payments ADD COLUMN release_note VARCHAR(500) NULL AFTER release_reference",
        ];

        foreach ($paymentColumns as $column => $sql) {
            if (!schema_column_exists($pdo, 'bb_payments', $column)) {
                $pdo->exec($sql);
            }
        }
    }

    if (schema_table_exists($pdo, 'bb_payouts')) {
        if (!schema_column_exists($pdo, 'bb_payouts', 'order_id')) {
            $pdo->exec('ALTER TABLE bb_payouts ADD COLUMN order_id BIGINT UNSIGNED NULL AFTER seller_id');
        }

        if (!schema_column_exists($pdo, 'bb_payouts', 'commission_amount')) {
            $pdo->exec('ALTER TABLE bb_payouts ADD COLUMN commission_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER amount');
        }

        $payoutBankColumns = [
            'bank_name'           => "ALTER TABLE bb_payouts ADD COLUMN bank_name VARCHAR(150) NULL AFTER reference_code",
            'bank_account_title'  => "ALTER TABLE bb_payouts ADD COLUMN bank_account_title VARCHAR(150) NULL AFTER bank_name",
            'bank_account_number' => "ALTER TABLE bb_payouts ADD COLUMN bank_account_number VARCHAR(64) NULL AFTER bank_account_title",
        ];

        foreach ($payoutBankColumns as $column => $sql) {
            if (!schema_column_exists($pdo, 'bb_payouts', $column)) {
                $pdo->exec($sql);
            }
        }

        if (!schema_index_exists($pdo, 'bb_payouts', 'uq_bb_payout_order')) {
            $pdo->exec('ALTER TABLE bb_payouts ADD UNIQUE KEY uq_bb_payout_order (order_id)');
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bb_escrow_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id BIGINT UNSIGNED NOT NULL,
            payment_id BIGINT UNSIGNED NULL,
            buyer_id BIGINT UNSIGNED NOT NULL,
            seller_id BIGINT UNSIGNED NOT NULL,
            event_type ENUM('advance','balance','receipt','release','refund') NOT NULL,
            status ENUM('pending','confirmed','released','refunded','failed') NOT NULL DEFAULT 'confirmed',
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            method VARCHAR(40) NULL,
            reference VARCHAR(120) NULL,
            note VARCHAR(500) NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_bb_escrow_order (order_id, created_at),
            KEY idx_bb_escrow_type (event_type, status),
            CONSTRAINT fk_bb_escrow_order FOREIGN KEY (order_id) REFERENCES bb_orders (id) ON DELETE CASCADE,
            CONSTRAINT fk_bb_escrow_payment FOREIGN KEY (payment_id) REFERENCES bb_payments (id) ON DELETE SET NULL,
            CONSTRAINT fk_bb_escrow_buyer FOREIGN KEY (buyer_id) REFERENCES bb_users (id) ON DELETE CASCADE,
            CONSTRAINT fk_bb_escrow_seller FOREIGN KEY (seller_id) REFERENCES bb_users (id) ON DELETE CASCADE,
            CONSTRAINT fk_bb_escrow_creator FOREIGN KEY (created_by) REFERENCES bb_users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Give existing orders a sensible escrow state so the new workflow can
    // continue without re-opening closed or legacy orders.
    $pdo->exec(
        "UPDATE bb_orders o
         LEFT JOIN bb_payments p ON p.order_id = o.id
         SET o.arrival_status = CASE
                 WHEN o.status IN ('completed', 'cancelled') OR o.inspection_status <> 'pending' THEN 'arrived'
                 ELSE 'pending'
             END,
             o.arrived_at = CASE
                 WHEN o.status IN ('completed', 'cancelled') OR o.inspection_status <> 'pending'
                     THEN COALESCE(o.balance_paid_at, o.updated_at)
                 ELSE NULL
             END,
             o.escrow_status = CASE
                 WHEN o.status = 'completed' THEN 'released'
                 WHEN o.status = 'cancelled' THEN
                     CASE WHEN o.refund_status = 'refunded' THEN 'refunded' ELSE 'refund_pending' END
                 WHEN p.status IN ('advance_paid', 'paid') THEN 'advance_held'
                 ELSE 'pending'
             END,
             o.released_at = CASE
                 WHEN o.status = 'completed' THEN COALESCE(o.balance_paid_at, o.updated_at)
                 ELSE o.released_at
             END
         WHERE o.escrow_status = 'pending'"
    );

    if (schema_table_exists($pdo, 'bb_payments')) {
        $pdo->exec(
            "UPDATE bb_payments p
             INNER JOIN bb_orders o ON o.id = p.order_id
             SET p.escrow_status = o.escrow_status,
                 p.balance_status = CASE
                     WHEN o.status = 'completed' OR o.balance_paid_at IS NOT NULL THEN 'paid'
                     WHEN o.escrow_status IN ('refund_pending', 'refunded') THEN 'refunded'
                     ELSE 'pending'
                 END
             WHERE p.escrow_status = 'pending'"
        );
    }
}

/**
 * Add random sample gallery images for one bike. Real uploads later replace them.
 */
function seed_placeholder_images_for_bike(PDO $pdo, int $bikeId, string $primaryImagePath, int $count = 3): int
{
    $sampleFiles = glob(PUBLIC_PATH . '/bikes/50_pakistani_bikes/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];

    if ($sampleFiles === []) {
        return 0;
    }

    shuffle($sampleFiles);
    $primary = ltrim(str_replace('\\', '/', trim($primaryImagePath)), '/');
    $used = $primary !== '' ? [$primary => true] : [];
    $insert = $pdo->prepare(
        'INSERT INTO bb_bike_images (bike_id, image_path, sort_order, is_placeholder)
         VALUES (:bike_id, :image_path, :sort_order, 1)
         ON DUPLICATE KEY UPDATE is_placeholder = VALUES(is_placeholder)'
    );
    $added = 0;

    foreach ($sampleFiles as $file) {
        $relative = 'bikes/50_pakistani_bikes/' . basename($file);

        if (isset($used[$relative])) {
            continue;
        }

        $insert->execute([
            'bike_id'     => $bikeId,
            'image_path'  => $relative,
            'sort_order'  => $added + 1,
        ]);
        $used[$relative] = true;
        $added++;

        if ($added >= $count) {
            break;
        }
    }

    return $added;
}

/**
 * Seed placeholder galleries for bikes that have no extra photos yet.
 */
function ensure_placeholder_bike_images(PDO $pdo): void
{
    $rows = $pdo->query(
        'SELECT b.id, b.image_path
         FROM bb_bikes b
         LEFT JOIN bb_bike_images i ON i.bike_id = b.id
         GROUP BY b.id, b.image_path
         HAVING COUNT(i.id) = 0'
    )->fetchAll();

    foreach ($rows as $row) {
        seed_placeholder_images_for_bike($pdo, (int) $row['id'], (string) ($row['image_path'] ?? ''), 3);
    }
}

function set_schema_version(PDO $pdo, string $version): void
{
    $statement = $pdo->prepare(
        "INSERT INTO bb_schema_meta (meta_key, meta_value)
         VALUES ('schema_version', :version)
         ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)"
    );
    $statement->execute(['version' => $version]);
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

        ensure_bike_image_schema($pdo);
        ensure_delivery_quote_schema($pdo);

        if ($version === SCHEMA_VERSION) {
            return;
        }

        if ($version === '2026_12_otp_security') {
            ensure_seller_bank_schema($pdo);
            ensure_escrow_schema($pdo);
            ensure_placeholder_bike_images($pdo);
            set_schema_version($pdo, SCHEMA_VERSION);
            return;
        }

        if ($version === '2026_12_email_auth') {
            ensure_otp_security_schema($pdo);
            ensure_seller_bank_schema($pdo);
            ensure_escrow_schema($pdo);
            ensure_placeholder_bike_images($pdo);
            set_schema_version($pdo, SCHEMA_VERSION);
            return;
        }

        if ($version === '2026_12_google_auth') {
            ensure_email_verification_schema($pdo);
            ensure_otp_security_schema($pdo);
            ensure_seller_bank_schema($pdo);
            ensure_escrow_schema($pdo);
            ensure_placeholder_bike_images($pdo);
            set_schema_version($pdo, SCHEMA_VERSION);
            return;
        }

        if (!schema_column_exists($pdo, 'bb_users', 'google_sub')) {
            $pdo->exec('ALTER TABLE bb_users ADD COLUMN google_sub VARCHAR(191) NULL AFTER email');
        }

        if (!schema_index_exists($pdo, 'bb_users', 'uq_bb_users_google_sub')) {
            $pdo->exec('ALTER TABLE bb_users ADD UNIQUE KEY uq_bb_users_google_sub (google_sub)');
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
                order_id BIGINT UNSIGNED NULL,
                amount DECIMAL(12,2) NOT NULL,
                commission_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                method ENUM('bank_transfer','jazzcash','easypaisa','cash','other') NOT NULL DEFAULT 'bank_transfer',
                reference_code VARCHAR(100) NULL,
                bank_name VARCHAR(150) NULL,
                bank_account_title VARCHAR(150) NULL,
                bank_account_number VARCHAR(64) NULL,
                status ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
                note VARCHAR(500) NULL,
                created_by BIGINT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                paid_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_bb_payout_order (order_id),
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

        ensure_email_verification_schema($pdo);
        ensure_otp_security_schema($pdo);
        ensure_seller_bank_schema($pdo);
        ensure_escrow_schema($pdo);
        ensure_placeholder_bike_images($pdo);
        set_schema_version($pdo, SCHEMA_VERSION);
    } catch (Throwable $exception) {
        error_log('Schema upgrade failed: ' . $exception->getMessage());
        throw $exception;
    }
}
