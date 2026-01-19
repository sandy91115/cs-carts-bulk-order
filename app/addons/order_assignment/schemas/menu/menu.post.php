<?php


$schema['top']['orders']['items']['order_assignment'] = [
    'href' => 'order_assignment.manage',
    'position' => 500,
    'subitems' => [
        'unassigned_orders' => [
            'href' => 'order_assignment.manage',
            'position' => 100
        ],
        'bulk_assignment' => [
            'href' => 'order_assignment.assign',
            'position' => 200
        ],
        'assignment_history' => [
            'href' => 'order_assignment.history',
            'position' => 300
        ],
        'manage_couriers' => [
            'href' => 'couriers.manage',
            'position' => 400
        ]
    ]
];

return $schema;