<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Grades.com API
    |--------------------------------------------------------------------------
    |
    | The address of the Grades.com Reviews API. Leave it as is; it can be
    | changed for testing only.
    |
    */

    'api_base' => env('GRADES_API_BASE', 'https://app.grades.com/api/v1'),

    /*
    |--------------------------------------------------------------------------
    | Order model
    |--------------------------------------------------------------------------
    |
    | The Bagisto order model the background job reads the order from.
    |
    */

    'order_model' => 'Webkul\\Sales\\Models\\Order',

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | The queue connection and queue name for the review request jobs. Null
    | uses the application's default.
    |
    */

    'queue_connection' => env('GRADES_QUEUE_CONNECTION'),

    'queue' => env('GRADES_QUEUE'),

];
