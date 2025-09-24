<?php
/**
 * WebSocket Server Configuration
 */
return [
    'server' => [
        'host' => '0.0.0.0',  // Listen on all interfaces
        'port' => 8080,       // WebSocket port
        'secure' => getenv('APP_ENV') === 'production',  // Auto-detect environment
        'endpoint' => '/ws',  // WebSocket endpoint
        'enabled' => true,    // Enable/disable WebSocket server
        'protocol' => getenv('APP_ENV') === 'production' ? 'wss' : 'ws'
    ],
    'client' => [
        'reconnectAttempts' => 3,          // Number of reconnection attempts
        'reconnectInterval' => 5000,        // Milliseconds between reconnection attempts
        'heartbeatInterval' => 30000,       // Milliseconds between heartbeats
        'connectionTimeout' => 5000         // Connection timeout in milliseconds
    ],
    'security' => [
        'tokenExpiry' => 3600,             // Token expiry in seconds
        'allowedOrigins' => [              // CORS allowed origins
            'http://localhost',
            'http://localhost:80',
            'http://127.0.0.1',
            'http://127.0.0.1:80'
        ],
        'maxConnections' => 1000,          // Maximum concurrent connections
        'rateLimiting' => [
            'enabled' => true,
            'maxRequests' => 100,          // Max requests per window
            'window' => 60                  // Time window in seconds
        ]
    ],
    'polling' => [
        'enabled' => true,                 // Enable fallback polling
        'fallbackDelay' => 5000,          // Polling fallback delay
        'maxAttempts' => 3                // Maximum polling attempts
    ],
    'logging' => [
        'file' => __DIR__ . '/../logs/websocket.log',
        'level' => 'debug',               // Logging level
        'maxFiles' => 7,                  // Number of days to keep logs
        'format' => '[%datetime%] %channel%.%level_name%: %message%'
    ]
];