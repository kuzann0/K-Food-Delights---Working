<?php
namespace KFoodDelights\Core\Database;

use PDO;
use Exception;

class DatabaseManager
{
    private static $instance = null;
    private $connections = [];
    private $config;

    private function __construct()
    {
        $this->config = require dirname(__DIR__, 3) . '/config/database.php';
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection($name = 'default')
    {
        if (!isset($this->connections[$name])) {
            if (!isset($this->config['connections'][$name])) {
                throw new Exception("Database connection '$name' not configured");
            }

            $config = $this->config['connections'][$name];
            $this->connections[$name] = $this->createConnection($config);
        }

        return $this->connections[$name];
    }

    private function createConnection(array $config)
    {
        try {
            $dsn = sprintf(
                "%s:host=%s;port=%s;dbname=%s;charset=%s",
                $config['driver'],
                $config['host'],
                $config['port'],
                $config['database'],
                $config['charset']
            );

            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];

            return new PDO($dsn, $config['username'], $config['password'], $options);
        } catch (Exception $e) {
            throw new Exception("Could not connect to database: " . $e->getMessage());
        }
    }

    public function closeConnection($name = 'default')
    {
        if (isset($this->connections[$name])) {
            $this->connections[$name] = null;
            unset($this->connections[$name]);
            return true;
        }
        return false;
    }

    public function closeAllConnections()
    {
        foreach (array_keys($this->connections) as $name) {
            $this->closeConnection($name);
        }
    }

    public function beginTransaction($name = 'default')
    {
        $connection = $this->getConnection($name);
        return $connection->beginTransaction();
    }

    public function commit($name = 'default')
    {
        $connection = $this->getConnection($name);
        return $connection->commit();
    }

    public function rollback($name = 'default')
    {
        $connection = $this->getConnection($name);
        return $connection->rollBack();
    }

    public function __destruct()
    {
        $this->closeAllConnections();
    }

    // Prevent cloning of the instance
    private function __clone() {}

    // Prevent unserializing of the instance
    private function __wakeup() {}
}