<?php

return [
    'form' => [
        'fields' => [
            'id' => [
                'type' => 'hidden',
            ],
            'dining_area_id' => [
                'type' => 'hidden',
            ],
            'name' => [
                'label' => 'lang:admin::lang.label_name',
                'type' => 'text',
                'span' => 'left',
            ],
            'type' => [
                'label' => 'lang:igniter.reservation::default.dining_area_items.label_type',
                'type' => 'select',
                'default' => 'other',
                'span' => 'right',
            ],
            'width' => [
                'label' => 'lang:igniter.reservation::default.dining_area_items.label_width',
                'type' => 'number',
                'default' => 120,
                'span' => 'left',
            ],
            'height' => [
                'label' => 'lang:igniter.reservation::default.dining_area_items.label_height',
                'type' => 'number',
                'default' => 60,
                'span' => 'right',
            ],
            'shape' => [
                'label' => 'lang:igniter.reservation::default.dining_area_items.label_shape',
                'type' => 'radiotoggle',
                'default' => 'rectangle',
                'options' => [
                    'rectangle' => 'lang:igniter.reservation::default.dining_tables.text_rectangle',
                    'round' => 'lang:igniter.reservation::default.dining_tables.text_round',
                ],
            ],
        ],
    ],
];
