<?php
require_once '../includes/DatabaseManager.php';
require_once '../includes/SessionManager.php';
require_once '../includes/OrderManager.php';
require_once '../includes/WebSocketService.php';

// Initialize session and check authentication
$session = SessionManager::getInstance();
$session->startSession();

if (!$session->validateSession()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Validate CSRF token
if (!isset($_SERVER['HTTP_X_CSRF_TOKEN']) || $_SERVER['HTTP_X_CSRF_TOKEN'] !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit();
}

// Get the POST data
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request data']);
    exit();
}

try {
    // Initialize order manager
    $orderManager = new OrderManager();
    
    // Create the order
    $orderId = $orderManager->createOrder([
        'user_id' => $_SESSION['user_id'],
        'items' => $data['items'],
        'total' => $data['total'],
        'delivery_fee' => $data['deliveryFee'],
        'payment_method' => $data['paymentMethod'],
        'special_instructions' => $data['specialInstructions']
    ]);
    
    if (!$orderId) {
        throw new Exception('Failed to create order');
    }
    
    // Send WebSocket notification
    $wsService = WebSocketService::getInstance();
    $wsService->sendNotification([
        'type' => 'new_order',
        'order_id' => $orderId,
        'user_id' => $_SESSION['user_id'],
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
    // Return success response
    echo json_encode([
        'success' => true,
        'order_id' => $orderId,
        'message' => 'Order placed successfully'
    ]);
    
} catch (Exception $e) {
    error_log("Order placement error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to place order: ' . $e->getMessage()
    ]);
}