<?php
use Tygh\Addons\OrderAssignment\Controllers\Frontend\CourierPortalController;

if (!defined('BOOTSTRAP')) { die('Access denied'); }

$controller = new CourierPortalController();

if ($mode == 'my_assignments') {
    return $controller->actionMyAssignments($_REQUEST);
}
