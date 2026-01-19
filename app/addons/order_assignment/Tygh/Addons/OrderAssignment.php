<?php

namespace Tygh\Addons;

use Tygh\Tygh;
use Tygh\Registry;
use Tygh\Addons\OrderAssignment\Installer;
use Tygh\Addons\OrderAssignment\ServiceProvider;

/**
 * ===================================
 * FILE: Tygh/Addons/OrderAssignment.php
 * Main Addon Class for Order Assignment System
 * ===================================
 */
class OrderAssignment extends \Tygh\Core\Addons\Addon
{
    /**
     * Addon identifier
     */
    public $addon_id = 'order_assignment';

    /**
     * Called when addon is installed
     *
     * @return bool
     */
    public function install()
    {
        // Run custom installation logic
        return Installer::install();
    }

    /**
     * Called when addon is uninstalled
     *
     * @return bool
     */
    public function uninstall()
    {
        // Run custom uninstallation logic
        return Installer::uninstall();
    }

    /**
     * Called when addon is enabled
     *
     * @return bool
     */
    public function enable()
    {
        // Register service provider
        $app = Tygh::$app;
        $serviceProvider = new ServiceProvider();
        $serviceProvider->register($app);

        // Register hooks
        $this->registerHooks();

        // Clear cache
        Registry::set('runtime.database.skip_cache', true);
        fn_clear_cache();

        return true;
    }

    /**
     * Called when addon is disabled
     *
     * @return bool
     */
    public function disable()
    {
        // Unregister hooks
        $this->unregisterHooks();

        // Clear cache
        Registry::set('runtime.database.skip_cache', true);
        fn_clear_cache();

        return true;
    }

    /**
     * Register addon hooks
     */
    private function registerHooks()
    {
        // Hook into order placement to trigger auto-assignment
        fn_register_hooks(
            [
                'place_order' => [$this, 'onPlaceOrder'],
                'change_order_status' => [$this, 'onChangeOrderStatus'],
                'update_order' => [$this, 'onUpdateOrder']
            ],
            $this->addon_id
        );
    }

    /**
     * Unregister addon hooks
     */
    private function unregisterHooks()
    {
        // Remove registered hooks
        fn_unregister_hooks($this->addon_id);
    }

