<?php
/**
 * ============================================
 * FILE: app/addons/order_assignment/func.php
 * Helper Functions for Order Assignment
 * ============================================
 */

if (!defined('BOOTSTRAP')) { die('Access denied'); }

use Tygh\Registry;
use Tygh\Tygh;
use Tygh\Addons\OrderAssignment\Installer;

/**
 * Install addon hook
 */
function fn_order_assignment_install()
{
    // Load Installer class
    require_once __DIR__ . '/src/Installer.php';
    
    // Run installation
    return Installer::onInstall();
}

/**
 * Uninstall addon hook
 */
function fn_order_assignment_uninstall()
{
    require_once __DIR__ . '/src/Installer.php';
    
    return Installer::onUninstall();
}


/**
 * Check if order can be assigned
 *
 * @param int $order_id Order ID
 * @return bool
 */
function fn_order_assignment_can_assign($order_id)
{
    $db = Tygh::$app['db'];
    
    // Check if order exists
    $order = fn_get_order_info($order_id);
    if (empty($order)) {
        return false;
    }
    
    // Check if order is in valid status
    if (!in_array($order['status'], ['O', 'P'])) {
        return false;
    }
    
    // Check if already assigned
    $is_assigned = $db->getField(
        "SELECT COUNT(*) FROM ?:order_assignment_orders 
         WHERE order_id = ?i AND status = 'C'",
        $order_id
    );
    
    return !$is_assigned;
}

/**
 * Get assignment info for order
 *
 * @param int $order_id Order ID
 * @return array|null
 */
function fn_order_assignment_get_assignment($order_id)
{
    $db = Tygh::$app['db'];
    
    return $db->getRow(
        "SELECT a.*, c.name as courier_name, c.phone as courier_phone
         FROM ?:order_assignment_orders a
         LEFT JOIN ?:order_assignment_couriers c ON a.courier_id = c.courier_id
         WHERE a.order_id = ?i AND a.status = 'C'",
        $order_id
    );
}

/**
 * Get courier workload for today
 *
 * @param int $courier_id Courier ID
 * @return array
 */
function fn_order_assignment_get_courier_workload($courier_id)
{
    $db = Tygh::$app['db'];
    
    $courier = $db->getRow(
        "SELECT * FROM ?:order_assignment_couriers WHERE courier_id = ?i",
        $courier_id
    );
    
    if (empty($courier)) {
        return null;
    }
    
    // Get today's assignments
    $today_start = mktime(0, 0, 0);
    $today_end = mktime(23, 59, 59);
    
    $assignments = $db->getArray(
        "SELECT a.*, o.total, o.s_city, o.s_state
         FROM ?:order_assignment_orders a
         LEFT JOIN ?:orders o ON a.order_id = o.order_id
         WHERE a.courier_id = ?i 
           AND a.status = 'C'
           AND a.assignment_date BETWEEN ?i AND ?i
         ORDER BY a.assignment_date DESC",
        $courier_id,
        $today_start,
        $today_end
    );
    
    return [
        'courier' => $courier,
        'assignments' => $assignments,
        'count' => count($assignments),
        'capacity' => $courier['daily_capacity'],
        'available' => $courier['daily_capacity'] - count($assignments),
        'utilization' => round((count($assignments) / $courier['daily_capacity']) * 100, 2)
    ];
}

/**
 * Get available couriers for city
 *
 * @param string $city City name
 * @param string $state_code State code (optional)
 * @return array
 */
function fn_order_assignment_get_available_couriers($city, $state_code = '')
{
    $db = Tygh::$app['db'];
    $company_id = Registry::get('runtime.company_id') ?: 0;
    
    $condition = $db->quote(
        "AND c.company_id = ?i AND c.status = 'A' AND c.is_on_leave = 'N'",
        $company_id
    );
    
    $condition .= " AND c.current_assigned_count < c.daily_capacity";
    $condition .= $db->quote(" AND loc.city = ?s AND loc.is_active = 'Y'", $city);
    
    if (!empty($state_code)) {
        $condition .= $db->quote(" AND loc.state_code = ?s", $state_code);
    }
    
    return $db->getArray(
        "SELECT c.*, 
                (c.daily_capacity - c.current_assigned_count) as available_capacity
         FROM ?:order_assignment_couriers c
         INNER JOIN ?:order_assignment_locations loc ON c.courier_id = loc.courier_id
         WHERE 1 {$condition}
         ORDER BY available_capacity DESC"
    );
}

