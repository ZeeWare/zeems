<?php

use Illuminate\Support\Facades\Schedule;

// Static mode: publish scheduled pages and catch up on changes. Needs the
// Laravel scheduler, e.g. this cron entry: * * * * * php artisan schedule:run
Schedule::command('zeems:build --if-needed')->everyMinute()->withoutOverlapping();

// The plugin and theme store: fetch the registry once a day, so the admin
// shows which plugins and themes have updates.
Schedule::command('zeems:updates --refresh')->dailyAt('04:17')->withoutOverlapping();
