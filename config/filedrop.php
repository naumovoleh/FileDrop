<?php

declare(strict_types=1);

return [
    'disk' => env('DOCUMENTS_DISK', 'local'),
    'recipient' => env('DELETION_NOTIFICATION_EMAIL'),
    'rabbitmq' => [
        'host' => env('RABBITMQ_HOST', 'rabbitmq'),
        'port' => (int) env('RABBITMQ_PORT', 5672),
        'user' => env('RABBITMQ_USER', 'filedrop'),
        'password' => env('RABBITMQ_PASSWORD'),
        'vhost' => env('RABBITMQ_VHOST', 'filedrop'),
    ],
];
