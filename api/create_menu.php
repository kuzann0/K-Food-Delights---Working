<?php
header("Content-Type: application/json");
require_once __DIR__ . "/../database.php"; // adjust if db.php path differs

$response = ["success" => false, "message" => "Unknown error"];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $category    = $_POST['category'] ?? null;
        $item_name   = $_POST['item_name'] ?? null;
        $price       = $_POST['price'] ?? null;
        $availability = $_POST['availability'] ?? "Available";

        if (!$category || !$item_name || !$price) {
            throw new Exception("Missing required fields");
        }

        // Handle file upload (optional)
        $image_path = null;
        if (!empty($_FILES['item_image']['name'])) {
            $uploads_dir = __DIR__ . "/../uploads/menu_items/";
            if (!is_dir($uploads_dir)) {
                mkdir($uploads_dir, 0777, true);
            }

            $filename = time() . "_" . basename($_FILES['item_image']['name']);
            $target_path = $uploads_dir . $filename;

            if (move_uploaded_file($_FILES['item_image']['tmp_name'], $target_path)) {
                $image_path = "uploads/menu_items/" . $filename;
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO menu_items (category_id, name, price, availability, image_path, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $ok = $stmt->execute([$category, $item_name, $price, $availability, $image_path]);

        if ($ok) {
            $newItemId = $pdo->lastInsertId();
            
            // Fetch the newly created item with its category name
            $stmt = $pdo->prepare("
                SELECT m.*, c.name as category_name 
                FROM menu_items m 
                JOIN categories c ON m.category_id = c.id 
                WHERE m.id = ?
            ");
            $stmt->execute([$newItemId]);
            $newItem = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Broadcast the new item to all connected clients
            $ch = curl_init('http://localhost:3000/broadcast');
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                'type' => 'menu_item_created',
                'data' => $newItem
            ]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $result = curl_exec($ch);
            curl_close($ch);
            
            $response = [
                "success" => true, 
                "message" => "Menu item created successfully",
                "item" => $newItem
            ];
        } else {
            throw new Exception("Database insert failed");
        }
    } else {
        throw new Exception("Invalid request method");
    }
} catch (Exception $e) {
    $response["message"] = $e->getMessage();
}

echo json_encode($response);
