-- Idempotent customer-authentication migration.
-- Adds recovery credentials, account-wide session invalidation, and persistent throttle buckets.
SET @auth_recovery_pin_column_exists := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'recovery_pin_hash'
);
SET @auth_recovery_pin_ddl := IF(
  @auth_recovery_pin_column_exists = 0,
  'ALTER TABLE `users` ADD COLUMN `recovery_pin_hash` VARCHAR(255) NULL AFTER `password_hash`',
  'SELECT 1'
);
PREPARE auth_recovery_pin_stmt FROM @auth_recovery_pin_ddl;
EXECUTE auth_recovery_pin_stmt;
DEALLOCATE PREPARE auth_recovery_pin_stmt;

SET @auth_session_version_column_exists := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'session_version'
);
SET @auth_session_version_ddl := IF(
  @auth_session_version_column_exists = 0,
  'ALTER TABLE `users` ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `recovery_pin_hash`',
  'SELECT 1'
);
PREPARE auth_session_version_stmt FROM @auth_session_version_ddl;
EXECUTE auth_session_version_stmt;
DEALLOCATE PREPARE auth_session_version_stmt;

CREATE TABLE IF NOT EXISTS `auth_rate_limits` (
  `action` VARCHAR(20) NOT NULL,
  `identifier_hash` CHAR(64) NOT NULL,
  `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `window_started_at` DATETIME NOT NULL,
  `locked_until` DATETIME NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`action`,`identifier_hash`),
  KEY `idx_auth_rate_limits_locked_until` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
