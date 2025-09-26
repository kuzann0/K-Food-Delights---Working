<?php
require __DIR__ . '/../vendor/autoload.php';

use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;
use KFood\WebSocket\WebSocketServer;
use React\EventLoop\Loop;
use React\Socket\SecureServer;
use React\Socket\Server;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use KFood\Database\DatabaseManager;
use KFood\Auth\TokenValidator;

// Load configuration
$config = require __DIR__ . '/../config/websocket.php';

// Initialize database
DatabaseManager::getInstance();

// Create Token Validator
$tokenValidator = new TokenValidator();

try {
    // Initialize logger
    $logger = new Logger('websocket');
    $logger->pushHandler(new StreamHandler(
        __DIR__ . '/../logs/websocket.log',
        Logger::DEBUG
    ));

    // Create WebSocket handler instance
    $webSocket = new WebSocketServer($logger, $tokenValidator);

    // Create event loop
    $loop = Loop::get();

    // Create socket server
    $socket = new Server(
        "{$config['server']['host']}:{$config['server']['port']}", 
        $loop
    );

    // If SSL is enabled, wrap socket in SecureServer
    if ($config['server']['secure'] && 
        file_exists($config['server']['cert_file']) && 
        file_exists($config['server']['key_file'])) {
        $socket = new SecureServer($socket, $loop, [
            'local_cert' => $config['server']['cert_file'],
            'local_pk' => $config['server']['key_file'],
            'verify_peer' => false
        ]);
        $logger->info('SSL enabled for WebSocket server');
    }

    // Create server stack
    $server = new IoServer(
        new HttpServer(
            new WsServer($webSocket)
        ),
        $socket,
        $loop
    );

    // Log server start
    $logger->info("WebSocket server started on {$config['server']['host']}:{$config['server']['port']}");
    echo "WebSocket server started on {$config['server']['host']}:{$config['server']['port']}\n";

    // Register cleanup on shutdown
    register_shutdown_function(function() use ($webSocket, $logger) {
        try {
            $webSocket->cleanupAll();
            $logger->info("WebSocket server shutdown gracefully");
            echo "WebSocket server shutdown gracefully\n";
        } catch (\Exception $e) {
            $logger->error("Error during shutdown: " . $e->getMessage());
            echo "Error during shutdown: " . $e->getMessage() . "\n";
        }
    });

    // Register signal handlers for graceful shutdown
    if (extension_loaded('pcntl')) {
        pcntl_signal(SIGTERM, function($signo) use ($webSocket, $logger) {
            $logger->info("Received shutdown signal");
            echo "Received shutdown signal\n";
            $webSocket->cleanupAll();
            exit;
        });
    }

    // Run server
    $server->run();

} catch (\Exception $e) {
    $logger->error("Error starting WebSocket server: " . $e->getMessage());
    echo "Error starting WebSocket server: " . $e->getMessage() . "\n";
    exit(1);
}