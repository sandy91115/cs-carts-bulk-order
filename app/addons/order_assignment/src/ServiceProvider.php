<?php
namespace Tygh\Addons\OrderAssignment;

use Pimple\Container;
use Pimple\ServiceProviderInterface;
use Tygh\Addons\OrderAssignment\Models\CourierModel;
use Tygh\Addons\OrderAssignment\Models\OrderModel;
use Tygh\Addons\OrderAssignment\Models\AssignmentModel;
use Tygh\Addons\OrderAssignment\Services\AssignmentService;
use Tygh\Addons\OrderAssignment\Services\NotificationService;

class ServiceProvider implements ServiceProviderInterface
{
    /**
     * Register services
     * 
     * @param Container $app
     */
    public function register(Container $app)
    {
        // Register Models
        $app['addons.order_assignment.courier_model'] = function ($app) {
            return new CourierModel($app['db']);
        };
        
        $app['addons.order_assignment.order_model'] = function ($app) {
            return new OrderModel($app['db']);
        };
        
        $app['addons.order_assignment.assignment_model'] = function ($app) {
            return new AssignmentModel($app['db']);
        };
        
        // Register Services
        $app['addons.order_assignment.order_service'] = function ($app) {
            return new \Tygh\Addons\OrderAssignment\Services\OrderService(
                $app['addons.order_assignment.order_model']
            );
        };

        $app['addons.order_assignment.assignment_service'] = function ($app) {
            return new AssignmentService(
                $app['addons.order_assignment.courier_model'],
                $app['addons.order_assignment.order_model'],
                $app['addons.order_assignment.assignment_model']
            );
        };

        $app['addons.order_assignment.notification_service'] = function ($app) {
            return new NotificationService($app['mailer']);
        };
    }
}
