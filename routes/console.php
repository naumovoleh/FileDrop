<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

foreach (['documents:cleanup', 'notifications:publish'] as $command) {
    // Include blocked I/O in the wall-clock limit. Even SIGKILL precedes lock expiry.
    Schedule::exec("timeout --kill-after=5s 45s php artisan $command")
        ->everyMinute()->withoutOverlapping(1)->runInBackground();
}
