<?php
namespace KFoodDelights\WebSocket\Server;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;
use React\EventLoop\Loop;
use React\Socket\SecureServer;
use React\Socket\Server as SocketServer;
use KFoodDelights\WebSocket\Server\WebSocketServer;
use KFoodDelights\Core\Config;
use Monolog\Logger;
use Monolog\Handler\RotatingFileHandler;
use Exception;

try {
    // Initialize logger
    $logger = new Logger('websocket');
    $logger->pushHandler(new RotatingFileHandler(
        dirname(__DIR__, 2) . '/logs/websocket/server.log',
        10,
        Logger::DEBUG
    ));

    // Load configuration
    $config = require dirname(__DIR__, 2) . '/config/websocket.php';

    // Create event loop
    $loop = Loop::get();
    
    // Initialize WebSocket server
    $wsServer = new WebSocketServer($logger);
    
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
        $logger->info('SSL encryption enabled for WebSocket server');
    }
    
    // Create server
    $server = new IoServer(
        new HttpServer(
            new WsServer($wsServer)
        ),
        $socket,
        $loop
    );
    
    $logger->info("WebSocket Server running at {$config['server']['host']}:{$config['server']['port']}");
    echo "WebSocket Server running at {$config['server']['host']}:{$config['server']['port']}\n";
    
    // Setup periodic tasks
    $loop->addPeriodicTimer(300, function () use ($wsServer, $logger) {
        $logger->debug('Running periodic cleanup');
        $wsServer->cleanupConnections();
    });
    
    $loop->addPeriodicTimer(60, function () use ($wsServer, $logger) {
        $logger->debug('Broadcasting metrics');
        $wsServer->broadcastMetrics();
    });
    
    // Run the server
    $loop->run();
    
} catch (Exception $e) {
    $logger->error("Server error: " . $e->getMessage(), [
        'trace' => $e->getTraceAsString()
    ]);
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}