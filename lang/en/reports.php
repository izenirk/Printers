<?php

return [

    'filename' => [
        'completed_applications' => 'completed_applications',
        'devices' => 'devices',
        'supplies_list' => 'supplies',
        'analytics_supplies' => 'analytics_supplies',
        'analytics_toner' => 'analytics_toner',
    ],

    'csv' => [
        'completed_applications' => [
            'Date',
            'Title',
            'Work type',
            'Device',
            'Cabinet',
            'Assignee',
            'Employee description',
        ],
        'devices' => [
            'Inv. no.',
            'Serial',
            'IP',
            'Model',
            'Manufacturer',
            'Type',
            'Cabinet',
            'Transfer status',
            'Work status',
            'Supplies (stock qty)',
        ],
        'supplies' => [
            'Date',
            'Supply',
            'Operation',
            'Quantity',
            'Change',
        ],
        'supplies_inventory' => [
            'Type',
            'Manufacturer',
            'Model',
            'In stock',
            'In use',
            'Written off',
            'Disposed',
        ],
        'toner' => [
            'Date and time',
            'Inv. number',
            'IP address',
            'Model',
            'Summary',
            'Pages printed',
            'Poll error',
            'Warnings',
        ],
    ],

];
