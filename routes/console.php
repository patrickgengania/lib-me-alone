<?php

use App\Services\Circulation;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('library:maintain', function (Circulation $circulation) {
    $circulation->maintain();
})->purpose('Expire pickup holds, advance waitlists, and send loan reminders');

Schedule::command('library:maintain')->everyMinute()->withoutOverlapping();
