<?php
namespace KFoodDelights\Core\Order;

use KFoodDelights\Core\Database\DatabaseManager;
use Exception;

class OrderManager
{
    private $db;

    public function __construct()
    {
        $this->db = DatabaseManager::getInstance()->getConnection();
    }

    public function createOrder($userId, $items, $totalAmount)
    {
        try {
            $this->db->beginTransaction();

            // Create order record
            $stmt = $this->db->prepare("
                INSERT INTO orders (user_id, total_amount, status, created_at)
                VALUES (?, ?, 'pending', NOW())
            ");
            $stmt->execute([$userId, $totalAmount]);
            $orderId = $this->db->lastInsertId();

            // Create order items
            $stmt = $this->db->prepare("
                INSERT INTO order_items (order_id, menu_item_id, quantity, price)
                VALUES (?, ?, ?, ?)
            ");

            foreach ($items as $item) {
                $stmt->execute([
                    $orderId,
                    $item['menu_item_id'],
                    $item['quantity'],
                    $item['price']
                ]);
            }

            $this->db->commit();
            return $orderId;

        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function updateOrder($orderId, $status, $userId)
    {
        $validStatuses = ['pending', 'preparing', 'ready', 'delivered', 'cancelled'];
        
        if (!in_array($status, $validStatuses)) {
            throw new Exception('Invalid order status');
        }

        $stmt = $this->db->prepare("
            UPDATE orders
            SET status = ?, updated_at = NOW(), updated_by = ?
            WHERE id = ?
        ");

        if (!$stmt->execute([$status, $userId, $orderId])) {
            throw new Exception('Failed to update order status');
        }

        return true;
    }

    public function getOrder($orderId)
    {
        $stmt = $this->db->prepare("
            SELECT o.*, u.name as customer_name
            FROM orders o
            JOIN users u ON o.user_id = u.id
            WHERE o.id = ?
        ");
        $stmt->execute([$orderId]);
        
        $order = $stmt->fetch();
        
        if (!$order) {
            return null;
        }

        // Get order items
        $stmt = $this->db->prepare("
            SELECT oi.*, mi.name as item_name
            FROM order_items oi
            JOIN menu_items mi ON oi.menu_item_id = mi.id
            WHERE oi.order_id = ?
        ");
        $stmt->execute([$orderId]);
        $order['items'] = $stmt->fetchAll();

        return $order;
    }

    public function getPendingOrders()
    {
        $stmt = $this->db->prepare("
            SELECT o.*, u.name as customer_name
            FROM orders o
            JOIN users u ON o.user_id = u.id
            WHERE o.status IN ('pending', 'preparing')
            ORDER BY o.created_at ASC
        ");
        $stmt->execute();
        
        $orders = $stmt->fetchAll();

        // Get items for each order
        $stmt = $this->db->prepare("
            SELECT oi.*, mi.name as item_name
            FROM order_items oi
            JOIN menu_items mi ON oi.menu_item_id = mi.id
            WHERE oi.order_id = ?
        ");

        foreach ($orders as &$order) {
            $stmt->execute([$order['id']]);
            $order['items'] = $stmt->fetchAll();
        }

        return $orders;
    }

    public function getUserOrders($userId)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM orders
            WHERE user_id = ?
            ORDER BY created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function cancelOrder($orderId, $userId)
    {
        $order = $this->getOrder($orderId);
        
        if (!$order) {
            throw new Exception('Order not found');
        }
        
        if ($order['status'] !== 'pending') {
            throw new Exception('Only pending orders can be cancelled');
        }
        
        if ($order['user_id'] !== $userId) {
            throw new Exception('Unauthorized to cancel this order');
        }

        return $this->updateOrder($orderId, 'cancelled', $userId);
    }

    public function getOrderStats($startDate = null, $endDate = null)
    {
        $params = [];
        $dateCondition = "";
        
        if ($startDate && $endDate) {
            $dateCondition = "WHERE created_at BETWEEN ? AND ?";
            $params = [$startDate, $endDate];
        }

        $query = "
            SELECT 
                COUNT(*) as total_orders,
                SUM(total_amount) as total_revenue,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_orders,
                AVG(CASE WHEN status = 'delivered' THEN total_amount END) as avg_order_value
            FROM orders
            $dateCondition
        ";

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetch();
    }
}