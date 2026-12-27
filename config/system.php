<?php

/*
 * Grades.com settings in Bagisto's admin: Configure > Grades.com Reviews.
 *
 * Every field is global (not per channel or locale), so one row per field in core_config.
 * The API key is a password field; it is encrypted in core_config right after each save.
 */

return [
    [
        'key'  => 'grades',
        'name' => 'grades::app.admin.config.title',
        'info' => 'grades::app.admin.config.info',
        'sort' => 90,
    ], [
        'key'  => 'grades.settings',
        'name' => 'grades::app.admin.config.settings.title',
        'info' => 'grades::app.admin.config.settings.info',
        'icon' => 'settings/store.svg',
        'sort' => 1,
    ], [
        'key'    => 'grades.settings.connection',
        'name'   => 'grades::app.admin.config.connection.title',
        'info'   => 'grades::app.admin.config.connection.info',
        'sort'   => 1,
        'fields' => [
            [
                'name'  => 'api_key',
                'title' => 'grades::app.admin.config.connection.api-key',
                'info'  => 'grades::app.admin.config.connection.api-key-info',
                'type'  => 'password',
            ], [
                'name'       => 'business_id',
                'title'      => 'grades::app.admin.config.connection.business-id',
                'info'       => 'grades::app.admin.config.connection.business-id-info',
                'type'       => 'text',
                'validation' => 'max:36',
            ],
        ],
    ], [
        'key'    => 'grades.settings.requests',
        'name'   => 'grades::app.admin.config.requests.title',
        'info'   => 'grades::app.admin.config.requests.info',
        'sort'   => 2,
        'fields' => [
            [
                'name'    => 'enabled',
                'title'   => 'grades::app.admin.config.requests.enabled',
                'info'    => 'grades::app.admin.config.requests.enabled-info',
                'type'    => 'boolean',
                'default' => 0,
            ], [
                'name'       => 'delay_hours',
                'title'      => 'grades::app.admin.config.requests.delay-hours',
                'info'       => 'grades::app.admin.config.requests.delay-hours-info',
                'type'       => 'number',
                'default'    => 24,
                'validation' => 'integer|between:0,720',
            ], [
                'name'       => 'window_days',
                'title'      => 'grades::app.admin.config.requests.window-days',
                'info'       => 'grades::app.admin.config.requests.window-days-info',
                'type'       => 'number',
                'default'    => 90,
                'validation' => 'integer|between:1,365',
            ],
        ],
    ], [
        'key'    => 'grades.settings.widget',
        'name'   => 'grades::app.admin.config.widget.title',
        'info'   => 'grades::app.admin.config.widget.info',
        'sort'   => 3,
        'fields' => [
            [
                'name'    => 'enabled',
                'title'   => 'grades::app.admin.config.widget.enabled',
                'type'    => 'boolean',
                'default' => 0,
            ], [
                'name'    => 'placement',
                'title'   => 'grades::app.admin.config.widget.placement',
                'type'    => 'select',
                'default' => 'product_description',
                'options' => [
                    [
                        'title' => 'grades::app.admin.config.widget.placement-product-description',
                        'value' => 'product_description',
                    ], [
                        'title' => 'grades::app.admin.config.widget.placement-product-page',
                        'value' => 'product_page',
                    ], [
                        'title' => 'grades::app.admin.config.widget.placement-all-pages',
                        'value' => 'all_pages',
                    ],
                ],
            ], [
                'name'  => 'code',
                'title' => 'grades::app.admin.config.widget.code',
                'info'  => 'grades::app.admin.config.widget.code-info',
                'type'  => 'textarea',
            ],
        ],
    ],
];
