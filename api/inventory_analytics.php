<?php
header("Content-Type: application/json");
require_once __DIR__ . "/../includes/database.php";
require_once __DIR__ . "/../includes/InventoryManager.php";

$response = ["success" => false, "message" => "Unknown error"];

try {
    $inventoryManager = new InventoryManager($pdo);
    $action = $_GET['action'] ?? 'trends';

    switch ($action) {
        case 'trends':
            // Get usage trends for the last 7 days
            $trends = $inventoryManager->getInventoryTrends();
            
            // Calculate predicted depletion dates
            $predictions = $inventoryManager->getPredictedDepletionDates();
            
            $response = [
                "success" => true,
                "data" => [
                    "trends" => $trends,
                    "predictions" => $predictions,
                    "summary" => [
                        "critical_items" => count(array_filter($predictions, fn($i) => $i['days_until_depletion'] <= 2)),
                        "warning_items" => count(array_filter($predictions, fn($i) => $i['days_until_depletion'] <= 5))
                    ]
                ]
            ];
            break;

        case 'usage':
            // Get hourly usage patterns
            $usage = $inventoryManager->getHourlyUsagePatterns();
            $response = [
                "success" => true,
                "data" => [
                    "usage_patterns" => $usage,
                    "peak_hours" => $inventoryManager->getPeakHours()
                ]
            ];
            break;

        case 'suggestions':
            // Get restock suggestions based on historical data
            $suggestions = $inventoryManager->getRestockSuggestions();
            $response = [
                "success" => true,
                "data" => [
                    "restock_suggestions" => $suggestions
                ]
            ];
            break;
    }
} catch (Exception $e) {
    $response["message"] = $e->getMessage();
}

echo json_encode($response);