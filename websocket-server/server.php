<?php
require __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/WebSocketServer.php';
require_once __DIR__ . '/includes/WebSocketMessageHandler.php';
require_once __DIR__ . '/includes/Auth/AuthManager.php';

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;
use React\EventLoop\Loop;
use React\Socket\SecureServer;
use React\Socket\Server as SocketServer;
use KFood\WebSocket\WebSocketServer;

// Load configuration
$config = require __DIR__ . '/config/websocket.php';

try {
    // Create event loop
    $loop = Loop::get();
    
    // Initialize WebSocket server
    $wsServer = new WebSocketServer();
    
    // Create socket
    $socket = new SocketServer(
        $config['server']['host'] . ':' . $config['server']['port'],
        [],
        $loop
    );
    
    // Use SSL/TLS in production
    if ($config['server']['secure']) {
        $sslContext = array(
            'local_cert' => $config['server']['ssl_cert'],
            'local_pk' => $config['server']['ssl_key'],
            'verify_peer' => false
        );
        
        $socket = new SecureServer($socket, $loop, $sslContext);
    }
    
    // Create server
    $server = new IoServer(
        new HttpServer(
            new WsServer($wsServer)
        ),
        $socket,
        $loop
    );
    
    echo "WebSocket Server running at {$config['server']['host']}:{$config['server']['port']}\n";
    
    // Setup periodic tasks
    $loop->addPeriodicTimer(300, function () use ($wsServer) {
        $wsServer->cleanupConnections(); // error
    });
    
    $loop->addPeriodicTimer(60, function () use ($wsServer) {
        $wsServer->broadcastMetrics(); // error
    });
    
    // Run the server
    $loop->run();
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}