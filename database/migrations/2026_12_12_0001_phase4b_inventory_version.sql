-- Phase 4B optimistic inventory token; MySQL 5.7-compatible and rerunnable.
-- Execute each statement in order (no mysql-client DELIMITER requirement).
SET @gisoo_phase4b_has_version := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'inventory_version'
);
SET @gisoo_phase4b_ddl := IF(
    @gisoo_phase4b_has_version = 0,
    'ALTER TABLE `products` ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `stock`',
    'SET @gisoo_phase4b_noop := 1'
);
PREPARE gisoo_phase4b_stmt FROM @gisoo_phase4b_ddl;
EXECUTE gisoo_phase4b_stmt;
DEALLOCATE PREPARE gisoo_phase4b_stmt;
