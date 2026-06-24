CREATE TABLE IF NOT EXISTS `site_balance_transfers` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `from_account` VARCHAR(45) NOT NULL,
  `to_account` VARCHAR(45) NOT NULL,
  `to_char_id` INT NOT NULL,
  `to_char_name` VARCHAR(35) NOT NULL,
  `item_id` INT NOT NULL,
  `amount` INT NOT NULL,
  `site_balance_spent` INT NOT NULL,
  `mode` ENUM('own','other') NOT NULL DEFAULT 'own',
  `ip` VARCHAR(45) DEFAULT NULL,
  `created_at` INT NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_from_account` (`from_account`),
  KEY `idx_to_char_id` (`to_char_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
