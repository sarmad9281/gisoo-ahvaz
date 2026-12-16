-- Phase 4B optimistic inventory concurrency token. Safe for existing products: all rows start at version 0.
ALTER TABLE `products`
    ADD COLUMN `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `stock`;
