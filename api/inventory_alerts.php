<?php
header("Content-Type: application/json");
require_once __DIR__ . "/../includes/database.php";
require_once __DIR__ . "/../includes/InventoryManager.php";

$response = ["success" => false, "message" => "Unknown error"];

try {
    $inventoryManager = new InventoryManager($pdo);
    
    // Get items below threshold
    $lowStockItems = $inventoryManager->getLowStockItems();
    
    if (!empty($lowStockItems)) {
        // Prepare WebSocket message
        $wsMessage = [
            'type' => 'inventory_alert',
            'data' => [
                'alerts' => $lowStockItems,
                'timestamp' => date('Y-m-d H:i:s'),
                'alert_level' => count($lowStockItems) > 5 ? 'critical' : 'warning'
            ]
        ];
        
        // Send to WebSocket server
        $ch = curl_init('http://localhost:8080/broadcast');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($wsMessage));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $result = curl_exec($ch);
        curl_close($ch);
        
        $response = [
            "success" => true,
            "data" => $lowStockItems,
            "message" => "Inventory alerts sent successfully"
        ];
    } else {
        $response = [
            "success" => true,
            "data" => [],
            "message" => "No low stock items found"
        ];
    }
} catch (Exception $e) {
    $response["message"] = $e->getMessage();
}

echo json_encode($response);