<?php
return [
    // Rate limiting configuration
    'rateLimit' => 60, // requests per minute
    'rateWindowSeconds' => 60,

    // Polling intervals (milliseconds)
    'pollingIntervals' => [
        'orderStatus' => 5000,    // 5 seconds
        'kitchenStatus' => 3000,  // 3 seconds
        'systemMetrics' => 30000  // 30 seconds
    ],

    // Endpoint configurations
    'endpoints' => [
        'orderStatus' => [
            'handler' => 'handleOrderStatus',
            'method' => 'GET',
            'validation' => [
                'orderId' => ['required' => true]
            ],
            'rateLimit' => 12 // per minute
        ],
        'orderUpdate' => [
            'handler' => 'handleOrderUpdate',
            'method' => 'POST',
            'validation' => [
                'orderId' => ['required' => true],
                'status' => ['required' => true]
            ],
            'rateLimit' => 30 // per minute
        ],
        'kitchenStatus' => [
            'handler' => 'handleKitchenStatus',
            'method' => 'GET',
            'rateLimit' => 20 // per minute
        ]
    ],

    // Error handling configuration
    'errorHandling' => [
        'logErrors' => true,
        'displayErrors' => false,
        'errorLogPath' => __DIR__ . '/../logs/ajax_errors.log'
    ],

    // Cache configuration
    'cache' => [
        'enabled' => true,
        'duration' => 300, // 5 minutes
        'prefix' => 'kfood_ajax_'
    ]
];