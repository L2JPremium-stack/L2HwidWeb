-- Admin Characters System
-- Tabelas auxiliares usadas por admin/characters.php
-- Importar no mesmo banco do servidor/site.

CREATE TABLE IF NOT EXISTS `site_admin_item_locks` (
  `object_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL DEFAULT 0,
  `owner_id` int(11) NOT NULL DEFAULT 0,
  `char_id` int(11) DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `locked_by` varchar(45) NOT NULL,
  `locked_at` int(10) UNSIGNED NOT NULL,
  `unlocked_by` varchar(45) DEFAULT NULL,
  `unlocked_at` int(10) UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`object_id`),
  KEY `idx_active` (`active`),
  KEY `idx_owner` (`owner_id`),
  KEY `idx_char` (`char_id`),
  KEY `idx_item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_admin_character_actions` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin` varchar(45) NOT NULL,
  `action` varchar(40) NOT NULL,
  `char_id` int(11) DEFAULT NULL,
  `char_name` varchar(35) DEFAULT NULL,
  `from_account` varchar(45) DEFAULT NULL,
  `to_account` varchar(45) DEFAULT NULL,
  `object_id` int(11) DEFAULT NULL,
  `item_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_char` (`char_id`),
  KEY `idx_object` (`object_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Opcional: tabela para o core do servidor registrar trades entre personagens.
-- O painel admin/characters.php detecta automaticamente esta tabela quando ela existir.
CREATE TABLE IF NOT EXISTS `site_trade_log` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `sender_id` int(11) DEFAULT NULL,
  `sender_name` varchar(35) DEFAULT NULL,
  `receiver_id` int(11) DEFAULT NULL,
  `receiver_name` varchar(35) DEFAULT NULL,
  `object_id` int(11) DEFAULT NULL,
  `item_id` int(11) NOT NULL DEFAULT 0,
  `item_name` varchar(120) DEFAULT NULL,
  `count` bigint(20) NOT NULL DEFAULT 0,
  `enchant_level` int(11) NOT NULL DEFAULT 0,
  `created_at` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sender` (`sender_id`),
  KEY `idx_receiver` (`receiver_id`),
  KEY `idx_object` (`object_id`),
  KEY `idx_item` (`item_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
