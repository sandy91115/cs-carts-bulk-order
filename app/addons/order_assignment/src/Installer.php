<?php
/**
 * Order Assignment System - Installer
 * Location: app/addons/order_assignment/src/Installer.php
 */

namespace Tygh\Addons\OrderAssignment;

use Tygh\Addons\InstallerInterface;
use Tygh\Core\ApplicationInterface;
use Tygh\Tygh;

class Installer implements InstallerInterface
{
    /**
     * @var ApplicationInterface
     */
    private $app;

    /**
     * @inheritDoc
     */
    public static function factory(ApplicationInterface $app): InstallerInterface
    {
        return new self($app);
    }

    /**
     * Installer constructor.
     *
     * @param ApplicationInterface $app
     */
    public function __construct(ApplicationInterface $app)
    {
        $this->app = $app;
    }

    /**
     * @inheritDoc
     */
    public function onBeforeInstall(): void
    {
        // Pre-install checks can be added here if needed
    }

    /**
     * @inheritDoc
     */
    public function onInstall(): void
    {
        $db = $this->app['db'];

        try {
            // Start transaction
            $db->query('START TRANSACTION');

            // Create tables
            $this->createTables($db);

            // Insert sample data
            $this->insertSampleData($db);

            // Commit
            $db->query('COMMIT');

        } catch (\Exception $e) {
            $db->query('ROLLBACK');
            fn_set_notification('E', __('error'), 'Installation failed: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * @inheritDoc
     */
    public function onUninstall(): void
    {
        $db = $this->app['db'];

        try {
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_logs");
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_orders");
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_locations");
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_couriers");

        } catch (\Exception $e) {
            fn_set_notification('E', __('error'), 'Uninstall failed: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Create database tables
     */
    private static function createTables($db)
    {
        // Couriers table
        $db->query("
            CREATE TABLE IF NOT EXISTS ?:order_assignment_couriers (
                courier_id mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
                user_id mediumint(8) unsigned DEFAULT NULL,
                company_id int(11) unsigned NOT NULL DEFAULT '0',
                name varchar(255) NOT NULL,
                email varchar(128) DEFAULT NULL,
                phone varchar(32) DEFAULT NULL,
                vehicle_type varchar(20) NOT NULL DEFAULT 'BIKE',
                daily_capacity int(11) NOT NULL DEFAULT '20',
                current_assigned_count int(11) NOT NULL DEFAULT '0',
                max_weight decimal(10,2) DEFAULT NULL,
                status char(1) NOT NULL DEFAULT 'A',
                is_on_leave char(1) NOT NULL DEFAULT 'N',
                created_at int(11) unsigned NOT NULL DEFAULT '0',
                updated_at int(11) unsigned NOT NULL DEFAULT '0',
                PRIMARY KEY (courier_id),
                KEY idx_company (company_id),
                KEY idx_status (status),
                KEY idx_capacity (status, current_assigned_count, daily_capacity)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Locations table
        $db->query("
            CREATE TABLE IF NOT EXISTS ?:order_assignment_locations (
                location_id mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
                courier_id mediumint(8) unsigned NOT NULL,
                city varchar(255) NOT NULL,
                state_code varchar(32) DEFAULT NULL,
                is_active char(1) NOT NULL DEFAULT 'Y',
                created_at int(11) unsigned NOT NULL DEFAULT '0',
                PRIMARY KEY (location_id),
                KEY idx_courier (courier_id),
                KEY idx_city (city),
                KEY idx_active (is_active, city),
                CONSTRAINT fk_location_courier FOREIGN KEY (courier_id) 
                    REFERENCES ?:order_assignment_couriers (courier_id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Assignments table
        $db->query("
            CREATE TABLE IF NOT EXISTS ?:order_assignment_orders (
                assignment_id mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
                order_id mediumint(8) unsigned NOT NULL,
                courier_id mediumint(8) unsigned NOT NULL,
                assignment_batch_id varchar(100) NOT NULL,
                company_id int(11) unsigned NOT NULL DEFAULT '0',
                assigned_by mediumint(8) unsigned NOT NULL DEFAULT '0',
                assignment_date int(11) unsigned NOT NULL DEFAULT '0',
                status char(1) NOT NULL DEFAULT 'P',
                notes text,
                created_at int(11) unsigned NOT NULL DEFAULT '0',
                updated_at int(11) unsigned NOT NULL DEFAULT '0',
                PRIMARY KEY (assignment_id),
                UNIQUE KEY idx_order_status (order_id, status),
                KEY idx_courier (courier_id),
                KEY idx_batch (assignment_batch_id),
                KEY idx_status (status),
                CONSTRAINT fk_assignment_courier FOREIGN KEY (courier_id) 
                    REFERENCES ?:order_assignment_couriers (courier_id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Logs table
        $db->query("
            CREATE TABLE IF NOT EXISTS ?:order_assignment_logs (
                log_id int(11) unsigned NOT NULL AUTO_INCREMENT,
                batch_id varchar(100) NOT NULL,
                order_id mediumint(8) unsigned DEFAULT NULL,
                courier_id mediumint(8) unsigned DEFAULT NULL,
                action varchar(100) NOT NULL,
                error_message text,
                error_code varchar(50) DEFAULT NULL,
                company_id int(11) unsigned NOT NULL DEFAULT '0',
                created_at int(11) unsigned NOT NULL DEFAULT '0',
                PRIMARY KEY (log_id),
                KEY idx_batch (batch_id),
                KEY idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /**
     * Insert sample data
     */
    private static function insertSampleData($db)
    {
        // Check if data exists
        $count = $db->getField("SELECT COUNT(*) FROM ?:order_assignment_couriers");
        if ($count > 0) {
            return;
        }

        $time = TIME;

        // Sample couriers
        $couriers = [
            ['Rajesh Kumar', 'rajesh@example.com', '9876543210', 'BIKE', 25, 'Meerut', 'UP'],
            ['Amit Singh', 'amit@example.com', '9876543211', 'CAR', 40, 'Delhi', 'DL'],
            ['Priya Sharma', 'priya@example.com', '9876543212', 'BIKE', 20, 'Meerut', 'UP'],
        ];

        foreach ($couriers as $courier) {
            $courier_id = $db->query(
                "INSERT INTO ?:order_assignment_couriers 
                (name, email, phone, vehicle_type, daily_capacity, status, created_at, updated_at) 
                VALUES (?s, ?s, ?s, ?s, ?i, 'A', ?i, ?i)",
                $courier[0], $courier[1], $courier[2], $courier[3], $courier[4], $time, $time
            );

            // Add location
            $db->query(
                "INSERT INTO ?:order_assignment_locations 
                (courier_id, city, state_code, is_active, created_at) 
                VALUES (?i, ?s, ?s, 'Y', ?i)",
                $courier_id, $courier[5], $courier[6], $time
            );
        }
    }

    /**
     * Uninstall addon
     */
    public static function uninstall()
    {
        $db = Tygh::$app['db'];
        
        try {
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_logs");
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_orders");
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_locations");
            $db->query("DROP TABLE IF EXISTS ?:order_assignment_couriers");
            
            return true;
            
        } catch (\Exception $e) {
            fn_set_notification('E', __('error'), 'Uninstall failed: ' . $e->getMessage());
            return false;
        }
    }
}