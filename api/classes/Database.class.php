<?php
require_once __DIR__ . '/Config.class.php';
require_once __DIR__ . '/StructuredLogger.php';

/**
 * Hardened PDO Database Singleton.
 *
 * - Reads connection parameters strictly from environment configuration.
 * - Uses native prepared statements (`ATTR_EMULATE_PREPARES => false`).
 * - Throws exceptions (`ATTR_ERRMODE => ERRMODE_EXCEPTION`) instead of silent failures.
 * - Never prints raw database error strings or credentials to HTTP responses.
 */
class Database
{
    private static $instance = null;

    public static function getInstance()
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = Config::dbHost();
        $port = Config::dbPort();
        $dbname = Config::dbName();
        $user = Config::dbUser();
        $pass = Config::dbPass();

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $dbname);

        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            self::$instance = $pdo;
            return self::$instance;
        } catch (PDOException $e) {
            StructuredLogger::error('database_connection_failed', [
                'host' => $host,
                'database' => $dbname,
                'code' => $e->getCode(),
            ]);
            throw new RuntimeException('Database service unavailable.', 503);
        }
    }

    /**
     * Reset cached PDO instance (useful for worker loops and tests).
     */
    public static function resetInstance()
    {
        self::$instance = null;
    }
}
