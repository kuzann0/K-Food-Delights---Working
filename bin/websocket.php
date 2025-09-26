<?php
require __DIR__ . '/../vendor/autoload.php';

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;
use React\EventLoop\Loop;
use React\Socket\SecureServer;
use React\Socket\Server as SocketServer;
use KFoodDelights\WebSocket\WebSocketServer;
use Monolog\Logger;
use Monolog\Handler\RotatingFileHandler;

// Load configuration
$config = require __DIR__ . '/../config/websocket.php';

try {
    // Set up logging
    $logger = new Logger('websocket');
    $logger->pushHandler(new RotatingFileHandler(
        __DIR__ . '/../logs/websocket.log',
        7,  // Keep 7 days of logs
        Logger::DEBUG
    ));

    // Create event loop
    $loop = Loop::get();
    
    // Initialize WebSocket server
    $wsServer = new WebSocketServer($logger);
    
    // Create socket server
    $socket = new SocketServer(
        $config['server']['host'] . ':' . $config['server']['port'],
        [],
        $loop
    );
    
    // Configure SSL if enabled
    if ($config['server']['secure'] && $config['server']['ssl_cert']) {
        $socket = new SecureServer($socket, $loop, [
            'local_cert' => $config['server']['ssl_cert'],
            'local_pk' => $config['server']['ssl_key'],
            'verify_peer' => false
        ]);
        $logger->info('SSL encryption enabled');
    }
    
    // Create server
    $server = IoServer::factory(
        new HttpServer(
            new WsServer($wsServer)
        ),
        $socket,
        $loop
    );
    
    // Log server start
    $scheme = $config['server']['secure'] ? 'wss' : 'ws';
    $logger->info(sprintf(
        'WebSocket server running at %s://%s:%s',
        $scheme,
        $config['server']['host'],
        $config['server']['port']
    ));
    
    echo sprintf(
        "WebSocket server running at %s://%s:%s\n",
        $scheme,
        $config['server']['host'],
        $config['server']['port']
    );
    
    // Run the server
    $server->run();
    
} catch (Exception $e) {
    $logger->error('Server error: ' . $e->getMessage());
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}