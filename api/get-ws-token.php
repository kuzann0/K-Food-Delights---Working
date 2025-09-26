<?php
require_once '../includes/SessionManager.php';
require_once '../includes/AuthManager.php';

// Initialize session
$session = SessionManager::getInstance();
$session->startSession();

// Check if user is authenticated
if (!$session->validateSession()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized'
    ]);
    exit;
}

try {
    // Generate WebSocket token
    $authManager = new KFood\Auth\AuthManager();
    $token = $authManager->generateWSToken($_SESSION['user_id']);
    
    echo json_encode([
        'success' => true,
        'token' => $token
    ]);
} catch (Exception $e) {
    error_log("WebSocket token generation failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to generate WebSocket token'
    ]);
}