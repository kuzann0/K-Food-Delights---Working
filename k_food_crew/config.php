<?php
/**
 * Main configuration file for K-Food Crew Module
 */

// Define base paths
define('BASE_PATH', __DIR__ . '/..');
define('MODULE_PATH', __DIR__);

// Include core configuration
require_once BASE_PATH . '/config/database.php';

// Session security configuration
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 1);
session_name('kfood_crew');
session_set_cookie_params([
    'lifetime' => 3600,
    'path' => '/',
    'domain' => '',
    'secure' => true,
    'httponly' => true
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Module-specific configuration
define('MODULE_NAME', 'K-Food Crew');
define('BASE_URL', '/capstone/k_food_crew');
define('UPLOAD_PATH', MODULE_PATH . '/uploads');

// WebSocket Configuration
define('WS_HOST', 'localhost');
define('WS_PORT', '8080');
define('WS_PATH', '/ws');

// Database configuration is loaded from /config/database.php

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Timezone
date_default_timezone_set('Asia/Manila');

// Load environment-specific configuration
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}