<?php
/**
 * Order Assignment System - Bootstrap
 * Location: app/addons/order_assignment/src/Bootstrap.php
 */

namespace Tygh\Addons\OrderAssignment;

use Tygh\Core\ApplicationInterface;
use Tygh\Core\BootstrapInterface;

class Bootstrap implements BootstrapInterface
{
    /**
     * @inheritDoc
     */
    public function boot(ApplicationInterface $app)
    {
        // Register services
        $app->register(new ServiceProvider());

        // Register hooks
        $this->registerHooks();
    }

    /**
     * Register addon hooks
     */
    private function registerHooks()
    {
        fn_register_hooks(
            'place_order',
            'change_order_status',
            'update_order',
            'delete_order'
        );
    }

    /**
     * Check if addon is properly configured
     */
    public static function isConfigured()
    {
        try {
            $db = \Tygh\Tygh::$app['db'];

            // Check tables
            $tables = $db->getField(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                 AND table_name LIKE ?s",
                'cscart_order_assignment_%'
            );

            return $tables >= 4;

        } catch (\Exception $e) {
            return false;
        }
    }
}
