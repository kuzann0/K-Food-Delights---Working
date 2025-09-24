<?php
/**
 * Shared database configuration for K-Food Delights
 * This file should be included by all modules
 */

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'k_food_delights');
define('DB_CHARSET', 'utf8mb4');
define('DB_CONNECT_TIMEOUT', 5);
define('DB_RETRY_ATTEMPTS', 3);
define('DB_MAX_CONNECTIONS', 100);
define('DB_IDLE_TIMEOUT', 300); // 5 minutes
define('DB_ERROR_LOG_PATH', __DIR__ . '/../logs/database_errors.log');

// PDO Connection initialization function
function initPDOConnection(): PDO {
    $attempts = 0;
    $dsn = "mysql:host=" . DB_HOST . 
           ";dbname=" . DB_NAME . 
           ";charset=" . DB_CHARSET;
    
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => DB_CONNECT_TIMEOUT,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+08:00'"
    ];

    while ($attempts < DB_RETRY_ATTEMPTS) {
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            return $pdo;
        } catch (PDOException $e) {
            error_log("Database connection attempt {$attempts} failed: " . $e->getMessage());
            $attempts++;
            if ($attempts >= DB_RETRY_ATTEMPTS) {
                throw new PDOException(
                    "Failed to connect to database after {$attempts} attempts: " . $e->getMessage(),
                    (int)$e->getCode()
                );
            }
            sleep(1);
        }
    }
    
    // This should never be reached due to the exception above
    throw new RuntimeException("Failed to connect to database after {$attempts} attempts");
}

/**
 * Sanitize input data for safe database operations
 * @param mixed $data Data to sanitize
 * @return mixed Sanitized data
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    
    if (is_string($data)) {
        $data = trim($data);
        $data = strip_tags($data);
        $data = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return $data;
    }
    
    return $data;
}

/**
 * Validate email address
 * @param string $email Email to validate
 * @return bool True if valid
 */
function isValidEmail(string $email): bool {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false &&
           strlen($email) <= 255;
}

/**
 * Validate password strength
 * @param string $password Password to validate
 * @return bool True if valid
 */
function isValidPassword(string $password): bool {
    return strlen($password) >= 8 &&
           strlen($password) <= 72 && // bcrypt max length
           preg_match('/[A-Z]/', $password) &&
           preg_match('/[a-z]/', $password) &&
           preg_match('/[0-9]/', $password) &&
           preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password);
}

// Error logging helper
function logError($message, $context = [], $severity = 'ERROR') {
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? json_encode($context) : '';
    $logMessage = "[$timestamp] [$severity] $message $contextStr\n";
    error_log($logMessage, 3, __DIR__ . '/../logs/error.log');
}