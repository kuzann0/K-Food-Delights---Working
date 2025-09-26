<?php
namespace KFood\WebSocket;

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use KFood\Auth\AuthManager;
use PDO;

class WebSocketServer implements MessageComponentInterface {
    protected $clients;
    protected $logger;
    protected $authenticatedClients;
    protected $clientRoles;
    protected $clientUserIds;
    protected $subscriptions;
    protected $messageQueues;
    protected $config;
    protected $heartbeats;
    protected $orderUpdates;
    protected $loop;
    protected $db;

    public function __construct() {
        // Initialize collections
        $this->clients = new \SplObjectStorage;
        $this->authenticatedClients = new \SplObjectStorage;
        $this->clientRoles = new \SplObjectStorage;
        $this->clientUserIds = new \SplObjectStorage;
        $this->subscriptions = [];
        $this->messageQueues = [];
        $this->heartbeats = [];
        $this->orderUpdates = [];
        
        // Set up loop and periodic tasks
        $this->loop = \React\EventLoop\Loop::get();
        
        // Initialize database connection
        $this->initializeDatabase();
        
        // Check heartbeats every 30 seconds
        $this->loop->addPeriodicTimer(30, function() {
            $this->checkHeartbeats();
        });
        
        // Process message queues every 5 seconds
        $this->loop->addPeriodicTimer(5, function() {
            $this->processMessageQueues();
        });
        
        // Initialize logger with daily rotation
        $this->logger = new Logger('websocket');
        $logFile = __DIR__ . '/../logs/websocket_' . date('Y-m-d') . '.log';
        $this->logger->pushHandler(new StreamHandler($logFile, Logger::DEBUG));

        // Load configuration
        $this->loadConfig();
    }

    protected function initializeDatabase() {
        try {
            $dbConfig = require __DIR__ . '/../config/database.php';
            $config = $dbConfig['default'];
            
            $dsn = "mysql:host={$config['host']};dbname={$config['database']};charset={$config['charset']}";
            $this->db = new PDO($dsn, $config['username'], $config['password'], $config['options']);
            
            $this->logger->info('Database connection established');
        } catch (\PDOException $e) {
            $this->logger->error('Database connection failed: ' . $e->getMessage());
            throw $e;
        }
    }

    protected function loadConfig() {
        $configPath = __DIR__ . '/../config/websocket.php';
        if (file_exists($configPath)) {
            $this->config = require $configPath;
        } else {
            $this->logger->warning('WebSocket config file not found, using defaults');
            $this->config = [
                'server' => [
                    'port' => 8080,
                    'address' => '0.0.0.0',
                    'auth_timeout' => 30,
                    'heartbeat_interval' => 30,
                    'queue_process_interval' => 5
                ],
                'channels' => [
                    'orders' => ['admin', 'crew', 'customer'],
                    'kitchen' => ['admin', 'crew'],
                    'notifications' => ['admin', 'crew', 'customer'],
                    'system' => ['admin']
                ]
            ];
        }
    }

    public function onOpen(ConnectionInterface $conn) {
        // Add connection to clients pool
        $this->clients->attach($conn);
        
        // Start authentication timeout
        $authTimeout = $this->config['server']['auth_timeout'] ?? 30;
        $this->loop->addTimer($authTimeout, function() use ($conn) {
            if (!$this->authenticatedClients->contains($conn)) {
                $this->logger->warning("Client {$conn->resourceId} failed to authenticate within {$authTimeout} seconds");
                $conn->close();
            }
        });
        
        $this->logger->info("New connection! ({$conn->resourceId})");
        
        // Send welcome message with auth requirement
        $conn->send(json_encode([
            'type' => 'welcome',
            'requireAuth' => true,
            'timestamp' => date('Y-m-d H:i:s')
        ]));
        $this->clients->attach($conn);
        $this->heartbeats[$conn->resourceId] = time();
        $this->logger->info("New connection! ({$conn->resourceId})");
        
        // Setup auth timeout timer
        $timeout = $this->config['server']['auth_timeout'] ?? 30;
        $this->loop->addTimer($timeout, function() use ($conn) {
            if (!$this->authenticatedClients->contains($conn)) {
                $this->logger->warning("Client {$conn->resourceId} failed to authenticate within timeout");
                $this->sendError($conn, 'Authentication timeout');
                $conn->close();
            }
        });
        
        // Send welcome message with protocol version
        $this->send($conn, [
            'type' => 'welcome',
            'message' => 'Please authenticate within ' . $timeout . ' seconds',
            'connectionId' => $conn->resourceId,
            'protocol' => '2.0'
        ]);
    }

