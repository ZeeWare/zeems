<?php

use Illuminate\Support\Facades\Schedule;

// Static mode: publish scheduled pages and catch up on changes. Needs the
// Laravel scheduler, e.g. this cron entry: * * * * * php artisan schedule:run
Schedule::command('zeems:build --if-needed')->everyMinute()->withoutOverlapping();
