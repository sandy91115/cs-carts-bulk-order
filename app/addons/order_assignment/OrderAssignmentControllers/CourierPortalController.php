<?php
namespace Tygh\Addons\OrderAssignment\Controllers\Frontend;

use Tygh\Tygh;
use Tygh\Registry;

class CourierPortalController
{
    /**
     * @var \Tygh\Addons\OrderAssignment\Models\AssignmentModel
     */
    private $assignmentModel;
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->assignmentModel = Tygh::$app['addons.order_assignment.assignment_model'];
    }
    
    /**
     * View courier assignments
     * 
     * @param array $params
     * @return array
     */
    public function actionMyAssignments($params)
    {
        $auth = Tygh::$app['session']['auth'];
        
        if (empty($auth['user_id'])) {
            return [CONTROLLER_STATUS_REDIRECT, 'auth.login_form'];
        }
        
        // Get courier ID from user ID
        $courierId = Tygh::$app['db']->getField(
            "SELECT courier_id FROM ?:order_assignment_couriers WHERE user_id = ?i",
            $auth['user_id']
        );
        
        if (!$courierId) {
            fn_set_notification('E', __('error'), __('order_assignment.not_a_courier'));
            return [CONTROLLER_STATUS_REDIRECT, 'index.index'];
        }
        
        // Get assignments
        $assignments = Tygh::$app['db']->getArray(
            "SELECT a.*, o.* 
             FROM ?:order_assignment_orders a
             LEFT JOIN ?:orders o ON a.order_id = o.order_id
             WHERE a.courier_id = ?i
               AND DATE(FROM_UNIXTIME(a.assignment_date)) = CURDATE()
             ORDER BY a.assignment_date DESC",
            $courierId
        );
        
        Tygh::$app['view']->assign('assignments', $assignments);
        
        return [CONTROLLER_STATUS_OK, 'addons/order_assignment/views/courier_portal/my_assignments.tpl'];
    }
}