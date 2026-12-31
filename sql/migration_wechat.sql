-- =====================================================================
-- Migration: WeChat ID for customers (and a copy on each order)
--
-- The website applies this automatically the first time it is needed
-- (see ensure_wechat_columns() in includes/functions.php). Run it by hand
-- in phpMyAdmin only if the automatic change fails (no ALTER permission).
-- Not safe to run twice on MySQL before 8.0.29 — skip if columns exist.
-- =====================================================================

ALTER TABLE `customers`
  ADD COLUMN `wechat_id` VARCHAR(100) DEFAULT NULL AFTER `phone`;

ALTER TABLE `orders`
  ADD COLUMN `customer_wechat` VARCHAR(100) DEFAULT NULL AFTER `customer_phone`;

INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES ('schema_wechat', '1')
  ON DUPLICATE KEY UPDATE `setting_value` = '1';
