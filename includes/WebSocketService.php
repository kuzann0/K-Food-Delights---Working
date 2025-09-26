<?php
namespace KFood\WebSocket;

require_once __DIR__ . '/../vendor/autoload.php';

use KFood\Auth\AuthManager;
use WebSocket\Client as WebSocketClient;
use Exception;

class WebSocketService {
    private static $instance = null;
    private $host;
    private $port;
    private $endpoint;
    private $protocol;
    private $client;
    private $authManager;
    private $reconnectAttempts;
    private $reconnectInterval;
    
    private function __construct() {
        $config = require __DIR__ . '/../config/websocket.php';
        $this->host = $config['server']['host'];
        $this->port = $config['server']['port'];
        $this->endpoint = $config['server']['endpoint'];
        $this->protocol = $config['server']['protocol'];
        $this->reconnectAttempts = $config['client']['reconnectAttempts'];
        $this->reconnectInterval = $config['client']['reconnectInterval'];
        $this->authManager = new AuthManager();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new WebSocketService();
        }
        return self::$instance;
    }
    
    private function connect() {
        if ($this->client && $this->client->isConnected()) {
            return true;
        }

        $attempts = 0;
        while ($attempts < $this->reconnectAttempts) {
            try {
                $url = "{$this->protocol}://{$this->host}:{$this->port}{$this->endpoint}";
                $this->client = new WebSocketClient($url, [
                    'timeout' => 5,
                    'headers' => [
                        'Authorization' => $this->authManager->generateWSToken()
                    ]
                ]);
                return true;
            } catch (Exception $e) {
                $attempts++;
                if ($attempts < $this->reconnectAttempts) {
                    usleep($this->reconnectInterval * 1000);
                }
            }
        }
        throw new Exception("Failed to connect to WebSocket server after {$this->reconnectAttempts} attempts");
    }
    
    public function sendNotification($message, $channels = null) {
        try {
            if (!isset($message['type'])) {
                throw new Exception("Message type is required");
            }
            
            $payload = [
                'type' => $message['type'],
                'data' => $message,
                'timestamp' => date('Y-m-d H:i:s'),
                'channels' => $channels ?? $this->getDefaultChannelsForType($message['type'])
            ];
            
            $this->connect();
            $this->client->send(json_encode($payload));
            return true;
        } catch (Exception $e) {
            error_log("WebSocket notification failed: " . $e->getMessage());
            return false;
        } finally {
            if ($this->client) {
                $this->client->close();
            }
        }
    }
    
    private function getDefaultChannelsForType($type) {
        $channelMap = [
            'new_order' => ['admin', 'crew'],
            'order_status' => ['admin', 'crew', 'customer'],
            'inventory_alert' => ['admin', 'crew'],
            'menu_update' => ['admin', 'crew', 'customer'],
            'system_alert' => ['admin']
        ];
        
        return $channelMap[$type] ?? ['admin'];
    }
}