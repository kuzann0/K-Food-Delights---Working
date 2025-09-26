<?php
class WebSocketManager {
    private static $instance = null;
    private $config;
    
    private function __construct() {
        $this->config = require __DIR__ . '/../config/websocket.php';
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new WebSocketManager();
        }
        return self::$instance;
    }
    
    public function broadcast($event, $data) {
        $message = json_encode([
            'type' => $event,
            'data' => $data,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
        try {
            $ch = curl_init('http://localhost:' . $this->config['server']['port'] . '/broadcast');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $message,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 2
            ]);
            $response = curl_exec($ch);
            $error = curl_error($ch);
            curl_close($ch);
            
            if ($error) {
                throw new Exception("WebSocket broadcast failed: $error");
            }
            
            return json_decode($response, true);
        } catch (Exception $e) {
            error_log("WebSocket broadcast error: " . $e->getMessage());
            return false;
        }
    }
    
    public static function emit($event, $data) {
        return self::getInstance()->broadcast($event, $data);
    }
}

// Global helper function
function ws_emit($event, $data) {
    return WebSocketManager::emit($event, $data);
}