-- Phase 4C order stock state, MySQL 5.7-compatible and rerunnable.
-- Execute each statement in order (no mysql-client DELIMITER requirement).
SET @gisoo_phase4c_has_stock_state := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'stock_state'
);
SET @gisoo_phase4c_ddl := IF(
    @gisoo_phase4c_has_stock_state = 0,
    'ALTER TABLE `orders` ADD COLUMN `stock_state` ENUM(''none'',''deducted'',''restored'') NOT NULL DEFAULT ''none'' AFTER `payment_status`',
    'SET @gisoo_phase4c_noop := 1'
);
PREPARE gisoo_phase4c_stmt FROM @gisoo_phase4c_ddl;
EXECUTE gisoo_phase4c_stmt;
DEALLOCATE PREPARE gisoo_phase4c_stmt;
