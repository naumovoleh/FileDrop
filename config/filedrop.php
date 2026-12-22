<?php

declare(strict_types=1);

return [
    'disk' => env('DOCUMENTS_DISK', 'local'),
    'recipient' => env('DELETION_NOTIFICATION_EMAIL'),
];
