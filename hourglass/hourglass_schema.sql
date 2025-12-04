-- Hourglass smart hydration app schema
-- Import this file via phpMyAdmin or the MySQL CLI to bootstrap your DB.

CREATE DATABASE IF NOT EXISTS `hourglass_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `hourglass_db`;

-- Core user accounts
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(190) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `goal` FLOAT DEFAULT 3.0,
    `weight` INT NULL,
    `activity_level` VARCHAR(60) NULL,
    `profile_image` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Points balance for users (earned by badges and other actions)
ALTER TABLE `users` 
    ADD COLUMN IF NOT EXISTS `points` INT DEFAULT 0 AFTER `created_at`;

-- Individual drink entries
CREATE TABLE IF NOT EXISTS `hydration_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `amount` FLOAT NOT NULL COMMENT 'Stored in liters or milliliters per app logic',
    `timestamp` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_logs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- Reminder schedule
CREATE TABLE IF NOT EXISTS `reminders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `time` TIME NOT NULL,
    `status` TINYINT(1) NOT NULL DEFAULT 1,
    `label` VARCHAR(120) DEFAULT 'Hydration Reminder',
    CONSTRAINT `fk_reminders_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- Optional device sync metadata per user/bottle
CREATE TABLE IF NOT EXISTS `bottle_status` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `bottle_name` VARCHAR(120) DEFAULT 'Hourglass Bottle',
    `battery_level` TINYINT UNSIGNED DEFAULT 85,
    `bluetooth_status` ENUM('connected','disconnected') DEFAULT 'connected',
    `last_sync` TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT `fk_bottle_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- Seed admin/test user (password: Passw0rd!)
INSERT INTO `users` (`name`, `email`, `password`, `goal`, `weight`, `activity_level`)
VALUES (
    'Demo User',
    'demo@hourglass.app',
    '$2y$10$Q4yRDxgB4NNFN2h/FtG9We6l5SoM7e86b/Fgx5GDhV.nO68Or.KC.',
    3.0,
    70,
    'Moderate'
)
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

-- Badges catalog
CREATE TABLE IF NOT EXISTS `badges` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `key` VARCHAR(80) NOT NULL UNIQUE,
    `title` VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `points` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Which user has earned which badges
CREATE TABLE IF NOT EXISTS `user_badges` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `badge_id` INT UNSIGNED NOT NULL,
    `awarded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_userbadges_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_userbadges_badge` FOREIGN KEY (`badge_id`) REFERENCES `badges`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `user_badge_unique` (`user_id`, `badge_id`)
) ENGINE=InnoDB;

-- Seed initial badges
INSERT INTO `badges` (`key`, `title`, `description`, `points`) VALUES
('hydration_starter', 'Hydration Starter', 'First 1L in a day', 10),
('daily_goal_achiever', 'Daily Goal Achiever', 'Complete your daily hydration goal', 25),
('7day_streak', '7-Day Hydration Streak', 'Met goal 7 consecutive days', 75),
('perfect_month', 'Perfect Month Badge', 'Meet daily goals 30 consecutive days', 300)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);
