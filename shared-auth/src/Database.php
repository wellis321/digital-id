<?php
/**
 * Database Configuration
 * Reads from .env file if available, otherwise uses defaults
 */

require_once __DIR__ . '/time.php';

/**
 * Make a connection, trying again if the server cannot be reached. The shared host now and then refuses one ("2002 Operation not permitted")
 * while it is busy, and a moment later accepts it. Anything else, such as a wrong password, fails at once.
 *
 * @param callable $make  makes the connection
 * @param int[]    $waits milliseconds to wait before each further try
 */
function connectWithRetry(callable $make, array $waits = [150, 500, 1200]) {
    while (true) {
        try {
            return $make();
        } catch (PDOException $e) {
            if ((int) $e->getCode() !== 2002 || !$waits) {
                throw $e;
            }
            usleep(array_shift($waits) * 1000);
        }
    }
}

/**
 * Get database connection
 * @return PDO
 */
function getDbConnection() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            
            $pdo = connectWithRetry(fn() => new PDO($dsn, DB_USER, DB_PASS, $options));
            $pdo->exec("SET time_zone = '+00:00'");   // saved times are UTC on every server; see time.php for showing them
        } catch (PDOException $e) {
            error_log("Database connection error: " . $e->getMessage());
            die("Database connection failed. Please check your configuration.");
        }
    }
    
    return $pdo;
}

