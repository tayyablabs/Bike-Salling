-- Bike Bazaar — database schema and initial catalogue.
--
-- WARNING: Importing this file drops and recreates the application's bb_*
-- tables, then loads a demo catalogue. Back up any existing records first.
-- It is intended for a fresh/local demo database, not production data.
--
-- Usage (XAMPP):
--   /opt/lampp/bin/mysql -u root < database/setup.sql
--
-- The seeded seller/buyer accounts are catalogue owners, not shared logins.
--
-- This import also creates the demo administrator:
--   Email:    admin@bikebazaar.pk
--
-- Set/reset its password with:
--   php scripts/create_admin.php admin@bikebazaar.pk
--
-- Tested with MariaDB 10.4+ / MySQL 8.0+.

CREATE DATABASE IF NOT EXISTS `bike_bazaar`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `bike_bazaar`;
-- SET NAMES utf8mb4;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `bb_admin_activity`;
DROP TABLE IF EXISTS `bb_payouts`;
DROP TABLE IF EXISTS `bb_reports`;
DROP TABLE IF EXISTS `bb_feedback`;
DROP TABLE IF EXISTS `bb_notifications`;
DROP TABLE IF EXISTS `bb_seller_agreements`;
DROP TABLE IF EXISTS `bb_delivery_quotes`;
DROP TABLE IF EXISTS `bb_escrow_events`;
DROP TABLE IF EXISTS `bb_payments`;
DROP TABLE IF EXISTS `bb_orders`;
DROP TABLE IF EXISTS `bb_bids`;
DROP TABLE IF EXISTS `bb_cart_items`;
DROP TABLE IF EXISTS `bb_bike_images`;
DROP TABLE IF EXISTS `bb_bikes`;
DROP TABLE IF EXISTS `bb_rate_limits`;
DROP TABLE IF EXISTS `bb_otp_codes`;
DROP TABLE IF EXISTS `bb_user_tokens`;
DROP TABLE IF EXISTS `bb_users`;
DROP TABLE IF EXISTS `bb_schema_meta`;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `bb_users` (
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

CREATE TABLE `bb_user_tokens` (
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

CREATE TABLE `bb_otp_codes` (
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

CREATE TABLE `bb_rate_limits` (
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

CREATE TABLE `bb_bikes` (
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

CREATE TABLE `bb_bike_images` (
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

CREATE TABLE `bb_bids` (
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

CREATE TABLE `bb_cart_items` (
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

CREATE TABLE `bb_orders` (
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

CREATE TABLE `bb_payments` (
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

CREATE TABLE `bb_escrow_events` (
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

CREATE TABLE `bb_delivery_quotes` (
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

CREATE TABLE `bb_seller_agreements` (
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

CREATE TABLE `bb_notifications` (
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

CREATE TABLE `bb_feedback` (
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

CREATE TABLE `bb_reports` (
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

CREATE TABLE `bb_payouts` (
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

CREATE TABLE `bb_admin_activity` (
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

CREATE TABLE `bb_schema_meta` (
    `meta_key`   VARCHAR(80) NOT NULL,
    `meta_value` VARCHAR(190) NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`meta_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `bb_schema_meta` (`meta_key`, `meta_value`)
VALUES ('schema_version', '2026_12_escrow_bank');

INSERT INTO `bb_users`
    (`id`, `full_name`, `email`, `phone`, `cnic`, `business_name`, `business_address`, `city`,
     `seller_bio`, `password_hash`, `role`, `status`, `verification_status`, `verified_at`,
     `verification_note`, `trust_status`, `created_at`)
VALUES
(1, 'Ahmed Raza', 'ahmed.raza@bikebazaar.pk', '+92 300 1112233', '3410112345671', 'Ahmed Motors', 'GT Road, Gujranwala', 'Gujranwala', 'Family-run motorcycle dealer since 2009. Every bike is inspected and documents are checked before listing.', '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'seller', 'active', 'verified', DATE_SUB(NOW(), INTERVAL 70 DAY), 'CNIC and business address verified by the admin team.', 'normal', DATE_SUB(NOW(), INTERVAL 77 DAY)),
(2, 'Bilal Khan', 'bilal.khan@bikebazaar.pk', '+92 301 2223344', '3410212345672', 'Bilal Bike House', 'Satellite Town, Gujranwala', 'Gujranwala', 'Yamaha and Honda specialist. Test rides are welcome by appointment.', '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'seller', 'active', 'verified', DATE_SUB(NOW(), INTERVAL 62 DAY), 'Verified through CNIC and shop visit.', 'normal', DATE_SUB(NOW(), INTERVAL 74 DAY)),
(3, 'Usman Ali', 'usman.ali@bikebazaar.pk', '+92 302 3334455', '3410312345673', 'Usman Autos', 'Model Town, Gujranwala', 'Gujranwala', 'Mostly Suzuki and Honda commuters with complete registration books.', '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'seller', 'active', 'pending', NULL, NULL, 'normal', DATE_SUB(NOW(), INTERVAL 71 DAY)),
(4, 'Hamza Sheikh', 'hamza.sheikh@bikebazaar.pk', '+92 303 4445566', '3410412345674', 'Sheikh Bikes', 'Wapda Town, Gujranwala', 'Gujranwala', 'Buying and selling used motorcycles. Paperwork help available.', '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'seller', 'active', 'unverified', NULL, 'CNIC and business proof still required.', 'watchlist', DATE_SUB(NOW(), INTERVAL 68 DAY)),
(5, 'Faisal Mehmood', 'faisal.mehmood@bikebazaar.pk', '+92 304 5556677', '3410512345675', 'Mehmood Motors', 'DC Colony, Gujranwala', 'Gujranwala', 'Buys, sells, and auctions clean local bikes.', '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'both', 'active', 'verified', DATE_SUB(NOW(), INTERVAL 48 DAY), 'Identity and address verified.', 'normal', DATE_SUB(NOW(), INTERVAL 65 DAY)),
(6, 'Zain Abbas', 'zain.abbas@bikebazaar.pk', '+92 305 6667788', '3410612345676', 'Zain Two Wheelers', 'Cantt, Sialkot', 'Sialkot', 'Weekend auctions and direct sales from Sialkot.', '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'both', 'active', 'pending', NULL, NULL, 'normal', DATE_SUB(NOW(), INTERVAL 62 DAY)),
(7, 'Sana Tariq', 'sana.tariq@bikebazaar.pk', '+92 306 7778899', NULL, NULL, NULL, 'Gujranwala', NULL, '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'buyer', 'active', 'unverified', NULL, NULL, 'normal', DATE_SUB(NOW(), INTERVAL 59 DAY)),
(8, 'Ayesha Noor', 'ayesha.noor@bikebazaar.pk', '+92 307 8889900', NULL, NULL, NULL, 'Gujranwala', NULL, '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'buyer', 'active', 'unverified', NULL, NULL, 'normal', DATE_SUB(NOW(), INTERVAL 56 DAY)),
(9, 'Danish Iqbal', 'danish.iqbal@bikebazaar.pk', '+92 308 9990011', NULL, NULL, NULL, 'Lahore', NULL, '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'buyer', 'active', 'unverified', NULL, NULL, 'normal', DATE_SUB(NOW(), INTERVAL 53 DAY)),
(10, 'Hira Aslam', 'hira.aslam@bikebazaar.pk', '+92 309 1001122', NULL, NULL, NULL, 'Sialkot', NULL, '$2y$10$mJI4DlnswSfgkPijEzzIq.Rw4SvvR03.gPZOSJ69gU6FcN39L7R76', 'buyer', 'active', 'unverified', NULL, NULL, 'normal', DATE_SUB(NOW(), INTERVAL 50 DAY)),
(11, 'Site Administrator', 'admin@bikebazaar.pk', '+92 300 1234567', NULL, 'Bike Bazaar', 'Rana Colony, Gujranwala', 'Gujranwala', NULL, '$2y$10$euxSHacCUOh2NFT0akwjF.4mzuWBb9MdPIZJKgpHNCDkQ.fDQ26Ue', 'admin', 'active', 'unverified', NULL, NULL, 'normal', DATE_SUB(NOW(), INTERVAL 47 DAY));

UPDATE `bb_users` SET `email_verified_at` = `created_at` WHERE `email_verified_at` IS NULL;

UPDATE `bb_users`
SET `bank_name` = 'Meezan Bank',
    `bank_account_title` = 'Ahmed Raza',
    `bank_account_number` = 'PK36MEZN0001234567890123',
    `bank_verification_status` = 'verified',
    `bank_verified_at` = DATE_SUB(NOW(), INTERVAL 68 DAY),
    `bank_verification_note` = 'Bank account title matches CNIC and business record.'
WHERE `id` = 1;

UPDATE `bb_users`
SET `bank_name` = 'Bank Alfalah',
    `bank_account_title` = 'Bilal Khan',
    `bank_account_number` = 'PK17ALFH0009876543210987',
    `bank_verification_status` = 'verified',
    `bank_verified_at` = DATE_SUB(NOW(), INTERVAL 60 DAY),
    `bank_verification_note` = 'Account verified against submitted bank statement.'
WHERE `id` = 2;

UPDATE `bb_users`
SET `bank_name` = 'HBL',
    `bank_account_title` = 'Usman Ali',
    `bank_account_number` = 'PK11HABB0004443332221110',
    `bank_verification_status` = 'pending'
WHERE `id` = 3;

UPDATE `bb_users`
SET `bank_name` = 'MCB Bank',
    `bank_account_title` = 'Faisal Mehmood',
    `bank_account_number` = 'PK22MUCB0005556667778889',
    `bank_verification_status` = 'verified',
    `bank_verified_at` = DATE_SUB(NOW(), INTERVAL 46 DAY),
    `bank_verification_note` = 'Verified against CNIC and bank statement.'
WHERE `id` = 5;

UPDATE `bb_users`
SET `bank_name` = 'Bank Al Habib',
    `bank_account_title` = 'Zain Abbas',
    `bank_account_number` = 'PK77BAHL0001112223334445',
    `bank_verification_status` = 'pending'
WHERE `id` = 6;

INSERT INTO `bb_seller_agreements`
    (`id`, `seller_id`, `title`, `terms`, `commission_rate`, `status`, `starts_at`, `ends_at`, `created_by`, `created_at`)
VALUES
(1, 1, 'Ahmed Motors — standard seller agreement', 'Platform commission is deducted from each completed sale. Seller pays no listing fee. Bank payouts are processed within three working days.', 3.00, 'active', DATE_SUB(CURDATE(), INTERVAL 90 DAY), DATE_ADD(CURDATE(), INTERVAL 275 DAY), 11, DATE_SUB(NOW(), INTERVAL 90 DAY)),
(2, 2, 'Bilal Bike House — growth plan', 'Reduced commission in exchange for at least ten verified listings per month.', 2.50, 'active', DATE_SUB(CURDATE(), INTERVAL 60 DAY), DATE_ADD(CURDATE(), INTERVAL 305 DAY), 11, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(3, 3, 'Usman Autos — trial agreement', 'Trial commission rate while the seller completes verification.', 4.00, 'pending', DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_ADD(CURDATE(), INTERVAL 345 DAY), 11, DATE_SUB(NOW(), INTERVAL 20 DAY)),
(4, 6, 'Zain Two Wheelers — auction partner', 'Applies to fixed-price sales and auction wins. Payouts after buyer payment is confirmed.', 3.50, 'active', DATE_SUB(CURDATE(), INTERVAL 45 DAY), DATE_ADD(CURDATE(), INTERVAL 320 DAY), 11, DATE_SUB(NOW(), INTERVAL 45 DAY)),
(5, 5, 'Mehmood Motors — standard agreement', 'Standard marketplace commission for fixed-price and auction listings.', 3.00, 'active', DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 335 DAY), 11, DATE_SUB(NOW(), INTERVAL 30 DAY));

INSERT INTO `bb_bikes`
    (`id`, `seller_id`, `title`, `brand`, `model`, `model_year`, `engine_cc`, `mileage_km`,
     `bike_condition`, `description`, `price`, `city`, `area`, `image_path`, `listing_type`,
     `starting_bid`, `current_bid`, `bid_count`, `bid_increment`, `auction_ends_at`, `status`,
     `created_at`, `updated_at`)
VALUES
(1, 1, 'Honda CG 125 2023 — Original Condition', 'Honda', 'CG 125', 2023, 125, 8500, 'used', 'Single-owner CG 125 with original paint and documents. Regular servicing at an authorised workshop; tyres and battery in good condition.', 235000.00, 'Gujranwala', 'Rana Colony', 'assets/images/bikes/bike-01.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 59 DAY), DATE_SUB(NOW(), INTERVAL 59 DAY)),
(2, 1, 'Honda CG 125 Special Edition 2024', 'Honda', 'CG 125 Special Edition', 2024, 125, 3200, 'used', 'Special Edition model with low mileage. All documents clear, two keys, and no accident history. Inspection welcome.', 285000.00, 'Gujranwala', 'Satellite Town', 'assets/images/bikes/bike-02.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 58 DAY), DATE_SUB(NOW(), INTERVAL 58 DAY)),
(3, 1, 'Honda CD 70 2022 — Family Used', 'Honda', 'CD 70', 2022, 70, 12000, 'used', 'Well-kept CD 70 used for daily commuting. Engine is smooth, clutch and brakes recently serviced. Original registration book available.', 145000.00, 'Gujranwala', 'Model Town', 'assets/images/bikes/bike-03.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 57 DAY), DATE_SUB(NOW(), INTERVAL 57 DAY)),
(4, 1, 'Honda CD 70 Dream 2024', 'Honda', 'CD 70 Dream', 2024, 70, 1800, 'used', 'Almost new CD 70 Dream with genuine mileage. Kept indoors and serviced on time. No mechanical faults.', 168000.00, 'Gujranwala', 'DC Colony', 'assets/images/bikes/bike-04.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 56 DAY), DATE_SUB(NOW(), INTERVAL 56 DAY)),
(5, 1, 'Honda Pridor 2021 — Clean', 'Honda', 'Pridor', 2021, 100, 21000, 'used', 'Reliable 100cc commuter with a comfortable ride. New battery fitted last month. Documents and transfer assistance available.', 155000.00, 'Gujranwala', 'Wapda Town', 'assets/images/bikes/bike-05.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 55 DAY), DATE_SUB(NOW(), INTERVAL 55 DAY)),
(6, 1, 'Honda CB 150F 2022', 'Honda', 'CB 150F', 2022, 150, 14500, 'used', 'Sporty CB 150F in excellent condition. Chain kit, tyres, and brake pads are in good shape. Serious buyers only.', 385000.00, 'Gujranwala', 'Rana Colony', 'assets/images/bikes/bike-06.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 54 DAY), DATE_SUB(NOW(), INTERVAL 54 DAY)),
(7, 1, 'Honda CBR 150R 2020', 'Honda', 'CBR 150R', 2020, 150, 19000, 'used', 'Imported-spec CBR 150R maintained with genuine parts. Fully faired, garage kept, and ready for a long ride.', 625000.00, 'Lahore', 'Johar Town', 'assets/images/bikes/bike-07.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 53 DAY), DATE_SUB(NOW(), INTERVAL 53 DAY)),
(8, 1, 'Honda CB 125F 2023', 'Honda', 'CB 125F', 2023, 125, 6700, 'used', 'Low-mileage CB 125F with smooth engine and clean bodywork. Original paint throughout.', 295000.00, 'Gujranwala', 'Satellite Town', 'assets/images/bikes/bike-08.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 52 DAY), DATE_SUB(NOW(), INTERVAL 52 DAY)),
(9, 2, 'Yamaha YBR 125 2022', 'Yamaha', 'YBR 125', 2022, 125, 11000, 'used', 'YBR 125 with strong pickup and comfortable seating. Serviced recently; documents are complete and transferable.', 275000.00, 'Gujranwala', 'Model Town', 'assets/images/bikes/bike-09.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 51 DAY), DATE_SUB(NOW(), INTERVAL 51 DAY)),
(10, 2, 'Yamaha YBR 125G 2023', 'Yamaha', 'YBR 125G', 2023, 125, 7400, 'used', 'YBR 125G with the factory luggage rack and sporty graphics. Low mileage and excellent mechanical condition.', 315000.00, 'Gujranwala', 'DC Colony', 'assets/images/bikes/bike-10.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 50 DAY), DATE_SUB(NOW(), INTERVAL 50 DAY)),
(11, 2, 'Yamaha YBZ 125Z 2021', 'Yamaha', 'YBZ 125Z', 2021, 125, 18000, 'used', 'Economical 125cc commuter with a comfortable ride. Recently replaced battery and tyres.', 245000.00, 'Sialkot', 'Cantt', 'assets/images/bikes/bike-11.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 49 DAY), DATE_SUB(NOW(), INTERVAL 49 DAY)),
(12, 2, 'Yamaha YBR 125 2019', 'Yamaha', 'YBR 125', 2019, 125, 29000, 'used', 'Honest, well-used YBR with a healthy engine. Priced for a quick sale; inspection and test ride allowed.', 215000.00, 'Wazirabad', 'Model Town', 'assets/images/bikes/bike-12.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 48 DAY), DATE_SUB(NOW(), INTERVAL 48 DAY)),
(13, 2, 'Yamaha XTZ 125 2020', 'Yamaha', 'XTZ 125', 2020, 125, 16000, 'used', 'Dual-sport XTZ 125 with long-travel suspension. Used mostly on weekends and maintained regularly.', 410000.00, 'Islamabad', 'G-11', 'assets/images/bikes/bike-13.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 47 DAY), DATE_SUB(NOW(), INTERVAL 47 DAY)),
(14, 3, 'Suzuki GS 150 2022', 'Suzuki', 'GS 150', 2022, 150, 9800, 'used', 'Suzuki GS 150 with a refined engine and comfortable ride. All documents clear and ready for transfer.', 345000.00, 'Gujranwala', 'Wapda Town', 'assets/images/bikes/bike-14.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 46 DAY), DATE_SUB(NOW(), INTERVAL 46 DAY)),
(15, 3, 'Suzuki GD 110S 2023', 'Suzuki', 'GD 110S', 2023, 110, 5600, 'used', 'GD 110S with low mileage and clean bodywork. Ideal for daily commuting with excellent fuel economy.', 265000.00, 'Gujranwala', 'Rana Colony', 'assets/images/bikes/bike-15.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 45 DAY), DATE_SUB(NOW(), INTERVAL 45 DAY)),
(16, 3, 'Suzuki GR 150 2021', 'Suzuki', 'GR 150', 2021, 150, 15000, 'used', 'Sporty GR 150 with strong brakes and a smooth gearbox. Recently serviced with fresh engine oil.', 375000.00, 'Lahore', 'Gulberg', 'assets/images/bikes/bike-16.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 44 DAY), DATE_SUB(NOW(), INTERVAL 44 DAY)),
(17, 3, 'Suzuki GSX 125 2020', 'Suzuki', 'GSX 125', 2020, 125, 21000, 'used', 'Comfortable GSX 125 with original paint. Minor cosmetic wear, mechanically sound.', 285000.00, 'Sialkot', 'Paris Road', 'assets/images/bikes/bike-17.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 43 DAY), DATE_SUB(NOW(), INTERVAL 43 DAY)),
(18, 3, 'Suzuki Hayate 110 2019', 'Suzuki', 'Hayate 110', 2019, 110, 26000, 'used', 'Practical 110cc commuter with good fuel average. Recently replaced chain and sprockets.', 165000.00, 'Kamoke', 'Main Bazaar', 'assets/images/bikes/bike-18.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 42 DAY), DATE_SUB(NOW(), INTERVAL 42 DAY)),
(19, 4, 'Unique Xtreme 100 2023', 'Unique', 'Xtreme 100', 2023, 100, 4200, 'used', 'Low-mileage Unique Xtreme with clean bodywork. A budget-friendly daily rider with complete documents.', 118000.00, 'Gujranwala', 'Model Town', 'assets/images/bikes/bike-19.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 41 DAY), DATE_SUB(NOW(), INTERVAL 41 DAY)),
(20, 4, 'Unique UD 100 2022', 'Unique', 'UD 100', 2022, 100, 8000, 'used', 'Simple and reliable 100cc bike. Starts easily and runs well; priced to sell.', 105000.00, 'Hafizabad', 'Civil Lines', 'assets/images/bikes/bike-20.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 40 DAY), DATE_SUB(NOW(), INTERVAL 40 DAY)),
(21, 4, 'Road Prince RP 70 Passion 2023', 'Road Prince', 'RP 70 Passion', 2023, 70, 3500, 'used', 'Very low mileage Passion with a smooth 70cc engine. Suitable for students and short commutes.', 108000.00, 'Gujranwala', 'DC Colony', 'assets/images/bikes/bike-21.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 39 DAY), DATE_SUB(NOW(), INTERVAL 39 DAY)),
(22, 4, 'Road Prince RP 110 2022', 'Road Prince', 'RP 110', 2022, 110, 7800, 'used', 'Practical 110cc commuter with comfortable suspension. Clean documents and ready for transfer.', 125000.00, 'Sheikhupura', 'Housing Colony', 'assets/images/bikes/bike-22.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 38 DAY), DATE_SUB(NOW(), INTERVAL 38 DAY)),
(23, 4, 'Super Power SP 70 2024', 'Super Power', 'SP 70', 2024, 70, 1200, 'used', 'Nearly new SP 70 with genuine mileage. Ideal first bike with low running costs.', 112000.00, 'Gujranwala', 'Satellite Town', 'assets/images/bikes/bike-23.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 37 DAY), DATE_SUB(NOW(), INTERVAL 37 DAY)),
(24, 4, 'Super Power SP 100 2023', 'Super Power', 'SP 100', 2023, 100, 4600, 'used', 'Well-maintained SP 100 with good pickup and braking. Recently serviced.', 128000.00, 'Wazirabad', 'Model Town', 'assets/images/bikes/bike-24.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 36 DAY), DATE_SUB(NOW(), INTERVAL 36 DAY)),
(25, 5, 'United US 70 2022', 'United', 'US 70', 2022, 70, 9000, 'used', 'Affordable US 70 with reliable engine. Good option for a second bike or daily short trips.', 92000.00, 'Gujranwala', 'Rana Colony', 'assets/images/bikes/bike-25.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 35 DAY), DATE_SUB(NOW(), INTERVAL 35 DAY)),
(26, 5, 'United US 100 2023', 'United', 'US 100', 2023, 100, 3900, 'used', 'Clean US 100 with low mileage. Original paint, working lights, and complete paperwork.', 115000.00, 'Faisalabad', 'Peoples Colony', 'assets/images/bikes/bike-26.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 34 DAY), DATE_SUB(NOW(), INTERVAL 34 DAY)),
(27, 5, 'Ravi Piaggio Storm 125 2020', 'Ravi', 'Piaggio Storm 125', 2020, 125, 17000, 'used', 'Rare Piaggio-engined Storm with a comfortable ride. Mechanically sound and ready to use.', 145000.00, 'Gujranwala', 'Model Town', 'assets/images/bikes/bike-27.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 33 DAY), DATE_SUB(NOW(), INTERVAL 33 DAY)),
(28, 5, 'Metro MR 70 2021', 'Metro', 'MR 70', 2021, 70, 11000, 'used', 'Budget 70cc bike with good fuel economy. Recently tuned and serviced.', 88000.00, 'Hafizabad', 'Civil Lines', 'assets/images/bikes/bike-28.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 32 DAY), DATE_SUB(NOW(), INTERVAL 32 DAY)),
(29, 5, 'Crown CR 70 2022', 'Crown', 'CR 70', 2022, 70, 6500, 'used', 'Low-maintenance CR 70 with clean bodywork. Suitable for everyday commuting.', 96000.00, 'Gujranwala', 'Wapda Town', 'assets/images/bikes/bike-29.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 31 DAY), DATE_SUB(NOW(), INTERVAL 31 DAY)),
(30, 5, 'Asia Hero 100 2021', 'Asia', 'Hero 100', 2021, 100, 13000, 'used', 'Sturdy 100cc bike with a simple engine. Documents available; inspection welcome.', 98000.00, 'Kamoke', 'Main Bazaar', 'assets/images/bikes/bike-30.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(31, 6, 'Honda CG 125 2018', 'Honda', 'CG 125', 2018, 125, 39000, 'used', 'Older CG 125 that still runs strongly. Good project base or daily rider; priced accordingly.', 175000.00, 'Gujranwala', 'Rana Colony', 'assets/images/bikes/bike-31.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 29 DAY), DATE_SUB(NOW(), INTERVAL 29 DAY)),
(32, 6, 'Honda CD 70 2017', 'Honda', 'CD 70', 2017, 70, 46000, 'used', 'High-mileage but well-maintained CD 70. Engine was recently overhauled with genuine parts.', 98000.00, 'Lahore', 'Model Town', 'assets/images/bikes/bike-32.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 28 DAY), DATE_SUB(NOW(), INTERVAL 28 DAY)),
(33, 6, 'Yamaha YBR 125 2018', 'Yamaha', 'YBR 125', 2018, 125, 41000, 'used', 'Reliable YBR with cosmetic wear consistent with age. Mechanically strong and ready for use.', 195000.00, 'Sialkot', 'Cantt', 'assets/images/bikes/bike-33.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 27 DAY), DATE_SUB(NOW(), INTERVAL 27 DAY)),
(34, 6, 'Suzuki GS 150 2019', 'Suzuki', 'GS 150', 2019, 150, 32000, 'used', 'Comfortable GS 150 with a smooth engine. New tyres fitted recently.', 285000.00, 'Rawalpindi', 'Satellite Town', 'assets/images/bikes/bike-34.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 26 DAY), DATE_SUB(NOW(), INTERVAL 26 DAY)),
(35, 6, 'Honda CB 150F 2021', 'Honda', 'CB 150F', 2021, 150, 24000, 'used', 'Well-maintained CB 150F with sporty styling. Chain and brake pads in good condition.', 335000.00, 'Gujranwala', 'DC Colony', 'assets/images/bikes/bike-35.webp', 'fixed', NULL, NULL, 0, 1000.00, NULL, 'available', DATE_SUB(NOW(), INTERVAL 25 DAY), DATE_SUB(NOW(), INTERVAL 25 DAY)),
(36, 1, 'Honda CG 125 2024 — Auction', 'Honda', 'CG 125', 2024, 125, 2000, 'used', 'Low-mileage CG 125 offered at auction. Original documents, two keys, and no accident history.', 250000.00, 'Gujranwala', 'Satellite Town', 'assets/images/bikes/bike-36.webp', 'auction', 250000.00, 257500.00, 3, 2500.00, DATE_ADD(NOW(), INTERVAL 52 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 24 DAY), DATE_SUB(NOW(), INTERVAL 24 DAY)),
(37, 2, 'Yamaha YBR 125G 2024 — Auction', 'Yamaha', 'YBR 125G', 2024, 125, 1500, 'used', 'Almost new YBR 125G with factory rack. Auction buyers may inspect before bidding.', 290000.00, 'Gujranwala', 'Model Town', 'assets/images/bikes/bike-37.webp', 'auction', 290000.00, 310000.00, 4, 5000.00, DATE_ADD(NOW(), INTERVAL 96 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 23 DAY), DATE_SUB(NOW(), INTERVAL 23 DAY)),
(38, 3, 'Suzuki GSX 125 2023 — Auction', 'Suzuki', 'GSX 125', 2023, 125, 8000, 'used', 'Clean GSX 125 with low mileage. Started and maintained regularly; documents ready.', 260000.00, 'Lahore', 'Gulberg', 'assets/images/bikes/bike-38.webp', 'auction', 260000.00, 265000.00, 2, 2500.00, DATE_ADD(NOW(), INTERVAL 28 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 22 DAY), DATE_SUB(NOW(), INTERVAL 22 DAY)),
(39, 4, 'Honda CB 150F 2023 — Auction', 'Honda', 'CB 150F', 2023, 150, 5500, 'used', 'Garage-kept CB 150F with genuine mileage. Full inspection encouraged before the auction closes.', 350000.00, 'Islamabad', 'G-11', 'assets/images/bikes/bike-39.webp', 'auction', 350000.00, 375000.00, 5, 5000.00, DATE_ADD(NOW(), INTERVAL 140 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 21 DAY), DATE_SUB(NOW(), INTERVAL 21 DAY)),
(40, 5, 'Yamaha XTZ 125 2022 — Auction', 'Yamaha', 'XTZ 125', 2022, 125, 12000, 'used', 'Dual-sport XTZ in strong condition. Ideal for riders looking for a capable weekend bike.', 375000.00, 'Rawalpindi', 'Satellite Town', 'assets/images/bikes/bike-40.webp', 'auction', 375000.00, 390000.00, 3, 5000.00, DATE_ADD(NOW(), INTERVAL 70 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY)),
(41, 1, 'Honda CD 70 2024 — Auction', 'Honda', 'CD 70', 2024, 70, 900, 'used', 'Nearly new CD 70 with very low mileage. A great opportunity for a first-time buyer.', 140000.00, 'Gujranwala', 'Rana Colony', 'assets/images/bikes/bike-41.webp', 'auction', 140000.00, 152000.00, 6, 2000.00, DATE_ADD(NOW(), INTERVAL 118 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 19 DAY), DATE_SUB(NOW(), INTERVAL 19 DAY)),
(42, 2, 'Suzuki GD 110S 2024 — Auction', 'Suzuki', 'GD 110S', 2024, 110, 2400, 'used', 'Low-mileage GD 110S with clean bodywork and reliable fuel economy.', 240000.00, 'Faisalabad', 'Peoples Colony', 'assets/images/bikes/bike-42.webp', 'auction', 240000.00, 245000.00, 2, 2500.00, DATE_ADD(NOW(), INTERVAL 44 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 18 DAY), DATE_SUB(NOW(), INTERVAL 18 DAY)),
(43, 3, 'United US 100 2024 — Auction', 'United', 'US 100', 2024, 100, 1000, 'used', 'Barely used US 100 with original paint. Auction starts low for a quick sale.', 98000.00, 'Gujranwala', 'Wapda Town', 'assets/images/bikes/bike-43.webp', 'auction', 98000.00, 102000.00, 4, 1000.00, DATE_ADD(NOW(), INTERVAL 160 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 17 DAY), DATE_SUB(NOW(), INTERVAL 17 DAY)),
(44, 4, 'Road Prince RP 110 2023 — Auction', 'Road Prince', 'RP 110', 2023, 110, 4000, 'used', 'Clean RP 110 with low mileage and complete documents. Inspection available by appointment.', 112000.00, 'Sheikhupura', 'Housing Colony', 'assets/images/bikes/bike-44.webp', 'auction', 112000.00, 118000.00, 3, 2000.00, DATE_ADD(NOW(), INTERVAL 86 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 16 DAY), DATE_SUB(NOW(), INTERVAL 16 DAY)),
(45, 5, 'Honda Pridor 2022 — Auction', 'Honda', 'Pridor', 2022, 100, 9500, 'used', 'Comfortable Pridor with a smooth engine. Recently serviced and ready for a new owner.', 135000.00, 'Gujranwala', 'Model Town', 'assets/images/bikes/bike-45.webp', 'auction', 135000.00, 145000.00, 5, 2000.00, DATE_ADD(NOW(), INTERVAL 62 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 15 DAY), DATE_SUB(NOW(), INTERVAL 15 DAY)),
(46, 6, 'Yamaha YBZ 125Z 2023 — Auction', 'Yamaha', 'YBZ 125Z', 2023, 125, 6000, 'used', 'Sporty YBZ with low mileage and clean bodywork. Documents are clear and transferable.', 230000.00, 'Sialkot', 'Cantt', 'assets/images/bikes/bike-46.webp', 'auction', 230000.00, 235000.00, 2, 2500.00, DATE_ADD(NOW(), INTERVAL 132 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 14 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY)),
(47, 3, 'Honda CBR 150R 2021 — Auction', 'Honda', 'CBR 150R', 2021, 150, 9000, 'used', 'Fully faired CBR 150R maintained with genuine parts. A rare auction opportunity for enthusiasts.', 600000.00, 'Lahore', 'DHA Phase 5', 'assets/images/bikes/bike-47.webp', 'auction', 600000.00, 640000.00, 4, 10000.00, DATE_ADD(NOW(), INTERVAL 190 HOUR), 'available', DATE_SUB(NOW(), INTERVAL 13 DAY), DATE_SUB(NOW(), INTERVAL 13 DAY)),
(48, 6, 'Suzuki GR 150 2020 — Auction', 'Suzuki', 'GR 150', 2020, 150, 22000, 'used', 'Strong-running GR 150 with sporty handling. Recent service and new battery.', 270000.00, 'Gujranwala', 'DC Colony', 'assets/images/bikes/bike-48.webp', 'auction', 270000.00, 277500.00, 3, 2500.00, DATE_ADD(NOW(), INTERVAL -24 HOUR), 'reserved', DATE_SUB(NOW(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 12 DAY)),
(49, 1, 'Honda CB 125F 2022 — Auction', 'Honda', 'CB 125F', 2022, 125, 13000, 'used', 'Reliable CB 125F with clean bodywork. Auction winner receives documents and both keys.', 255000.00, 'Gujranwala', 'Satellite Town', 'assets/images/bikes/bike-49.webp', 'auction', 255000.00, 280000.00, 5, 5000.00, DATE_ADD(NOW(), INTERVAL -72 HOUR), 'sold', DATE_SUB(NOW(), INTERVAL 11 DAY), DATE_SUB(NOW(), INTERVAL 11 DAY)),
(50, 2, 'Yamaha XTZ 125 2019 — Auction', 'Yamaha', 'XTZ 125', 2019, 125, 31000, 'used', 'Well-used XTZ with a healthy engine. No reserve price beyond the starting bid.', 295000.00, 'Islamabad', 'G-11', 'assets/images/bikes/bike-50.webp', 'auction', 295000.00, NULL, 0, 5000.00, DATE_ADD(NOW(), INTERVAL -120 HOUR), 'expired', DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY));

UPDATE `bb_bikes`
SET `image_path` = CONCAT('bikes/50_pakistani_bikes/bike_', `id`, '.png');

INSERT INTO `bb_bids` (`id`, `bike_id`, `user_id`, `amount`, `status`, `created_at`) VALUES
(1, 36, 7, 252500.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(2, 36, 8, 255000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(3, 36, 9, 257500.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(4, 37, 8, 295000.00, 'active', DATE_SUB(NOW(), INTERVAL 480 MINUTE)),
(5, 37, 9, 300000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(6, 37, 10, 305000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(7, 37, 8, 310000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(8, 38, 9, 262500.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(9, 38, 10, 265000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(10, 39, 7, 355000.00, 'active', DATE_SUB(NOW(), INTERVAL 525 MINUTE)),
(11, 39, 9, 360000.00, 'active', DATE_SUB(NOW(), INTERVAL 480 MINUTE)),
(12, 39, 10, 365000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(13, 39, 9, 370000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(14, 39, 7, 375000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(15, 40, 8, 380000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(16, 40, 10, 385000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(17, 40, 8, 390000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(18, 41, 7, 142000.00, 'active', DATE_SUB(NOW(), INTERVAL 570 MINUTE)),
(19, 41, 8, 144000.00, 'active', DATE_SUB(NOW(), INTERVAL 525 MINUTE)),
(20, 41, 9, 146000.00, 'active', DATE_SUB(NOW(), INTERVAL 480 MINUTE)),
(21, 41, 10, 148000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(22, 41, 8, 150000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(23, 41, 7, 152000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(24, 42, 9, 242500.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(25, 42, 7, 245000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(26, 43, 10, 99000.00, 'active', DATE_SUB(NOW(), INTERVAL 480 MINUTE)),
(27, 43, 7, 100000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(28, 43, 8, 101000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(29, 43, 7, 102000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(30, 44, 8, 114000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(31, 44, 9, 116000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(32, 44, 8, 118000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(33, 45, 7, 137000.00, 'active', DATE_SUB(NOW(), INTERVAL 525 MINUTE)),
(34, 45, 10, 139000.00, 'active', DATE_SUB(NOW(), INTERVAL 480 MINUTE)),
(35, 45, 9, 141000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(36, 45, 10, 143000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(37, 45, 7, 145000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(38, 46, 9, 232500.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(39, 46, 8, 235000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(40, 47, 7, 610000.00, 'active', DATE_SUB(NOW(), INTERVAL 480 MINUTE)),
(41, 47, 8, 620000.00, 'active', DATE_SUB(NOW(), INTERVAL 435 MINUTE)),
(42, 47, 7, 630000.00, 'active', DATE_SUB(NOW(), INTERVAL 390 MINUTE)),
(43, 47, 9, 640000.00, 'active', DATE_SUB(NOW(), INTERVAL 345 MINUTE)),
(44, 48, 8, 272500.00, 'lost', DATE_SUB(NOW(), INTERVAL 2040 MINUTE)),
(45, 48, 9, 275000.00, 'lost', DATE_SUB(NOW(), INTERVAL 1950 MINUTE)),
(46, 48, 7, 277500.00, 'won', DATE_SUB(NOW(), INTERVAL 1860 MINUTE)),
(47, 49, 7, 260000.00, 'lost', DATE_SUB(NOW(), INTERVAL 4920 MINUTE)),
(48, 49, 9, 265000.00, 'lost', DATE_SUB(NOW(), INTERVAL 4830 MINUTE)),
(49, 49, 10, 270000.00, 'lost', DATE_SUB(NOW(), INTERVAL 4740 MINUTE)),
(50, 49, 7, 275000.00, 'lost', DATE_SUB(NOW(), INTERVAL 4650 MINUTE)),
(51, 49, 8, 280000.00, 'won', DATE_SUB(NOW(), INTERVAL 4560 MINUTE));

INSERT INTO `bb_cart_items` (`id`, `user_id`, `bike_id`, `created_at`) VALUES
(1, 7, 5, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 7, 6, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 8, 10, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4, 9, 12, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5, 10, 14, DATE_SUB(NOW(), INTERVAL 4 DAY));

INSERT INTO `bb_orders`
    (`id`, `order_number`, `bike_id`, `buyer_id`, `seller_id`, `amount`, `status`, `source`,
     `commission_rate`, `commission_amount`, `seller_payout`, `payout_status`, `agreement_id`,
     `payment_option`, `delivery_fee`, `advance_amount`, `balance_due`,
     `inspection_status`, `refund_status`, `refund_due_at`, `balance_paid_at`,
     `winning_bid_id`, `created_at`, `updated_at`)
VALUES
(1, 'BB-20261015-0001', 1, 7, 1, 235000.00, 'completed', 'purchase', 3.00, 7050.00, 227950.00, 'paid', 1,
 'bank_transfer', 1500.00, 11750.00, 0.00, 'accepted', 'not_required', NULL, DATE_SUB(NOW(), INTERVAL 11 DAY),
 NULL, DATE_SUB(NOW(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 11 DAY)),
(2, 'BB-20261019-0002', 2, 8, 1, 285000.00, 'cancelled', 'purchase', 3.00, 8550.00, 276450.00, 'pending', 1,
 'bank_transfer', 1500.00, 14250.00, 0.00, 'rejected', 'refunded', DATE_SUB(NOW(), INTERVAL 7 DAY), NULL,
 NULL, DATE_SUB(NOW(), INTERVAL 8 DAY), DATE_SUB(NOW(), INTERVAL 7 DAY)),
(3, 'BB-20261025-0003', 3, 9, 1, 145000.00, 'pending', 'purchase', 3.00, 4350.00, 140650.00, 'pending', 1,
 'bank_transfer', 1500.00, 7250.00, 137750.00, 'pending', 'not_required', NULL, NULL,
 NULL, DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(4, 'BB-20261023-0004', 4, 10, 1, 168000.00, 'confirmed', 'purchase', 3.00, 5040.00, 162960.00, 'pending', 1,
 'bank_transfer', 1500.00, 8400.00, 159600.00, 'pending', 'not_required', NULL, NULL,
 NULL, DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5, 'BB-20261026-0005', 48, 7, 6, 277500.00, 'confirmed', 'auction', 3.50, 9712.50, 267787.50, 'pending', 4,
 'bank_transfer', 1500.00, 13875.00, 263625.00, 'pending', 'not_required', NULL, NULL,
 46, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 0 DAY)),
(6, 'BB-20261024-0006', 49, 8, 1, 280000.00, 'completed', 'auction', 3.00, 8400.00, 271600.00, 'paid', 1,
 'bank_transfer', 1500.00, 14000.00, 0.00, 'accepted', 'not_required', NULL, DATE_SUB(NOW(), INTERVAL 2 DAY),
 51, DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY));

UPDATE `bb_orders`
SET `arrival_status` = 'arrived',
    `arrived_at` = `balance_paid_at`,
    `escrow_status` = 'released',
    `released_at` = `balance_paid_at`,
    `receipt_number` = 'BBRCPT-DEMO-0001'
WHERE `id` = 1;

UPDATE `bb_orders`
SET `arrival_status` = 'arrived',
    `arrived_at` = `updated_at`,
    `escrow_status` = 'refunded'
WHERE `id` = 2;

UPDATE `bb_orders`
SET `arrival_status` = 'pending',
    `escrow_status` = 'pending'
WHERE `id` = 3;

UPDATE `bb_orders`
SET `arrival_status` = 'pending',
    `escrow_status` = 'advance_held'
WHERE `id` = 4;

UPDATE `bb_orders`
SET `arrival_status` = 'pending',
    `escrow_status` = 'pending'
WHERE `id` = 5;

UPDATE `bb_orders`
SET `arrival_status` = 'arrived',
    `arrived_at` = `balance_paid_at`,
    `escrow_status` = 'released',
    `released_at` = `balance_paid_at`,
    `receipt_number` = 'BBRCPT-DEMO-0006'
WHERE `id` = 6;

INSERT INTO `bb_payments`
    (`id`, `order_id`, `method`, `payment_option`, `amount`, `advance_amount`, `delivery_fee`,
     `balance_due`, `status`, `refund_status`, `refund_due_at`, `refunded_amount`, `refunded_at`,
     `reference_code`, `paid_at`, `created_at`)
VALUES
(1, 1, 'bank_transfer', 'bank_transfer', 13250.00, 11750.00, 1500.00, 0.00, 'paid', 'not_required', NULL, 0.00, NULL,
 'TXN-B839858DA3', DATE_SUB(NOW(), INTERVAL 11 DAY), DATE_SUB(NOW(), INTERVAL 12 DAY)),
(2, 2, 'bank_transfer', 'bank_transfer', 15750.00, 14250.00, 1500.00, 0.00, 'refunded', 'refunded', DATE_SUB(NOW(), INTERVAL 7 DAY), 14250.00, DATE_SUB(NOW(), INTERVAL 7 DAY),
 'TXN-2C6C90BD09', DATE_SUB(NOW(), INTERVAL 7 DAY), DATE_SUB(NOW(), INTERVAL 8 DAY)),
(3, 3, 'bank_transfer', 'bank_transfer', 8750.00, 7250.00, 1500.00, 137750.00, 'pending', 'not_required', NULL, 0.00, NULL,
 'TXN-15EC6BB057', NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4, 4, 'bank_transfer', 'bank_transfer', 9900.00, 8400.00, 1500.00, 159600.00, 'advance_paid', 'not_required', NULL, 0.00, NULL,
 'TXN-C591E9391A', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY)),
(5, 5, 'bank_transfer', 'bank_transfer', 15375.00, 13875.00, 1500.00, 263625.00, 'pending', 'not_required', NULL, 0.00, NULL,
 'TXN-29B21462F8', NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 6, 'bank_transfer', 'bank_transfer', 15500.00, 14000.00, 1500.00, 0.00, 'paid', 'not_required', NULL, 0.00, NULL,
 'TXN-F248E0C4D1', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY));

UPDATE `bb_payments`
SET `balance_status` = 'paid',
    `balance_method` = 'bank_transfer',
    `balance_reference` = 'BBAL-DEMO-0001',
    `balance_paid_at` = `paid_at`,
    `escrow_status` = 'released',
    `receipt_number` = 'BBRCPT-DEMO-0001',
    `receipt_issued_at` = `paid_at`,
    `released_at` = `paid_at`
WHERE `id` = 1;

UPDATE `bb_payments`
SET `balance_status` = 'refunded',
    `escrow_status` = 'refunded',
    `refund_status` = 'refunded',
    `refunded_amount` = `advance_amount`,
    `refunded_at` = `paid_at`
WHERE `id` = 2;

UPDATE `bb_payments`
SET `balance_status` = 'pending',
    `escrow_status` = 'pending'
WHERE `id` = 3;

UPDATE `bb_payments`
SET `balance_status` = 'pending',
    `escrow_status` = 'advance_held'
WHERE `id` = 4;

UPDATE `bb_payments`
SET `balance_status` = 'pending',
    `escrow_status` = 'pending'
WHERE `id` = 5;

UPDATE `bb_payments`
SET `balance_status` = 'paid',
    `balance_method` = 'bank_transfer',
    `balance_reference` = 'BBAL-DEMO-0006',
    `balance_paid_at` = `paid_at`,
    `escrow_status` = 'released',
    `receipt_number` = 'BBRCPT-DEMO-0006',
    `receipt_issued_at` = `paid_at`,
    `released_at` = `paid_at`
WHERE `id` = 6;

INSERT INTO `bb_escrow_events`
    (`order_id`, `payment_id`, `buyer_id`, `seller_id`, `event_type`, `status`, `amount`,
     `method`, `reference`, `note`, `created_by`, `created_at`)
VALUES
(1, 1, 7, 1, 'advance', 'confirmed', 11750.00, 'bank_transfer', 'TXN-B839858DA3', 'Advance payment held in escrow.', NULL, DATE_SUB(NOW(), INTERVAL 12 DAY)),
(1, 1, 7, 1, 'balance', 'confirmed', 223250.00, 'bank_transfer', 'BBAL-DEMO-0001', 'Balance payment verified by admin.', 11, DATE_SUB(NOW(), INTERVAL 11 DAY)),
(1, 1, 7, 1, 'release', 'released', 227950.00, 'bank_transfer', 'PAY-1001', 'Seller payout released after commission deduction.', 11, DATE_SUB(NOW(), INTERVAL 11 DAY)),
(2, 2, 8, 1, 'refund', 'refunded', 14250.00, 'bank_transfer', 'REF-DEMO-0002', 'Advance refunded after inspection rejection.', 11, DATE_SUB(NOW(), INTERVAL 7 DAY)),
(4, 4, 10, 1, 'advance', 'confirmed', 8400.00, 'bank_transfer', 'TXN-C591E9391A', 'Advance payment held in escrow.', NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(6, 6, 8, 1, 'balance', 'confirmed', 266000.00, 'bank_transfer', 'BBAL-DEMO-0006', 'Balance payment verified by admin.', 11, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(6, 6, 8, 1, 'release', 'released', 271600.00, 'bank_transfer', 'PAY-1001', 'Seller payout released after commission deduction.', 11, DATE_SUB(NOW(), INTERVAL 2 DAY));

INSERT INTO `bb_feedback`
    (`id`, `order_id`, `seller_id`, `reviewer_id`, `rating`, `comment`, `status`, `created_at`)
VALUES
(1, 1, 1, 7, 5, 'Bike matched the listing exactly. Ahmed completed the transfer paperwork the same day.', 'visible', DATE_SUB(NOW(), INTERVAL 10 DAY)),
(2, 6, 1, 8, 5, 'Auction handover was smooth and the documents were ready when promised.', 'visible', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 5, 6, 7, 4, 'Good communication. Delivery took one extra day but the bike was clean.', 'visible', DATE_SUB(NOW(), INTERVAL 12 HOUR)),
(4, NULL, 3, 9, 2, 'Seller kept changing the price and did not share the registration book.', 'flagged', DATE_SUB(NOW(), INTERVAL 6 DAY));

INSERT INTO `bb_reports`
    (`id`, `reporter_id`, `reported_user_id`, `bike_id`, `order_id`, `category`, `details`,
     `status`, `admin_note`, `handled_by`, `created_at`, `updated_at`)
VALUES
(1, 9, 4, 19, NULL, 'fake_listing', 'The same bike is listed with a different mileage and the seller asks for an advance payment before inspection.', 'open', NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 10, 3, 38, NULL, 'spam', 'Seller sent repeated promotional messages after I only asked one question.', 'reviewing', 'Seller has been asked to stop unsolicited messages.', 11, DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 7, 2, 37, 5, 'non_delivery', 'Delivery was delayed, but the seller kept in touch and the bike was delivered.', 'resolved', 'Resolved after the buyer confirmed delivery.', 11, DATE_SUB(NOW(), INTERVAL 9 DAY), DATE_SUB(NOW(), INTERVAL 7 DAY));

INSERT INTO `bb_notifications`
    (`user_id`, `title`, `message`, `type`, `link`, `is_read`, `created_by`, `created_at`)
VALUES
(1, 'Seller account verified', 'Your CNIC and business details were approved. Your listings now show the verified seller badge.', 'success', 'seller-profile.php', 1, 11, DATE_SUB(NOW(), INTERVAL 70 DAY)),
(1, 'New order received', 'You received an order for Honda CG 125 2023 — Original Condition.', 'success', 'seller.php?tab=orders', 1, NULL, DATE_SUB(NOW(), INTERVAL 12 DAY)),
(1, 'Buyer feedback received', 'Sana Tariq rated you 5 stars for a completed sale.', 'info', 'seller.php?tab=feedback', 0, NULL, DATE_SUB(NOW(), INTERVAL 10 DAY)),
(3, 'Verification documents under review', 'Your seller verification is waiting for an admin review.', 'warning', 'seller-profile.php', 0, 11, DATE_SUB(NOW(), INTERVAL 4 DAY)),
(6, 'Auction won', 'Your auction for Suzuki GR 150 2020 was won and an order was created.', 'success', 'seller.php?tab=orders', 0, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(7, 'Order completed', 'Your order for Honda CG 125 2023 is complete. You can leave feedback for the seller.', 'success', 'orders.php', 0, NULL, DATE_SUB(NOW(), INTERVAL 11 DAY)),
(11, 'New seller report', 'A new fake listing report needs review.', 'danger', 'admin.php?tab=reports', 0, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY));

INSERT INTO `bb_payouts`
    (`id`, `seller_id`, `amount`, `method`, `reference_code`, `status`, `note`, `created_by`, `created_at`, `paid_at`)
VALUES
(1, 1, 100000.00, 'bank_transfer', 'PAY-1001', 'paid', 'Partial payout for completed sales.', 11, DATE_SUB(NOW(), INTERVAL 8 DAY), DATE_SUB(NOW(), INTERVAL 7 DAY)),
(2, 6, 50000.00, 'jazzcash', 'PAY-1002', 'pending', 'Waiting for buyer payment confirmation.', 11, DATE_SUB(NOW(), INTERVAL 1 DAY), NULL);

UPDATE `bb_payouts`
SET `bank_name` = 'Meezan Bank',
    `bank_account_title` = 'Ahmed Raza',
    `bank_account_number` = 'PK36MEZN0001234567890123'
WHERE `id` = 1;

INSERT INTO `bb_admin_activity`
    (`admin_id`, `action`, `target_type`, `target_id`, `details`, `created_at`)
VALUES
(11, 'seller_verified', 'user', 1, 'Approved CNIC and business address.', DATE_SUB(NOW(), INTERVAL 70 DAY)),
(11, 'seller_verified', 'user', 2, 'Approved after shop visit.', DATE_SUB(NOW(), INTERVAL 62 DAY)),
(11, 'agreement_created', 'seller', 6, 'Created Zain Two Wheelers auction partner agreement at 3.5%.', DATE_SUB(NOW(), INTERVAL 45 DAY)),
(11, 'payout_paid', 'seller', 1, 'Recorded a PKR 100,000 bank payout.', DATE_SUB(NOW(), INTERVAL 7 DAY)),
(11, 'report_reviewed', 'report', 2, 'Asked seller 3 to stop unsolicited messages.', DATE_SUB(NOW(), INTERVAL 3 DAY));

-- ---------------------------------------------------------------------------
-- Quick verification: every table must return a non-zero row count.
-- ---------------------------------------------------------------------------
SELECT 'bb_users' AS table_name, COUNT(*) AS rows_total FROM bb_users
UNION ALL SELECT 'bb_bikes', COUNT(*) FROM bb_bikes
UNION ALL SELECT 'bb_bids', COUNT(*) FROM bb_bids
UNION ALL SELECT 'bb_cart_items', COUNT(*) FROM bb_cart_items
UNION ALL SELECT 'bb_orders', COUNT(*) FROM bb_orders
UNION ALL SELECT 'bb_payments', COUNT(*) FROM bb_payments
UNION ALL SELECT 'bb_seller_agreements', COUNT(*) FROM bb_seller_agreements
UNION ALL SELECT 'bb_notifications', COUNT(*) FROM bb_notifications
UNION ALL SELECT 'bb_feedback', COUNT(*) FROM bb_feedback
UNION ALL SELECT 'bb_reports', COUNT(*) FROM bb_reports
UNION ALL SELECT 'bb_payouts', COUNT(*) FROM bb_payouts
UNION ALL SELECT 'bb_escrow_events', COUNT(*) FROM bb_escrow_events
UNION ALL SELECT 'bb_admin_activity', COUNT(*) FROM bb_admin_activity;
