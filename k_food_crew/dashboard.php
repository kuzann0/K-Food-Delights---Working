<?php
define('BASE_PATH', __DIR__ . '/..');
require_once BASE_PATH . '/bootstrap.php';

use KFoodDelights\Auth\AuthManager;

// Verify crew member authentication
$auth = AuthManager::getInstance();
if (!$auth->isAuthenticated() || !$auth->hasRole('crew')) {
    header('Location: /capstone/k_food_customer/login.php');
    exit();
}

$pageTitle = "Crew Dashboard";
$currentModule = "dashboard";

// Include header
include '../includes/header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>K-Food Crew Dashboard</title>
    <link rel="stylesheet" href="css/styles.css">
</head>
<body>
    <div class="dashboard-container">
        <h1>K-Food Crew Dashboard</h1>
        <div id="orders-section">
            <h2>Current Orders</h2>
            <div id="current-orders"></div>
        </div>
    </div>

    <!-- WebSocket Configuration -->
    <script>
        const WS_CONFIG = {
            host: '127.0.0.1',
            port: 8080,
            endpoint: '/ws',
            protocol: 'ws'
        };
    </script>
    
    <!-- Scripts -->
    <script src="js/websocket-client.js"></script>
    <script src="js/dashboard.js"></script>
</body>
</html>