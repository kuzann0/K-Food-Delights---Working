<?php
header("Content-Type: application/json");
require_once __DIR__ . "/../db.php";

$response = ["success" => false, "items" => []];

try {
    $stmt = $pdo->query("
        SELECT m.id, m.name, m.price, m.availability, m.image_path, c.name AS category
        FROM menu_items m
        LEFT JOIN categories c ON m.category_id = c.id
        ORDER BY m.created_at DESC
    ");
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response = ["success" => true, "items" => $items];
} catch (Exception $e) {
    $response["message"] = $e->getMessage();
}

echo json_encode($response);
