<?php
header('Content-Type: application/json');
session_start();

// Check authentication
if (!isset($_SESSION['crew_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Validate input
$data = json_decode(file_get_contents('php://input'), true);
if (!isset($data['orderId']) || !isset($data['status'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

// Validate status
$validStatuses = ['pending', 'processing', 'ready', 'completed', 'cancelled'];
if (!in_array($data['status'], $validStatuses)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid status']);
    exit;
}

try {
    $db = new PDO("mysql:host=localhost;dbname=k_food_delights_db", "root", "");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Update order status
    $query = "UPDATE orders SET 
              status = :status,
              updated_at = NOW(),
              updated_by = :crew_id
              WHERE id = :order_id";
    
    $stmt = $db->prepare($query);
    $stmt->execute([
        ':status' => $data['status'],
        ':crew_id' => $_SESSION['crew_id'],
        ':order_id' => $data['orderId']
    ]);

    if ($stmt->rowCount() === 0) {
        throw new Exception('Order not found');
    }

    // Get customer ID for the order
    $query = "SELECT customer_id FROM orders WHERE id = :order_id";
    $stmt = $db->prepare($query);
    $stmt->execute([':order_id' => $data['orderId']]);
    $customerId = $stmt->fetchColumn();

    // Connect to WebSocket server to notify customer
    $client = new WebSocket\Client("ws://localhost:8080");
    $client->send(json_encode([
        'type' => 'status_update',
        'orderId' => $data['orderId'],
        'status' => $data['status'],
        'customerId' => $customerId
    ]));
    $client->close();

    echo json_encode([
        'success' => true,
        'message' => 'Order status updated successfully',
        'orderId' => $data['orderId'],
        'status' => $data['status']
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error',
        'debug' => $e->getMessage()
    ]);
}