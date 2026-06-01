-- SmartFuel Guard Database Backup (Working)
-- Generated: 2026-06-01 13:27:13

DROP TABLE IF EXISTS `alerts`;
CREATE TABLE `alerts` (
  `alert_id` int NOT NULL AUTO_INCREMENT,
  `tank_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alert_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alert_message` text COLLATE utf8mb4_unicode_ci,
  `alert_level` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_resolved` tinyint DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`alert_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `alerts` (`alert_id`, `tank_id`, `alert_type`, `alert_message`, `alert_level`, `is_resolved`, `created_at`) VALUES ('1', 'TANK-002', 'water_contamination', 'Eau détectée (5.2%)', 'Critical', '0', '2026-06-01 12:24:40');
INSERT INTO `alerts` (`alert_id`, `tank_id`, `alert_type`, `alert_message`, `alert_level`, `is_resolved`, `created_at`) VALUES ('2', 'TANK-002', 'high_contaminant', 'Contaminant élevé (8.5%)', 'Critical', '0', '2026-06-01 12:24:40');
INSERT INTO `alerts` (`alert_id`, `tank_id`, `alert_type`, `alert_message`, `alert_level`, `is_resolved`, `created_at`) VALUES ('3', 'TANK-002', 'low_fuel', 'Niveau critique (12.5%)', 'Warning', '0', '2026-06-01 12:24:40');

DROP TABLE IF EXISTS `iot`;
CREATE TABLE `iot` (
  `SN` int NOT NULL AUTO_INCREMENT,
  `tank_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'Diesel',
  `density` float DEFAULT NULL,
  `temperature` float DEFAULT NULL,
  `level` float DEFAULT NULL,
  `water` float DEFAULT NULL,
  `contaminant` float DEFAULT NULL,
  `status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`SN`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `iot` (`SN`, `tank_id`, `type`, `density`, `temperature`, `level`, `water`, `contaminant`, `status`, `created_at`) VALUES ('1', 'TANK-001', 'Diesel', '831', '39', '74.8', '0.3', '1.3', 'Normal', '2026-06-01 12:24:40');
INSERT INTO `iot` (`SN`, `tank_id`, `type`, `density`, `temperature`, `level`, `water`, `contaminant`, `status`, `created_at`) VALUES ('2', 'TANK-002', 'Diesel', '847', '54', '11.8', '5.5', '9', 'Critical', '2026-06-01 12:24:40');

DROP TABLE IF EXISTS `thresholds`;
CREATE TABLE `thresholds` (
  `id` int NOT NULL AUTO_INCREMENT,
  `min_density` float DEFAULT NULL,
  `max_density` float DEFAULT NULL,
  `max_temperature` float DEFAULT NULL,
  `min_level` float DEFAULT NULL,
  `max_water` float DEFAULT NULL,
  `max_contaminant` float DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `thresholds` (`id`, `min_density`, `max_density`, `max_temperature`, `min_level`, `max_water`, `max_contaminant`) VALUES ('1', '820', '850', '50', '15', '2', '5');

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `fullname` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`user_id`, `fullname`, `email`, `password`, `role`) VALUES ('1', 'Admin User', 'admin@smartfuelguard.com', '$2y$12$K/KPG3MGViRZeZroXfHJjuuSD24DStTvZK2jQeBJZbbFmdJTxj/NO', 'admin');

