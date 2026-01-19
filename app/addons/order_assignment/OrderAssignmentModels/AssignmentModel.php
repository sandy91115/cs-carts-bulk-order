<?php
namespace Tygh\Addons\OrderAssignment\Models;

use Tygh\Registry;

class AssignmentModel extends BaseModel
{
    protected $table = '?:order_assignment_orders';
    protected $primaryKey = 'assignment_id';
    
    /**
     * Create assignment
     * 
     * @param array $data
     * @return int|bool
     */
    public function createAssignment(array $data)
    {
        $data['assignment_date'] = TIME;
        $data['status'] = $data['status'] ?? 'C';
        $data['company_id'] = $data['company_id'] ?? Registry::get('runtime.company_id');
        
        return $this->create($data);
    }
    
    /**
     * Get assignments by batch ID
     * 
     * @param string $batchId
     * @return array
     */
    public function getAssignmentsByBatch($batchId)
    {
        return $this->db->getArray(
            "SELECT a.*, o.total, o.s_city, o.s_state, c.name as courier_name
             FROM {$this->table} a
             LEFT JOIN ?:orders o ON a.order_id = o.order_id
             LEFT JOIN ?:order_assignment_couriers c ON a.courier_id = c.courier_id
             WHERE a.assignment_batch_id = ?s
             ORDER BY a.created_at DESC",
            $batchId
        );
    }
    
    /**
     * Get assignment statistics
     * 
     * @param string $batchId
     * @return array
     */
    public function getBatchStatistics($batchId)
    {
        $stats = $this->db->getRow(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'C' THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = 'P' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'F' THEN 1 ELSE 0 END) as failed
             FROM {$this->table}
             WHERE assignment_batch_id = ?s",
            $batchId
        );
        
        return $stats;
    }
    
    /**
     * Log assignment action
     * 
     * @param string $batchId
     * @param int|null $orderId
     * @param int|null $courierId
     * @param string $action
     * @param string $errorMessage
     * @param string $errorCode
     * @return bool
     */
    public function logAction($batchId, $orderId, $courierId, $action, $errorMessage = '', $errorCode = '')
    {
        $logData = [
            'batch_id' => $batchId,
            'order_id' => $orderId,
            'courier_id' => $courierId,
            'action' => $action,
            'error_message' => $errorMessage,
            'error_code' => $errorCode,
            'company_id' => Registry::get('runtime.company_id'),
            'created_at' => TIME
        ];
        
        return $this->db->query(
            "INSERT INTO ?:order_assignment_logs ?e",
            $logData
        );
    }
}