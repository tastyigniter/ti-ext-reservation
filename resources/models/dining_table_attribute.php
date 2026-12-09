<?php

return [
    'form' => [
        'fields' => [
            'location_id' => [
                'type' => 'hidden',
            ],
            'name' => [
                'label' => 'lang:admin::lang.label_name',
                'type' => 'text',
                'span' => 'left',
            ],
            'icon' => [
                'label' => 'lang:igniter.reservation::default.table_attributes.label_icon',
                'type' => 'text',
                'span' => 'right',
                'comment' => 'lang:igniter.reservation::default.table_attributes.help_icon',
            ],
            'priority' => [
                'label' => 'lang:igniter.reservation::default.dining_tables.label_priority',
                'type' => 'number',
                'default' => 0,
                'span' => 'left',
            ],
            'is_enabled' => [
                'label' => 'lang:admin::lang.label_status',
                'type' => 'switch',
                'default' => true,
                'span' => 'right',
            ],
        ],
    ],
];
