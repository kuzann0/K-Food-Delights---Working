<?php
header('Content-Type: application/json');
session_start();

// Check authentication
if (!isset($_SESSION['crew_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    $db = new PDO("mysql:host=localhost;dbname=k_food_delights_db", "root", "");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Get all orders with their items
    $query = "SELECT o.*, 
              c.name as customer_name, 
              c.phone as customer_phone,
              c.address as delivery_address,
              i.name as item_name,
              oi.quantity,
              oi.price,
              oi.subtotal
              FROM orders o
              LEFT JOIN customers c ON o.customer_id = c.id
              LEFT JOIN order_items oi ON o.id = oi.order_id
              LEFT JOIN items i ON oi.item_id = i.id
              WHERE o.status IN ('pending', 'processing')
              ORDER BY o.created_at DESC";
    
    $stmt = $db->prepare($query);
    $stmt->execute();
    
    $orders = [];
    $currentOrderId = null;
    $currentOrder = null;
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ($currentOrderId !== $row['id']) {
            // Save previous order if exists
            if ($currentOrder) {
                $orders[] = $currentOrder;
            }
            
            // Start new order
            $currentOrderId = $row['id'];
            $currentOrder = [
                'id' => $row['id'],
                'customer_name' => $row['customer_name'],
                'customer_phone' => $row['customer_phone'],
                'delivery_address' => $row['delivery_address'],
                'status' => $row['status'],
                'created_at' => $row['created_at'],
                'items' => [],
                'total' => 0
            ];
        }
        
        // Add item to current order
        if ($row['item_name']) {
            $item = [
                'name' => $row['item_name'],
                'quantity' => $row['quantity'],
                'price' => $row['price'],
                'subtotal' => $row['subtotal']
            ];
            $currentOrder['items'][] = $item;
            $currentOrder['total'] += $row['subtotal'];
        }
    }
    
    // Don't forget to add the last order
    if ($currentOrder) {
        $orders[] = $currentOrder;
    }
    
    echo json_encode([
        'success' => true,
        'orders' => $orders
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error',
        'debug' => $e->getMessage()
    ]);
}