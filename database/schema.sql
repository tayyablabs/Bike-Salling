-- Bike Bazaar — production database schema (no demo data).
--
-- Creates the bb_* tables and schema version only. It does not drop
-- existing tables and does not seed demo users, bikes, orders, or an admin.
-- Use this for a fresh production database.
--
-- Usage:
--   mysql -u DB_USER -p DB_NAME < database/schema.sql
--
-- After importing, create your real administrator from the project root:
--   php scripts/create_admin.php admin@your-domain.example
--
-- Local demo/testing installs can continue to use database/setup.sql,
-- but never import setup.sql into a production database.

CREATE DATABASE IF NOT EXISTS `bike_bazaar`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `bike_bazaar`;
-- SET NAMES utf8mb4;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 0;
CREATE TABLE IF NOT EXISTS `bb_users` (
    `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name`           VARCHAR(120) NOT NULL,
    `email`               VARCHAR(190) NOT NULL,
    `email_verified_at`   DATETIME NULL,
    `google_sub`          VARCHAR(191) NULL,
    `phone`               VARCHAR(30) NULL,
    `cnic`                VARCHAR(20) NULL,
    `business_name`       VARCHAR(150) NULL,
    `business_address`    VARCHAR(255) NULL,
    `city`                VARCHAR(100) NULL,
    `seller_bio`          TEXT NULL,
    `bank_name`           VARCHAR(150) NULL,
    `bank_account_title`  VARCHAR(150) NULL,
    `bank_account_number` VARCHAR(64) NULL,
    `bank_verification_status` ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
    `bank_verified_at`    DATETIME NULL,
    `bank_verification_note` VARCHAR(500) NULL,
    `password_hash`       VARCHAR(255) NOT NULL,
    `role`                ENUM('buyer','seller','both','admin') NOT NULL DEFAULT 'buyer',
    `status`              ENUM('active','suspended') NOT NULL DEFAULT 'active',
    `verification_status` ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
    `verified_at`         DATETIME NULL,
    `verification_note`   VARCHAR(500) NULL,
    `trust_status`        ENUM('normal','watchlist','reported','blocked') NOT NULL DEFAULT 'normal',
    `created_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_users_email` (`email`),
    UNIQUE KEY `uq_bb_users_google_sub` (`google_sub`),
    KEY `idx_bb_users_verification` (`verification_status`),
    KEY `idx_bb_users_trust` (`trust_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_user_tokens` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    BIGINT UNSIGNED NOT NULL,
    `purpose`    ENUM('email_verification','password_reset') NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at`    DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_user_tokens_hash` (`token_hash`),
    KEY `idx_bb_user_tokens_user` (`user_id`, `purpose`, `created_at`),
    CONSTRAINT `fk_bb_user_tokens_user`
        FOREIGN KEY (`user_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_otp_codes` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`      BIGINT UNSIGNED NOT NULL,
    `purpose`      ENUM('email_verification','password_reset') NOT NULL,
    `code_hash`    CHAR(64) NOT NULL,
    `expires_at`   DATETIME NOT NULL,
    `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `used_at`      DATETIME NULL,
    `request_ip`   VARCHAR(45) NULL,
    `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_otp_user_purpose` (`user_id`, `purpose`, `created_at`),
    KEY `idx_bb_otp_expires` (`expires_at`),
    KEY `idx_bb_otp_ip_created` (`request_ip`, `created_at`),
    CONSTRAINT `fk_bb_otp_user`
        FOREIGN KEY (`user_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_rate_limits` (
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `action`            VARCHAR(60) NOT NULL,
    `identifier_hash`   CHAR(64) NOT NULL,
    `attempts`          INT UNSIGNED NOT NULL DEFAULT 0,
    `window_started_at` DATETIME NOT NULL,
    `expires_at`        DATETIME NOT NULL,
    `updated_at`        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_rate_limits_action_identifier` (`action`, `identifier_hash`),
    KEY `idx_bb_rate_limits_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_bikes` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `seller_id`       BIGINT UNSIGNED NOT NULL,
    `title`           VARCHAR(180) NOT NULL,
    `brand`           VARCHAR(80) NOT NULL,
    `model`           VARCHAR(100) NOT NULL,
    `model_year`      SMALLINT UNSIGNED NOT NULL,
    `engine_cc`       SMALLINT UNSIGNED NULL,
    `mileage_km`      INT UNSIGNED NOT NULL DEFAULT 0,
    `bike_condition`  ENUM('new','used') NOT NULL DEFAULT 'used',
    `description`     TEXT NULL,
    `price`           DECIMAL(12,2) NOT NULL,
    `city`            VARCHAR(100) NOT NULL DEFAULT 'Gujranwala',
    `area`            VARCHAR(120) NOT NULL DEFAULT 'Rana Colony',
    `image_path`      VARCHAR(500) NULL,
    `listing_type`    ENUM('fixed','auction') NOT NULL DEFAULT 'fixed',
    `starting_bid`    DECIMAL(12,2) NULL,
    `current_bid`     DECIMAL(12,2) NULL,
    `bid_count`       INT UNSIGNED NOT NULL DEFAULT 0,
    `bid_increment`   DECIMAL(12,2) NOT NULL DEFAULT 1000.00,
    `auction_ends_at` DATETIME NULL,
    `status`          ENUM('available','paused','reserved','sold','pending','expired') NOT NULL DEFAULT 'available',
    `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_bikes_status` (`status`),
    KEY `idx_bb_bikes_brand` (`brand`),
    KEY `idx_bb_bikes_price` (`price`),
    KEY `idx_bb_bikes_seller` (`seller_id`),
    KEY `idx_bb_bikes_created` (`created_at`),
    KEY `idx_bb_bikes_type` (`listing_type`),
    KEY `idx_bb_bikes_auction_end` (`auction_ends_at`),
    CONSTRAINT `fk_bb_bikes_seller`
        FOREIGN KEY (`seller_id`) REFERENCES `bb_users` (`id`),
    CONSTRAINT `chk_bb_bike_price` CHECK (`price` > 0),
    CONSTRAINT `chk_bb_bike_year` CHECK (`model_year` >= 1950),
    CONSTRAINT `chk_bb_bike_auction`
        CHECK (`listing_type` = 'fixed' OR (`starting_bid` IS NOT NULL AND `starting_bid` > 0 AND `auction_ends_at` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_bike_images` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bike_id` BIGINT UNSIGNED NOT NULL,
    `image_path` VARCHAR(500) NOT NULL,
    `is_placeholder` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_bike_image_path` (`bike_id`, `image_path`),
    KEY `idx_bb_bike_images_order` (`bike_id`, `sort_order`, `id`),
    CONSTRAINT `fk_bb_bike_images_bike`
        FOREIGN KEY (`bike_id`) REFERENCES `bb_bikes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_bids` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `bike_id`    BIGINT UNSIGNED NOT NULL,
    `user_id`    BIGINT UNSIGNED NOT NULL,
    `amount`     DECIMAL(12,2) NOT NULL,
    `status`     ENUM('active','won','lost') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_bids_bike` (`bike_id`, `amount`),
    KEY `idx_bb_bids_user` (`user_id`),
    KEY `idx_bb_bids_status` (`status`),
    CONSTRAINT `fk_bb_bid_bike`
        FOREIGN KEY (`bike_id`) REFERENCES `bb_bikes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_bid_user`
        FOREIGN KEY (`user_id`) REFERENCES `bb_users` (`id`),
    CONSTRAINT `chk_bb_bid_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_cart_items` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    BIGINT UNSIGNED NOT NULL,
    `bike_id`    BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_cart_user_bike` (`user_id`, `bike_id`),
    KEY `idx_bb_cart_user` (`user_id`),
    CONSTRAINT `fk_bb_cart_user`
        FOREIGN KEY (`user_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_cart_bike`
        FOREIGN KEY (`bike_id`) REFERENCES `bb_bikes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_orders` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_number`   VARCHAR(40) NOT NULL,
    `bike_id`        BIGINT UNSIGNED NOT NULL,
    `buyer_id`       BIGINT UNSIGNED NOT NULL,
    `seller_id`      BIGINT UNSIGNED NOT NULL,
    `amount`         DECIMAL(12,2) NOT NULL,
    `status`         ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
    `source`         ENUM('purchase','auction') NOT NULL DEFAULT 'purchase',
    `commission_rate`   DECIMAL(5,2) NOT NULL DEFAULT 3.00,
    `commission_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `seller_payout`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `payout_status`     ENUM('pending','paid') NOT NULL DEFAULT 'pending',
    `agreement_id`      BIGINT UNSIGNED NULL,
    `payment_option`    ENUM('card','bank_transfer') NOT NULL DEFAULT 'bank_transfer',
    `delivery_fee`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `advance_amount`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `balance_due`       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `inspection_status` ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    `arrival_status`    ENUM('pending','arrived') NOT NULL DEFAULT 'pending',
    `arrived_at`        DATETIME NULL,
    `escrow_status`     ENUM('pending','advance_held','balance_held','refund_pending','released','refunded') NOT NULL DEFAULT 'pending',
    `released_at`       DATETIME NULL,
    `receipt_number`    VARCHAR(40) NULL,
    `refund_status`     ENUM('not_required','pending','processing','refunded') NOT NULL DEFAULT 'not_required',
    `refund_due_at`     DATETIME NULL,
    `delivery_phone`    VARCHAR(30) NULL,
    `delivery_address`  VARCHAR(255) NULL,
    `delivery_city`     VARCHAR(100) NULL,
    `delivery_notes`    VARCHAR(500) NULL,
    `balance_paid_at`   DATETIME NULL,
    `winning_bid_id` BIGINT UNSIGNED NULL,
    `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_orders_number` (`order_number`),
    UNIQUE KEY `uq_bb_orders_winning_bid` (`winning_bid_id`),
    UNIQUE KEY `uq_bb_orders_receipt` (`receipt_number`),
    KEY `idx_bb_orders_bike` (`bike_id`),
    KEY `idx_bb_orders_buyer` (`buyer_id`),
    KEY `idx_bb_orders_seller` (`seller_id`),
    KEY `idx_bb_orders_status` (`status`),
    KEY `idx_bb_orders_agreement` (`agreement_id`),
    CONSTRAINT `fk_bb_order_bike`
        FOREIGN KEY (`bike_id`) REFERENCES `bb_bikes` (`id`),
    CONSTRAINT `fk_bb_order_buyer`
        FOREIGN KEY (`buyer_id`) REFERENCES `bb_users` (`id`),
    CONSTRAINT `fk_bb_order_seller`
        FOREIGN KEY (`seller_id`) REFERENCES `bb_users` (`id`),
    CONSTRAINT `fk_bb_order_winning_bid`
        FOREIGN KEY (`winning_bid_id`) REFERENCES `bb_bids` (`id`) ON DELETE SET NULL,
    CONSTRAINT `chk_bb_order_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_payments` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id`       BIGINT UNSIGNED NOT NULL,
    `method`         ENUM('cash','bank_transfer','card','jazzcash','easypaisa','cash_on_delivery') NOT NULL DEFAULT 'bank_transfer',
    `payment_option` ENUM('card','bank_transfer') NOT NULL DEFAULT 'bank_transfer',
    `amount`         DECIMAL(12,2) NOT NULL,
    `advance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `delivery_fee`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `balance_due`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `status`         ENUM('pending','advance_paid','paid','failed','refund_pending','refunded') NOT NULL DEFAULT 'pending',
    `gateway`          VARCHAR(40) NULL,
    `gateway_reference` VARCHAR(120) NULL,
    `card_brand`       VARCHAR(30) NULL,
    `card_last4`       CHAR(4) NULL,
    `balance_status`   ENUM('pending','submitted','paid','refunded') NOT NULL DEFAULT 'pending',
    `balance_method`   VARCHAR(30) NULL,
    `balance_gateway`  VARCHAR(40) NULL,
    `balance_reference` VARCHAR(120) NULL,
    `balance_paid_at`  DATETIME NULL,
    `escrow_status`    ENUM('pending','advance_held','balance_held','refund_pending','released','refunded') NOT NULL DEFAULT 'pending',
    `receipt_number`   VARCHAR(40) NULL,
    `receipt_issued_at` DATETIME NULL,
    `released_at`      DATETIME NULL,
    `release_reference` VARCHAR(120) NULL,
    `release_note`     VARCHAR(500) NULL,
    `refund_status`    ENUM('not_required','pending','processing','refunded') NOT NULL DEFAULT 'not_required',
    `refund_due_at`    DATETIME NULL,
    `refunded_amount`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `refunded_at`      DATETIME NULL,
    `idempotency_key`  VARCHAR(100) NULL,
    `reference_code` VARCHAR(100) NULL,
    `paid_at`        DATETIME NULL,
    `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_payment_order` (`order_id`),
    UNIQUE KEY `uq_bb_payment_idempotency` (`idempotency_key`),
    CONSTRAINT `fk_bb_payment_order`
        FOREIGN KEY (`order_id`) REFERENCES `bb_orders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_bb_payment_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_escrow_events` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id`   BIGINT UNSIGNED NOT NULL,
    `payment_id` BIGINT UNSIGNED NULL,
    `buyer_id`   BIGINT UNSIGNED NOT NULL,
    `seller_id`  BIGINT UNSIGNED NOT NULL,
    `event_type` ENUM('advance','balance','receipt','release','refund') NOT NULL,
    `status`     ENUM('pending','confirmed','released','refunded','failed') NOT NULL DEFAULT 'confirmed',
    `amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `method`     VARCHAR(40) NULL,
    `reference`  VARCHAR(120) NULL,
    `note`       VARCHAR(500) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_escrow_order` (`order_id`, `created_at`),
    KEY `idx_bb_escrow_type` (`event_type`, `status`),
    CONSTRAINT `fk_bb_escrow_order`
        FOREIGN KEY (`order_id`) REFERENCES `bb_orders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_escrow_payment`
        FOREIGN KEY (`payment_id`) REFERENCES `bb_payments` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bb_escrow_buyer`
        FOREIGN KEY (`buyer_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_escrow_seller`
        FOREIGN KEY (`seller_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_escrow_creator`
        FOREIGN KEY (`created_by`) REFERENCES `bb_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_delivery_quotes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `buyer_id` BIGINT UNSIGNED NOT NULL,
    `bike_id` BIGINT UNSIGNED NOT NULL,
    `seller_id` BIGINT UNSIGNED NOT NULL,
    `origin_city` VARCHAR(100) NOT NULL,
    `destination_city` VARCHAR(100) NOT NULL,
    `status` ENUM('requested','quoted','accepted','paid','cancelled') NOT NULL DEFAULT 'requested',
    `fee` DECIMAL(12,2) NULL,
    `carrier_name` VARCHAR(150) NULL,
    `pickup_location` VARCHAR(255) NULL,
    `quote_note` VARCHAR(500) NULL,
    `order_id` BIGINT UNSIGNED NULL,
    `quoted_at` DATETIME NULL,
    `accepted_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_delivery_quote_buyer_bike` (`buyer_id`, `bike_id`),
    KEY `idx_bb_delivery_quote_status` (`status`, `created_at`),
    KEY `idx_bb_delivery_quote_order` (`order_id`),
    CONSTRAINT `fk_bb_delivery_quote_buyer`
        FOREIGN KEY (`buyer_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_delivery_quote_bike`
        FOREIGN KEY (`bike_id`) REFERENCES `bb_bikes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_delivery_quote_seller`
        FOREIGN KEY (`seller_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_delivery_quote_order`
        FOREIGN KEY (`order_id`) REFERENCES `bb_orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_seller_agreements` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `seller_id`       BIGINT UNSIGNED NOT NULL,
    `title`           VARCHAR(180) NOT NULL,
    `terms`           TEXT NULL,
    `commission_rate` DECIMAL(5,2) NOT NULL DEFAULT 3.00,
    `status`          ENUM('draft','pending','active','ended') NOT NULL DEFAULT 'pending',
    `starts_at`       DATE NULL,
    `ends_at`         DATE NULL,
    `created_by`      BIGINT UNSIGNED NULL,
    `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_agreements_seller` (`seller_id`, `status`),
    KEY `idx_bb_agreements_status` (`status`),
    CONSTRAINT `fk_bb_agreements_seller` FOREIGN KEY (`seller_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_agreements_admin` FOREIGN KEY (`created_by`) REFERENCES `bb_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_notifications` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    BIGINT UNSIGNED NOT NULL,
    `title`      VARCHAR(180) NOT NULL,
    `message`    TEXT NOT NULL,
    `type`       ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
    `link`       VARCHAR(500) NULL,
    `is_read`    TINYINT(1) NOT NULL DEFAULT 0,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_notifications_user` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_bb_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_notifications_creator` FOREIGN KEY (`created_by`) REFERENCES `bb_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_feedback` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id`    BIGINT UNSIGNED NULL,
    `seller_id`   BIGINT UNSIGNED NOT NULL,
    `reviewer_id` BIGINT UNSIGNED NOT NULL,
    `rating`      TINYINT UNSIGNED NOT NULL,
    `comment`     TEXT NULL,
    `status`      ENUM('visible','hidden','flagged','removed') NOT NULL DEFAULT 'visible',
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_feedback_order_reviewer` (`order_id`, `reviewer_id`),
    KEY `idx_bb_feedback_seller` (`seller_id`, `status`),
    CONSTRAINT `fk_bb_feedback_order` FOREIGN KEY (`order_id`) REFERENCES `bb_orders` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bb_feedback_seller` FOREIGN KEY (`seller_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_feedback_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `chk_bb_feedback_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_reports` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reporter_id`      BIGINT UNSIGNED NULL,
    `reported_user_id` BIGINT UNSIGNED NOT NULL,
    `bike_id`          BIGINT UNSIGNED NULL,
    `order_id`         BIGINT UNSIGNED NULL,
    `category`         ENUM('spam','fraud','abuse','fake_listing','non_delivery','other') NOT NULL DEFAULT 'other',
    `details`          TEXT NOT NULL,
    `status`           ENUM('open','reviewing','resolved','dismissed','police_reported') NOT NULL DEFAULT 'open',
    `admin_note`       TEXT NULL,
    `handled_by`       BIGINT UNSIGNED NULL,
    `created_at`       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_reports_status` (`status`, `created_at`),
    KEY `idx_bb_reports_user` (`reported_user_id`, `status`),
    CONSTRAINT `fk_bb_reports_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `bb_users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bb_reports_user` FOREIGN KEY (`reported_user_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_reports_bike` FOREIGN KEY (`bike_id`) REFERENCES `bb_bikes` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bb_reports_order` FOREIGN KEY (`order_id`) REFERENCES `bb_orders` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bb_reports_admin` FOREIGN KEY (`handled_by`) REFERENCES `bb_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_payouts` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `seller_id`      BIGINT UNSIGNED NOT NULL,
    `order_id`       BIGINT UNSIGNED NULL,
    `amount`         DECIMAL(12,2) NOT NULL,
    `commission_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `method`         ENUM('bank_transfer','jazzcash','easypaisa','cash','other') NOT NULL DEFAULT 'bank_transfer',
    `reference_code` VARCHAR(100) NULL,
    `bank_name`      VARCHAR(150) NULL,
    `bank_account_title` VARCHAR(150) NULL,
    `bank_account_number` VARCHAR(64) NULL,
    `status`         ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
    `note`           VARCHAR(500) NULL,
    `created_by`     BIGINT UNSIGNED NULL,
    `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `paid_at`        DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bb_payout_order` (`order_id`),
    KEY `idx_bb_payouts_seller` (`seller_id`, `status`, `created_at`),
    CONSTRAINT `fk_bb_payouts_seller` FOREIGN KEY (`seller_id`) REFERENCES `bb_users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bb_payouts_admin` FOREIGN KEY (`created_by`) REFERENCES `bb_users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `chk_bb_payout_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_admin_activity` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id`    BIGINT UNSIGNED NULL,
    `action`      VARCHAR(80) NOT NULL,
    `target_type` VARCHAR(40) NULL,
    `target_id`   BIGINT UNSIGNED NULL,
    `details`     TEXT NULL,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bb_admin_activity` (`created_at`),
    CONSTRAINT `fk_bb_admin_activity_user` FOREIGN KEY (`admin_id`) REFERENCES `bb_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bb_schema_meta` (
    `meta_key`   VARCHAR(80) NOT NULL,
    `meta_value` VARCHAR(190) NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`meta_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `bb_schema_meta` (`meta_key`, `meta_value`)
VALUES ('schema_version', '2026_12_escrow_bank')
ON DUPLICATE KEY UPDATE `meta_value` = VALUES(`meta_value`);

SET FOREIGN_KEY_CHECKS = 1;
