<?php
namespace KFood\WebSocket;

class WebSocketMessageHandler {
    private $server;
    private $logger;
    private $authManager;
    
    public function __construct($server, $logger, $authManager) {
        $this->server = $server;
        $this->logger = $logger;
        $this->authManager = $authManager;
    }
    
    public function handleMessage($conn, $msg) {
        try {
            $data = json_decode($msg, true);
            if (!$data || !isset($data['type'])) {
                throw new \Exception('Invalid message format');
            }
            
            switch ($data['type']) {
                case 'auth':
                    return $this->handleAuth($conn, $data);
                case 'subscribe':
                    return $this->handleSubscribe($conn, $data);
                case 'heartbeat':
                    return $this->handleHeartbeat($conn);
                case 'order_update':
                    return $this->handleOrderUpdate($conn, $data);
                case 'inventory_alert':
                    return $this->handleInventoryAlert($conn, $data);
                case 'menu_update':
                    return $this->handleMenuUpdate($conn, $data);
                default:
                    throw new \Exception('Unknown message type');
            }
        } catch (\Exception $e) {
            $this->logger->error("Message handling error: " . $e->getMessage());
            $conn->send(json_encode([
                'type' => 'error',
                'message' => $e->getMessage()
            ]));
        }
    }
    
    private function handleAuth($conn, $data) {
        if (!isset($data['token'])) {
            throw new \Exception('Authentication token required');
        }
        
        $auth = $this->authManager->validateWSToken($data['token']);
        if (!$auth['valid']) {
            throw new \Exception('Invalid authentication token');
        }
        
        $this->server->authenticateClient($conn, $auth['user_id'], $auth['role']);
        
        return [
            'type' => 'auth_success',
            'user_id' => $auth['user_id'],
            'role' => $auth['role']
        ];
    }
    
    private function handleSubscribe($conn, $data) {
        if (!isset($data['channels']) || !is_array($data['channels'])) {
            throw new \Exception('Invalid subscription request');
        }
        
        $role = $this->server->getClientRole($conn);
        $allowedChannels = $this->server->getAllowedChannels($role);
        
        $validChannels = array_intersect($data['channels'], $allowedChannels);
        $this->server->subscribeClientToChannels($conn, $validChannels);
        
        return [
            'type' => 'subscribe_success',
            'channels' => $validChannels
        ];
    }
    
    private function handleHeartbeat($conn) {
        $this->server->updateHeartbeat($conn);
        return [
            'type' => 'heartbeat_ack',
            'timestamp' => time()
        ];
    }
    
    private function handleOrderUpdate($conn, $data) {
        if (!$this->server->isAuthenticated($conn)) {
            throw new \Exception('Authentication required');
        }
        
        // Validate order update permissions
        $role = $this->server->getClientRole($conn);
        if (!in_array($role, ['admin', 'crew'])) {
            throw new \Exception('Insufficient permissions');
        }
        
        // Broadcast order update to relevant channels
        $this->server->broadcastToChannels(['admin', 'crew', 'customer'], [
            'type' => 'order_status_change',
            'order_id' => $data['order_id'],
            'status' => $data['status'],
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
        return [
            'type' => 'order_update_success',
            'order_id' => $data['order_id']
        ];
    }
    
    private function handleInventoryAlert($conn, $data) {
        if (!$this->server->isAuthenticated($conn)) {
            throw new \Exception('Authentication required');
        }
        
        // Validate inventory alert permissions
        $role = $this->server->getClientRole($conn);
        if (!in_array($role, ['admin', 'crew'])) {
            throw new \Exception('Insufficient permissions');
        }
        
        // Broadcast inventory alert to admin and crew channels
        $this->server->broadcastToChannels(['admin', 'crew'], [
            'type' => 'inventory_alert',
            'item_id' => $data['item_id'],
            'alert_type' => $data['alert_type'],
            'quantity' => $data['quantity'],
            'threshold' => $data['threshold'],
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
        return [
            'type' => 'inventory_alert_success',
            'item_id' => $data['item_id']
        ];
    }
    
    private function handleMenuUpdate($conn, $data) {
        if (!$this->server->isAuthenticated($conn)) {
            throw new \Exception('Authentication required');
        }
        
        // Validate menu update permissions
        $role = $this->server->getClientRole($conn);
        if ($role !== 'admin') {
            throw new \Exception('Insufficient permissions');
        }
        
        // Broadcast menu update to all channels
        $this->server->broadcastToChannels(['admin', 'crew', 'customer'], [
            'type' => 'menu_update',
            'item_id' => $data['item_id'],
            'action' => $data['action'],
            'details' => $data['details'],
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
        return [
            'type' => 'menu_update_success',
            'item_id' => $data['item_id']
        ];
    }
}