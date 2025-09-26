<?php
namespace KFoodDelights\WebSocket\Server;

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Monolog\Logger;
use KFoodDelights\Core\Auth\AuthManager;
use KFoodDelights\WebSocket\Handler\MessageHandler;
use SplObjectStorage;

class WebSocketServer implements MessageComponentInterface
{
    private $clients;
    private $logger;
    private $authManager;
    private $messageHandler;
    private $clientData;

    public function __construct(Logger $logger)
    {
        $this->clients = new SplObjectStorage;
        $this->logger = $logger;
        $this->authManager = new AuthManager();
        $this->messageHandler = new MessageHandler($logger);
        $this->clientData = [];
    }

    public function onOpen(ConnectionInterface $conn)
    {
        $this->clients->attach($conn);
        $this->clientData[$conn->resourceId] = [
            'authenticated' => false,
            'user_id' => null,
            'role' => null,
            'last_ping' => time()
        ];
        
        $this->logger->info("New connection! ({$conn->resourceId})");
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        $data = json_decode($msg, true);
        
        if (!$data) {
            $this->logger->warning("Received invalid JSON from client {$from->resourceId}");
            return;
        }

        // Handle authentication
        if (!$this->clientData[$from->resourceId]['authenticated']) {
            if ($data['type'] === 'auth') {
                $this->handleAuthentication($from, $data);
                return;
            }
            $from->close();
            return;
        }

        // Handle ping messages to keep connection alive
        if ($data['type'] === 'ping') {
            $this->handlePing($from);
            return;
        }

        // Process message through handler
        try {
            $response = $this->messageHandler->handle($data, $this->clientData[$from->resourceId]);
            if ($response) {
                $this->broadcastMessage($response, $from);
            }
        } catch (\Exception $e) {
            $this->logger->error("Error handling message: " . $e->getMessage(), [
                'client_id' => $from->resourceId,
                'message' => $data
            ]);
        }
    }

    public function onClose(ConnectionInterface $conn)
    {
        $this->clients->detach($conn);
        unset($this->clientData[$conn->resourceId]);
        $this->logger->info("Connection {$conn->resourceId} has disconnected");
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        $this->logger->error("An error occurred: {$e->getMessage()}", [
            'client_id' => $conn->resourceId,
            'trace' => $e->getTraceAsString()
        ]);
        $conn->close();
    }

    private function handleAuthentication(ConnectionInterface $conn, array $data)
    {
        try {
            if (!isset($data['token'])) {
                throw new \Exception('No authentication token provided');
            }

            $authResult = $this->authManager->validateToken($data['token']);
            
            if ($authResult['success']) {
                $this->clientData[$conn->resourceId] = [
                    'authenticated' => true,
                    'user_id' => $authResult['user_id'],
                    'role' => $authResult['role'],
                    'last_ping' => time()
                ];

                $conn->send(json_encode([
                    'type' => 'auth_success',
                    'message' => 'Successfully authenticated'
                ]));

                $this->logger->info("Client {$conn->resourceId} authenticated successfully", [
                    'user_id' => $authResult['user_id'],
                    'role' => $authResult['role']
                ]);
            } else {
                throw new \Exception('Invalid authentication token');
            }
        } catch (\Exception $e) {
            $this->logger->warning("Authentication failed for client {$conn->resourceId}: " . $e->getMessage());
            $conn->send(json_encode([
                'type' => 'auth_error',
                'message' => $e->getMessage()
            ]));
            $conn->close();
        }
    }

    private function handlePing(ConnectionInterface $conn)
    {
        $this->clientData[$conn->resourceId]['last_ping'] = time();
        $conn->send(json_encode(['type' => 'pong']));
    }

    public function cleanupConnections()
    {
        $now = time();
        foreach ($this->clients as $client) {
            if ($now - $this->clientData[$client->resourceId]['last_ping'] > 300) { // 5 minutes
                $this->logger->info("Cleaning up inactive connection {$client->resourceId}");
                $client->close();
            }
        }
    }

    public function broadcastMetrics()
    {
        $metrics = [
            'type' => 'metrics',
            'data' => [
                'connections' => count($this->clients),
                'memory_usage' => memory_get_usage(true),
                'timestamp' => time()
            ]
        ];

        $this->broadcastMessage($metrics);
    }

    private function broadcastMessage($message, ConnectionInterface $exclude = null)
    {
        $data = is_string($message) ? $message : json_encode($message);
        
        foreach ($this->clients as $client) {
            if ($exclude !== $client) {
                $client->send($data);
            }
        }
    }
}