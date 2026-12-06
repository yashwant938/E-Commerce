-- ============================================================================
-- Migration 001: Modernized, ACID-Compliant, Indexed Real-Estate Marketplace Schema
-- Target Engine: MySQL 8.0+ (InnoDB + utf8mb4_0900_ai_ci)
--
-- Fixes over legacy `db.sql`:
--   1. Converts MyISAM tables (`payment`, `admin_users`) to InnoDB for full ACID transactions.
--   2. Unifies charset/collation to utf8mb4_0900_ai_ci (removes latin1 cross-charset join penalty).
--   3. Fixes `auth_token.user_id` & `admin_auth.admin_id` VARCHAR->INT type mismatches.
--   4. Expands `price` & `amount` from DECIMAL(7,2) (capped at 99,999.99) to DECIMAL(12,2).
--   5. Adds strict foreign keys, UNIQUE index on `property.property_uid`, composite search indexes,
--      and auth/OTP lookup indexes (eliminating full table scans and N+1 bottlenecks).
--   6. Adds optimistic locking (`version`), explicit escrow FSM state (`escrow_state`),
--      normalized `property_amenities` join table, `idempotency_keys`, `contract_envelopes`,
--      and `security_audit_log`.
--   7. Removes committed default admin password hashes from schema DDL.
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `locations` (
  `location_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `location_name` VARCHAR(200) NOT NULL,
  PRIMARY KEY (`location_id`),
  UNIQUE KEY `uq_location_name` (`location_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `amenity` (
  `amenity_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `amenity_name` VARCHAR(200) NOT NULL,
  PRIMARY KEY (`amenity_id`),
  UNIQUE KEY `uq_amenity_name` (`amenity_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(200) NOT NULL,
  `email` VARCHAR(200) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `isActive` TINYINT(1) NOT NULL DEFAULT 1,
  `created_on` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `modified_on` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `address` VARCHAR(255) NOT NULL DEFAULT '',
  `isKYC` TINYINT(1) NOT NULL DEFAULT 0,
  `addhar_file` VARCHAR(255) DEFAULT NULL,
  `isDocVerified` TINYINT(1) NOT NULL DEFAULT 0,
  `isEmailVerified` TINYINT(1) NOT NULL DEFAULT 0,
  `kyc_email` VARCHAR(200) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_active_created` (`isActive`, `created_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `admin_users` (
  `admin_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(100) NOT NULL,
  `username` VARCHAR(64) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_on` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`admin_id`),
  UNIQUE KEY `uq_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `admin_auth` (
  `admin_session_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `isactive` TINYINT(1) NOT NULL DEFAULT 1,
  `admin_id` INT UNSIGNED NOT NULL,
  `login_on` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `logout_on` TIMESTAMP NULL DEFAULT NULL,
  `user_ip` VARCHAR(45) NOT NULL,
  PRIMARY KEY (`admin_session_id`),
  KEY `idx_admin_auth_lookup` (`admin_id`, `isactive`, `admin_session_id`),
  CONSTRAINT `fk_admin_auth_admin` FOREIGN KEY (`admin_id`) REFERENCES `admin_users` (`admin_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `auth_token` (
  `session_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_uid` VARCHAR(32) NOT NULL,
  `isactive` TINYINT(1) NOT NULL DEFAULT 1,
  `user_id` INT UNSIGNED NOT NULL,
  `auth_token` VARCHAR(255) NOT NULL,
  `login_on` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `logout_on` TIMESTAMP NULL DEFAULT NULL,
  `user_ip` VARCHAR(45) NOT NULL,
  PRIMARY KEY (`session_id`),
  UNIQUE KEY `uq_auth_session_uid` (`session_uid`),
  KEY `idx_auth_user_active_sid` (`user_id`, `isactive`, `session_id`),
  CONSTRAINT `fk_auth_token_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `email_otp` (
  `otp_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `code` VARCHAR(16) NOT NULL,
  `created_on` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expire_on` TIMESTAMP NOT NULL,
  `isVerified` TINYINT(1) NOT NULL DEFAULT 0,
  `verified_on` TIMESTAMP NULL DEFAULT NULL,
  `otp_type` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `attempt_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `link` VARCHAR(200) DEFAULT NULL,
  `link_expire_on` TIMESTAMP NULL DEFAULT NULL,
  `isLinkUsed` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`otp_id`),
  UNIQUE KEY `uq_email_otp_link` (`link`),
  KEY `idx_email_otp_lookup` (`user_id`, `otp_type`, `isVerified`, `otp_id`),
  CONSTRAINT `fk_email_otp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `property` (
  `property_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `property_uid` VARCHAR(64) NOT NULL,
  `location` INT UNSIGNED NOT NULL,
  `property_size` INT UNSIGNED NOT NULL,
  `price` DECIMAL(12,2) NOT NULL,
  `property_type` TINYINT UNSIGNED NOT NULL COMMENT '0 = Lease, 1 = Sale',
  `description` VARCHAR(2000) NOT NULL,
  `images` VARCHAR(512) NOT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_on` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `modified_by` INT UNSIGNED DEFAULT NULL,
  `modified_on` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `isActive` TINYINT(1) NOT NULL DEFAULT 1,
  `address` VARCHAR(500) NOT NULL,
  `isSold` TINYINT(1) NOT NULL DEFAULT 0,
  `escrow_state` ENUM('LISTED','RESERVED','ESCROW_FUNDED','SETTLED','REFUNDED') NOT NULL DEFAULT 'LISTED',
  `version` INT UNSIGNED NOT NULL DEFAULT 1,
  `reserved_by` INT UNSIGNED DEFAULT NULL,
  `reserved_until` TIMESTAMP NULL DEFAULT NULL,
  `buyer_id` INT UNSIGNED DEFAULT NULL,
  `amenity` VARCHAR(2000) NOT NULL DEFAULT '[]',
  `available_from` DATE DEFAULT NULL,
  `buy_date` DATE DEFAULT NULL,
  `property_ownership` VARCHAR(255) NOT NULL,
  `lease_months` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`property_id`),
  UNIQUE KEY `uq_property_uid` (`property_uid`),
  KEY `idx_property_search` (`isActive`, `isSold`, `property_type`, `location`, `price`, `available_from`),
  KEY `idx_property_owner` (`created_by`, `isActive`),
  KEY `idx_property_buyer` (`buyer_id`, `isSold`),
  KEY `idx_property_escrow_state` (`escrow_state`, `reserved_until`),
  CONSTRAINT `fk_property_location` FOREIGN KEY (`location`) REFERENCES `locations` (`location_id`),
  CONSTRAINT `fk_property_owner` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_property_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `property_amenities` (
  `property_id` BIGINT UNSIGNED NOT NULL,
  `amenity_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`property_id`, `amenity_id`),
  KEY `idx_pa_amenity_property` (`amenity_id`, `property_id`),
  CONSTRAINT `fk_pa_property` FOREIGN KEY (`property_id`) REFERENCES `property` (`property_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pa_amenity` FOREIGN KEY (`amenity_id`) REFERENCES `amenity` (`amenity_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `payment` (
  `payment_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `property_id` BIGINT UNSIGNED NOT NULL,
  `receiver_id` INT UNSIGNED NOT NULL,
  `sender_id` INT UNSIGNED NOT NULL,
  `kyc_email` VARCHAR(200) DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `receipt_id` VARCHAR(200) NOT NULL,
  `razorpay_payment_id` VARCHAR(200) DEFAULT NULL,
  `razorpay_order_id` VARCHAR(200) NOT NULL,
  `razorpay_signature` VARCHAR(255) DEFAULT NULL,
  `idempotency_key` VARCHAR(128) DEFAULT NULL,
  `status` ENUM('INITIATED','ESCROW_FUNDED','SUCCESS','FAILED','REFUNDED','EXPIRED') NOT NULL DEFAULT 'INITIATED',
  `created_on` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `modified_on` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `uq_payment_receipt` (`receipt_id`),
  UNIQUE KEY `uq_payment_order` (`razorpay_order_id`),
  UNIQUE KEY `uq_payment_idempotency` (`idempotency_key`),
  KEY `idx_payment_property_status` (`property_id`, `status`),
  KEY `idx_payment_sender` (`sender_id`, `created_on`),
  CONSTRAINT `fk_payment_property` FOREIGN KEY (`property_id`) REFERENCES `property` (`property_id`),
  CONSTRAINT `fk_payment_receiver` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_payment_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `idempotency_keys` (
  `idempotency_key` VARCHAR(128) NOT NULL,
  `request_fingerprint` CHAR(64) NOT NULL,
  `response_code` SMALLINT UNSIGNED NOT NULL,
  `response_body` JSON NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` TIMESTAMP NOT NULL,
  PRIMARY KEY (`idempotency_key`),
  KEY `idx_idempotency_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `contract_envelopes` (
  `envelope_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `property_id` BIGINT UNSIGNED NOT NULL,
  `property_uid` VARCHAR(64) NOT NULL,
  `schema_version` VARCHAR(16) NOT NULL DEFAULT '2.0.0',
  `canonical_json` JSON NOT NULL,
  `leaf_hash` CHAR(64) NOT NULL,
  `prev_merkle_root` CHAR(64) NOT NULL,
  `merkle_root` CHAR(64) NOT NULL,
  `hmac_signature` CHAR(64) NOT NULL,
  `issued_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`envelope_id`),
  UNIQUE KEY `uq_envelope_merkle_root` (`merkle_root`),
  KEY `idx_envelope_property` (`property_id`, `issued_at`),
  CONSTRAINT `fk_envelope_property` FOREIGN KEY (`property_id`) REFERENCES `property` (`property_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `security_audit_log` (
  `log_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_type` VARCHAR(80) NOT NULL,
  `severity` ENUM('INFO','WARNING','HIGH','CRITICAL') NOT NULL DEFAULT 'INFO',
  `actor_user_id` INT UNSIGNED DEFAULT NULL,
  `actor_ip` VARCHAR(45) NOT NULL,
  `risk_score` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `action_taken` VARCHAR(32) NOT NULL DEFAULT 'ALLOW',
  `metadata_json` JSON DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  KEY `idx_audit_event_time` (`event_type`, `created_at`),
  KEY `idx_audit_actor_time` (`actor_user_id`, `created_at`),
  KEY `idx_audit_severity_time` (`severity`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

SET FOREIGN_KEY_CHECKS = 1;
