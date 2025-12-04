<?php
/**
 * Global configuration for the Hourglass app.
 * Database and session configuration.
 */

// Detect local environment
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', 'localhost']);

// Configure session before starting
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,           // Session cookie (expires when browser closes)
        'path' => '/',
        'domain' => '',
        'secure' => !$isLocal,     // HTTPS only in production
        'httponly' => true,        // Not accessible via JavaScript
        'samesite' => 'Lax'        // CSRF protection
    ]);
    
    // Set session name for better security
    session_name('HOURGLASS_SESSION');
    
    // Start session
    session_start();
    
    // Regenerate session ID on first load to prevent fixation attacks
    if (!isset($_SESSION['_session_init'])) {
        session_regenerate_id(true);
        $_SESSION['_session_init'] = true;
    }
}

// Database configuration
$db_host = '127.0.0.1';
$db_name = 'hourglass_db';
$db_user = 'root';
$db_pass = '';
$db_port = 3307;

// Connect to database
$mysqli = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($mysqli->connect_error) {
    http_response_code(500);
    die('Database connection failed. Please try again later.');
}

// Set character set
if (!$mysqli->set_charset('utf8mb4')) {
    http_response_code(500);
    die('Character set configuration failed.');
}

// --- Safe runtime migration: add points & badges tables if missing ---
// This runs idempotently on each request and will quietly no-op when complete.
try {
    // Add `points` column if it doesn't exist
    $colCheck = $mysqli->query("SHOW COLUMNS FROM `users` LIKE 'points'");
    if (!$colCheck || $colCheck->num_rows === 0) {
        $mysqli->query("ALTER TABLE `users` ADD COLUMN `points` INT DEFAULT 0");
    }

    // Create badges table
    $mysqli->query("CREATE TABLE IF NOT EXISTS `badges` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `key` VARCHAR(80) NOT NULL UNIQUE,
        `title` VARCHAR(120) NOT NULL,
        `description` VARCHAR(255) NOT NULL,
        `points` INT NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Create user_badges table
    $mysqli->query("CREATE TABLE IF NOT EXISTS `user_badges` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL,
        `badge_id` INT UNSIGNED NOT NULL,
        `awarded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `user_badge_unique` (`user_id`, `badge_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Seed badges (idempotent)
    $mysqli->query("INSERT INTO `badges` (`key`, `title`, `description`, `points`) VALUES
        ('hydration_starter', 'Hydration Starter', 'First 1L in a day', 10),
        ('daily_goal_achiever', 'Daily Goal Achiever', 'Complete your daily hydration goal', 25),
        ('7day_streak', '7-Day Hydration Streak', 'Met goal 7 consecutive days', 75),
        ('perfect_month', 'Perfect Month Badge', 'Meet daily goals 30 consecutive days', 300)
    ON DUPLICATE KEY UPDATE `title` = VALUES(`title`)");

} catch (Throwable $e) {
    // Don't break the app if migration fails; log for diagnostics
    error_log('Hourglass migration error: ' . $e->getMessage());
}

// Temperature safety thresholds (degrees Celsius)
if (!defined('BOTTLE_TEMP_MIN_SAFE')) define('BOTTLE_TEMP_MIN_SAFE', 4.0);
if (!defined('BOTTLE_TEMP_MAX_SAFE')) define('BOTTLE_TEMP_MAX_SAFE', 55.0);