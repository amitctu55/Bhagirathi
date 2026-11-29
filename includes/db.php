<?php
/**
 * db.php — Database Connection & Core Constants
 * Bhagirathi Enterprises
 *
 * Provides a singleton-style PDO connection and global constants
 * used throughout the application.
 */

// ─── Global Constants ─────────────────────────────────────────────────────────

/** Base URL for the application (no trailing slash) */
define('BASE_URL', 'http://localhost/bhagirathi');

/** Absolute filesystem path to the uploads directory (with trailing slash) */
define('UPLOAD_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR);

// ─── Database Credentials ─────────────────────────────────────────────────────

define('DB_HOST',    'localhost');
define('DB_NAME',    'bhagirathi');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ─── PDO Connection ───────────────────────────────────────────────────────────

/**
 * Returns a shared PDO instance (lazy singleton pattern).
 * Throws PDOException on connection failure — caught at the calling layer.
 *
 * @return PDO
 */
function get_pdo(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            // Throw exceptions on DB errors instead of silent failures
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Return rows as associative arrays by default
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Use native prepared statements (safer & more accurate)
            PDO::ATTR_EMULATE_PREPARES   => false,
            // Persistent connection — reuse across requests on same process
            PDO::ATTR_PERSISTENT         => true,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Log to server error log; never expose credentials to the browser
            error_log('[Bhagirathi DB] Connection failed: ' . $e->getMessage());
            // Surface a safe generic error
            http_response_code(500);
            die(json_encode([
                'status'  => 'error',
                'message' => 'Database connection failed. Please contact support.',
            ]));
        }
    }

    return $pdo;
}

// ─── Convenience alias used in legacy / procedural scripts ───────────────────
// Many scripts do:  $pdo = get_pdo();
// Just calling the function is enough; no global $pdo needed.
