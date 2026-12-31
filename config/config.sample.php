<?php
/**
 * Ruwanpura Gems - Central Configuration (sample)
 * ---------------------------------------------------------------
 * Copy this file to config.php and fill in your real credentials.
 * config.php is gitignored so real credentials never get committed.
 * ---------------------------------------------------------------
 */

// ---- Database credentials (change these on your cPanel) ----
define('DB_HOST', 'localhost');
define('DB_NAME', '');
define('DB_USER', '');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ---- Outgoing email (SMTP) — optional; if set, overrides Admin -> Website Settings ----
// define('SMTP_HOST', 'mail.example.com');
// define('SMTP_PORT', 465);
// define('SMTP_SECURE', 'ssl');              // ssl (465) | tls (587) | none
// define('SMTP_USER', 'website@example.com');
// define('SMTP_PASS', '');
// define('MAIL_FROM_EMAIL', 'website@example.com');
// define('MAIL_FROM_NAME', 'Your Site');

// ---- CAPTCHA (optional) — use Cloudflare Turnstile instead of the built-in image code ----
// define('TURNSTILE_SITE_KEY', '');
// define('TURNSTILE_SECRET_KEY', '');
// define('CAPTCHA_DISABLED', true);         // emergency off-switch
// define('OTP_DISABLED', true);             // emergency off-switch for email login codes

// ---- Site paths ----
// BASE_URL: '/' for domain root, or '/subfolder/' if in a subdirectory.
// Keep the trailing slash.
define('BASE_URL', '/');

// Full public address of the site (no trailing slash) — used for links in emails.
define('SITE_URL', 'https://example.com');

// (Already set by includes/db.php when this file lives outside the website folder)
if (!defined('ROOT_PATH')) define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_DIR', ROOT_PATH . '/assets/uploads');
define('UPLOAD_URL', BASE_URL . 'assets/uploads/');

// ---- Session ----
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ---- Error reporting ----
// Errors are logged, never shown to visitors. For local development only, add:
// define('APP_DEBUG', true);
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// ---- Timezone ----
date_default_timezone_set('Asia/Bangkok');