    public function onMessage(ConnectionInterface $from, $msg) {
        try {
            $data = json_decode($msg, true);
            if (!$data || !isset($data['type'])) {
                throw new \Exception('Invalid message format');
            }

            // Update heartbeat timestamp
            $this->heartbeats[$from->resourceId] = time();

            // Handle authentication first
            if ($data['type'] === 'auth') {
                $this->handleAuthentication($from, $data);
                return;
            }

            // Check if client is authenticated
            if (!$this->authenticatedClients->contains($from)) {
                $this->sendError($from, 'Not authenticated');
                return;
            }

            // Rate limiting check
            if (!$this->checkRateLimit($from)) {
                $this->sendError($from, 'Rate limit exceeded');
                return;
            }

            // Route messages based on type
            switch ($data['type']) {
                case 'ping':
                    $this->handlePing($from, $data);
                    break;

                case 'order_update':
                    $this->handleOrderUpdate($from, $data);
                    break;

                case 'status_update':
                    $this->handleStatusUpdate($from, $data);
                    break;

                case 'subscribe':
                    $this->handleSubscription($from, $data);
                    break;
                
                case 'order_status_query':
                    $this->handleOrderStatusQuery($from, $data);
                    break;

                case 'kitchen_status':
                    $this->handleKitchenStatus($from, $data);
                    break;

                case 'payment_status':
                    $this->handlePaymentStatus($from, $data);
                    break;

                default:
                    $this->logger->warning("Unknown message type: {$data['type']}");
                    $this->sendError($from, "Unknown message type: {$data['type']}");
            }
        } catch (\Exception $e) {
            $this->logger->error("Error processing message: " . $e->getMessage());
            $this->sendError($from, 'Internal server error');
        }
    }

    protected function handleAuthentication($client, $data) {
        try {
            if (!isset($data['token']) || !isset($data['role'])) {
                $this->sendError($client, 'Invalid authentication data');
                return;
            }

            // Verify the token and get user information
            $authResult = $this->verifyToken($data['token'], $data['role']);
            if ($authResult['success']) {
                $this->authenticatedClients->attach($client);
                $this->clientRoles->offsetSet($client, $data['role']);
                $this->clientUserIds->offsetSet($client, $authResult['userId']);
                
                // Auto-subscribe to relevant channels based on role
                $this->autoSubscribeChannels($client, $data['role']);
                
                $this->send($client, [
                    'type' => 'auth_success',
                    'role' => $data['role'],
                    'userId' => $authResult['userId'],
                    'channels' => $this->getSubscribedChannels($client)
                ]);

                $this->logger->info("Client {$client->resourceId} authenticated as {$data['role']} (User ID: {$authResult['userId']})");
            } else {
                $this->sendError($client, 'Invalid authentication token');
                $client->close();
            }
        } catch (\Exception $e) {
            $this->logger->error("Authentication error: {$e->getMessage()}");
            $this->sendError($client, 'Authentication failed');
            $client->close();
        }
    }

    protected function verifyToken($token, $role) {
        try {
            $stmt = $this->db->prepare("SELECT user_id, role FROM sessions WHERE token = ? AND expires_at > NOW()");
            $stmt->execute([$token]);
            $session = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($session && $session['role'] === $role) {
                return [
                    'success' => true,
                    'userId' => $session['user_id']
                ];
            }
            
            return ['success' => false];
        } catch (\PDOException $e) {
            $this->logger->error("Database error during token verification: " . $e->getMessage());
            return ['success' => false];
        }
    }

