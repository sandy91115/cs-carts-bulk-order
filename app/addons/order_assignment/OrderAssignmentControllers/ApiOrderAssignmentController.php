<?php

namespace Tygh\Addons\OrderAssignment\Controllers\Backend;

use Tygh\Tygh;
use Tygh\Registry;

class ApiOrderAssignmentController
{
    /**
     * @var \Tygh\Addons\OrderAssignment\Services\AssignmentService
     */
    private $assignmentService;

    /**
     * @var \Tygh\Addons\OrderAssignment\Models\OrderModel
     */
    private $orderModel;

    /**
     * @var \Tygh\Addons\OrderAssignment\Models\CourierModel
     */
    private $courierModel;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->assignmentService = Tygh::$app['addons.order_assignment.assignment_service'];
        $this->orderModel = Tygh::$app['addons.order_assignment.order_model'];
        $this->courierModel = Tygh::$app['addons.order_assignment.courier_model'];
    }

    /**
     * GET /api/order_assignment/orders - Fetch unassigned orders
     *
     * Query Parameters:
     * - page (int): Page number for pagination (default: 1)
     * - items_per_page (int): Items per page (default: 50, max: 1000)
     * - city (string): Filter by delivery city
     * - state (string): Filter by delivery state
     * - statuses (string): Comma-separated order statuses (default: 'O,P')
     *
     * @param array $params
     * @return array
     */
    public function getUnassignedOrders($params)
    {
        try {
            // Validate and sanitize parameters
            $validatedParams = $this->validateOrderParams($params);

            // Get unassigned orders
            list($orders, $search) = $this->orderModel->getUnassignedOrders($validatedParams);

            // Format response
            $response = [
                'success' => true,
                'data' => [
                    'orders' => $orders,
                    'pagination' => [
                        'page' => $search['page'] ?? 1,
                        'items_per_page' => $search['items_per_page'] ?? 50,
                        'total_items' => $search['total_items'] ?? count($orders)
                    ]
                ]
            ];

            $this->sendJsonResponse($response);

        } catch (\Exception $e) {
            $this->sendJsonResponse([
                'success' => false,
                'error' => [
                    'code' => 'ORDERS_FETCH_ERROR',
                    'message' => $e->getMessage()
                ]
            ], 500);
        }
    }

    /**
     * GET /api/order_assignment/couriers - Fetch available couriers
     *
     * Query Parameters:
     * - page (int): Page number for pagination (default: 1)
     * - items_per_page (int): Items per page (default: 50, max: 1000)
     * - city (string): Filter by serviceable city
     *
     * @param array $params
     * @return array
     */
    public function getAvailableCouriers($params)
    {
        try {
            // Validate and sanitize parameters
            $validatedParams = $this->validateCourierParams($params);

            // Get available couriers
            list($couriers, $search) = $this->courierModel->getAvailableCouriers($validatedParams);

            // Format response
            $response = [
                'success' => true,
                'data' => [
                    'couriers' => $couriers,
                    'pagination' => [
                        'page' => $search['page'] ?? 1,
                        'items_per_page' => $search['items_per_page'] ?? 50,
                        'total_items' => $search['total_items'] ?? count($couriers)
                    ]
                ]
            ];

            $this->sendJsonResponse($response);

        } catch (\Exception $e) {
            $this->sendJsonResponse([
                'success' => false,
                'error' => [
                    'code' => 'COURIERS_FETCH_ERROR',
                    'message' => $e->getMessage()
                ]
            ], 500);
        }
    }

    /**
     * POST /api/order_assignment/bulk_assign - Bulk assign orders
     *
     * Request Body:
     * - order_ids (array): Array of order IDs to assign (required)
     * - courier_id (int): Specific courier ID (optional)
     * - notes (string): Assignment notes (optional)
     * - max_retries (int): Maximum retry attempts (default: 3)
     * - batch_size (int): Processing batch size (default: 100)
     *
     * @param array $params
     * @return array
     */
    public function bulkAssignOrders($params)
    {
        try {
            // Validate request data
            $validatedData = $this->validateBulkAssignParams($params);

            // Perform bulk assignment
            $result = $this->assignmentService->bulkAssignOrders(
                $validatedData['order_ids'],
                $validatedData
            );

            // Format response
            $response = [
                'success' => $result['success'] ?? true,
                'data' => [
                    'batch_id' => $result['batch_id'],
                    'total_orders' => $result['total_orders'],
                    'assigned_count' => $result['assigned_count'],
                    'failed_count' => $result['failed_count'],
                    'assignments' => $result['assignments'],
                    'failed_orders' => $result['failed_orders']
                ]
            ];

            $httpCode = ($result['success'] ?? true) ? 200 : 207; // 207 for partial success
            $this->sendJsonResponse($response, $httpCode);

        } catch (\Exception $e) {
            $this->sendJsonResponse([
                'success' => false,
                'error' => [
                    'code' => 'BULK_ASSIGN_ERROR',
                    'message' => $e->getMessage()
                ]
            ], 500);
        }
    }

    /**
     * GET /api/order_assignment/assignments/{batch_id} - View assignment results
     *
     * Query Parameters:
     * - batch_id (string): Batch ID from bulk assignment (required)
     *
     * @param array $params
     * @return array
     */
    public function getAssignmentResults($params)
    {
        try {
            // Validate batch_id parameter
            if (empty($params['batch_id'])) {
                throw new \Exception('Batch ID is required');
            }

            $batchId = trim($params['batch_id']);

            // Get assignment history
            $history = $this->assignmentService->getAssignmentHistory($batchId);

            if (empty($history['summary'])) {
                throw new \Exception('Batch not found');
            }

            // Format response
            $response = [
                'success' => true,
                'data' => [
                    'batch_id' => $history['batch_id'],
                    'summary' => [
                        'total' => $history['summary']['total'] ?? 0,
                        'confirmed' => $history['summary']['confirmed'] ?? 0,
                        'pending' => $history['summary']['pending'] ?? 0,
                        'failed' => $history['summary']['failed'] ?? 0
                    ],
                    'assignments' => $history['assignments']
                ]
            ];

            $this->sendJsonResponse($response);

        } catch (\Exception $e) {
            $this->sendJsonResponse([
                'success' => false,
                'error' => [
                    'code' => 'ASSIGNMENT_RESULTS_ERROR',
                    'message' => $e->getMessage()
                ]
            ], 404);
        }
    }

    /**
     * Validate order fetch parameters
     *
     * @param array $params
     * @return array
     */
    private function validateOrderParams($params)
    {
        $validated = [];

        // Pagination
        $validated['page'] = max(1, (int) ($params['page'] ?? 1));
        $validated['items_per_page'] = min(1000, max(1, (int) ($params['items_per_page'] ?? 50)));

        // Filters
        if (!empty($params['city'])) {
            $validated['city'] = trim($params['city']);
        }

        if (!empty($params['state'])) {
            $validated['state'] = trim($params['state']);
        }

        if (!empty($params['statuses'])) {
            $statuses = array_map('trim', explode(',', $params['statuses']));
            $validStatuses = ['O', 'P', 'C', 'F']; // Order, Paid, Complete, Failed
            $validated['statuses'] = array_intersect($statuses, $validStatuses);
            if (empty($validated['statuses'])) {
                $validated['statuses'] = ['O', 'P'];
            }
        } else {
            $validated['statuses'] = ['O', 'P'];
        }

        return $validated;
    }

    /**
     * Validate courier fetch parameters
     *
     * @param array $params
     * @return array
     */
    private function validateCourierParams($params)
    {
        $validated = [];

        // Pagination
        $validated['page'] = max(1, (int) ($params['page'] ?? 1));
        $validated['items_per_page'] = min(1000, max(1, (int) ($params['items_per_page'] ?? 50)));

        // Filters
        if (!empty($params['city'])) {
            $validated['city'] = trim($params['city']);
        }

        return $validated;
    }

    /**
     * Validate bulk assign parameters
     *
     * @param array $params
     * @return array
     * @throws \Exception
     */
    private function validateBulkAssignParams($params)
    {
        // Check required order_ids
        if (empty($params['order_ids']) || !is_array($params['order_ids'])) {
            throw new \Exception('order_ids array is required');
        }

        // Validate order IDs
        $orderIds = array_filter(array_map('intval', $params['order_ids']));
        if (empty($orderIds)) {
            throw new \Exception('At least one valid order ID is required');
        }

        if (count($orderIds) > 10000) {
            throw new \Exception('Maximum 10,000 orders can be assigned at once');
        }

        $validated = [
            'order_ids' => $orderIds
        ];

        // Optional parameters
        if (!empty($params['courier_id'])) {
            $validated['courier_id'] = (int) $params['courier_id'];
        }

        if (!empty($params['notes'])) {
            $validated['notes'] = trim(substr($params['notes'], 0, 500)); // Limit to 500 chars
        }

        $validated['max_retries'] = min(10, max(0, (int) ($params['max_retries'] ?? 3)));
        $validated['batch_size'] = min(1000, max(10, (int) ($params['batch_size'] ?? 100)));

        return $validated;
    }

    /**
     * Send JSON response
     *
     * @param array $data
     * @param int $httpCode
     */
    private function sendJsonResponse($data, $httpCode = 200)
    {
        http_response_code($httpCode);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_PRETTY_PRINT);
        exit;
    }
}
