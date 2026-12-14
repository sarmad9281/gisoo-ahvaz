-- Checkout Phase 2C: update only checkout-related settings, preserving custom values.
SET NAMES utf8mb4;

INSERT INTO `settings` (`key`, `value_json`) VALUES ('shipping_ahvaz_cost', '100000')
ON DUPLICATE KEY UPDATE `value_json` = IF(JSON_UNQUOTE(`value_json`) = '50000', '100000', `value_json`);

INSERT INTO `settings` (`key`, `value_json`) VALUES ('shipping_post_cost', '195000')
ON DUPLICATE KEY UPDATE `value_json` = IF(JSON_UNQUOTE(`value_json`) = '80000', '195000', `value_json`);

INSERT INTO `settings` (`key`, `value_json`) VALUES ('card_number', '""')
ON DUPLICATE KEY UPDATE `value_json` = IF(JSON_UNQUOTE(`value_json`) = '۶۰۳۷-۹۹**-****-****', '""', `value_json`);

INSERT INTO `settings` (`key`, `value_json`) VALUES ('card_owner', '""')
ON DUPLICATE KEY UPDATE `value_json` = IF(JSON_UNQUOTE(`value_json`) = 'گیسو بیوتی', '""', `value_json`);

INSERT IGNORE INTO `settings` (`key`, `value_json`) VALUES
('payment_zarinpal', 'false'),
('payment_card_transfer', 'true');