/**
 * Get assignment statistics
 *
 * @param array $params Filter parameters
 * @return array
 */
function fn_order_assignment_get_statistics($params = [])
{
    $db = Tygh::$app['db'];
    
    $condition = "";
    
    // Date range
    if (!empty($params['from_date'])) {
        $condition .= $db->quote(" AND created_at >= ?i", $params['from_date']);
    }
    
    if (!empty($params['to_date'])) {
        $condition .= $db->quote(" AND created_at <= ?i", $params['to_date']);
    }
    
    // Company filter
    if (!empty($params['company_id'])) {
        $condition .= $db->quote(" AND company_id = ?i", $params['company_id']);
    }
    
    // Get overall statistics
    $stats = $db->getRow(
        "SELECT 
            COUNT(*) as total_assignments,
            SUM(CASE WHEN status = 'C' THEN 1 ELSE 0 END) as confirmed,
            SUM(CASE WHEN status = 'P' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'F' THEN 1 ELSE 0 END) as failed,
            SUM(CASE WHEN status = 'X' THEN 1 ELSE 0 END) as cancelled
         FROM ?:order_assignment_orders
         WHERE 1 {$condition}"
    );
    
    // Get top couriers
    $top_couriers = $db->getArray(
        "SELECT 
            c.courier_id,
            c.name,
            COUNT(a.assignment_id) as assignment_count
         FROM ?:order_assignment_couriers c
         LEFT JOIN ?:order_assignment_orders a ON c.courier_id = a.courier_id
         WHERE a.status = 'C' {$condition}
         GROUP BY c.courier_id, c.name
         ORDER BY assignment_count DESC
         LIMIT 10"
    );
    
    // Calculate success rate
    $total = $stats['total_assignments'] ?? 0;
    $confirmed = $stats['confirmed'] ?? 0;
    $success_rate = $total > 0 ? round(($confirmed / $total) * 100, 2) : 0;
    
    return [
        'overall' => $stats,
        'success_rate' => $success_rate,
        'top_couriers' => $top_couriers
    ];
}

/**
 * Send notification to courier
 *
 * @param int $courier_id Courier ID
 * @param array $assignment Assignment data
 * @return bool
 */
function fn_order_assignment_notify_courier($courier_id, $assignment)
{
    $db = Tygh::$app['db'];
    
    $courier = $db->getRow(
        "SELECT * FROM ?:order_assignment_couriers WHERE courier_id = ?i",
        $courier_id
    );
    
    if (empty($courier) || empty($courier['email'])) {
        return false;
    }
    
    $order = fn_get_order_info($assignment['order_id']);
    
    // Prepare email
    $subject = __('order_assignment.notification_subject', [
        '[order_id]' => $assignment['order_id']
    ]);
    
    $body = __('order_assignment.notification_body', [
        '[courier_name]' => $courier['name'],
        '[order_id]' => $assignment['order_id'],
        '[customer]' => $order['firstname'] . ' ' . $order['lastname'],
        '[address]' => $order['s_address'] . ', ' . $order['s_city'],
        '[total]' => fn_format_price($order['total'])
    ]);
    
    // Send email
    return fn_send_mail(
        $courier['email'],
        Registry::get('settings.Company.company_orders_department'),
        $subject,
        $body
    );
}

/**
 * Format assignment status
 *
 * @param string $status Status code
 * @return string
 */
function fn_order_assignment_format_status($status)
{
    $statuses = [
        'P' => __('order_assignment.status_pending'),
        'C' => __('order_assignment.status_confirmed'),
        'F' => __('order_assignment.status_failed'),
        'X' => __('order_assignment.status_cancelled')
    ];
    
    return $statuses[$status] ?? __('unknown');
}

/**
 * Get batch summary
 *
 * @param string $batch_id Batch ID
 * @return array
 */
