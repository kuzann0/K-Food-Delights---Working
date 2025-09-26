<?php
namespace KFoodDelights\Core\Inventory;

use KFoodDelights\Core\Database\DatabaseManager;
use Exception;

class InventoryManager
{
    private $db;

    public function __construct()
    {
        $this->db = DatabaseManager::getInstance()->getConnection();
    }

    public function updateStock($itemId, $quantity, $userId)
    {
        try {
            $this->db->beginTransaction();

            // Get current stock
            $stmt = $this->db->prepare("
                SELECT current_stock, minimum_stock
                FROM inventory_items
                WHERE id = ?
                FOR UPDATE
            ");
            $stmt->execute([$itemId]);
            $item = $stmt->fetch();

            if (!$item) {
                throw new Exception('Inventory item not found');
            }

            // Update stock
            $stmt = $this->db->prepare("
                UPDATE inventory_items
                SET 
                    current_stock = ?,
                    last_updated = NOW(),
                    updated_by = ?
                WHERE id = ?
            ");

            $stmt->execute([$quantity, $userId, $itemId]);

            // Record stock movement
            $stmt = $this->db->prepare("
                INSERT INTO inventory_movements
                (item_id, quantity_change, new_quantity, movement_type, created_by)
                VALUES (?, ?, ?, ?, ?)
            ");

            $quantityChange = $quantity - $item['current_stock'];
            $movementType = $quantityChange > 0 ? 'restock' : 'reduction';

            $stmt->execute([
                $itemId,
                $quantityChange,
                $quantity,
                $movementType,
                $userId
            ]);

            // Check if we need to create an alert
            if ($quantity <= $item['minimum_stock']) {
                $this->createLowStockAlert($itemId, $quantity, $item['minimum_stock']);
            }

            $this->db->commit();
            return true;

        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private function createLowStockAlert($itemId, $currentStock, $minimumStock)
    {
        $stmt = $this->db->prepare("
            INSERT INTO inventory_alerts
            (item_id, alert_type, message, created_at)
            VALUES (?, 'low_stock', ?, NOW())
            ON DUPLICATE KEY UPDATE
            message = ?, updated_at = NOW()
        ");

        $message = "Low stock alert: Current stock ($currentStock) is below minimum level ($minimumStock)";
        $stmt->execute([$itemId, $message, $message]);
    }

    public function getLowStockAlerts()
    {
        $stmt = $this->db->prepare("
            SELECT 
                ia.*,
                ii.name as item_name,
                ii.current_stock,
                ii.minimum_stock
            FROM inventory_alerts ia
            JOIN inventory_items ii ON ia.item_id = ii.id
            WHERE ia.resolved_at IS NULL
            ORDER BY ia.created_at DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function resolveAlert($alertId, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE inventory_alerts
            SET 
                resolved_at = NOW(),
                resolved_by = ?,
                status = 'resolved'
            WHERE id = ?
        ");
        return $stmt->execute([$userId, $alertId]);
    }

    public function getStockLevels()
    {
        $stmt = $this->db->prepare("
            SELECT 
                id,
                name,
                current_stock,
                minimum_stock,
                last_updated
            FROM inventory_items
            ORDER BY name
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getStockMovements($itemId = null, $startDate = null, $endDate = null)
    {
        $params = [];
        $conditions = [];
        
        if ($itemId) {
            $conditions[] = "item_id = ?";
            $params[] = $itemId;
        }
        
        if ($startDate && $endDate) {
            $conditions[] = "created_at BETWEEN ? AND ?";
            $params[] = $startDate;
            $params[] = $endDate;
        }

        $whereClause = count($conditions) > 0 
            ? "WHERE " . implode(" AND ", $conditions)
            : "";

        $query = "
            SELECT 
                im.*,
                ii.name as item_name,
                u.name as user_name
            FROM inventory_movements im
            JOIN inventory_items ii ON im.item_id = ii.id
            LEFT JOIN users u ON im.created_by = u.id
            $whereClause
            ORDER BY im.created_at DESC
        ";

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function addNewItem($name, $currentStock, $minimumStock, $userId)
    {
        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare("
                INSERT INTO inventory_items
                (name, current_stock, minimum_stock, created_by, last_updated)
                VALUES (?, ?, ?, ?, NOW())
            ");

            $stmt->execute([$name, $currentStock, $minimumStock, $userId]);
            $itemId = $this->db->lastInsertId();

            // Record initial stock movement
            $stmt = $this->db->prepare("
                INSERT INTO inventory_movements
                (item_id, quantity_change, new_quantity, movement_type, created_by)
                VALUES (?, ?, ?, 'initial', ?)
            ");

            $stmt->execute([$itemId, $currentStock, $currentStock, $userId]);

            $this->db->commit();
            return $itemId;

        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function deactivateItem($itemId, $userId)
    {
        $stmt = $this->db->prepare("
            UPDATE inventory_items
            SET 
                status = 'inactive',
                updated_by = ?,
                last_updated = NOW()
            WHERE id = ?
        ");
        return $stmt->execute([$userId, $itemId]);
    }
}