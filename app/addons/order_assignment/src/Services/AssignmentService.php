<?php
/**
 * Assignment Service - Production Ready
 * Location: app/addons/order_assignment/src/Services/AssignmentService.php
 */

namespace Tygh\Addons\OrderAssignment\Services;

use Tygh\Tygh;
use Tygh\Registry;
use Tygh\Addons\OrderAssignment\Models\CourierModel;
use Tygh\Addons\OrderAssignment\Models\OrderModel;
use Tygh\Addons\OrderAssignment\Models\AssignmentModel;

class AssignmentService
{
    private $courierModel;
    private $orderModel;
    private $assignmentModel;
    private $db;
    
    public function __construct(
        CourierModel $courierModel,
        OrderModel $orderModel,
        AssignmentModel $assignmentModel
    ) {
        $this->courierModel = $courierModel;
        $this->orderModel = $orderModel;
        $this->assignmentModel = $assignmentModel;
        $this->db = Tygh::$app['db'];
    }
    
    /**
     * Bulk assign orders with transaction support and retry logic
     *
     * @param array $orderIds Array of order IDs to assign
     * @param array $options Assignment options
     * @return array Result with success status and details
     */
    public function bulkAssignOrders(array $orderIds, array $options = [])
    {
        $batchId = $this->generateBatchId();
        $assignedBy = Tygh::$app['session']['auth']['user_id'] ?? 0;
        $maxRetries = $options['max_retries'] ?? 3;
        $batchSize = $options['batch_size'] ?? 100;

        $assigned = [];
        $failed = [];
        
        try {
            // Validate orders
            $validOrders = $this->validateOrders($orderIds, $batchId);
            
            if (empty($validOrders)) {
                return [
                    'batch_id' => $batchId,
                    'success' => false,
                    'error' => 'No valid orders found for assignment',
                    'total_orders' => count($orderIds),
                    'assigned_count' => 0,
                    'failed_count' => count($orderIds),
                    'assignments' => [],
                    'failed_orders' => array_map(function($id) {
                        return ['order_id' => $id, 'reason' => 'Validation failed'];
                    }, $orderIds)
                ];
            }

            // Process in batches
            $batches = array_chunk($validOrders, $batchSize);
            
            foreach ($batches as $batch) {
                $batchResult = $this->processBatchWithRetry($batch, $batchId, $assignedBy, $options, $maxRetries);
                $assigned = array_merge($assigned, $batchResult['assigned']);
                $failed = array_merge($failed, $batchResult['failed']);
            }

            $success = count($assigned) > 0;

            return [
                'batch_id' => $batchId,
                'success' => $success,
                'total_orders' => count($orderIds),
                'assigned_count' => count($assigned),
                'failed_count' => count($failed),
                'assignments' => $assigned,
                'failed_orders' => $failed
            ];

        } catch (\Exception $e) {
            $this->assignmentModel->logAction(
                $batchId, null, null, 'BATCH_FAILED', 
                $e->getMessage(), 'EXCEPTION'
            );

            return [
                'batch_id' => $batchId,
                'success' => false,
                'error' => $e->getMessage(),
                'total_orders' => count($orderIds),
                'assigned_count' => 0,
                'failed_count' => count($orderIds),
                'assignments' => [],
                'failed_orders' => []
            ];
        }
    }

    /**
     * Process batch with retry logic
     */
    private function processBatchWithRetry($orderIds, $batchId, $assignedBy, $options, $maxRetries)
    {
        $assigned = [];
        $failed = [];
        $retryQueue = $orderIds;

        for ($attempt = 0; $attempt <= $maxRetries && !empty($retryQueue); $attempt++) {
            $currentAttempt = [];
            
            foreach ($retryQueue as $orderId) {
                // Start transaction for each order
                $this->db->query('START TRANSACTION');
                
                try {
                    $result = $this->assignSingleOrder($orderId, $batchId, $assignedBy, $options);
                    
                    if ($result['success']) {
                        $this->db->query('COMMIT');
                        $assigned[] = $result['assignment'];
                    } else {
                        $this->db->query('ROLLBACK');
                        if ($attempt < $maxRetries) {
                            $currentAttempt[] = $orderId;
                        } else {
                            $failed[] = $result['failure'];
                        }
                    }
                } catch (\Exception $e) {
                    $this->db->query('ROLLBACK');
                    
                    if ($attempt < $maxRetries) {
                        $currentAttempt[] = $orderId;
                    } else {
                        $failed[] = [
                            'order_id' => $orderId,
                            'reason' => $e->getMessage(),
                            'error_code' => 'MAX_RETRIES_EXCEEDED'
                        ];
                    }
                }
            }
            
            $retryQueue = $currentAttempt;
            
            if (!empty($retryQueue) && $attempt < $maxRetries) {
                usleep(500000); // Wait 500ms before retry
            }
        }

        return ['assigned' => $assigned, 'failed' => $failed];
    }

