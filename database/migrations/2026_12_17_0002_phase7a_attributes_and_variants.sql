-- Phase 7A: rerunnable on MySQL 5.7 and MariaDB; no DELIMITER required.

CREATE TABLE IF NOT EXISTS `product_variants` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `option_name` VARCHAR(80) NOT NULL DEFAULT 'نوع',
  `label` VARCHAR(120) NOT NULL,
  `color_hex` VARCHAR(7) NULL DEFAULT NULL,
  `sku` VARCHAR(80) NULL DEFAULT NULL,
  `price_toman` BIGINT UNSIGNED NOT NULL,
  `sale_price_toman` BIGINT UNSIGNED NULL DEFAULT NULL,
  `stock` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_variants_sku` (`sku`),
  UNIQUE KEY `uq_product_variants_product_label` (`product_id`, `label`),
  KEY `idx_product_variants_product_active` (`product_id`, `is_active`, `sort_order`, `id`),
  CONSTRAINT `fk_product_variants_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_attributes' AND INDEX_NAME = 'idx_product_attributes_name_value');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `product_attributes` ADD KEY `idx_product_attributes_name_value` (`name`(80), `value`(80))', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_items' AND COLUMN_NAME = 'variant_id');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `cart_items` ADD COLUMN `variant_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `product_id`', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_items' AND COLUMN_NAME = 'variant_key');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `cart_items` ADD COLUMN `variant_key` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `variant_id`', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

UPDATE `cart_items` SET `variant_key` = COALESCE(`variant_id`, 0) WHERE `variant_key` <> COALESCE(`variant_id`, 0);

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_items' AND INDEX_NAME = 'idx_cart_items_cart');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `cart_items` ADD KEY `idx_cart_items_cart` (`cart_id`)', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_items' AND INDEX_NAME = 'uq_cart_items_product');
SET @phase7a_ddl := IF(@phase7a_exists > 0, 'ALTER TABLE `cart_items` DROP INDEX `uq_cart_items_product`', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_items' AND INDEX_NAME = 'uq_cart_items_product_variant');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `cart_items` ADD UNIQUE KEY `uq_cart_items_product_variant` (`cart_id`, `product_id`, `variant_key`)', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_items' AND INDEX_NAME = 'idx_cart_items_variant');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `cart_items` ADD KEY `idx_cart_items_variant` (`variant_id`)', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_items' AND CONSTRAINT_NAME = 'fk_cart_items_variant');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `cart_items` ADD CONSTRAINT `fk_cart_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE CASCADE', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items' AND COLUMN_NAME = 'variant_id');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `order_items` ADD COLUMN `variant_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `product_id`', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items' AND COLUMN_NAME = 'variant_label');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `order_items` ADD COLUMN `variant_label` VARCHAR(160) NULL DEFAULT NULL AFTER `product_name`', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items' AND INDEX_NAME = 'idx_order_items_variant');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `order_items` ADD KEY `idx_order_items_variant` (`variant_id`)', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;

SET @phase7a_exists := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items' AND CONSTRAINT_NAME = 'fk_order_items_variant');
SET @phase7a_ddl := IF(@phase7a_exists = 0, 'ALTER TABLE `order_items` ADD CONSTRAINT `fk_order_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL', 'SET @phase7a_noop := 1');
PREPARE phase7a_stmt FROM @phase7a_ddl;
EXECUTE phase7a_stmt;
DEALLOCATE PREPARE phase7a_stmt;