function fn_order_assignment_get_batch_summary($batch_id)
{
    $db = Tygh::$app['db'];
    
    $summary = $db->getRow(
        "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'C' THEN 1 ELSE 0 END) as confirmed,
            SUM(CASE WHEN status = 'P' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'F' THEN 1 ELSE 0 END) as failed,
            MIN(created_at) as started_at,
            MAX(updated_at) as completed_at
         FROM ?:order_assignment_orders
         WHERE assignment_batch_id = ?s",
        $batch_id
    );
    
    // Get assignments
    $assignments = $db->getArray(
        "SELECT a.*, o.total, o.s_city, c.name as courier_name
         FROM ?:order_assignment_orders a
         LEFT JOIN ?:orders o ON a.order_id = o.order_id
         LEFT JOIN ?:order_assignment_couriers c ON a.courier_id = c.courier_id
         WHERE a.assignment_batch_id = ?s
         ORDER BY a.created_at DESC",
        $batch_id
    );
    
    return [
        'batch_id' => $batch_id,
        'summary' => $summary,
        'assignments' => $assignments
    ];
}

/**
 * Validate courier availability
 *
 * @param int $courier_id Courier ID
 * @param string $city City
 * @return bool
 */
function fn_order_assignment_validate_courier($courier_id, $city)
{
    $db = Tygh::$app['db'];
    
    // Check courier exists and is active
    $courier = $db->getRow(
        "SELECT * FROM ?:order_assignment_couriers 
         WHERE courier_id = ?i AND status = 'A' AND is_on_leave = 'N'",
        $courier_id
    );
    
    if (empty($courier)) {
        return false;
    }
    
    // Check capacity
    if ($courier['current_assigned_count'] >= $courier['daily_capacity']) {
        return false;
    }
    
    // Check location
    $can_service = $db->getField(
        "SELECT COUNT(*) FROM ?:order_assignment_locations 
         WHERE courier_id = ?i AND city = ?s AND is_active = 'Y'",
        $courier_id,
        $city
    );
    
    return $can_service > 0;
}

/**
 * Export assignments to CSV
 *
 * @param array $params Filter parameters
 * @return string File path
 */
function fn_order_assignment_export_csv($params = [])
{
    $db = Tygh::$app['db'];
    
    $condition = "";
    
    if (!empty($params['batch_id'])) {
        $condition .= $db->quote(" AND assignment_batch_id = ?s", $params['batch_id']);
    }
    
    if (!empty($params['from_date'])) {
        $condition .= $db->quote(" AND created_at >= ?i", $params['from_date']);
    }
    
    $assignments = $db->getArray(
        "SELECT 
            a.assignment_id,
            a.order_id,
            a.assignment_batch_id,
            c.name as courier_name,
            o.firstname,
            o.lastname,
            o.s_city,
            o.s_state,
            o.total,
            a.status,
            FROM_UNIXTIME(a.created_at) as assigned_at
         FROM ?:order_assignment_orders a
         LEFT JOIN ?:order_assignment_couriers c ON a.courier_id = c.courier_id
         LEFT JOIN ?:orders o ON a.order_id = o.order_id
         WHERE 1 {$condition}
         ORDER BY a.created_at DESC"
    );
    
    // Create CSV
    $filename = 'assignments_' . date('Y-m-d_H-i-s') . '.csv';
    $filepath = fn_get_cache_path(false) . $filename;
    
    $fp = fopen($filepath, 'w');
    
    // Headers
    fputcsv($fp, [
        'Assignment ID',
        'Order ID',
        'Batch ID',
        'Courier',
        'Customer',
        'City',
        'State',
        'Total',
        'Status',
        'Assigned At'
    ]);
    
    // Data
    foreach ($assignments as $row) {
        fputcsv($fp, [
            $row['assignment_id'],
            $row['order_id'],
            $row['assignment_batch_id'],
            $row['courier_name'],
            $row['firstname'] . ' ' . $row['lastname'],
            $row['s_city'],
            $row['s_state'],
            $row['total'],
            fn_order_assignment_format_status($row['status']),
            $row['assigned_at']
        ]);
    }
    
    fclose($fp);
    
    return $filepath;
}