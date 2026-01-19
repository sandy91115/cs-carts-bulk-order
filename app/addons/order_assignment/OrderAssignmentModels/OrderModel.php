<?php
namespace Tygh\Addons\OrderAssignment\Models;

use Tygh\Registry;

class OrderModel extends BaseModel
{
    protected $table = '?:orders';
    protected $primaryKey = 'order_id';
    
    /**
     * Get unassigned orders
     * 
     * @param array $params
     * @return array
     */
    public function getUnassignedOrders(array $params = [])
    {
        $companyId = $params['company_id'] ?? Registry::get('runtime.company_id');
        $statuses = $params['statuses'] ?? ['O', 'P'];
        
        $condition = $this->db->quote("AND company_id = ?i", $companyId);
        $condition .= $this->db->quote(" AND status IN (?a)", $statuses);
        
        // Exclude already assigned orders
        $condition .= " AND order_id NOT IN (
            SELECT order_id FROM ?:order_assignment_orders 
            WHERE status = 'C'
        )";
        
        if (!empty($params['city'])) {
            $condition .= $this->db->quote(" AND s_city = ?s", $params['city']);
        }
        
        if (!empty($params['state'])) {
            $condition .= $this->db->quote(" AND s_state = ?s", $params['state']);
        }
        
        $limit = '';
        if (!empty($params['items_per_page'])) {
            $params['total_items'] = $this->db->getField(
                "SELECT COUNT(*) FROM {$this->table} WHERE 1 {$condition}"
            );
            $limit = db_paginate($params['page'] ?? 1, $params['items_per_page'], $params['total_items']);
        }
        
        $orders = $this->db->getArray(
            "SELECT order_id, timestamp as order_date, s_address, s_city, s_state, 
                    s_zipcode, total as order_value, status, weight, firstname, lastname
             FROM {$this->table} 
             WHERE 1 {$condition} 
             ORDER BY timestamp DESC 
             {$limit}"
        );
        
        return [$orders, $params];
    }
    
    /**
     * Check if order is already assigned
     * 
     * @param int $orderId
     * @return bool
     */
    public function isOrderAssigned($orderId)
    {
        $count = $this->db->getField(
            "SELECT COUNT(*) FROM ?:order_assignment_orders 
             WHERE order_id = ?i AND status = 'C'",
            $orderId
        );
        
        return $count > 0;
    }
}
