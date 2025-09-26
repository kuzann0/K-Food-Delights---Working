<?php
return [
    'app' => [
        'name' => 'K-Food Delights',
        'environment' => 'development',
        'debug' => true,
        'timezone' => 'Asia/Manila'
    ],
    'paths' => [
        'base' => __DIR__ . '/..',
        'public' => __DIR__ . '/../public',
        'uploads' => __DIR__ . '/../public/uploads'
    ],
    'session' => [
        'lifetime' => 3600,
        'secure' => true,
        'httponly' => true
    ],
    'websocket' => [
        'host' => 'localhost',
        'port' => 8080,
        'path' => '/ws'
    ]
];