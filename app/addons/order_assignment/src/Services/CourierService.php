<?php
namespace Tygh\Addons\OrderAssignment\Services;

use Tygh\Addons\OrderAssignment\Models\CourierModel;
use Tygh\Tygh;

class CourierService
{
    /**
     * @var CourierModel
     */
    private $courierModel;

    /**
     * Constructor
     *
     * @param CourierModel $courierModel
     */
    public function __construct(CourierModel $courierModel)
    {
        $this->courierModel = $courierModel;
    }

    /**
     * Get available couriers for assignment
     *
     * @param array $filters
     * @return array
     */
    public function getAvailableCouriers(array $filters = [])
    {
        return $this->courierModel->getAvailableCouriers($filters);
    }

    /**
     * Find best courier for specific order
     *
     * @param array $orderData
     * @return array|null
     */
    public function findBestCourier(array $orderData)
    {
        $courierId = $this->courierModel->findBestCourierForOrder($orderData);

        if ($courierId) {
            return $this->courierModel->getCourierWithLocations($courierId);
        }

        return null;
    }

    /**
     * Check courier availability for location
     *
     * @param int $courierId
     * @param string $city
     * @param string $state
     * @return bool
     */
    public function isCourierAvailableForLocation($courierId, $city, $state = '')
    {
        return $this->courierModel->canServiceLocation($courierId, $city);
    }

    /**
     * Update courier capacity
     *
     * @param int $courierId
     * @param int $change
     * @return bool
     */
    public function updateCourierCapacity($courierId, $change)
    {
        return $this->courierModel->updateCapacity($courierId, $change);
    }

    /**
     * Reset daily capacities for all couriers
     *
     * @return bool
     */
    public function resetDailyCapacities()
    {
        return $this->courierModel->resetDailyCapacity();
    }

    /**
     * Get courier performance statistics
     *
     * @param int $courierId
     * @param array $dateRange
     * @return array
     */
    public function getCourierStatistics($courierId, array $dateRange = [])
    {
        $db = Tygh::$app['db'];

        $condition = $db->quote(" AND courier_id = ?i", $courierId);
        if (!empty($dateRange['from']) && !empty($dateRange['to'])) {
            $condition .= $db->quote(
                " AND assignment_date BETWEEN ?i AND ?i",
                $dateRange['from'],
                $dateRange['to']
            );
        }

        $stats = $db->getRow(
            "SELECT
                COUNT(*) as total_assignments,
                SUM(CASE WHEN status = 'C' THEN 1 ELSE 0 END) as completed_assignments,
                SUM(CASE WHEN status = 'F' THEN 1 ELSE 0 END) as failed_assignments,
                AVG(CASE WHEN status = 'C' THEN assignment_date - created_at END) as avg_completion_time
             FROM ?:order_assignment_orders
             WHERE 1 {$condition}"
        );

        // Get courier info
        $courier = $this->courierModel->getById($courierId);

        return array_merge($stats, [
            'courier' => $courier,
            'utilization_rate' => $courier ? ($courier['current_assigned_count'] / $courier['daily_capacity']) * 100 : 0
        ]);
    }

    /**
     * Validate courier data
     *
     * @param array $courierData
     * @return array
     */
    public function validateCourierData(array $courierData)
    {
        $errors = [];

        // Required fields
        $required = ['name', 'daily_capacity'];
        foreach ($required as $field) {
            if (empty($courierData[$field])) {
                $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
            }
        }

        // Capacity validation
        if (!empty($courierData['daily_capacity']) && $courierData['daily_capacity'] <= 0) {
            $errors[] = 'Daily capacity must be greater than 0';
        }

        // Email validation
        if (!empty($courierData['email']) && !filter_var($courierData['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }
}
