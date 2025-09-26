<?php
return [
    'jwt' => [
        'secret' => 'your-secret-key-here-change-in-production', // Change this in production!
        'expiry' => 3600, // 1 hour
        'algorithm' => 'HS256'
    ],
    'login' => [
        'max_attempts' => 5,
        'timeout' => 900 // 15 minutes
    ],
    'session' => [
        'timeout' => 7200, // 2 hours
        'refresh_threshold' => 1800 // 30 minutes
    ]
];