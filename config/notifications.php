<?php

return [
    'push_driver' => env('PUSH_DRIVER', 'log'),

    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'service_account_path' => env('FCM_SERVICE_ACCOUNT_PATH'),
    ],

    'queues' => [
        'push' => 'notifications',
        'sms' => 'notifications',
    ],
];
