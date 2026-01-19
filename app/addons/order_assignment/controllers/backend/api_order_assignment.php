<?php

use Tygh\Addons\OrderAssignment\Controllers\Backend\ApiOrderAssignmentController;

if (!defined('BOOTSTRAP')) { die('Access denied'); }

$controller = new ApiOrderAssignmentController();

// API endpoints for Order Assignment System
if ($_SERVER['REQUEST_METHOD'] == 'GET') {

    // GET /api/order_assignment/orders - Fetch unassigned orders
    if ($mode == 'orders') {
        return $controller->getUnassignedOrders($_REQUEST);
    }

    // GET /api/order_assignment/couriers - Fetch available couriers
    if ($mode == 'couriers') {
        return $controller->getAvailableCouriers($_REQUEST);
    }

    // GET /api/order_assignment/assignments/{batch_id} - View assignment results
    if ($mode == 'assignments') {
        return $controller->getAssignmentResults($_REQUEST);
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // POST /api/order_assignment/bulk_assign - Bulk assign orders
    if ($mode == 'bulk_assign') {
        return $controller->bulkAssignOrders($_REQUEST);
    }
}
