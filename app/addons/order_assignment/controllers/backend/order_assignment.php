<?php
/**
 * Order Assignment Controller (Thin Controller Pattern)
 * Location: app/addons/order_assignment/controllers/backend/order_assignment.php
 */

if (!defined('BOOTSTRAP')) { die('Access denied'); }

use Tygh\Tygh;
use Tygh\Registry;

// Get services from DI container
$orderService = Tygh::$app['addons.order_assignment.order_service'];
$courierService = Tygh::$app['addons.order_assignment.courier_service'];
$assignmentService = Tygh::$app['addons.order_assignment.assignment_service'];

if ($mode == 'manage') {
    // Get unassigned orders
    try {
        list($orders, $search) = $orderService->getUnassignedOrders([
            'items_per_page' => $_REQUEST['items_per_page'] ?? 20,
            'page' => $_REQUEST['page'] ?? 1,
            'city' => $_REQUEST['city'] ?? '',
            'state' => $_REQUEST['state'] ?? ''
        ]);

        list($couriers, $courierSearch) = $courierService->getAvailableCouriers([
            'items_per_page' => 100
        ]);

        Tygh::$app['view']->assign('orders', $orders);
        Tygh::$app['view']->assign('couriers', $couriers);
        Tygh::$app['view']->assign('search', $search);

    } catch (\Exception $e) {
        Tygh::$app['view']->assign('orders', []);
        Tygh::$app['view']->assign('couriers', []);
        fn_set_notification('E', __('error'), __('order_assignment.load_error'));
    }

} elseif ($mode == 'assign') {
    // Show assignment form for specific order
    $order_id = $_REQUEST['order_id'] ?? 0;

    if (!$order_id) {
        return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
    }

    $order = fn_get_order_info($order_id);

    if (!$order) {
        fn_set_notification('E', __('error'), __('order_assignment.order_not_found'));
        return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
    }

    try {
        list($couriers, $search) = $courierService->getAvailableCouriers([
            'city' => $order['s_city'],
            'items_per_page' => 50
        ]);

        Tygh::$app['view']->assign('order', $order);
        Tygh::$app['view']->assign('couriers', $couriers);

    } catch (\Exception $e) {
        Tygh::$app['view']->assign('couriers', []);
        fn_set_notification('E', __('error'), __('order_assignment.load_couriers_error'));
    }

} elseif ($mode == 'history') {
    // Show assignment history
    $batch_id = $_REQUEST['batch_id'] ?? '';

    try {
        if (!empty($batch_id)) {
            // Show specific batch details
            $history = $assignmentService->getAssignmentHistory($batch_id);
            Tygh::$app['view']->assign('batch_history', $history);
            Tygh::$app['view']->assign('batch_id', $batch_id);
        } else {
            // Show recent batches
            $batches = $assignmentService->getRecentBatches(50);
            Tygh::$app['view']->assign('batches', $batches);
        }
    } catch (\Exception $e) {
        Tygh::$app['view']->assign('batch_history', []);
        Tygh::$app['view']->assign('batches', []);
        fn_set_notification('E', __('error'), __('order_assignment.history_error'));
    }
}

// POST handlers
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    if ($mode == 'bulk_assign') {
        // Bulk assign orders
        $order_ids = $_REQUEST['order_ids'] ?? [];
        $courier_id = $_REQUEST['courier_id'] ?? null;
        $notes = $_REQUEST['notes'] ?? '';

        if (empty($order_ids)) {
            fn_set_notification('E', __('error'), __('order_assignment.no_orders_selected'));
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        // Parse order IDs if comma-separated string
        if (is_string($order_ids)) {
            $order_ids = explode(',', $order_ids);
        }
        $order_ids = array_map('intval', $order_ids);

        try {
            $result = $assignmentService->bulkAssignOrders($order_ids, [
                'courier_id' => $courier_id,
                'notes' => $notes,
                'max_retries' => Registry::get('addons.order_assignment.max_retries') ?? 3,
                'batch_size' => Registry::get('addons.order_assignment.batch_size') ?? 100
            ]);

            if ($result['success']) {
                fn_set_notification('N', __('notice'), __('order_assignment.bulk_assign_success', [
                    '[assigned]' => $result['assigned_count'],
                    '[total]' => $result['total_orders']
                ]));
            } else {
                fn_set_notification('W', __('warning'), __('order_assignment.bulk_assign_partial', [
                    '[assigned]' => $result['assigned_count'],
                    '[failed]' => $result['failed_count']
                ]));
            }

            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.history?batch_id=' . $result['batch_id']];

        } catch (\Exception $e) {
            fn_set_notification('E', __('error'), __('order_assignment.assignment_failed') . ': ' . $e->getMessage());
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }
    }

    if ($mode == 'assign_single') {
        // Assign single order
        $order_id = $_REQUEST['order_id'] ?? 0;
        $courier_id = $_REQUEST['courier_id'] ?? null;
        $notes = $_REQUEST['notes'] ?? '';

        if (!$order_id) {
            fn_set_notification('E', __('error'), __('order_assignment.invalid_order'));
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }

        try {
            $result = $assignmentService->bulkAssignOrders([$order_id], [
                'courier_id' => $courier_id,
                'notes' => $notes
            ]);

            if ($result['success'] && $result['assigned_count'] > 0) {
                fn_set_notification('N', __('notice'), __('order_assignment.order_assigned'));
            } else {
                fn_set_notification('E', __('error'), __('order_assignment.assignment_failed'));
            }

            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];

        } catch (\Exception $e) {
            fn_set_notification('E', __('error'), __('order_assignment.assignment_error') . ': ' . $e->getMessage());
            return [CONTROLLER_STATUS_REDIRECT, 'order_assignment.manage'];
        }
    }
}

// Set page title
Tygh::$app['view']->assign('mainbox_title', __('order_assignment.page_title'));