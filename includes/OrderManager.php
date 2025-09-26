<?php
class OrderManager {
    private $db;
    private static $instance = null;
    
    private function __construct() {
        $this->db = DatabaseManager::getInstance()->getConnection();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new OrderManager();
        }
        return self::$instance;
    }
    
    public function createOrder($orderData) {
        try {
            $this->db->beginTransaction();
            
            // Create order record
            $stmt = $this->db->prepare("
                INSERT INTO orders (
                    user_id, 
                    total_amount,
                    delivery_fee,
                    payment_method,
                    special_instructions,
                    status,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, 'pending', NOW())
            ");
            
            $stmt->execute([
                $orderData['user_id'],
                $orderData['total'],
                $orderData['delivery_fee'],
                $orderData['payment_method'],
                $orderData['special_instructions']
            ]);
            
            $orderId = $this->db->lastInsertId();
            
            // Insert order items
            $itemStmt = $this->db->prepare("
                INSERT INTO order_items (
                    order_id,
                    product_id,
                    quantity,
                    unit_price
                ) VALUES (?, ?, ?, ?)
            ");
            
            foreach ($orderData['items'] as $item) {
                $itemStmt->execute([
                    $orderId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['price']
                ]);
                
                // Update inventory
                $this->updateInventory($item['product_id'], $item['quantity']);
            }
            
            // Create order tracking record
            $trackingStmt = $this->db->prepare("
                INSERT INTO order_tracking (
                    order_id,
                    status,
                    timestamp,
                    notes
                ) VALUES (?, 'pending', NOW(), 'Order placed')
            ");
            
            $trackingStmt->execute([$orderId]);
            
            $this->db->commit();
            return $orderId;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    private function updateInventory($productId, $quantity) {
        $stmt = $this->db->prepare("
            UPDATE products 
            SET stock_quantity = stock_quantity - ? 
            WHERE id = ? AND stock_quantity >= ?
        ");
        
        $result = $stmt->execute([$quantity, $productId, $quantity]);
        
        if (!$result || $stmt->rowCount() === 0) {
            throw new Exception("Insufficient stock for product ID: $productId");
        }
    }
    
    public function getOrder($orderId) {
        $stmt = $this->db->prepare("
            SELECT o.*, 
                   u.username,
                   u.email,
                   u.phone,
                   ot.status as tracking_status,
                   ot.timestamp as status_timestamp,
                   ot.notes as status_notes
            FROM orders o
            JOIN users u ON o.user_id = u.id
            LEFT JOIN order_tracking ot ON o.id = ot.order_id
            WHERE o.id = ?
            ORDER BY ot.timestamp DESC
            LIMIT 1
        ");
        
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            // Get order items
            $itemStmt = $this->db->prepare("
                SELECT oi.*, p.name, p.image_url
                FROM order_items oi
                JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id = ?
            ");
            
            $itemStmt->execute([$orderId]);
            $order['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        return $order;
    }
    
    public function updateOrderStatus($orderId, $status, $notes = '') {
        try {
            $this->db->beginTransaction();
            
            // Update order status
            $orderStmt = $this->db->prepare("
                UPDATE orders 
                SET status = ? 
                WHERE id = ?
            ");
            
            $orderStmt->execute([$status, $orderId]);
            
            // Add tracking record
            $trackingStmt = $this->db->prepare("
                INSERT INTO order_tracking (
                    order_id,
                    status,
                    timestamp,
                    notes
                ) VALUES (?, ?, NOW(), ?)
            ");
            
            $trackingStmt->execute([$orderId, $status, $notes]);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}