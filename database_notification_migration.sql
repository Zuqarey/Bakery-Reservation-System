-- Run this once in phpMyAdmin against bakery_reservation_system.
-- Additive migration: does not drop or alter existing tables/data.
CREATE TABLE IF NOT EXISTS `website_notification` (
  `notification_id` INT NOT NULL AUTO_INCREMENT,
  `audience` ENUM('customer','staff','admin') NOT NULL,
  `recipient_id` INT NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `idx_notification_recipient` (`audience`,`recipient_id`,`is_read`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
