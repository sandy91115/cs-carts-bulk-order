<?php
namespace Tygh\Addons\OrderAssignment\Models;

use Tygh\Registry;

class CourierModel extends BaseModel
{
    protected $table = '?:order_assignment_couriers';
    protected $primaryKey = 'courier_id';
    
    /**
     * Get available couriers
     * 
     * @param array $params
     * @return array
     */
    public function getAvailableCouriers(array $params = [])
    {
        $companyId = $params['company_id'] ?? Registry::get('runtime.company_id');
        
        $condition = $this->db->quote("AND company_id = ?i", $companyId);
        $condition .= " AND status = 'A'";
        $condition .= " AND current_assigned_count < daily_capacity";
        
        if (!empty($params['city'])) {
            $condition .= $this->db->quote(
                " AND courier_id IN (
                    SELECT courier_id FROM ?:order_assignment_locations 
                    WHERE city = ?s AND is_active = 1
                )",
                $params['city']
            );
        }
        
        $limit = '';
        if (!empty($params['items_per_page'])) {
            $params['total_items'] = $this->db->getField(
                "SELECT COUNT(*) FROM {$this->table} WHERE 1 {$condition}"
            );
            $limit = db_paginate($params['page'] ?? 1, $params['items_per_page'], $params['total_items']);
        }
        
        $couriers = $this->db->getArray(
            "SELECT *, (daily_capacity - current_assigned_count) as available_capacity 
             FROM {$this->table} 
             WHERE 1 {$condition} 
             ORDER BY available_capacity DESC 
             {$limit}"
        );
        
        // Get locations for each courier
        foreach ($couriers as &$courier) {
            $courier['locations'] = $this->getCourierLocations($courier['courier_id']);
        }
        
        return [$couriers, $params];
    }
    
    /**
     * Get courier locations
     * 
     * @param int $courierId
     * @return array
     */
    public function getCourierLocations($courierId)
    {
        return $this->db->getArray(
            "SELECT * FROM ?:order_assignment_locations 
             WHERE courier_id = ?i AND is_active = 1",
            $courierId
        );
    }
    
    /**
     * Update courier locations
     * 
     * @param int $courierId
     * @param array $locations
     * @return bool
     */
    public function updateLocations($courierId, array $locations)
    {
        // Delete old locations
        $this->db->query(
            "DELETE FROM ?:order_assignment_locations WHERE courier_id = ?i",
            $courierId
        );
        
        // Insert new locations
        foreach ($locations as $location) {
            $location['courier_id'] = $courierId;
            $location['created_at'] = TIME;
            
            $this->db->query(
                "INSERT INTO ?:order_assignment_locations ?e",
                $location
            );
        }
        
        return true;
    }
    
    /**
     * Find best courier for order
     * 
     * @param array $orderData
     * @return int|null
     */
    public function findBestCourierForOrder(array $orderData)
    {
        $companyId = Registry::get('runtime.company_id');
        
        $courier = $this->db->getRow(
            "SELECT c.courier_id 
             FROM {$this->table} c
             INNER JOIN ?:order_assignment_locations loc ON c.courier_id = loc.courier_id
             WHERE c.status = 'A'
               AND c.company_id = ?i
               AND c.current_assigned_count < c.daily_capacity
               AND loc.is_active = 1
               AND (loc.city = ?s OR loc.city IS NULL)
               AND (loc.state_code = ?s OR loc.state_code IS NULL)
             ORDER BY (c.daily_capacity - c.current_assigned_count) DESC
             LIMIT 1",
            $companyId,
            $orderData['s_city'],
            $orderData['s_state']
        );
        
        return $courier ? $courier['courier_id'] : null;
    }
    
    /**
     * Increment assignment count
     * 
     * @param int $courierId
     * @return bool
     */
    public function incrementAssignmentCount($courierId)
    {
        return $this->db->query(
            "UPDATE {$this->table} 
             SET current_assigned_count = current_assigned_count + 1 
             WHERE courier_id = ?i",
            $courierId
        );
    }
    
    /**
     * Reset daily counts
     * 
     * @return bool
     */
    public function resetDailyCounts()
    {
        return $this->db->query(
            "UPDATE {$this->table} SET current_assigned_count = 0"
        );
    }
}
