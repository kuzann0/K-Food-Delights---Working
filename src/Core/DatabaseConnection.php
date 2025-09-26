<?php
namespace KFoodDelights\Core;

use PDO;
use PDOException;
use Exception;

class DatabaseConnection {
    private static $instance = null;
    private $connections = [];
    private $config;
    
    private function __construct() {
        $this->config = require __DIR__ . '/../../config/database.php';
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new DatabaseConnection();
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
    
    public static function fetchAll($sql, $params = [], $connection = 'default') {
        return self::query($sql, $params, $connection)->fetchAll();
    }
    
    public static function fetch($sql, $params = [], $connection = 'default') {
        return self::query($sql, $params, $connection)->fetch();
    }
    
    public static function execute($sql, $params = [], $connection = 'default') {
        return self::query($sql, $params, $connection);
    }
}