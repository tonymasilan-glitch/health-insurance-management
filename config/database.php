<?php
declare(strict_types=1);

/**
 * MySQL 8.x PDO Database Connection
 * Configure credentials for local XAMPP MySQL server.
 */

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'health_insurance_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            exit(
                '<div style="font-family:sans-serif;max-width:600px;margin:60px auto;padding:24px;border:1px solid #dc3545;border-radius:8px;background:#fff5f5;color:#842029;">'
                . '<h3>Database Connection Error</h3>'
                . '<p>Unable to connect to MySQL database <strong>' . htmlspecialchars(DB_NAME) . '</strong>.</p>'
                . '<p>Please ensure XAMPP MySQL is running and <code>database/health_insurance.sql</code> has been imported via phpMyAdmin.</p>'
                . '</div>'
            );
        }
    }

    return $pdo;
}
