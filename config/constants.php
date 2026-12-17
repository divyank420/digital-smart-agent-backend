<?php

return [
    'MANUAL_WHATSAPP_UPDATES' => 'Manual Whatsapp Updates',
    'AUTOMATED_EMAIL_ALERTS'  => 'Automated Email Alerts',

    'RM_STATUS' => [
        'INACTIVE'   => 0,
        'ACTIVE' => 1,
        'MATURED' => 2,
    ],
    'statuses' => [
        'PENDING'   => 'Pending Approval',
        'COMPLETED' => 'Completed Successfully',
    ],
    'current_version' => env('APP_CURRENT_VERSION', "2.1.5"),
    'is_force_update' => env('APP_FORCE_UPDATE', true),
    "notification_models"=>[
        'agents'=>'App\Models\User',
        'customers'=>'App\Models\SavingCustomer',

    ]
];

