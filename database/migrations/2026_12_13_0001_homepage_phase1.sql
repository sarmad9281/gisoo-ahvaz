-- Gisoo Beauty migration: Homepage Phase 1 (stories/highlights + timed deals + footer settings)
-- Safe to run once on an existing Phase 0 database.
-- Run in phpMyAdmin after selecting the shop database (e.g. gisooahv_gisoo_shop).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `homepage_highlights` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `cover_image` VARCHAR(255) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_homepage_highlights_active_order` (`is_active`,`sort_order`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `homepage_stories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `highlight_id` BIGINT UNSIGNED NOT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `alt_text` VARCHAR(255) NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_homepage_story_image` (`highlight_id`,`image_path`),
  KEY `idx_homepage_stories_active_order` (`highlight_id`,`is_active`,`sort_order`,`id`),
  CONSTRAINT `fk_homepage_stories_highlight` FOREIGN KEY (`highlight_id`) REFERENCES `homepage_highlights` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `homepage_deals` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` BIGINT UNSIGNED NOT NULL,
  `discount_percent` TINYINT UNSIGNED NOT NULL,
  `starts_at` DATETIME NOT NULL,
  `ends_at` DATETIME NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_homepage_deal_product` (`product_id`),
  KEY `idx_homepage_deals_active_window` (`is_active`,`starts_at`,`ends_at`,`sort_order`),
  CONSTRAINT `fk_homepage_deals_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `homepage_highlights` (`id`,`title`,`cover_image`,`sort_order`,`is_active`) VALUES
(1,'روتین پوست','img/stories/skincare.jpg',1,1),
(2,'دنیای عطر','img/stories/perfume.jpg',2,1),
(3,'آرایش گیسو','img/stories/makeup.jpg',3,1),
(4,'پیشنهاد هفته','img/promo.jpg',4,1)
ON DUPLICATE KEY UPDATE `title`=VALUES(`title`),`cover_image`=VALUES(`cover_image`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `homepage_stories` (`highlight_id`,`image_path`,`alt_text`,`sort_order`,`is_active`) VALUES
(1,'img/stories/skincare.jpg','محصولات مراقبت پوست گیسو',1,1),
(1,'img/hero.jpg','پیشنهادهای مراقبت و زیبایی',2,1),
(2,'img/stories/perfume.jpg','عطر و گل‌های رز',1,1),
(2,'img/promo.jpg','پیشنهادهای ویژه عطر',2,1),
(3,'img/stories/makeup.jpg','لوازم آرایش گیسو',1,1),
(3,'img/stories/skincare.jpg','درخشش و مراقبت روزانه',2,1),
(4,'img/promo.jpg','پیشنهادهای ویژه گیسو بیوتی',1,1),
(4,'img/stories/perfume.jpg','پیشنهادهای عطر گیسو',2,1)
ON DUPLICATE KEY UPDATE `alt_text`=VALUES(`alt_text`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `homepage_deals` (`product_id`,`discount_percent`,`starts_at`,`ends_at`,`sort_order`,`is_active`) VALUES
(1,18,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),1,1),
(8,20,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),2,1),
(11,15,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),3,1),
(13,12,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),4,1)
ON DUPLICATE KEY UPDATE `discount_percent`=VALUES(`discount_percent`),`starts_at`=VALUES(`starts_at`),`ends_at`=VALUES(`ends_at`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `settings` (`key`,`value_json`) VALUES
('shop_instagram_url','\"https://instagram.com/\"'),
('shop_map_url','\"https://maps.google.com/?q=Ahvaz\"'),
('shop_about','\"گیسو بیوتی، همراه تو برای انتخاب محصولات زیبایی باکیفیت و خریدی مطمئن.\"')
ON DUPLICATE KEY UPDATE `value_json`=VALUES(`value_json`);
