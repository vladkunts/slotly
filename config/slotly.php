<?php

return [
    // Slots are generated for this many days ahead, including today.
    'horizon_days' => 28,

    'default_timezone' => env('BUSINESS_DEFAULT_TIMEZONE', 'Europe/Moscow'),

    'timezones' => [
        'Europe/Kaliningrad' => 'Калининград (UTC+2)',
        'Europe/Moscow' => 'Москва (UTC+3)',
        'Europe/Samara' => 'Самара (UTC+4)',
        'Asia/Yekaterinburg' => 'Екатеринбург (UTC+5)',
        'Asia/Omsk' => 'Омск (UTC+6)',
        'Asia/Novosibirsk' => 'Новосибирск (UTC+7)',
        'Asia/Irkutsk' => 'Иркутск (UTC+8)',
        'Asia/Yakutsk' => 'Якутск (UTC+9)',
        'Asia/Vladivostok' => 'Владивосток (UTC+10)',
        'Asia/Magadan' => 'Магадан (UTC+11)',
        'Asia/Kamchatka' => 'Камчатка (UTC+12)',
    ],

    'otp' => [
        // Demo stub: a fixed public code, not real phone verification.
        'demo_enabled' => env('OTP_DEMO_ENABLED', false),
        'demo_code' => '0000',
        'ttl_minutes' => 5,
    ],

    'webhook' => [
        'url' => env('WEBHOOK_URL'),
        'secret' => env('WEBHOOK_SECRET', ''),
        'mock_enabled' => env('MOCK_WEBHOOK_ENABLED', false),
    ],
];
