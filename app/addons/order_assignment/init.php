<?php
/**
 * ============================================
 * FILE: app/addons/order_assignment/init.php
 * Addon Initialization and Hooks
 * ============================================
 */

if (!defined('BOOTSTRAP')) { die('Access denied'); }

use Tygh\Registry;
use Tygh\Tygh;

// Register addon initialization
fn_register_hooks(
    'place_order',
    'change_order_status',
    'update_order',
    'get_orders',
    'delete_order',
    'get_menu_items'
);

/**
 * Hook: place_order
 * Auto-assign order when placed (if enabled)
 */
function fn_order_assignment_place_order(&$order_id, &$action, &$order_status, &$cart, &$auth)
{
    if (!Registry::get('addons.order_assignment.enable_auto_assignment') || Registry::get('addons.order_assignment.enable_auto_assignment') !== 'Y') {
        return;
    }
    
    if (empty($order_id)) {
        return;
    }
    
    try {
        // Get assignment service
        $assignmentService = Tygh::$app['addons.order_assignment.assignment_service'];
        
        // Auto-assign the order
        $result = $assignmentService->bulkAssignOrders(
            [$order_id],
            [
                'auto' => true,
                'notes' => 'Auto-assigned on order placement',
                'max_retries' => 3
            ]
        );
        
        // Log result
        if (!empty($result['assigned_count'])) {
            fn_log_event('orders', 'assignment', [
                'order_id' => $order_id,
                'courier_id' => $result['assignments'][0]['courier_id'] ?? null,
                'batch_id' => $result['batch_id'],
                'type' => 'auto_assignment'
            ]);
        }
        
    } catch (\Exception $e) {
        // Log error but don't break order placement
        fn_log_event('orders', 'assignment_error', [
            'order_id' => $order_id,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * Hook: change_order_status
 * Handle assignment when order status changes
 */
function fn_order_assignment_change_order_status(&$status_to, &$status_from, &$order_info, &$force_notification, &$order_statuses, &$place_order)
{
    $order_id = $order_info['order_id'];
    
    // If order becomes "Processing" from "Open", trigger assignment
    if ($status_to === 'P' && $status_from === 'O') {
        try {
            $assignmentService = Tygh::$app['addons.order_assignment.assignment_service'];
            
            $result = $assignmentService->bulkAssignOrders(
                [$order_id],
                [
                    'trigger' => 'status_change',
                    'notes' => "Auto-assigned on status change to {$status_to}"
                ]
            );
            
            if (!empty($result['assigned_count'])) {
                fn_set_notification('N', __('notice'), __('order_assignment.order_auto_assigned', [
                    '[order_id]' => $order_id,
                    '[courier]' => $result['assignments'][0]['courier_name']
                ]));
            }
            
        } catch (\Exception $e) {
            // Log error
            fn_log_event('orders', 'assignment_error', [
                'order_id' => $order_id,
                'error' => $e->getMessage()
            ]);
        }
    }
    
    // If order is cancelled, update assignment status
    if (in_array($status_to, ['I', 'C', 'F'])) { // Incompleted, Cancelled, Failed
        try {
            $db = Tygh::$app['db'];
            
            // Update assignment status
            $db->query(
                "UPDATE ?:order_assignment_orders 
                 SET status = 'X', updated_at = ?i 
                 WHERE order_id = ?i AND status = 'C'",
                TIME,
                $order_id
            );
            
            // Decrement courier count
            $courier_id = $db->getField(
                "SELECT courier_id FROM ?:order_assignment_orders 
                 WHERE order_id = ?i AND status = 'X'",
                $order_id
            );
            
            if ($courier_id) {
                $db->query(
                    "UPDATE ?:order_assignment_couriers 
                     SET current_assigned_count = GREATEST(0, current_assigned_count - 1)
                     WHERE courier_id = ?i",
                    $courier_id
                );
            }
            
        } catch (\Exception $e) {
            fn_log_event('orders', 'assignment_update_error', [
                'order_id' => $order_id,
                'error' => $e->getMessage()
            ]);
        }
    }
}

/**
 * Hook: update_order
 * Handle assignment when order is updated
 */
function fn_order_assignment_update_order(&$order, &$order_id, &$old_order)
{
    // Check if shipping address changed
    $address_fields = ['s_city', 's_state', 's_zipcode', 's_address'];
    $address_changed = false;
    
    foreach ($address_fields as $field) {
        if (($order[$field] ?? '') !== ($old_order[$field] ?? '')) {
            $address_changed = true;
            break;
        }
    }
    
    if (!$address_changed) {
        return;
    }
    
    // Check if order is already assigned
    try {
        $db = Tygh::$app['db'];
        
        $assignment = $db->getRow(
            "SELECT a.*, c.name as courier_name
             FROM ?:order_assignment_orders a
             LEFT JOIN ?:order_assignment_couriers c ON a.courier_id = c.courier_id
             WHERE a.order_id = ?i AND a.status = 'C'",
            $order_id
        );
        
        if (empty($assignment)) {
            return; // Not assigned, nothing to do
        }
        
        // Check if courier can still service new location
        $canService = $db->getField(
            "SELECT COUNT(*) 
             FROM ?:order_assignment_locations 
             WHERE courier_id = ?i 
               AND city = ?s 
               AND is_active = 'Y'",
            $assignment['courier_id'],
            $order['s_city']
        );
        
        if (!$canService) {
            // Courier cannot service new location
            fn_set_notification('W', __('warning'), __('order_assignment.location_change_warning', [
                '[order_id]' => $order_id,
                '[courier]' => $assignment['courier_name'],
                '[new_city]' => $order['s_city']
            ]));
            
            // Log warning
            fn_log_event('orders', 'assignment_warning', [
                'order_id' => $order_id,
                'courier_id' => $assignment['courier_id'],
                'message' => 'Address changed to location not serviced by assigned courier',
                'new_city' => $order['s_city']
            ]);
        }
        
    } catch (\Exception $e) {
        fn_log_event('orders', 'assignment_check_error', [
            'order_id' => $order_id,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * Hook: get_orders
 * Add assignment information to order list
 */
function fn_order_assignment_get_orders(&$params, &$items_per_page, &$lang_code)
{
    if (!empty($params['add_assignment_info'])) {
        // This will be processed in the post-hook
        Registry::set('runtime.order_assignment.add_info', true);
    }
}

/**
 * Hook: get_orders_post
 * Add assignment information after orders are retrieved
 */
function fn_order_assignment_get_orders_post(&$params, &$orders, &$auth)
{
    if (!Registry::get('runtime.order_assignment.add_info')) {
        return;
    }
    
    if (empty($orders)) {
        return;
    }
    
    $db = Tygh::$app['db'];
    $order_ids = array_keys($orders);
    
    // Get assignments for all orders in one query
    $assignments = $db->getHash(
        "SELECT a.order_id, a.*, c.name as courier_name
         FROM ?:order_assignment_orders a
         LEFT JOIN ?:order_assignment_couriers c ON a.courier_id = c.courier_id
         WHERE a.order_id IN (?n) AND a.status = 'C'",
        'order_id',
        $order_ids
    );
    
    // Add assignment info to each order
    foreach ($orders as $order_id => &$order) {
        $order['assignment'] = $assignments[$order_id] ?? null;
    }
    
    Registry::del('runtime.order_assignment.add_info');
}

/**
 * Hook: delete_order
 * Clean up assignment when order is deleted
 */
function fn_order_assignment_delete_order(&$order_id)
{
    try {
        $db = Tygh::$app['db'];
        
        // Get courier ID before deletion
        $courier_id = $db->getField(
            "SELECT courier_id FROM ?:order_assignment_orders 
             WHERE order_id = ?i AND status = 'C'",
            $order_id
        );
        
        // Delete assignment (cascade will handle this via FK, but we do it explicitly for count)
        $db->query(
            "DELETE FROM ?:order_assignment_orders WHERE order_id = ?i",
            $order_id
        );
        
        // Decrement courier count
        if ($courier_id) {
            $db->query(
                "UPDATE ?:order_assignment_couriers 
                 SET current_assigned_count = GREATEST(0, current_assigned_count - 1)
                 WHERE courier_id = ?i",
                $courier_id
            );
        }
        
    } catch (\Exception $e) {
        fn_log_event('orders', 'assignment_delete_error', [
            'order_id' => $order_id,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * Cron job: Reset daily courier counts
 * Should be run daily at midnight
 */
function fn_order_assignment_reset_daily_counts()
{
    try {
        $db = Tygh::$app['db'];
        
        // Reset all courier counts to 0
        $db->query("UPDATE ?:order_assignment_couriers SET current_assigned_count = 0");
        
        // Log the reset
        fn_log_event('general', 'runtime', [
            'type' => 'info',
            'message' => 'Daily courier counts reset successfully'
        ]);
        
        return true;
        
    } catch (\Exception $e) {
        fn_log_event('general', 'runtime', [
            'type' => 'error',
            'message' => 'Failed to reset daily courier counts: ' . $e->getMessage()
        ]);
        
        return false;
    }
}

/**
 * Cron job: Clean old logs
 * Should be run weekly
 */
function fn_order_assignment_clean_old_logs()
{
    try {
        $db = Tygh::$app['db'];
        
        // Delete logs older than 30 days
        $cutoff_date = TIME - (30 * 24 * 60 * 60);
        
        $db->query(
            "DELETE FROM ?:order_assignment_logs WHERE created_at < ?i",
            $cutoff_date
        );
        
        fn_log_event('general', 'runtime', [
            'type' => 'info',
            'message' => 'Old assignment logs cleaned successfully'
        ]);
        
        return true;
        
    } catch (\Exception $e) {
        fn_log_event('general', 'runtime', [
            'type' => 'error',
            'message' => 'Failed to clean old logs: ' . $e->getMessage()
        ]);
        
        return false;
    }
}