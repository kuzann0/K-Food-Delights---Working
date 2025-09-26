<?php
class DatabaseManager {
    private static $instance = null;
    private $connections = [];
    private $config;
    
    private function __construct() {
        $this->config = require __DIR__ . '/../config/database.php';
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new DatabaseManager();
        }
        return self::$instance;
    }
    
    public function getConnection($name = 'default') {
        if (!isset($this->connections[$name])) {
            $config = $this->config[$name];
            
            try {
                $dsn = "mysql:host={$config['host']};dbname={$config['database']};charset={$config['charset']}";
                $this->connections[$name] = new PDO(
                    $dsn,
                    $config['username'],
                    $config['password'],
                    $config['options']
                );
            } catch (PDOException $e) {
                error_log("Database connection error: " . $e->getMessage());
                throw new Exception("Database connection failed. Please try again later.");
            }
        }
        
        return $this->connections[$name];
    }
    
    public static function query($sql, $params = [], $connection = 'default') {
        $db = self::getInstance()->getConnection($connection);
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
    
    public static function transaction(callable $callback, $connection = 'default') {
        $db = self::getInstance()->getConnection($connection);
        try {
            $db->beginTransaction();
            $result = $callback($db);
            $db->commit();
            return $result;
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }
    
    public static function lastInsertId($connection = 'default') {
        return self::getInstance()->getConnection($connection)->lastInsertId();
    }
}

// Global helper functions
function db($connection = 'default') {
    return DatabaseManager::getInstance()->getConnection($connection);
}

function dbTransaction(callable $callback, $connection = 'default') {
    return DatabaseManager::transaction($callback, $connection);
}