    protected function handleOrderUpdate($from, $data) {
        $role = $this->clientRoles->offsetGet($from);
        if (!in_array($role, ['customer', 'admin', 'crew'])) {
            $this->sendError($from, 'Not authorized to send order updates');
            return;
        }

        try {
            // Store order update in database
            $stmt = $this->db->prepare("
                INSERT INTO order_updates (order_id, status, updated_by, updated_at) 
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([
                $data['orderId'],
                $data['status'],
                $this->clientUserIds->offsetGet($from)
            ]);

            // Broadcast to relevant channels
            $this->broadcastToChannel('orders', [
                'type' => 'order_update',
                'orderId' => $data['orderId'],
                'status' => $data['status'],
                'timestamp' => time(),
                'updatedBy' => [
                    'role' => $role,
                    'userId' => $this->clientUserIds->offsetGet($from)
                ]
            ]);

            // Store in memory for quick lookups
            $this->orderUpdates[$data['orderId']] = [
                'status' => $data['status'],
                'timestamp' => time()
            ];
        } catch (\Exception $e) {
            $this->logger->error("Error processing order update: " . $e->getMessage());
            $this->sendError($from, 'Failed to process order update');
        }
    }

    protected function broadcastToChannel($channel, $message) {
        if (!isset($this->subscriptions[$channel])) {
            return;
        }

        foreach ($this->subscriptions[$channel] as $client) {
            try {
                $this->send($client, $message);
            } catch (\Exception $e) {
                $this->logger->error("Failed to send to client {$client->resourceId}: " . $e->getMessage());
            }
        }
    }

    protected function autoSubscribeChannels($client, $role) {
        foreach ($this->config['channels'] as $channel => $allowedRoles) {
            if (in_array($role, $allowedRoles)) {
                if (!isset($this->subscriptions[$channel])) {
                    $this->subscriptions[$channel] = new \SplObjectStorage;
                }
                $this->subscriptions[$channel]->attach($client);
            }
        }
    }

    protected function getSubscribedChannels($client) {
        $channels = [];
        foreach ($this->subscriptions as $channel => $clients) {
            if ($clients->contains($client)) {
                $channels[] = $channel;
            }
        }
        return $channels;
    }

    protected function checkRateLimit($client) {
        // Implement rate limiting logic here
        return true;
    }


    protected function cleanup($conn) {
        // Remove from all collections for a single connection
        $this->clients->detach($conn);
        $this->authenticatedClients->detach($conn);
        $this->clientRoles->offsetUnset($conn);
        $this->clientUserIds->offsetUnset($conn);
        // Remove from all channel subscriptions
        foreach ($this->subscriptions as $channel => $clients) {
            $clients->detach($conn);
        }
        unset($this->heartbeats[$conn->resourceId]);
        $this->logger->info("Cleaned up connection {$conn->resourceId}");
    }

    // Global cleanup for shutdown
    public function cleanupAll() {
        // Detach all clients and clear collections
        foreach ($this->clients as $conn) {
            $this->cleanup($conn);
        }
        $this->clients = new \SplObjectStorage;
        $this->authenticatedClients = new \SplObjectStorage;
        $this->clientRoles = new \SplObjectStorage;
        $this->clientUserIds = new \SplObjectStorage;
        $this->subscriptions = [];
        $this->messageQueues = [];
        $this->heartbeats = [];
        $this->orderUpdates = [];
        $this->logger->info("Global WebSocket server cleanup complete");
    }

    public function onClose(ConnectionInterface $conn) {
        $this->cleanup($conn);
        $this->logger->info("Connection {$conn->resourceId} has disconnected");
    }

    public function onError(ConnectionInterface $conn, \Exception $e) {
        $this->logger->error("Error occurred: {$e->getMessage()}");
        $this->cleanup($conn);
        $conn->close();
    }

    protected function send($client, $data) {
        try {
            $client->send(json_encode($data));
        } catch (\Exception $e) {
            $this->logger->error("Failed to send message to client {$client->resourceId}: " . $e->getMessage());
            throw $e;
        }
    }

    protected function sendError($client, $message) {
        $this->send($client, [
            'type' => 'error',
            'message' => $message,
            'timestamp' => time()
        ]);
    }

    protected function checkHeartbeats() {
        $now = time();
        foreach ($this->heartbeats as $resourceId => $lastBeat) {
            if ($now - $lastBeat > 60) { // 60 seconds timeout
                foreach ($this->clients as $client) {
                    if ($client->resourceId === $resourceId) {
                        $this->logger->warning("Client {$resourceId} timed out due to missed heartbeats");
                        $client->close();
                        break;
                    }
                }
            }
        }
    }

    protected function processMessageQueues() {
        foreach ($this->messageQueues as $clientId => $queue) {
            if (empty($queue)) {
                continue;
            }

            $client = $this->findClientById($clientId);
            if (!$client) {
                unset($this->messageQueues[$clientId]);
                continue;
            }

            while (!empty($this->messageQueues[$clientId])) {
                $message = array_shift($this->messageQueues[$clientId]);
                try {
                    $this->send($client, $message);
                } catch (\Exception $e) {
                    $this->logger->error("Failed to process queued message: " . $e->getMessage());
                    break;
                }
            }
        }
    }

    protected function findClientById($resourceId) {
        foreach ($this->clients as $client) {
            if ($client->resourceId === $resourceId) {
                return $client;
            }
        }
        return null;
    }

    protected function handlePing($from, $data) {
        $this->send($from, [
            'type' => 'pong',
            'timestamp' => time()
        ]);
    }

    protected function handleSubscription($from, $data) {
        if (!isset($data['channel'])) {
            $this->sendError($from, 'Channel not specified for subscription');
            return;
        }
        $channel = $data['channel'];
        $role = $this->clientRoles->offsetGet($from);
        if (!isset($this->config['channels'][$channel]) || !in_array($role, $this->config['channels'][$channel])) {
            $this->sendError($from, 'Not authorized to subscribe to this channel');
            return;
        }
        if (!isset($this->subscriptions[$channel])) {
            $this->subscriptions[$channel] = new \SplObjectStorage;
        }
        $this->subscriptions[$channel]->attach($from);
        $this->send($from, [
            'type' => 'subscribed',
            'channel' => $channel
        ]);
    }

    protected function handleOrderStatusQuery($from, $data) {
        if (!isset($data['orderId'])) {
            $this->sendError($from, 'Order ID not specified');
            return;
        }
        $orderId = $data['orderId'];
        $stmt = $this->db->prepare("SELECT status, updated_at FROM order_updates WHERE order_id = ? ORDER BY updated_at DESC LIMIT 1");
        $stmt->execute([$orderId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $this->send($from, [
                'type' => 'order_status',
                'orderId' => $orderId,
                'status' => $result['status'],
                'updatedAt' => $result['updated_at']
            ]);
        } else {
            $this->sendError($from, 'Order not found');
        }
    }

    protected function handleKitchenStatus($from, $data) {
        // Example: Respond with a static kitchen status or fetch from DB
        $status = [
            'open' => true,
            'activeOrders' => rand(1, 10)
        ];
        $this->send($from, [
            'type' => 'kitchen_status',
            'status' => $status
        ]);
    }

    protected function handlePaymentStatus($from, $data) {
        if (!isset($data['orderId'])) {
            $this->sendError($from, 'Order ID not specified for payment status');
            return;
        }
        $orderId = $data['orderId'];
        $stmt = $this->db->prepare("SELECT payment_status FROM orders WHERE order_id = ?");
        $stmt->execute([$orderId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result) {
            $this->send($from, [
                'type' => 'payment_status',
                'orderId' => $orderId,
                'paymentStatus' => $result['payment_status']
            ]);
        } else {
            $this->sendError($from, 'Order not found');
        }
    }
}