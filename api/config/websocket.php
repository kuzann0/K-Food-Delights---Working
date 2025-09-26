<?php
// api/config/websocket.php

return [
    'server' => [
        'host' => '127.0.0.1',
        'port' => 8080,
        'secure' => false,
        'endpoint' => '/ws'
    ],
    'client' => [
        'reconnectAttempts' => 5,
        'reconnectInterval' => 2000,
        'heartbeatInterval' => 30000
    ],
    'security' => [
        'tokenExpiry' => 3600, // 1 hour
        'allowedOrigins' => [
            'http://localhost',
            'http://127.0.0.1'
        ]
    ],
    'polling' => [
        'enabled' => true,
        'fallbackDelay' => 5000,
        'maxAttempts' => 3
    ]
];