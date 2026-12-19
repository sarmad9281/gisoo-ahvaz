-- Phase 20: default variant for storefront cards. Rerunnable on MySQL 5.7 / MariaDB.

SET @p20_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_variants' AND COLUMN_NAME = 'is_default');
SET @p20_ddl := IF(@p20_exists = 0, 'ALTER TABLE `product_variants` ADD COLUMN `is_default` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`', 'SET @p20_noop := 1');
PREPARE p20_stmt FROM @p20_ddl;
EXECUTE p20_stmt;
DEALLOCATE PREPARE p20_stmt;

SET @p20_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_variants' AND INDEX_NAME = 'idx_product_variants_product_default');
SET @p20_ddl := IF(@p20_exists = 0, 'ALTER TABLE `product_variants` ADD KEY `idx_product_variants_product_default` (`product_id`, `is_default`, `is_active`)', 'SET @p20_noop := 1');
PREPARE p20_stmt FROM @p20_ddl;
EXECUTE p20_stmt;
DEALLOCATE PREPARE p20_stmt;
