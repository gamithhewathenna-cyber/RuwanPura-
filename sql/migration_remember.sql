-- "Remember me for 30 days" logins (admins + customers).
-- The site creates this table by itself on first use; run this in phpMyAdmin
-- only if the database user is not allowed to create tables.
-- Adds one new table; existing tables and data are not touched.
CREATE TABLE IF NOT EXISTS `remember_tokens` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_type` VARCHAR(10) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `selector` CHAR(24) NOT NULL,
  `validator_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `selector` (`selector`),
  KEY `user` (`user_type`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
