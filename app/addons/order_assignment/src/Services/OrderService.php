<?php
namespace Tygh\Addons\OrderAssignment\Services;

use Tygh\Tygh;
use Tygh\Addons\OrderAssignment\Models\OrderModel;

class OrderService
{
    private $orderModel;
    private $db;
    
    public function __construct(OrderModel $orderModel)
    {
        $this->orderModel = $orderModel;
        $this->db = Tygh::$app['db'];
    }
    
    /**
     * Get unassigned orders with filters
     */
    public function getUnassignedOrders($params = [])
    {
        return $this->orderModel->getUnassignedOrders($params);
    }
    
    /**
     * Check if order is assigned
     */
    public function getOrderAssignmentStatus($orderId)
    {
        return $this->orderModel->isOrderAssigned($orderId);
    }
    
    /**
     * Validate orders for bulk assignment
     */
    public function validateOrdersForAssignment($orderIds)
    {
        $valid = [];
        $invalid = [];
        
        foreach ($orderIds as $orderId) {
            $order = fn_get_order_info($orderId);
            
            if (empty($order)) {
                $invalid[] = [
                    'order_id' => $orderId,
                    'reason' => 'Order not found'
                ];
                continue;
            }
            
            if ($this->orderModel->isOrderAssigned($orderId)) {
                $invalid[] = [
                    'order_id' => $orderId,
                    'reason' => 'Already assigned'
                ];
                continue;
            }
            
            if (!in_array($order['status'], ['O', 'P'])) {
                $invalid[] = [
                    'order_id' => $orderId,
                    'reason' => 'Invalid order status'
                ];
                continue;
            }
            
            $valid[] = $orderId;
        }
        
        return [
            'valid' => $valid,
            'invalid' => $invalid
        ];
    }
    
    /**
     * Get order statistics
     */
    public function getOrderStatistics($dateRange = [])
    {
        $condition = "";
        
        if (!empty($dateRange['from']) && !empty($dateRange['to'])) {
            $condition = $this->db->quote(
                " AND timestamp BETWEEN ?i AND ?i",
                $dateRange['from'],
                $dateRange['to']
            );
        }
        
        $stats = $this->db->getRow(
            "SELECT 
                COUNT(*) as total_orders,
                SUM(CASE WHEN order_id IN (
                    SELECT order_id FROM ?:order_assignment_orders WHERE status = 'C'
                ) THEN 1 ELSE 0 END) as assigned_orders,
                SUM(CASE WHEN order_id NOT IN (
                    SELECT order_id FROM ?:order_assignment_orders WHERE status = 'C'
                ) THEN 1 ELSE 0 END) as unassigned_orders
             FROM ?:orders
             WHERE status IN ('O', 'P') {$condition}"
        );
        
        return $stats;
    }
}