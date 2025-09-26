<?php
namespace KFoodDelights\WebSocket;

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Monolog\Logger;
use KFoodDelights\Auth\AuthManager;
use Psr\Log\LoggerInterface;

class WebSocketServer implements MessageComponentInterface {
    protected $clients;
    protected $logger;
    protected $authenticatedClients;
    protected $clientRoles;
    protected $clientUserIds;
    protected $subscriptions;
    protected $authManager;
    protected $clientHeartbeats;
    protected $loop;

    public function __construct(LoggerInterface $logger = null) {
        $this->clients = new \SplObjectStorage;
        $this->authenticatedClients = new \SplObjectStorage;
        $this->clientRoles = new \SplObjectStorage;
        $this->clientUserIds = new \SplObjectStorage;
        $this->subscriptions = [];
        $this->clientHeartbeats = [];
        
        // Initialize logger if not provided
        $this->logger = $logger ?? new Logger('websocket');
        
        // Initialize auth manager
        $this->authManager = AuthManager::getInstance();
        
        // Get event loop
        $this->loop = \React\EventLoop\Loop::get();
    }

    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $this->logger->info("New connection! ({$conn->resourceId})");

        // Start authentication timeout
        $this->startAuthenticationTimeout($conn);
    }

    public function onMessage(ConnectionInterface $from, $msg) {
        try {
            $data = json_decode($msg, true);
            if (!$data || !isset($data['type'])) {
                throw new \Exception('Invalid message format');
            }

            switch ($data['type']) {
                case 'auth':
                    $this->handleAuthentication($from, $data);
                    break;
                    
                case 'subscribe':
                    $this->handleSubscription($from, $data);
                    break;
                    
                case 'message':
                    $this->handleMessage($from, $data);
                    break;
                    
                default:
                    throw new \Exception('Unknown message type');
            }
        } catch (\Exception $e) {
            $this->logger->error("Error processing message: " . $e->getMessage());
            $from->send(json_encode([
                'type' => 'error',
                'message' => $e->getMessage()
            ]));
        }
    }

    public function onClose(ConnectionInterface $conn) {
        $this->cleanup($conn);
        $this->logger->info("Connection {$conn->resourceId} has disconnected");
    }

    public function onError(ConnectionInterface $conn, \Exception $e) {
        $this->logger->error("An error occurred: {$e->getMessage()}");
        $this->cleanup($conn);
        $conn->close();
    }

    protected function handleAuthentication($conn, $data) {
        if (!isset($data['token'])) {
            throw new \Exception('Authentication token required');
        }

        $auth = $this->authManager->validateWSToken($data['token']);
        if (!$auth['valid']) {
            throw new \Exception('Invalid authentication token');
        }

        $this->authenticatedClients->attach($conn);
        $this->clientRoles[$conn->resourceId] = $auth['role'];
        $this->clientUserIds[$conn->resourceId] = $auth['user_id'];

        $conn->send(json_encode([
            'type' => 'auth_success',
            'role' => $auth['role']
        ]));

        $this->logger->info("Client {$conn->resourceId} authenticated as {$auth['role']}");
    }

    protected function handleSubscription($conn, $data) {
        if (!$this->authenticatedClients->contains($conn)) {
            throw new \Exception('Authentication required');
        }

        if (!isset($data['channels']) || !is_array($data['channels'])) {
            throw new \Exception('Invalid subscription request');
        }

        $role = $this->clientRoles[$conn->resourceId];
        $allowedChannels = $this->getAllowedChannels($role);
        $validChannels = array_intersect($data['channels'], $allowedChannels);

        foreach ($validChannels as $channel) {
            if (!isset($this->subscriptions[$channel])) {
                $this->subscriptions[$channel] = new \SplObjectStorage;
            }
            $this->subscriptions[$channel]->attach($conn);
        }

        $conn->send(json_encode([
            'type' => 'subscribe_success',
            'channels' => $validChannels
        ]));
    }

    protected function handleMessage($from, $data) {
        if (!$this->authenticatedClients->contains($from)) {
            throw new \Exception('Authentication required');
        }

        if (!isset($data['channel'])) {
            throw new \Exception('Channel required');
        }

        $role = $this->clientRoles[$from->resourceId];
        if (!$this->canPublishToChannel($role, $data['channel'])) {
            throw new \Exception('Insufficient permissions');
        }

        $this->broadcast($data['channel'], $data);
    }

    protected function broadcast($channel, $data) {
        if (!isset($this->subscriptions[$channel])) {
            return;
        }

        $message = json_encode($data);
        foreach ($this->subscriptions[$channel] as $client) {
            $client->send($message);
        }
    }

    protected function cleanup(ConnectionInterface $conn) {
        $this->clients->detach($conn);
        $this->authenticatedClients->detach($conn);
        
        foreach ($this->subscriptions as $channel => $clients) {
            $clients->detach($conn);
            if ($clients->count() === 0) {
                unset($this->subscriptions[$channel]);
            }
        }

        unset($this->clientRoles[$conn->resourceId]);
        unset($this->clientUserIds[$conn->resourceId]);
    }

    protected function getAllowedChannels($role) {
        $config = require __DIR__ . '/../../config/websocket.php';
        return $config['channels'][$role] ?? [];
    }

    protected function canPublishToChannel($role, $channel) {
        $publishPermissions = [
            'admin' => ['*'],
            'crew' => ['orders.*', 'kitchen.*'],
            'customer' => ['orders.create']
        ];

        $allowed = $publishPermissions[$role] ?? [];
        foreach ($allowed as $pattern) {
            if ($pattern === '*' || fnmatch($pattern, $channel)) {
                return true;
            }
        }

        return false;
    }

    protected function startAuthenticationTimeout($conn) {
        $config = require __DIR__ . '/../../config/websocket.php';
        $authTimeout = $config['auth']['timeout'] ?? 30;

        // Add timer to disconnect if not authenticated
        $this->loop->addTimer($authTimeout, function() use ($conn, $authTimeout) {
            if (!$this->authenticatedClients->contains($conn)) {
                $this->logger->warning("Client {$conn->resourceId} failed to authenticate within {$authTimeout} seconds");
                $conn->close();
            }
        });
    }

    public function cleanupSessions() {
        $this->logger->info("Starting scheduled session cleanup");
        foreach ($this->authenticatedClients as $client) {
            if (!$this->isValidSession($client)) {
                $this->logger->info("Closing expired session for client {$client->resourceId}");
                $client->close();
            }
        }
    }

    protected function isValidSession($client) {
        $userId = $this->clientUserIds[$client->resourceId] ?? null;
        if (!$userId) {
            return false;
        }

        return $this->authManager->validateSession($userId);
    }

    public function checkHeartbeats() {
        $this->logger->debug("Checking heartbeats for connected clients");
        foreach ($this->clients as $client) {
            $lastHeartbeat = $this->clientHeartbeats[$client->resourceId] ?? null;
            if ($lastHeartbeat === null || time() - $lastHeartbeat > 60) {
                $this->logger->info("Client {$client->resourceId} heartbeat timeout, closing connection");
                $client->close();
            }
        }
    }

    public function cleanupAll() {
        $this->logger->info("Starting scheduled cleanup");
        
        // Clean up expired sessions
        $this->cleanupSessions();
        
        // Clean up disconnected clients
        foreach ($this->clients as $client) {
            if (!$client->isConnected()) {
                $this->cleanup($client);
            }
        }
    }
}