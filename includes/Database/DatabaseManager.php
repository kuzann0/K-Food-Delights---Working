<?php
namespace KFood\Database;

class DatabaseManager {
    private static $instance = null;
    private $connections = [];
    private $config;

    private function __construct() {
        $this->config = require dirname(__DIR__) . '/config/database.php';
    }

    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(string $name = 'default'): \PDO {
        if (!isset($this->connections[$name])) {
            $this->connections[$name] = $this->createConnection($name);
        }

        // Check connection is still alive
        try {
            $this->connections[$name]->query('SELECT 1');
        } catch (\PDOException $e) {
            $this->connections[$name] = $this->createConnection($name);
        }

        return $this->connections[$name];
    }

    private function createConnection(string $name): \PDO {
        if (!isset($this->config[$name])) {
            throw new \RuntimeException("Database configuration '$name' not found");
        }

        $config = $this->config[$name];
        $dsn = "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4";

        try {
            $pdo = new \PDO($dsn, $config['username'], $config['password'], [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
                \PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ]);

            // Set session variables for timezone and SQL mode
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

            return $pdo;
        } catch (\PDOException $e) {
            throw new \RuntimeException("Database connection failed: " . $e->getMessage());
        }
    }

    public function closeConnections(): void {
        foreach ($this->connections as $name => $connection) {
            $this->connections[$name] = null;
        }
        $this->connections = [];
    }
}