    /**
     * Validate orders before assignment
     */
    private function validateOrders($orderIds, $batchId)
    {
        $validOrders = [];

        foreach ($orderIds as $orderId) {
            $order = fn_get_order_info($orderId);

            if (empty($order)) {
                $this->assignmentModel->logAction(
                    $batchId, $orderId, null, 'VALIDATION_FAILED', 
                    'Order not found', 'ORDER_NOT_FOUND'
                );
                continue;
            }

            if ($this->orderModel->isOrderAssigned($orderId)) {
                $this->assignmentModel->logAction(
                    $batchId, $orderId, null, 'VALIDATION_FAILED', 
                    'Order already assigned', 'ALREADY_ASSIGNED'
                );
                continue;
            }

            $validOrders[] = $orderId;
        }

        return $validOrders;
    }

    /**
     * Assign single order with locking
     */
    private function assignSingleOrder($orderId, $batchId, $assignedBy, $options)
    {
        $order = fn_get_order_info($orderId);

        // Find courier
        $courierId = !empty($options['courier_id'])
            ? $options['courier_id']
            : $this->findCourierWithLock($order);

        if (empty($courierId)) {
            $this->assignmentModel->logAction(
                $batchId, $orderId, null, 'ASSIGNMENT_FAILED', 
                'No available courier', 'NO_COURIER'
            );
            
            return [
                'success' => false,
                'failure' => [
                    'order_id' => $orderId,
                    'reason' => 'No available courier',
                    'error_code' => 'NO_COURIER'
                ]
            ];
        }

        // Create assignment
        $assignmentId = $this->assignmentModel->createAssignment([
            'order_id' => $orderId,
            'courier_id' => $courierId,
            'assignment_batch_id' => $batchId,
            'assigned_by' => $assignedBy,
            'notes' => $options['notes'] ?? '',
            'status' => 'C',
            'assignment_date' => TIME
        ]);

        if (!$assignmentId) {
            throw new \Exception('Failed to create assignment');
        }

        // Increment courier count
        $this->courierModel->incrementAssignmentCount($courierId);

        // Get courier details
        $courier = $this->courierModel->getById($courierId);

        $this->assignmentModel->logAction(
            $batchId, $orderId, $courierId, 'ASSIGNMENT_SUCCESS', '', ''
        );

        return [
            'success' => true,
            'assignment' => [
                'assignment_id' => $assignmentId,
                'order_id' => $orderId,
                'courier_id' => $courierId,
                'courier_name' => $courier['name'],
                'status' => 'CONFIRMED'
            ]
        ];
    }

    /**
     * Find best courier with lock
     */
    private function findCourierWithLock($orderData)
    {
        $companyId = Registry::get('runtime.company_id') ?: 0;

        $courier = $this->db->getRow(
            "SELECT c.courier_id
             FROM ?:order_assignment_couriers c
             INNER JOIN ?:order_assignment_locations loc ON c.courier_id = loc.courier_id
             WHERE c.status = 'A'
               AND c.is_on_leave = 'N'
               AND c.company_id = ?i
               AND c.current_assigned_count < c.daily_capacity
               AND loc.is_active = 'Y'
               AND loc.city = ?s
             ORDER BY (c.daily_capacity - c.current_assigned_count) DESC
             LIMIT 1 FOR UPDATE",
            $companyId,
            $orderData['s_city']
        );

        return $courier ? $courier['courier_id'] : null;
    }

    /**
     * Get assignment history
     */
    public function getAssignmentHistory($batchId)
    {
        $assignments = $this->assignmentModel->getAssignmentsByBatch($batchId);
        $statistics = $this->assignmentModel->getBatchStatistics($batchId);
        
        return [
            'batch_id' => $batchId,
            'summary' => $statistics,
            'assignments' => $assignments
        ];
    }

    /**
     * Get recent batches
     */
    public function getRecentBatches($limit = 50)
    {
        $companyId = Registry::get('runtime.company_id') ?: 0;

        return $this->db->getArray(
            "SELECT assignment_batch_id as batch_id, 
                    COUNT(*) as total_orders,
                    SUM(CASE WHEN status = 'C' THEN 1 ELSE 0 END) as assigned,
                    MAX(created_at) as created_at
             FROM ?:order_assignment_orders
             WHERE company_id = ?i
             GROUP BY assignment_batch_id
             ORDER BY created_at DESC
             LIMIT ?i",
            $companyId,
            $limit
        );
    }

    /**
     * Generate unique batch ID
     */
    private function generateBatchId()
    {
        return 'BATCH-' . date('YmdHis') . '-' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 6));
    }
}