    /**
     * Hook: Called when an order is placed
     *
     * @param array $cart
     * @param array $auth
     * @param array $params
     */
    public function onPlaceOrder($cart, $auth, $params)
    {
        // Check if auto-assignment is enabled
        if (Registry::get('addons.order_assignment.enable_auto_assignment') !== 'Y') {
            return;
        }

        // Get the assignment service
        $assignmentService = Tygh::$app['addons.order_assignment.assignment_service'];

        // Auto-assign the order if possible
        try {
            $orderId = $params['order_id'] ?? null;
            if ($orderId) {
                $result = $assignmentService->bulkAssignOrders([$orderId], ['auto' => true]);

                // Log auto-assignment result
                if (!empty($result['assigned'])) {
                    fn_log_event('orders', 'assignment_auto', [
                        'order_id' => $orderId,
                        'courier_id' => $result['assignments'][0]['courier_id'],
                        'batch_id' => $result['batch_id']
                    ]);
                }
            }
        } catch (\Exception $e) {
            // Log error but don't break order placement
            fn_log_event('orders', 'assignment_error', [
                'order_id' => $orderId ?? 0,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Hook: Called when order status changes
     *
     * @param array $status_to
     * @param array $status_from
     * @param array $order_info
     */
    public function onChangeOrderStatus($status_to, $status_from, $order_info)
    {
        $order_id = $order_info['order_id'];

        // If order becomes "Processing" and was "Open", trigger assignment
        if ($status_to === 'P' && $status_from === 'O') {
            $this->triggerOrderAssignment($order_id);
        }

        // If order is cancelled, update assignment status
        if ($status_to === 'I') { // Cancelled/Incomplete
            $this->updateAssignmentStatus($order_id, 'X'); // Cancelled
        }
    }

    /**
     * Hook: Called when order is updated
     *
     * @param array $order
     * @param array $order_id
     * @param array $old_order
     */
    public function onUpdateOrder($order, $order_id, $old_order)
    {
        // Check if shipping address changed - might need reassignment
        if ($this->shippingAddressChanged($order, $old_order)) {
            $this->handleShippingAddressChange($order_id, $order);
        }
    }

    /**
     * Trigger assignment for a specific order
     *
     * @param int $orderId
     */
    private function triggerOrderAssignment($orderId)
    {
        try {
            $assignmentService = Tygh::$app['addons.order_assignment.assignment_service'];
            $result = $assignmentService->bulkAssignOrders([$orderId], ['trigger' => 'status_change']);

            if (!empty($result['assigned'])) {
                fn_set_notification('N', __('notice'), __('order_assignment.auto_assigned', [
                    '[order_id]' => $orderId,
                    '[courier]' => $result['assignments'][0]['courier_name']
                ]));
            }
        } catch (\Exception $e) {
            fn_log_event('orders', 'assignment_trigger_error', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Update assignment status when order status changes
     *
     * @param int $orderId
     * @param string $status
     */
    private function updateAssignmentStatus($orderId, $status)
    {
        try {
            $assignmentModel = Tygh::$app['addons.order_assignment.assignment_model'];

            // Update assignment status
            $assignmentModel->update(
                ['order_id' => $orderId],
                ['status' => $status, 'updated_at' => TIME]
            );

            // Log the status change
            $assignmentModel->logAction(
                'ORDER_' . $orderId,
                $orderId,
                null,
                'STATUS_CHANGE',
                "Order status changed to: {$status}",
                'ORDER_STATUS_UPDATE'
            );

        } catch (\Exception $e) {
            fn_log_event('orders', 'assignment_status_update_error', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Check if shipping address changed
     *
     * @param array $newOrder
     * @param array $oldOrder
     * @return bool
     */
    private function shippingAddressChanged($newOrder, $oldOrder)
    {
        $fields = ['s_city', 's_state', 's_zipcode'];

        foreach ($fields as $field) {
            if (($newOrder[$field] ?? '') !== ($oldOrder[$field] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle shipping address change - may need reassignment
     *
     * @param int $orderId
     * @param array $order
     */
    private function handleShippingAddressChange($orderId, $order)
    {
        try {
            // Check if order is already assigned
            $orderModel = Tygh::$app['addons.order_assignment.order_model'];

            if ($orderModel->isOrderAssigned($orderId)) {
                // Order is already assigned - check if new location is still serviceable
                $assignmentModel = Tygh::$app['addons.order_assignment.assignment_model'];
                $assignment = $assignmentModel->getAll(['order_id' => $orderId], 1);

                if (!empty($assignment)) {
                    $courierModel = Tygh::$app['addons.order_assignment.courier_model'];
                    $courierId = $assignment[0]['courier_id'];

                    // Check if courier can still service new location
                    $availableCouriers = $courierModel->getAvailableCouriers([
                        'city' => $order['s_city']
                    ]);

                    $courierIds = array_column($availableCouriers['data'] ?? [], 'courier_id');

                    if (!in_array($courierId, $courierIds)) {
                        // Current courier cannot service new location
                        fn_set_notification('W', __('warning'), __('order_assignment.location_change_warning', [
                            '[order_id]' => $orderId
                        ]));
                    }
                }
            }

        } catch (\Exception $e) {
            fn_log_event('orders', 'address_change_error', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get addon settings
     *
     * @return array
     */
    public function getSettings()
    {
        return [
            'enable_auto_assignment' => Registry::get('addons.order_assignment.enable_auto_assignment'),
            'assignment_mode' => Registry::get('addons.order_assignment.assignment_mode'),
            'max_bulk_size' => Registry::get('addons.order_assignment.max_bulk_size')
        ];
    }

    /**
     * Check if addon is properly configured
     *
     * @return bool
     */
    public function isConfigured()
    {
        $courierModel = Tygh::$app['addons.order_assignment.courier_model'];
        $couriers = $courierModel->getAll([], 1);

        return !empty($couriers);
    }
}
