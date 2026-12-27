<?php

return [
    'admin' => [
        'config' => [
            'title' => 'Grades.com Reviews',
            'info'  => 'Review requests after completed orders and a reviews widget for your storefront.',

            'settings' => [
                'title' => 'Grades.com Reviews',
                'info'  => 'Connect your Grades.com account, ask customers for reviews and show your reviews.',
            ],

            'connection' => [
                'title'            => 'Connection',
                'info'             => 'Create an API key at https://my.grades.com/connect with the reviews:write and companies:read scopes.',
                'api-key'          => 'Grades.com API key',
                'api-key-info'     => 'Starts with gk_live_. Encrypted when you save; never shown again.',
                'business-id'      => 'Business ID',
                'business-id-info' => 'The Grades.com business (location) to send requests for. Run "php artisan grades:businesses" to list the IDs your key can reach.',
            ],

            'requests' => [
                'title'             => 'Review requests',
                'info'              => 'When an order is completed, Grades.com emails (or texts) the customer a link to your review page. The same request for every customer.',
                'enabled'           => 'Send review requests',
                'enabled-info'      => 'Off until you turn it on.',
                'delay-hours'       => 'Wait before sending (hours)',
                'delay-hours-info'  => '0 to 720. Counted from the moment the order is completed.',
                'window-days'       => 'Ask the same customer at most once every (days)',
                'window-days-info'  => '1 to 365.',
            ],

            'widget' => [
                'title'                         => 'Storefront reviews widget',
                'info'                          => 'Show your reviews from Google and other sites with a Grades.com widget.',
                'enabled'                       => 'Show the widget',
                'placement'                     => 'Where',
                'placement-product-description' => 'Product pages, below the description',
                'placement-product-page'        => 'Product pages, at the end',
                'placement-all-pages'           => 'Every page, above the footer',
                'code'                          => 'Widget code',
                'code-info'                     => 'Paste the code from Review Widgets at https://my.grades.com/review-widgets. Only the widget settings are kept, never scripts.',
            ],
        ],
    ],

    'command' => [
        'no-key'     => 'Add your Grades.com API key in Configure > Grades.com Reviews first.',
        'none'       => 'Your key reaches no business. Check its scopes at https://my.grades.com/connect.',
        'read-only'  => 'This check reads only; it sends nothing.',
    ],
];
