<?php

namespace KFood\WebSocket;<?php

namespace KFood\WebSocket;

use Ratchet\MessageComponentInterface;

use Ratchet\ConnectionInterface;use Ratchet\MessageComponentInterface;

use Redis;use Ratchet\ConnectionInterface;

use Monolog\Logger;use Redis;

use Monolog\Handler\StreamHandler;use Monolog\Logger;

use React\EventLoop\Loop;use Monolog\Handler\StreamHandler;

use KFood\Database\DatabaseManager;use React\EventLoop\Loop;

use KFood\Auth\TokenValidator;use KFood\Database\DatabaseManager;

use KFood\Auth\TokenValidator;

class WebSocketServer implements MessageComponentInterface

{class WebSocketServer implements MessageComponentInterface

    protected $clients;{

    protected $subscriptions;    protected $clients;

    protected $authTokens;    protected $subscriptions;

    protected $heartbeats;    protected $authTokens;

    protected $messageQueue;    protected $heartbeats;

    protected $clientRoles;    protected $messageQueue;

    protected $logger;    protected $clientRoles;

    protected $config;    protected $logger;

    protected $redis;    protected $config;

    protected $db;    protected $redis;

    protected $tokenValidator;    protected $db;

    protected $tokenValidator;

    public function __construct(Logger $logger, TokenValidator $tokenValidator)
    {
        // Initialize collections
        $this->clients = new \SplObjectStorage;
        $this->pendingAcks = [];
        $this->pendingMessages = new \SplObjectStorage;

        $this->subscriptions = [];

        $this->authTokens = [];    

        $this->heartbeats = [];

        $this->messageQueue = [];    public function __construct()    public function __construct() {

        $this->clientRoles = [];

        $this->pendingAcks = [];    {        // Initialize collections

        $this->pendingMessages = new \SplObjectStorage;

        // Initialize collections        $this->clients = new \SplObjectStorage;

        // Set dependencies

        $this->logger = $logger;        $this->clients = new \SplObjectStorage;        $this->subscriptions = [];

        $this->tokenValidator = $tokenValidator;

        $this->db = DatabaseManager::getInstance()->getConnection();        $this->subscriptions = [];        $this->authTokens = [];



        // Load configuration        $this->authTokens = [];        $this->heartbeats = [];

        $this->config = require dirname(__DIR__) . '/config/websocket.php';

        $this->heartbeats = [];        $this->messageQueue = [];

        // Initialize Redis if enabled

        if ($this->config['redis']['enabled']) {        $this->messageQueue = [];        $this->clientRoles = [];

            try {

                $this->redis = new Redis();        $this->clientRoles = [];        $this->pendingAcks = [];

                $this->redis->connect(

                    $this->config['redis']['host'],        $this->pendingAcks = [];        $this->pendingMessages = new \SplObjectStorage;

                    $this->config['redis']['port']

                );        $this->pendingMessages = new \SplObjectStorage;        

                if ($this->config['redis']['password']) {

                    $this->redis->auth($this->config['redis']['password']);        // Initialize logger

                }

            } catch (\Exception $e) {        // Initialize logger        $this->logger = new \Monolog\Logger('websocket');

                $this->logger->error('Redis connection failed: ' . $e->getMessage());

            }        $this->logger = new Logger('websocket');        $this->logger->pushHandler(new \Monolog\Handler\StreamHandler(

        }

        $this->logger->pushHandler(new StreamHandler(            dirname(__DIR__) . '/logs/websocket.log',

        // Start periodic tasks

        $this->startPeriodicTasks();            dirname(__DIR__) . '/logs/websocket.log',            \Monolog\Logger::DEBUG

    }

            Logger::DEBUG        ));

    public function onOpen(ConnectionInterface $conn)

    {        ));        

        $this->clients->attach($conn);

        $this->heartbeats[$conn->resourceId] = time();        // Load configuration



        // Extract origin for CORS validation        // Load configuration        $this->config = require dirname(__DIR__) . '/config/websocket.php';

        $origin = $conn->httpRequest->getHeader('Origin')[0] ?? null;

        $this->config = require dirname(__DIR__) . '/config/websocket.php';        

        // Validate origin

        if ($origin && !$this->isAllowedOrigin($origin)) {        // Initialize Redis if enabled

            $this->logger->warning("Connection attempt from unauthorized origin: {$origin}");

            $conn->close();        // Initialize Redis if enabled        if ($this->config['redis']['enabled']) {

            return;

        }        if ($this->config['redis']['enabled']) {            try {



        // Log new connection with headers for debugging            try {                $this->redis = new \Redis();

        $this->logger->info("New connection ({$conn->resourceId})", [

            'headers' => $conn->httpRequest->getHeaders(),                $this->redis = new Redis();                $this->redis->connect(

            'path' => $conn->httpRequest->getUri()->getPath(),

            'query' => $conn->httpRequest->getUri()->getQuery()                $this->redis->connect(                    $this->config['redis']['host'],

        ]);

    }                    $this->config['redis']['host'],                    $this->config['redis']['port']



    protected function isAllowedOrigin(string $origin): bool                    $this->config['redis']['port']                );

    {

        $allowedOrigins = $this->config['security']['allowedOrigins'] ?? ['http://localhost'];                );                if ($this->config['redis']['password']) {

        return in_array($origin, $allowedOrigins);

    }                if ($this->config['redis']['password']) {                    $this->redis->auth($this->config['redis']['password']);



    protected function handleAuth(ConnectionInterface $conn, array $data)                    $this->redis->auth($this->config['redis']['password']);                }

    {

        try {                }            } catch (\Exception $e) {

            if (!isset($data['token'])) {

                throw new \Exception("No authentication token provided");            } catch (\Exception $e) {                $this->logger->error('Redis connection failed: ' . $e->getMessage());

            }

                $this->logger->error('Redis connection failed: ' . $e->getMessage());            }

            $tokenData = $this->tokenValidator->validateToken($data['token']);

            if (!$tokenData) {            }        }

                throw new \Exception("Invalid authentication token");

            }        }        



            // Store authentication data        // Start periodic tasks

            $this->authTokens[$conn->resourceId] = [

                'token' => $data['token'],        // Start periodic tasks        $this->startPeriodicTasks();

                'userId' => $tokenData['userId'],

                'role' => $tokenData['role'],        $this->startPeriodicTasks();    }

                'username' => $tokenData['username'],

                'expiry' => $tokenData['expiry'],    }    

                'sessionId' => $tokenData['sessionId']

            ];    public function onOpen(ConnectionInterface $conn) {



            $this->clientRoles[$conn->resourceId] = $tokenData['role'];    public function onOpen(ConnectionInterface $conn)        $this->clients->attach($conn);



            // Send success response    {        $this->heartbeats[$conn->resourceId] = time();

            $this->send($conn, [

                'type' => 'auth_success',        $this->clients->attach($conn);        

                'role' => $tokenData['role'],

                'username' => $tokenData['username'],        $this->heartbeats[$conn->resourceId] = time();        // Log new connection with headers for debugging

                'sessionId' => $tokenData['sessionId']

            ]);        echo "New connection! ({$conn->resourceId})\n";



            $this->logger->info("Client {$conn->resourceId} authenticated as {$tokenData['username']} ({$tokenData['role']})");        // Log new connection with headers for debugging        echo "Connection details: " . json_encode([



            // Process any queued messages        $this->logger->info("New connection ({$conn->resourceId})", [            'headers' => $conn->httpRequest->getHeaders(),

            if (isset($this->messageQueue[$conn->resourceId])) {

                $this->processMessageQueue();            'headers' => $conn->httpRequest->getHeaders(),            'path' => $conn->httpRequest->getUri()->getPath(),

            }

            'path' => $conn->httpRequest->getUri()->getPath(),            'query' => $conn->httpRequest->getUri()->getQuery()

            // Subscribe to role-specific channels

            $this->subscribeToRoleChannels($conn, $tokenData['role']);            'query' => $conn->httpRequest->getUri()->getQuery()        ]) . "\n";



        } catch (\Exception $e) {        ]);    }

            $this->logger->error("Authentication failed: " . $e->getMessage());

            $this->handleAuthFailure($conn, $e->getMessage());    }    

        }

    }    protected function startPeriodicTasks() {



    protected function subscribeToRoleChannels(ConnectionInterface $conn, string $role)    protected function startPeriodicTasks()        // Check heartbeats every 30 seconds

    {

        $channels = [];    {        $loop = \React\EventLoop\Loop::get();

        switch ($role) {

            case 'admin':        $loop = Loop::get();        $loop->addPeriodicTimer(30, function () {

                $channels = ['orders', 'kitchen', 'system', 'notifications'];

                break;            $this->checkHeartbeats();

            case 'crew':

                $channels = ['orders', 'kitchen', 'notifications'];        // Check heartbeats every 30 seconds        });

                break;

            case 'customer':        $loop->addPeriodicTimer(30, function () {        

                $channels = ['orders.user.' . $this->authTokens[$conn->resourceId]['userId'], 'notifications'];

                break;            $this->checkHeartbeats();        // Process message queue every 5 seconds

        }

        });        $loop->addPeriodicTimer(5, function () {

        foreach ($channels as $channel) {

            $this->subscribeToChannel($conn, $channel);            $this->processMessageQueue();

        }

    }        // Process message queue every 5 seconds        });



    protected function subscribeToChannel(ConnectionInterface $conn, string $channel)        $loop->addPeriodicTimer(5, function () {        

    {

        if (!isset($this->subscriptions[$channel])) {            $this->processMessageQueue();        // Clean up expired tokens every minute

            $this->subscriptions[$channel] = new \SplObjectStorage;

        }        });        $loop->addPeriodicTimer(60, function () {

        $this->subscriptions[$channel]->attach($conn);

        $this->logger->debug("Client {$conn->resourceId} subscribed to channel: {$channel}");            $this->cleanupExpiredTokens();

    }

        // Clean up expired tokens every minute        });

    public function onClose(ConnectionInterface $conn)

    {        $loop->addPeriodicTimer(60, function () {    }

        // Clean up connections

        $this->clients->detach($conn);            $this->cleanupExpiredTokens();    

        

        // Log authentication data before removal        });    protected function checkHeartbeats() {

        if (isset($this->authTokens[$conn->resourceId])) {

            $auth = $this->authTokens[$conn->resourceId];    }        $now = time();

            $this->logger->info("Authenticated client disconnected", [

                'resourceId' => $conn->resourceId,        foreach ($this->clients as $client) {

                'userId' => $auth['userId'],

                'username' => $auth['username'],    protected function checkHeartbeats()            if (!isset($this->heartbeats[$client->resourceId])) {

                'role' => $auth['role']

            ]);    {                continue;

        }

        $now = time();            }

        // Clean up authentication data

        unset($this->authTokens[$conn->resourceId]);        foreach ($this->clients as $client) {            

        unset($this->clientRoles[$conn->resourceId]);

        unset($this->heartbeats[$conn->resourceId]);            if (!isset($this->heartbeats[$client->resourceId])) {            $lastBeat = $this->heartbeats[$client->resourceId];



        // Remove from all subscriptions                continue;            if ($now - $lastBeat > 90) { // No heartbeat for 90 seconds

        foreach ($this->subscriptions as $channel => $subscribers) {

            $subscribers->detach($conn);            }                $this->logger->warning("Client {$client->resourceId} heartbeat timeout");

            if ($subscribers->count() === 0) {

                unset($this->subscriptions[$channel]);                $client->close();

            }

        }            $lastBeat = $this->heartbeats[$client->resourceId];            }



        // Clean up message queue            if ($now - $lastBeat > 90) { // No heartbeat for 90 seconds        }

        unset($this->messageQueue[$conn->resourceId]);

                $this->logger->warning("Client {$client->resourceId} heartbeat timeout");    }

        $this->logger->info("Connection {$conn->resourceId} has disconnected");

    }                $client->close();    



    public function cleanup()            }    protected function processMessageQueue() {

    {

        // Close all client connections        }        foreach ($this->messageQueue as $clientId => $messages) {

        foreach ($this->clients as $client) {

            $client->close();    }            foreach ($this->clients as $client) {

        }

                if ($client->resourceId === $clientId) {

        // Clean up Redis connection if active

        if ($this->redis) {    protected function processMessageQueue()                    while (!empty($this->messageQueue[$clientId])) {

            $this->redis->close();

        }    {                        $message = array_shift($this->messageQueue[$clientId]);



        // Clean up database connections        foreach ($this->messageQueue as $clientId => $messages) {                        try {

        DatabaseManager::getInstance()->closeConnections();

            foreach ($this->clients as $client) {                            $client->send(json_encode($message));

        // Clean up session data

        $this->tokenValidator->cleanupExpiredSessions();                if ($client->resourceId === $clientId) {                        } catch (\Exception $e) {



        $this->logger->info('Cleanup completed');                    while (!empty($this->messageQueue[$clientId])) {                            $this->logger->error("Failed to send queued message: " . $e->getMessage());

    }

                        $message = array_shift($this->messageQueue[$clientId]);                            // Re-queue important messages

    protected function broadcast(string $channel, array $data, ?ConnectionInterface $except = null)

    {                        try {                            if ($message['important'] ?? false) {

        if (!isset($this->subscriptions[$channel])) {

            return;                            $client->send(json_encode($message));                                array_unshift($this->messageQueue[$clientId], $message);

        }

                        } catch (\Exception $e) {                            }

        $encoded = json_encode($data);

        foreach ($this->subscriptions[$channel] as $client) {                            $this->logger->error("Failed to send queued message: " . $e->getMessage());                            break;

            if ($except !== $client) {

                try {                            if ($message['important'] ?? false) {                        }

                    $client->send($encoded);

                } catch (\Exception $e) {                                array_unshift($this->messageQueue[$clientId], $message);                    }

                    $this->logger->error("Failed to send message to client {$client->resourceId}: " . $e->getMessage());

                }                            }                    break;

            }

        }                            break;                }



        $this->logger->debug("Broadcast to channel {$channel}", [                        }            }

            'data' => $data,

            'recipients' => $this->subscriptions[$channel]->count()                    }        }

        ]);

    }                    break;    }



    public function onError(ConnectionInterface $conn, \Exception $e)                }    

    {

        $this->logger->error("Error occurred: " . $e->getMessage(), [            }    public function onMessage(ConnectionInterface $from, $msg) {

            'resourceId' => $conn->resourceId,

            'trace' => $e->getTraceAsString()        }        try {

        ]);

    }            $data = json_decode($msg, true);

        $conn->close();

    }            



    protected function handleOrderUpdate(ConnectionInterface $from, array $data)    public function onMessage(ConnectionInterface $from, $msg)            if (!$data || !isset($data['type'])) {

    {

        if (!isset($this->authTokens[$from->resourceId])) {    {                $this->sendError($from, "Invalid message format");

            $this->sendError($from, "Authentication required");

            return;        try {                return;

        }

            $data = json_decode($msg, true, 512, JSON_THROW_ON_ERROR);            }

        if (!isset($data['orderId']) || !isset($data['status'])) {

            $this->sendError($from, "Invalid order update data");            

            return;

        }            if (!isset($data['type'])) {            // Update heartbeat timestamp



        try {                $this->sendError($from, "Invalid message format");            $this->heartbeats[$from->resourceId] = time();

            // Log order update

            $this->logger->info("Order update", [                return;            

                'orderId' => $data['orderId'],

                'status' => $data['status'],            }            // Handle message by type

                'userId' => $this->authTokens[$from->resourceId]['userId']

            ]);            switch ($data['type']) {



            // Broadcast to relevant channels            // Update heartbeat timestamp                case 'heartbeat':

            $this->broadcast('orders', $data);

            $this->broadcast("orders.user.{$data['userId']}", $data);            $this->heartbeats[$from->resourceId] = time();                    $this->handleHeartbeat($from);

            

            if ($data['status'] === 'kitchen_update') {                    break;

                $this->broadcast('kitchen', $data);

            }            switch ($data['type']) {                    



            // Store in database                case 'heartbeat':                case 'auth':

            $stmt = $this->db->prepare("

                INSERT INTO order_status_history (order_id, status, updated_by)                    $this->handleHeartbeat($from);                    $this->handleAuth($from, $data);

                VALUES (?, ?, ?)

            ");                    break;                    break;

            $stmt->execute([

                $data['orderId'],                    

                $data['status'],

                $this->authTokens[$from->resourceId]['userId']                case 'auth':                case 'subscribe':

            ]);

                    $this->handleAuth($from, $data);                    if (!$this->isAuthenticated($from)) {

            $this->sendSuccess($from, "Order status updated");

                    break;                        $this->sendError($from, "Authentication required");

        } catch (\Exception $e) {

            $this->logger->error("Failed to process order update: " . $e->getMessage());                        return;

            $this->sendError($from, "Failed to update order status");

        }                case 'subscribe':                    }

    }

                    if (!$this->isAuthenticated($from)) {                    $this->handleSubscribe($from, $data);

    protected function cleanupExpiredTokens()

    {                        $this->sendError($from, "Authentication required");                    break;

        $now = time();

        foreach ($this->authTokens as $resourceId => $data) {                        return;                    

            if ($now > $data['expiry']) {

                if (isset($this->clients[$resourceId])) {                    }                case 'order_update':

                    $this->clients[$resourceId]->close();

                }                    $this->handleSubscribe($from, $data);                    if (!$this->checkPermission($from, ['customer', 'crew', 'admin'])) {

                unset($this->authTokens[$resourceId]);

                unset($this->clientRoles[$resourceId]);                    break;                        return;

                $this->logger->info("Expired session removed", ['resourceId' => $resourceId]);

            }                    }

        }

    }                case 'order_update':                    $this->handleOrderUpdate($from, $data);



    protected function handleHeartbeat(ConnectionInterface $conn)                    if (!$this->checkPermission($from, ['customer', 'crew', 'admin'])) {                    break;

    {

        $this->heartbeats[$conn->resourceId] = time();                        return;                    

        $this->sendSuccess($conn, "Heartbeat acknowledged");

    }                    }                case 'status_update':



    protected function send(ConnectionInterface $conn, array $data)                    $this->handleOrderUpdate($from, $data);                    if (!$this->checkPermission($from, ['crew', 'admin'])) {

    {

        try {                    break;                        return;

            $conn->send(json_encode($data));

        } catch (\Exception $e) {                    }

            $this->logger->error("Failed to send message: " . $e->getMessage());

            $conn->close();                case 'status_update':                    $this->handleStatusUpdate($from, $data);

        }

    }                    if (!$this->checkPermission($from, ['crew', 'admin'])) {                    break;



    protected function sendError(ConnectionInterface $conn, string $message)                        return;                    

    {

        $this->send($conn, [                    }                default:

            'type' => 'error',

            'message' => $message                    $this->handleStatusUpdate($from, $data);                    $this->logger->warning("Unknown message type: {$data['type']}");

        ]);

    }                    break;                    $this->sendError($from, "Unknown message type");



    protected function sendSuccess(ConnectionInterface $conn, string $message)            }

    {

        $this->send($conn, [                default:        } catch (\JsonException $e) {

            'type' => 'success',

            'message' => $message                    $this->logger->warning("Unknown message type: {$data['type']}");            $this->logger->error("JSON parsing error: " . $e->getMessage());

        ]);

    }                    $this->sendError($from, "Unknown message type");            $this->sendError($from, "Invalid message format");



    public function onMessage(ConnectionInterface $from, $msg)            }        } catch (\Exception $e) {

    {

        try {        } catch (\JsonException $e) {            $this->logger->error("Message handling error: " . $e->getMessage());

            $data = json_decode($msg, true, 512, JSON_THROW_ON_ERROR);

            $this->logger->error("JSON parsing error: " . $e->getMessage());            $this->sendError($from, "Internal server error");

            if (!isset($data['type'])) {

                $this->sendError($from, "Invalid message format");            $this->sendError($from, "Invalid message format");        }

                return;

            }        } catch (\Exception $e) {    }



            // Update heartbeat timestamp            $this->logger->error("Message handling error: " . $e->getMessage());    

            $this->heartbeats[$from->resourceId] = time();

            $this->sendError($from, "Internal server error");    protected function handleAuth(ConnectionInterface $conn, array $data) {

            switch ($data['type']) {

                case 'heartbeat':        }        try {

                    $this->handleHeartbeat($from);

                    break;    }            if (!isset($data['token'])) {



                case 'auth':                throw new \Exception("No authentication token provided");

                    $this->handleAuth($from, $data);

                    break;    protected function handleAuth(ConnectionInterface $conn, array $data)            }



                case 'subscribe':    {            

                    if (!$this->isAuthenticated($from)) {

                        $this->sendError($from, "Authentication required");        try {            // Validate token

                        return;

                    }            if (!isset($data['token'])) {            $tokenData = $this->validateToken($data['token']);

                    $this->handleSubscribe($from, $data);

                    break;                throw new \Exception("No authentication token provided");            if (!$tokenData) {



                case 'order_update':            }                throw new \Exception("Invalid authentication token");

                    if (!$this->checkPermission($from, ['customer', 'crew', 'admin'])) {

                        return;            }

                    }

                    $this->handleOrderUpdate($from, $data);            $tokenData = $this->validateToken($data['token']);            

                    break;

            if (!$tokenData) {            // Store authentication data with expiration

                case 'status_update':

                    if (!$this->checkPermission($from, ['crew', 'admin'])) {                throw new \Exception("Invalid authentication token");            $this->authTokens[$conn->resourceId] = [

                        return;

                    }            }                'token' => $data['token'],

                    $this->handleStatusUpdate($from, $data);

                    break;                'role' => $tokenData['role'],



                default:            $this->authTokens[$conn->resourceId] = [                'userId' => $tokenData['userId'],

                    $this->logger->warning("Unknown message type: {$data['type']}");

                    $this->sendError($from, "Unknown message type");                'token' => $data['token'],                'expiry' => time() + 3600, // 1 hour expiry

            }

        } catch (\JsonException $e) {                'role' => $tokenData['role'],                'lastActivity' => time(),

            $this->logger->error("JSON parsing error: " . $e->getMessage());

            $this->sendError($from, "Invalid message format");                'userId' => $tokenData['userId'],                'sessionId' => bin2hex(random_bytes(16))

        } catch (\Exception $e) {

            $this->logger->error("Message handling error: " . $e->getMessage());                'expiry' => time() + 3600,            ];

            $this->sendError($from, "Internal server error");

        }                'lastActivity' => time(),            

    }

                'sessionId' => bin2hex(random_bytes(16))            // Set client role

    protected function isAuthenticated(ConnectionInterface $conn): bool

    {            ];            $this->clientRoles[$conn->resourceId] = $tokenData['role'];

        return isset($this->authTokens[$conn->resourceId]);

    }            



    protected function checkPermission(ConnectionInterface $conn, array $allowedRoles): bool            $this->clientRoles[$conn->resourceId] = $tokenData['role'];            // Send success response with session info

    {

        if (!isset($this->clientRoles[$conn->resourceId])) {            $this->send($conn, [

            $this->sendError($conn, "Not authenticated");

            return false;            $this->send($conn, [                'type' => 'auth_success',

        }

        if (!in_array($this->clientRoles[$conn->resourceId], $allowedRoles)) {                'type' => 'auth_success',                'role' => $tokenData['role'],

            $this->sendError($conn, "Permission denied");

            return false;                'role' => $tokenData['role'],                'sessionId' => $this->authTokens[$conn->resourceId]['sessionId'],

        }

        return true;                'sessionId' => $this->authTokens[$conn->resourceId]['sessionId'],                'sessionExpiry' => $this->authTokens[$conn->resourceId]['expiry']

    }

}                'sessionExpiry' => $this->authTokens[$conn->resourceId]['expiry']            ]);

            ]);            

            $this->logger->info("Client {$conn->resourceId} authenticated successfully as {$tokenData['role']}");

            $this->logger->info("Client {$conn->resourceId} authenticated as {$tokenData['role']}");            

            // Process any queued messages

            if (isset($this->messageQueue[$conn->resourceId])) {            if (isset($this->messageQueue[$conn->resourceId])) {

                $this->processMessageQueue();                $this->processMessageQueue();

            }            }

        } catch (\Exception $e) {            

            $this->logger->error("Authentication failed: " . $e->getMessage());        } catch (\Exception $e) {

            $this->handleAuthFailure($conn, $e->getMessage());            $this->logger->error("Authentication failed: " . $e->getMessage());

        }            $this->handleAuthFailure($conn, $e->getMessage());

    }        }

    }

    protected function handleSubscribe(ConnectionInterface $conn, array $data)    

    {    protected function handleSubscribe($conn, $data) {

        if (!isset($this->authTokens[$conn->resourceId])) {        if (!isset($this->authTokens[$conn->resourceId])) {

            $this->sendError($conn, "Authentication required");            $this->sendError($conn, "Authentication required");

            return;            return;

        }        }

        

        if (!isset($data['channel'])) {        if (!isset($data['channel'])) {

            $this->sendError($conn, "Channel required for subscription");            $this->sendError($conn, "Channel required for subscription");

            return;            return;

        }        }

        

        $channel = $data['channel'];        $channel = $data['channel'];

        if (!isset($this->subscriptions[$channel])) {        if (!isset($this->subscriptions[$channel])) {

            $this->subscriptions[$channel] = new \SplObjectStorage;            $this->subscriptions[$channel] = new \SplObjectStorage;

        }        }

        

        $this->subscriptions[$channel]->attach($conn);        $this->subscriptions[$channel]->attach($conn);

        $this->sendSuccess($conn, "Subscribed to $channel");        $this->sendSuccess($conn, "Subscribed to $channel");

    }    }

    

    protected function handleOrderUpdate(ConnectionInterface $from, array $data)    protected function handleOrderUpdate($from, $data) {

    {        if (!isset($this->authTokens[$from->resourceId])) {

        if (!isset($this->authTokens[$from->resourceId])) {            $this->sendError($from, "Authentication required");

            $this->sendError($from, "Authentication required");            return;

            return;        }

        }        

        if (!isset($data['orderId']) || !isset($data['status'])) {

        if (!isset($data['orderId']) || !isset($data['status'])) {            $this->sendError($from, "Invalid order update data");

            $this->sendError($from, "Invalid order update data");            return;

            return;        }

        }        

        // Broadcast to relevant subscribers

        $this->broadcast('orders', $data, $from);        $this->broadcast('orders', $data, $from);

    }    }

    

    protected function broadcast($channel, $data, $except = null)    protected function broadcast($channel, $data, $except = null) {

    {        if (!isset($this->subscriptions[$channel])) {

        if (!isset($this->subscriptions[$channel])) {            return;

            return;        }

        }        

        foreach ($this->subscriptions[$channel] as $client) {

        foreach ($this->subscriptions[$channel] as $client) {            if ($except !== $client) {

            if ($except !== $client) {                $client->send(json_encode($data));

                $client->send(json_encode($data));            }

            }        }

        }    }

    }    

    protected function verifyAuthToken($token) {

    protected function validateToken($token)        // Implement your token verification logic

    {        return true; // Temporary placeholder

        // TODO: Implement proper token validation    }

        return ['role' => 'customer', 'userId' => 1]; // Temporary for testing    

    }    public function onClose(ConnectionInterface $conn) {

        $this->clients->detach($conn);

    public function onClose(ConnectionInterface $conn)        unset($this->authTokens[$conn->resourceId]);

    {        unset($this->heartbeats[$conn->resourceId]);

        $this->clients->detach($conn);        

        unset($this->authTokens[$conn->resourceId]);        // Remove from all subscriptions

        unset($this->heartbeats[$conn->resourceId]);        foreach ($this->subscriptions as $channel => $subscribers) {

            $subscribers->detach($conn);

        foreach ($this->subscriptions as $channel => $subscribers) {        }

            $subscribers->detach($conn);        

        }        echo "Connection {$conn->resourceId} has disconnected\n";

    }

        $this->logger->info("Connection {$conn->resourceId} closed");    

    }    public function onError(ConnectionInterface $conn, \Exception $e) {

        echo "An error has occurred: {$e->getMessage()}\n";

    public function onError(ConnectionInterface $conn, \Exception $e)        $conn->close();

    {    }

        $this->logger->error("Error: {$e->getMessage()}");    

        $conn->close();    protected function sendError($conn, $message) {

    }        $conn->send(json_encode([

            'type' => 'error',

    protected function send(ConnectionInterface $conn, array $data)            'message' => $message

    {        ]));

        $conn->send(json_encode($data));    }

    }    

    protected function sendSuccess($conn, $message) {

    protected function sendError(ConnectionInterface $conn, string $message)        $conn->send(json_encode([

    {            'type' => 'success',

        $this->send($conn, [            'message' => $message

            'type' => 'error',        ]));

            'message' => $message    }

        ]);

    }    protected function handleGenericMessage($conn, $data) {

        if (!isset($this->authTokens[$conn->resourceId])) {

    protected function sendSuccess(ConnectionInterface $conn, string $message)            $this->sendError($conn, "Authentication required");

    {            return;

        $this->send($conn, [        }

            'type' => 'success',        $this->sendSuccess($conn, "Message received");

            'message' => $message    }

        ]);

    }    protected function handleHeartbeat($conn) {

        $this->heartbeats[$conn->resourceId] = time();

    protected function handleGenericMessage(ConnectionInterface $conn, array $data)    public function cleanup() {

    {        $now = time();

        if (!isset($this->authTokens[$conn->resourceId])) {        foreach ($this->heartbeats as $id => $lastBeat) {

            $this->sendError($conn, "Authentication required");            if ($now - $lastBeat > 30) { // 30 seconds timeout

            return;                foreach ($this->clients as $client) {

        }                    if ($client->resourceId == $id) {

        $this->sendSuccess($conn, "Message received");                        $client->close();

    }                        break;

                    }

    protected function handleHeartbeat(ConnectionInterface $conn)                }

    {            }

        $this->heartbeats[$conn->resourceId] = time();        }

        $this->sendSuccess($conn, "Heartbeat acknowledged");    }

    }

    protected function cleanupExpiredTokens() {

    protected function cleanupExpiredTokens()        $now = time();

    {        foreach ($this->authTokens as $id => $data) {

        $now = time();            if ($now > $data['expiry']) {

        foreach ($this->authTokens as $id => $data) {                unset($this->authTokens[$id]);

            if ($now > $data['expiry']) {            }

                unset($this->authTokens[$id]);        }

            }    }

        }

    }    protected function isAuthenticated(ConnectionInterface $conn) {

        return isset($this->authTokens[$conn->resourceId]);

    protected function isAuthenticated(ConnectionInterface $conn)    }

    {

        return isset($this->authTokens[$conn->resourceId]);    protected function checkPermission(ConnectionInterface $conn, array $allowedRoles) {

    }        if (!isset($this->clientRoles[$conn->resourceId])) {

            $this->sendError($conn, "Not authenticated");

    protected function checkPermission(ConnectionInterface $conn, array $allowedRoles)            return false;

    {        }

        if (!isset($this->clientRoles[$conn->resourceId])) {        if (!in_array($this->clientRoles[$conn->resourceId], $allowedRoles)) {

            $this->sendError($conn, "Not authenticated");            $this->sendError($conn, "Permission denied");

            return false;            return false;

        }        }

        if (!in_array($this->clientRoles[$conn->resourceId], $allowedRoles)) {        return true;

            $this->sendError($conn, "Permission denied");    }

            return false;

        }    protected function handleAuthFailure(ConnectionInterface $conn, string $message) {

        return true;        $this->sendError($conn, $message);

    }        $conn->close();

    }

    protected function handleAuthFailure(ConnectionInterface $conn, string $message)            }

    {        }

        $this->sendError($conn, $message);    }

        $conn->close();}
    }
}
