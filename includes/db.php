<?php
/**
 * Configuration loader + PDO database connection
 *
 * Config file lookup (first one found wins):
 *   1. ruwanpura-config.php in the folder ABOVE the website root
 *      (e.g. /home/<user>/ruwanpura-config.php — outside public_html, so it
 *       can never be downloaded or listed, and git deployments never touch it)
 *   2. config/config.php inside the website (the original location)
 */
$__externalConfig = dirname(__DIR__, 2) . '/ruwanpura-config.php';
if (is_file($__externalConfig)) {
    // The external copy can't work out the site folder from its own location
    if (!defined('ROOT_PATH')) define('ROOT_PATH', dirname(__DIR__));
    require_once $__externalConfig;
} else {
    require_once __DIR__ . '/../config/config.php';
}
unset($__externalConfig);

// Production safety: never show PHP errors to visitors (they reveal file paths,
// SQL and settings). Errors still go to the server's error_log. Define
// APP_DEBUG as true in a LOCAL config to see errors while developing.
if (!defined('APP_DEBUG') || !APP_DEBUG) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
}

class Database
{
    private static $instance = null;
    public $pdo;

    private function __construct()
    {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Details (host, user, reason) go to the server log only — never to the page
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(503);
            header('Retry-After: 300');
            $detail = (defined('APP_DEBUG') && APP_DEBUG) ? '<p><small>' . htmlspecialchars($e->getMessage()) . '</small></p>' : '';
            exit('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="robots" content="noindex">'
               . '<title>Temporarily unavailable</title></head><body style="font-family:Georgia,serif;text-align:center;padding:80px 20px;">'
               . '<h1>We\'ll be right back</h1><p>The website is temporarily unavailable. Please try again in a few minutes.</p>'
               . $detail . '</body></html>');
        }
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
}

/**
 * Convenience accessor for the PDO instance.
 */
function db()
{
    return Database::getInstance()->pdo;
}
