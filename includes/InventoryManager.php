<?php
/**
 * Inventory Manager
 * Handles real-time inventory tracking and notifications
 */
class InventoryManager {
    private static $instance = null;
    private $conn;
    private $lowStockThreshold = 10;
    private $criticalStockThreshold = 5;
    
    private function __construct() {
        $this->conn = DatabaseConnectionPool::getInstance()->getConnection();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new InventoryManager();
        }
        return self::$instance;
    }
    
    public function getLowStockItems() {
        try {
            $stmt = $this->conn->prepare("
                SELECT 
                    id,
                    item_name,
                    stock_quantity,
                    reorder_point,
                    CASE 
                        WHEN stock_quantity <= ? THEN 'critical'
                        WHEN stock_quantity <= ? THEN 'warning'
                        ELSE 'normal'
                    END as alert_level
                FROM menu_items 
                WHERE stock_quantity <= reorder_point
                ORDER BY 
                    CASE 
                        WHEN stock_quantity <= ? THEN 1
                        WHEN stock_quantity <= ? THEN 2
                        ELSE 3
                    END,
                    stock_quantity ASC
            ");

            $stmt->bind_param("iiii", 
                $this->criticalStockThreshold,
                $this->lowStockThreshold,
                $this->criticalStockThreshold,
                $this->lowStockThreshold
            );
            
            $stmt->execute();
            $result = $stmt->get_result();
            $lowStockItems = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            
            return $lowStockItems;
        } catch (Exception $e) {
            error_log("Error getting low stock items: " . $e->getMessage());
            throw $e;
        }
    }

    // Add analytics methods as separate class methods below

    public function getInventoryTrends() {
        $stmt = $this->conn->prepare("
            SELECT 
                i.item_id,
                m.item_name,
                DATE(i.timestamp) as date,
                SUM(CASE WHEN i.action_type = 'subtract' THEN i.quantity ELSE 0 END) as usage,
                SUM(CASE WHEN i.action_type = 'add' THEN i.quantity ELSE 0 END) as restocks
            FROM inventory_log i
            JOIN menu_items m ON i.item_id = m.id
            WHERE i.timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY i.item_id, DATE(i.timestamp)
            ORDER BY i.item_id, DATE(i.timestamp)
        ");
        $stmt->execute();
        $result = $stmt->get_result();
        $trends = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $trends;
    }

    public function getPredictedDepletionDates() {
        $stmt = $this->conn->prepare("
            WITH DailyUsage AS (
                SELECT 
                    item_id,
                    AVG(daily_usage) as avg_daily_usage
                FROM (
                    SELECT 
                        item_id,
                        DATE(timestamp) as date,
                        SUM(CASE WHEN action_type = 'subtract' THEN quantity ELSE 0 END) as daily_usage
                    FROM inventory_log
                    WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                    GROUP BY item_id, DATE(timestamp)
                ) as daily
                GROUP BY item_id
            )
            SELECT 
                m.id,
                m.item_name,
                m.stock_quantity,
                COALESCE(d.avg_daily_usage, 0) as avg_daily_usage,
                CASE 
                    WHEN d.avg_daily_usage > 0 
                    THEN m.stock_quantity / d.avg_daily_usage 
                    ELSE 999
                END as days_until_depletion
            FROM menu_items m
            LEFT JOIN DailyUsage d ON m.id = d.item_id
            WHERE m.stock_quantity > 0
        ");
        $stmt->execute();
        $result = $stmt->get_result();
        $depletion = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $depletion;
    }

    public function getHourlyUsagePatterns() {
        $stmt = $this->conn->prepare("
            SELECT 
                i.item_id,
                m.item_name,
                HOUR(i.timestamp) as hour,
                COUNT(*) as frequency,
                AVG(CASE WHEN i.action_type = 'subtract' THEN i.quantity ELSE 0 END) as avg_usage
            FROM inventory_log i
            JOIN menu_items m ON i.item_id = m.id
            WHERE i.timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                AND i.action_type = 'subtract'
            GROUP BY i.item_id, HOUR(i.timestamp)
            ORDER BY i.item_id, HOUR(i.timestamp)
        ");
        $stmt->execute();
        $result = $stmt->get_result();
        $patterns = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $patterns;
    }

    public function getPeakHours() {
        $stmt = $this->conn->prepare("
            SELECT 
                HOUR(timestamp) as hour,
                COUNT(*) as order_count
            FROM inventory_log
            WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                AND action_type = 'subtract'
            GROUP BY HOUR(timestamp)
            ORDER BY order_count DESC
            LIMIT 3
        ");
        $stmt->execute();
        $result = $stmt->get_result();
        $peakHours = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $peakHours;
    }

    private function arraySort($array, $callback) {
        usort($array, $callback);
        return $array;
    }
    
    public function getRestockSuggestions() {
        $predictions = $this->getPredictedDepletionDates();
        $patterns = $this->getHourlyUsagePatterns();
        
        $suggestions = [];
        foreach ($predictions as $item) {
            if ($item['days_until_depletion'] <= 5) {
                $itemPatterns = array_filter($patterns, fn($p) => $p['item_id'] == $item['id']);
                $peakUsageHours = array_slice(
                    $this->arraySort($itemPatterns, fn($a, $b) => $b['avg_usage'] - $a['avg_usage']),
                    0,
                    3
                );
                
                $suggestions[] = [
                    'item_id' => $item['id'],
                    'item_name' => $item['item_name'],
                    'current_stock' => $item['stock_quantity'],
                    'days_remaining' => $item['days_until_depletion'],
                    'suggested_restock' => ceil($item['avg_daily_usage'] * 7), // Week's worth
                    'best_restock_hours' => array_map(fn($p) => $p['hour'], $peakUsageHours)
                ];
            }
        }
        
        return $suggestions;
    }
    
    public function updateStock($itemId, $quantity, $operation = 'subtract') {
        $transactionManager = new TransactionManager($this->conn);
        
        try {
            $transactionManager->beginTransaction("inventory_$itemId");
            
            // Get current stock
            $stmt = $this->conn->prepare("
                SELECT stock_quantity, item_name, reorder_point 
                FROM menu_items 
                WHERE id = ? 
                FOR UPDATE
            ");
            $stmt->bind_param("i", $itemId);
            $stmt->execute();
            $result = $stmt->get_result();
            $item = $result->fetch_assoc();
            $stmt->close();
            
            if (!$item) {
                throw new Exception("Item not found");
            }
            
            // Calculate new quantity
            $newQuantity = $operation === 'add' 
                ? $item['stock_quantity'] + $quantity
                : $item['stock_quantity'] - $quantity;
            
            if ($newQuantity < 0) {
                throw new Exception("Insufficient stock");
            }
            
            // Update stock
            $stmt = $this->conn->prepare("
                UPDATE menu_items 
                SET stock_quantity = ?, 
                    last_updated = NOW() 
                WHERE id = ?
            ");
            $stmt->bind_param("ii", $newQuantity, $itemId);
            $stmt->execute();
            $stmt->close();
            
            $transactionManager->commit();
            
            // Check stock levels and send notifications
            $this->checkStockLevels($itemId, $newQuantity, $item);
            
            return $newQuantity;
        } catch (Exception $e) {
            $transactionManager->rollback();
            throw $e;
        }
    }
    
    private function checkStockLevels($itemId, $currentStock, $item) {
        // Check if stock is below thresholds
        if ($currentStock <= $this->criticalStockThreshold) {
            $this->sendStockAlert($item['item_name'], $currentStock, 'critical');
            $this->createRestockOrder($itemId, $item);
        } elseif ($currentStock <= $this->lowStockThreshold) {
            $this->sendStockAlert($item['item_name'], $currentStock, 'low');
        }
        
        // Check if stock is below reorder point
        if ($currentStock <= $item['reorder_point']) {
            $this->createRestockOrder($itemId, $item);
        }
    }
    
    private function sendStockAlert($itemName, $currentStock, $level) {
        $message = [
            'type' => 'stock_alert',
            'level' => $level,
            'item_name' => $itemName,
            'current_stock' => $currentStock,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        // Insert into notifications table
        $stmt = $this->conn->prepare("
            INSERT INTO notifications (
                type, message, level, created_at, is_read
            ) VALUES (
                'stock_alert',
                ?,
                ?,
                NOW(),
                0
            )
        ");
        
        $messageText = "Stock Alert: $itemName has $currentStock units remaining";
        $stmt->bind_param("ss", $messageText, $level);
        $stmt->execute();
        $stmt->close();
        
        // Send real-time notification if WebSocket server is available
        try {
            $this->sendWebSocketNotification($message);
        } catch (Exception $e) {
            error_log("Failed to send WebSocket notification: " . $e->getMessage());
        }
    }
    
    private function createRestockOrder($itemId, $item) {
        $stmt = $this->conn->prepare("
            INSERT INTO restock_orders (
                item_id,
                quantity_requested,
                status,
                created_at
            ) VALUES (
                ?,
                ?,
                'pending',
                NOW()
            )
            ON DUPLICATE KEY UPDATE
            updated_at = NOW()
        ");
        
        // Calculate restock quantity (restore to max capacity)
        $restockQuantity = $item['reorder_point'] * 2 - $item['stock_quantity'];
        
        $stmt->bind_param("ii", $itemId, $restockQuantity);
        $stmt->execute();
        $stmt->close();
    }
    
    private function sendWebSocketNotification($message) {
        require_once __DIR__ . '/WebSocketClient.php';
        
        try {
            $wsClient = new WebSocketClient('127.0.0.1', 8080, '/ws');
            return $wsClient->send(json_encode($message));
        } catch (Exception $e) {
            error_log("Failed to send WebSocket notification: " . $e->getMessage());
            return false;
        }
    }
    
    public function batchUpdateStock($updates) {
        $transactionManager = new TransactionManager($this->conn);
        
        try {
            $transactionManager->beginTransaction("batch_inventory_update");
            
            foreach ($updates as $update) {
                $this->updateStock(
                    $update['item_id'],
                    $update['quantity'],
                    $update['operation'] ?? 'subtract'
                );
            }
            
            $transactionManager->commit();
        } catch (Exception $e) {
            $transactionManager->rollback();
            throw $e;
        }
    }
    
    public function getStockStatus($itemId = null) {
        if ($itemId) {
            $stmt = $this->conn->prepare("
                SELECT 
                    id,
                    item_name,
                    stock_quantity,
                    reorder_point,
                    last_updated
                FROM menu_items
                WHERE id = ?
            ");
            $stmt->bind_param("i", $itemId);
        } else {
            $stmt = $this->conn->prepare("
                SELECT 
                    id,
                    item_name,
                    stock_quantity,
                    reorder_point,
                    last_updated
                FROM menu_items
                ORDER BY stock_quantity ASC
            ");
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        $items = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        return $items;
    }
}