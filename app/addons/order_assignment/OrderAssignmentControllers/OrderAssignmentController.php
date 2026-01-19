<?php

namespace Tygh\Addons\OrderAssignment\Controller;

use Tygh\Tygh;

class OrderAssignmentController
{
    /**
     * @var \Tygh\Addons\OrderAssignment\Services\AssignmentService
     */
    private $assignmentService;

    /**
     * @var \Tygh\Addons\OrderAssignment\Services\OrderService
     */
    private $orderService;

    /**
     * @var \Tygh\Addons\OrderAssignment\Models\CourierModel
     */
    private $courierModel;

    /**
     * Constructor
     */
    public function __construct()
    {
        // Initialize services safely
        try {
            $this->assignmentService = Tygh::$app['addons.order_assignment.assignment_service'];
            $this->orderService = Tygh::$app['addons.order_assignment.order_service'];
            $this->courierModel = Tygh::$app['addons.order_assignment.courier_model'];
        } catch (\Exception $e) {
            // Services not registered yet, initialize manually
            $this->assignmentService = null;
            $this->orderService = null;
            $this->courierModel = null;
        }
    }

    /**
     * Manage order assignments
     *
     * @param array $params
     * @return array
     */
    public function actionManage($params)
    {
        try {
            // Initialize services if not available
            if (!$this->orderService) {
                $this->orderService = Tygh::$app['addons.order_assignment.order_service'] ?? new \Tygh\Addons\OrderAssignment\Services\OrderService(Tygh::$app['db']);
            }
            if (!$this->courierModel) {
                $this->courierModel = Tygh::$app['addons.order_assignment.courier_model'] ?? new \Tygh\Addons\OrderAssignment\Models\CourierModel(Tygh::$app['db']);
            }

            // Get unassigned orders
            list($orders, $search) = $this->orderService->getUnassignedOrders([
                'items_per_page' => $params['items_per_page'] ?? 20,
                'page' => $params['page'] ?? 1,
                'city' => $params['city'] ?? '',
                'state' => $params['state'] ?? ''
            ]);

            // Get available couriers
            list($couriers, $courierSearch) = $this->courierModel->getAvailableCouriers([
                'items_per_page' => 100 // Get all for selector
            ]);

            Tygh::$app['view']->assign('orders', $orders);
            Tygh::$app['view']->assign('couriers', $couriers);
            Tygh::$app['view']->assign('search', $search);

        } catch (\Exception $e) {
            // Fallback: show empty data
            Tygh::$app['view']->assign('orders', []);
            Tygh::$app['view']->assign('couriers', []);
            Tygh::$app['view']->assign('search', []);
            fn_set_notification('W', __('warning'), 'Order Assignment system is initializing. Please try again in a moment.');
        }

        return [CONTROLLER_STATUS_OK];
    }

    /**
     * Show assignment form for specific order
     *
     * @param array $params
     * @return array
     */
    public function actionAssign($params)
    {
        if (empty($params['order_id'])) {
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        $orderId = $params['order_id'];
        $order = fn_get_order_info($orderId);

        if (!$order) {
            fn_set_notification('E', __('error'), __('order_assignment.order_not_found'));
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        // Check if already assigned
        if ($this->orderService->getOrderAssignmentStatus($orderId)) {
            fn_set_notification('W', __('warning'), __('order_assignment.order_already_assigned'));
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        // Get available couriers for this order's location
        list($couriers, $search) = $this->courierModel->getAvailableCouriers([
            'city' => $order['s_city'],
            'items_per_page' => 50
        ]);

        Tygh::$app['view']->assign('order', $order);
        Tygh::$app['view']->assign('couriers', $couriers);

        return [CONTROLLER_STATUS_OK];
    }

    /**
     * Show assignment history
     *
     * @param array $params
     * @return array
     */
    public function actionHistory($params)
    {
        $batchId = $params['batch_id'] ?? '';

        if (!empty($batchId)) {
            // Show specific batch details
            $history = $this->assignmentService->getAssignmentHistory($batchId);
            Tygh::$app['view']->assign('batch_history', $history);
            Tygh::$app['view']->assign('batch_id', $batchId);
        } else {
            // Show recent batches
            $db = Tygh::$app['db'];
            $companyId = Tygh::$app['session']['auth']['company_id'] ?? 0;

            $batches = $db->getArray(
                "SELECT batch_id, COUNT(*) as total_orders,
                        SUM(CASE WHEN status = 'C' THEN 1 ELSE 0 END) as assigned,
                        MAX(created_at) as created_at
                 FROM ?:order_assignment_orders
                 WHERE company_id = ?i
                 GROUP BY batch_id
                 ORDER BY created_at DESC
                 LIMIT 50",
                $companyId
            );

            Tygh::$app['view']->assign('batches', $batches);
        }

        return [CONTROLLER_STATUS_OK];
    }

    /**
     * Bulk assign orders (POST)
     *
     * @param array $params
     * @return array
     */
    public function actionBulkAssign($params)
    {
        $orderIds = $params['order_ids'] ?? [];
        $courierId = $params['courier_id'] ?? null;
        $notes = $params['notes'] ?? '';

        if (empty($orderIds)) {
            fn_set_notification('E', __('error'), __('order_assignment.no_orders_selected'));
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        // Validate orders
        $validation = $this->orderService->validateOrdersForAssignment($orderIds);

        if (empty($validation['valid'])) {
            fn_set_notification('E', __('error'), __('order_assignment.no_valid_orders'));
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        // Perform bulk assignment
        $result = $this->assignmentService->bulkAssignOrders(
            $validation['valid'],
            [
                'courier_id' => $courierId,
                'notes' => $notes,
                'max_retries' => 3,
                'batch_size' => 50
            ]
        );

        // Set notifications
        if ($result['success']) {
            fn_set_notification(
                'N',
                __('notice'),
                __('order_assignment.bulk_assignment_completed', [
                    '[assigned]' => $result['assigned_count'],
                    '[total]' => $result['total_orders'],
                    '[batch_id]' => $result['batch_id']
                ])
            );

            if ($result['failed_count'] > 0) {
                fn_set_notification(
                    'W',
                    __('warning'),
                    __('order_assignment.some_assignments_failed', [
                        '[failed]' => $result['failed_count']
                    ])
                );
            }
        } else {
            fn_set_notification('E', __('error'), $result['error']);
        }

        return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.history?batch_id=' . $result['batch_id']];
    }

    /**
     * Assign single order (POST)
     *
     * @param array $params
     * @return array
     */
    public function actionAssignSingle($params)
    {
        $orderId = $params['order_id'] ?? 0;
        $courierId = $params['courier_id'] ?? 0;
        $notes = $params['notes'] ?? '';

        if (!$orderId || !$courierId) {
            fn_set_notification('E', __('error'), __('order_assignment.invalid_parameters'));
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        // Perform single assignment
        $result = $this->assignmentService->bulkAssignOrders(
            [$orderId],
            [
                'courier_id' => $courierId,
                'notes' => $notes
            ]
        );

        if ($result['success'] && $result['assigned_count'] > 0) {
            fn_set_notification('N', __('notice'), __('order_assignment.order_assigned_successfully'));
        } else {
            $error = $result['failed_orders'][0]['reason'] ?? __('order_assignment.assignment_failed');
            fn_set_notification('E', __('error'), $error);
        }

        return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
    }
}
