<?php

use Tygh\Addons\OrderAssignment\Controllers\Backend\CouriersController;

if (!defined('BOOTSTRAP')) { die('Access denied'); }

$controller = new CouriersController();

// GET requests
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    
    if ($mode == 'manage') {
        return $controller->actionManage($_REQUEST);
    }
    
    if ($mode == 'update') {
        return $controller->actionUpdate($_REQUEST);
    }
}

// POST requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    if ($mode == 'm_update') {
        return $controller->actionMUpdate($_REQUEST);
    }
    
    if ($mode == 'm_delete') {
        return $controller->actionMDelete($_REQUEST);
    }
}
