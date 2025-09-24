<?php

namespace KFood\WebSocket;

require __DIR__ . '/../vendor/autoload.php';

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use React\EventLoop\Loop;
use React\Socket\SocketServer;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

class WebSocketServer implements MessageComponentInterface
{
    private $clients;
    private $users;
    private $roles;
    private $logger;
    private $messageQueue;
    private $heartbeats;

    public function __construct()
    {
        $this->clients = new \SplObjectStorage;
        $this->users = [];
        $this->roles = [
            'customer' => [],
            'crew'     => [],
            'admin'    => []
        ];
        $this->messageQueue = [];
        $this->heartbeats = [];

        $this->initializeLogger();
        $this->logger->info('WebSocket Server initialized');
    }

    private function initializeLogger()
    {
        $this->logger = new Logger('websocket');
        $logFile = __DIR__ . '/../logs/websocket.log';

        if (!is_dir(dirname($logFile))) {
            mkdir(dirname($logFile), 0755, true);
        }

        $this->logger->pushHandler(new StreamHandler($logFile, Logger::DEBUG));
        $this->logger->pushHandler(new StreamHandler('php://stdout', Logger::INFO));
    }

    public function onOpen(ConnectionInterface $conn)
    {
        $this->clients->attach($conn);
        $this->heartbeats[$conn->resourceId] = time();

        $this->logger->info("New connection ({$conn->resourceId})");

        $conn->send(json_encode([
            'type'         => 'welcome',
            'connectionId' => $conn->resourceId,
            'timestamp'    => time()
        ]));
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        try {
            $data = json_decode($msg, true);
            if (!$data || !isset($data['type'])) {
                throw new \Exception('Invalid message format');
            }

            $this->heartbeats[$from->resourceId] = time();

            switch ($data['type']) {
                case 'authenticate':
                    $this->handleAuthentication($from, $data);
                    break;

                case 'order_update':
                    $this->handleOrderUpdate($from, $data);
                    break;

                case 'status_update':
                    $this->handleStatusUpdate($from, $data);
                    break;

                case 'ping':
                    $this->handleHeartbeat($from);
                    break;

                default:
                    $this->logger->warning("Unknown message type: {$data['type']}");
            }
        } catch (\Exception $e) {
            $this->logger->error("Error handling message: " . $e->getMessage());
            $from->send(json_encode([
                'type'      => 'error',
                'message'   => 'Message processing failed',
                'timestamp' => time()
            ]));
        }
    }

    private function handleAuthentication(ConnectionInterface $conn, array $data)
    {
        if (!isset($data['token'], $data['role'])) {
            throw new \Exception('Invalid authentication data');
        }

        if (!in_array($data['role'], ['customer', 'crew', 'admin'])) {
            throw new \Exception('Invalid role');
        }

        if ($this->validateToken($data['token'])) {
            $this->users[$conn->resourceId] = [
                'id'            => $data['userId'] ?? null,
                'role'          => $data['role'],
                'authenticated' => true
            ];
            $this->roles[$data['role']][] = $conn->resourceId;

            $conn->send(json_encode([
                'type'      => 'auth_success',
                'timestamp' => time()
            ]));

            if (isset($this->messageQueue[$conn->resourceId])) {
                foreach ($this->messageQueue[$conn->resourceId] as $message) {
                    $conn->send($message);
                }
                unset($this->messageQueue[$conn->resourceId]);
            }
        } else {
            $conn->send(json_encode([
                'type'      => 'auth_failed',
                'message'   => 'Invalid authentication token',
                'timestamp' => time()
            ]));
            $conn->close();
        }
    }

    private function handleOrderUpdate(ConnectionInterface $from, array $data)
    {
        $this->verifyAuthentication($from);

        $order = $data['order'];
        $message = json_encode([
            'type'      => 'order_update',
            'order'     => $order,
            'timestamp' => time()
        ]);

        $this->broadcastToRoles(['crew', 'admin'], $message);

        $from->send(json_encode([
            'type'      => 'order_confirmed',
            'orderId'   => $order['id'],
            'timestamp' => time()
        ]));
    }

    private function handleStatusUpdate(ConnectionInterface $from, array $data)
    {
        $this->verifyAuthentication($from);

        if (!isset($data['orderId'], $data['status'])) {
            throw new \Exception('Invalid status update data');
        }

        $message = json_encode([
            'type'      => 'status_update',
            'orderId'   => $data['orderId'],
            'status'    => $data['status'],
            'timestamp' => time()
        ]);

        $this->broadcastToRoles(['customer', 'admin'], $message);
    }

    private function handleHeartbeat(ConnectionInterface $conn)
    {
        $conn->send(json_encode([
            'type'      => 'heartbeat_ack',
            'timestamp' => time()
        ]));
    }

    public function onClose(ConnectionInterface $conn)
    {
        $this->clients->detach($conn);

        if (isset($this->users[$conn->resourceId])) {
            $role = $this->users[$conn->resourceId]['role'];
            if (isset($this->roles[$role])) {
                $index = array_search($conn->resourceId, $this->roles[$role]);
                if ($index !== false) {
                    unset($this->roles[$role][$index]);
                }
            }
            unset($this->users[$conn->resourceId]);
        }

        unset($this->heartbeats[$conn->resourceId]);

        $this->logger->info("Connection {$conn->resourceId} disconnected");
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        $this->logger->error("Error: {$e->getMessage()}");
        $conn->close();
    }

    private function broadcastToRoles(array $roles, $message)
    {
        foreach ($roles as $role) {
            if (!isset($this->roles[$role])) continue;

            foreach ($this->roles[$role] as $clientId) {
                foreach ($this->clients as $client) {
                    if ($client->resourceId === $clientId) {
                        $client->send($message);
                        break;
                    }
                }
            }
        }
    }

    private function verifyAuthentication(ConnectionInterface $conn)
    {
        if (!isset($this->users[$conn->resourceId]) ||
            !$this->users[$conn->resourceId]['authenticated']) {
            throw new \Exception('Unauthorized');
        }
    }

    private function validateToken($token)
    {
        // TODO: implement real token validation
        return !empty($token);
    }
}

// Bootstrapping server
$logger = new Logger('websocket');
$logger->pushHandler(new StreamHandler(__DIR__ . '/../logs/websocket.log', Logger::DEBUG));
$logger->pushHandler(new StreamHandler('php://stdout', Logger::INFO));

try {
    $loop = Loop::get();
    $config = require __DIR__ . '/../config/websocket.php';

    $webSocket = new WebSocketServer();
    $wsServer = new WsServer($webSocket);
    $httpServer = new HttpServer($wsServer);

    $socket = new SocketServer(
        sprintf("tcp://%s:%d", $config['server']['host'] ?? '0.0.0.0', $config['server']['port'] ?? 8080),
        [],
        $loop
    );

    $server = new IoServer($httpServer, $socket, $loop);

    $logger->info("WebSocket Server running on port {$config['server']['port']}");
    echo "WebSocket Server running on port {$config['server']['port']}\n";

    $loop->run();

} catch (\Exception $e) {
    $logger->error("Server error: " . $e->getMessage());
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
