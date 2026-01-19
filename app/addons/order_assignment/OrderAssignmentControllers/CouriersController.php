<?php

namespace Tygh\Addons\OrderAssignment\Controllers\Backend;

use Tygh\Tygh;

class CouriersController
{
    /**
     * @var \Tygh\Addons\OrderAssignment\Models\CourierModel
     */
    private $courierModel;
    
    /**
     * Constructor
     */
    public function __construct()
    {
        $this->courierModel = Tygh::$app['addons.order_assignment.courier_model'];
    }
    
    /**
     * List all couriers
     * 
     * @param array $params
     * @return array
     */
    public function actionManage($params)
    {
        list($couriers, $search) = $this->courierModel->getAvailableCouriers(
            array_merge($params, ['items_per_page' => 20])
        );
        
        Tygh::$app['view']->assign('couriers', $couriers);
        Tygh::$app['view']->assign('search', $search);
        
        return [CONTROLLER_STATUS_OK];
    }
    
    /**
     * Show courier form (add/edit)
     * 
     * @param array $params
     * @return array
     */
    public function actionUpdate($params)
    {
        if (!empty($params['courier_id'])) {
            $courier = $this->courierModel->getById($params['courier_id']);
            $courier['locations'] = $this->courierModel->getCourierLocations($params['courier_id']);
            
            Tygh::$app['view']->assign('courier', $courier);
        }
        
        return [CONTROLLER_STATUS_OK];
    }
    
    /**
     * Update/create courier (POST)
     * 
     * @param array $params
     * @return array
     */
    public function actionMUpdate($params)
    {
        $courierId = !empty($params['courier_id']) ? $params['courier_id'] : 0;
        $courierData = $params['courier_data'] ?? [];
        
        if ($courierId) {
            // Update
            $this->courierModel->update($courierId, $courierData);
            
            if (!empty($courierData['locations'])) {
                $this->courierModel->updateLocations($courierId, $courierData['locations']);
            }
            
            fn_set_notification('N', __('notice'), __('order_assignment.courier_updated'));
        } else {
            // Create
            $courierId = $this->courierModel->create($courierData);
            
            if ($courierId && !empty($courierData['locations'])) {
                $this->courierModel->updateLocations($courierId, $courierData['locations']);
            }
            
            fn_set_notification('N', __('notice'), __('order_assignment.courier_created'));
        }
        
        return [CONTROLLER_STATUS_REDIRECT, 'couriers.manage'];
    }
    
    /**
     * Delete courier (POST)
     * 
     * @param array $params
     * @return array
     */
    public function actionMDelete($params)
    {
        if (!empty($params['courier_id'])) {
            // Check for active assignments
            $hasAssignments = Tygh::$app['db']->getField(
                "SELECT COUNT(*) FROM ?:order_assignment_orders 
                 WHERE courier_id = ?i AND status = 'C'",
                $params['courier_id']
            );
            
            if ($hasAssignments > 0) {
                fn_set_notification(
                    'E',
                    __('error'),
                    __('order_assignment.cannot_delete_courier_with_assignments')
                );
            } else {
                $this->courierModel->delete($params['courier_id']);
                fn_set_notification('N', __('notice'), __('order_assignment.courier_deleted'));
            }
        }
        
        return [CONTROLLER_STATUS_REDIRECT, 'couriers.manage'];
    }
}