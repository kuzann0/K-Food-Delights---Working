<?php
namespace KFoodDelights\WebSocket\Handler;

use Monolog\Logger;
use KFoodDelights\Core\Order\OrderManager;
use KFoodDelights\Core\Inventory\InventoryManager;

class MessageHandler
{
    private $logger;
    private $orderManager;
    private $inventoryManager;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->orderManager = new OrderManager();
        $this->inventoryManager = new InventoryManager();
    }

    public function handle(array $message, array $clientData)
    {
        switch ($message['type']) {
            case 'order_update':
                return $this->handleOrderUpdate($message['data'], $clientData);
            
            case 'inventory_update':
                return $this->handleInventoryUpdate($message['data'], $clientData);
            
            case 'status_request':
                return $this->handleStatusRequest($message['data'], $clientData);
            
            default:
                $this->logger->warning("Unknown message type received", [
                    'type' => $message['type'],
                    'user_id' => $clientData['user_id']
                ]);
                return null;
        }
    }

    private function handleOrderUpdate(array $data, array $clientData)
    {
        try {
            $this->validatePermissions($clientData, ['admin', 'crew']);
            
            $result = $this->orderManager->updateOrder($data['order_id'], $data['status'], $clientData['user_id']);
            
            return [
                'type' => 'order_status_changed',
                'data' => [
                    'order_id' => $data['order_id'],
                    'status' => $data['status'],
                    'updated_by' => $clientData['user_id'],
                    'timestamp' => time()
                ]
            ];
        } catch (\Exception $e) {
            $this->logger->error("Error handling order update: " . $e->getMessage(), [
                'order_id' => $data['order_id'],
                'user_id' => $clientData['user_id']
            ]);
            throw $e;
        }
    }

    private function handleInventoryUpdate(array $data, array $clientData)
    {
        try {
            $this->validatePermissions($clientData, ['admin']);
            
            $result = $this->inventoryManager->updateStock(
                $data['item_id'],
                $data['quantity'],
                $clientData['user_id']
            );
            
            return [
                'type' => 'inventory_updated',
                'data' => [
                    'item_id' => $data['item_id'],
                    'new_quantity' => $data['quantity'],
                    'updated_by' => $clientData['user_id'],
                    'timestamp' => time()
                ]
            ];
        } catch (\Exception $e) {
            $this->logger->error("Error handling inventory update: " . $e->getMessage(), [
                'item_id' => $data['item_id'],
                'user_id' => $clientData['user_id']
            ]);
            throw $e;
        }
    }

    private function handleStatusRequest(array $data, array $clientData)
    {
        try {
            $status = [
                'orders' => $this->orderManager->getPendingOrders(),
                'inventory_alerts' => $this->inventoryManager->getLowStockAlerts(),
                'timestamp' => time()
            ];
            
            return [
                'type' => 'status_update',
                'data' => $status
            ];
        } catch (\Exception $e) {
            $this->logger->error("Error handling status request: " . $e->getMessage(), [
                'user_id' => $clientData['user_id']
            ]);
            throw $e;
        }
    }

    private function validatePermissions(array $clientData, array $allowedRoles)
    {
        if (!in_array($clientData['role'], $allowedRoles)) {
            throw new \Exception('Insufficient permissions for this operation');
        }
    }
}