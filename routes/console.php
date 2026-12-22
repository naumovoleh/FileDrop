<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('documents:cleanup')->everyMinute()->withoutOverlapping()->runInBackground();
Schedule::command('notifications:publish')->everyMinute()->withoutOverlapping()->runInBackground();
