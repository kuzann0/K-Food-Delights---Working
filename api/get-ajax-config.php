<?php
/**
 * API endpoint for retrieving client-side AJAX and WebSocket configuration
 * Requires user authentication
 */

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: same-origin');

// include AuthManager from project root
require_once __DIR__ . '/../AuthManager.php';

use KFood\Auth\AuthManager;

// setup database connection
$dsn = "mysql:host=localhost;dbname=k_food_delights;charset=utf8mb4";
$username = "dbuser";
$password = "dbpass";

$db = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

// instantiate with DB connection
$auth = new AuthManager($db);

// verify authentication using session
if (!$auth->verifySession()) {
    http_response_code(401);
    echo json_encode([
        'error' => 'Unauthorized',
        'message' => 'Authentication required'
    ]);
    exit;
}

// Load configuration with error handling
try {
    $configPath = __DIR__ . '/config/websocket.php';
    if (!file_exists($configPath)) {
        throw new RuntimeException('Configuration file not found');
    }
    $config = require $configPath;

    // Get user role from session
    $userRole = $_SESSION['role'] ?? 'customer';

    // Generate module-specific endpoints based on user role
    $endpoints = [
        'orders' => '/api/orders.php',
        'status' => '/api/order-status.php',
        'metrics' => '/api/system-metrics.php'
    ];

    // Add role-specific endpoints
    switch ($userRole) {
        case 'admin':
            $endpoints['analytics'] = '/api/admin/analytics.php';
            $endpoints['users'] = '/api/admin/users.php';
            break;
        case 'crew':
            $endpoints['kitchen'] = '/api/crew/kitchen.php';
            break;
    }

    // Role-specific polling intervals with validation
    $pollingIntervals = [
        'customer' => 10000, // 10 seconds
        'crew' => 5000,     // 5 seconds
        'admin' => 3000     // 3 seconds
    ];

    // Ensure valid polling interval
    $pollingInterval = $pollingIntervals[$userRole] ?? 5000;
    if ($pollingInterval < 1000 || $pollingInterval > 30000) {
        $pollingInterval = 5000; // Fallback to safe default
    }

    // Generate WebSocket token
    $wsToken = $auth->generateWebSocketToken();
    $wsExpiry = $_SESSION['ws_token_expiry'] ?? (time() + 1800); // fallback 30m

    // Compile client configuration with security measures
    $clientConfig = [
        'endpoints' => $endpoints,
        'polling' => [
            'enabled' => $config['polling']['enabled'] ?? true,
            'interval' => $pollingInterval,
            'fallbackDelay' => max(1000, min(30000, $config['polling']['fallbackDelay'] ?? 5000)),
            'maxAttempts' => max(1, min(10, $config['polling']['maxAttempts'] ?? 3))
        ],
        'websocket' => [
            'enabled' => $config['server']['enabled'] ?? true,
            'host' => filter_var($config['server']['host'], FILTER_VALIDATE_DOMAIN) ? 
                     $config['server']['host'] : 'localhost',
            'port' => filter_var($config['server']['port'], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1024, 'max_range' => 65535]
            ]) ? $config['server']['port'] : 8080,
            'secure' => $config['server']['secure'] ?? false,
            'endpoint' => filter_var($config['server']['endpoint'], FILTER_SANITIZE_URL) ?? '/ws',
            'reconnectAttempts' => max(1, min(10, $config['client']['reconnectAttempts'] ?? 3)),
            'reconnectInterval' => max(1000, min(30000, $config['client']['reconnectInterval'] ?? 5000)),
            'heartbeatInterval' => max(5000, min(60000, $config['client']['heartbeatInterval'] ?? 30000))
        ],
        'auth' => [
            'token' => $wsToken,
            'expiry' => $wsExpiry
        ],
        'version' => '1.0'
    ];

    // Return JSON response with error handling
    try {
        $json = json_encode($clientConfig, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        echo $json;
    } catch (JsonException $e) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Internal Server Error',
            'message' => 'Failed to generate configuration'
        ]);
        error_log("JSON encoding error in get-ajax-config.php: " . $e->getMessage());
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal Server Error',
        'message' => 'Configuration error'
    ]);
    error_log("Error in get-ajax-config.php: " . $e->getMessage());
}
