<?php

use App\Models\AiActivity;
use Illuminate\Support\Facades\Schedule;

// Static mode: publish scheduled pages and catch up on changes. Needs the
// Laravel scheduler, e.g. this cron entry: * * * * * php artisan schedule:run
Schedule::command('zeems:build --if-needed')->everyMinute()->withoutOverlapping();

// The plugin and theme store: fetch the registry once a day, so the admin
// shows which plugins and themes have updates.
Schedule::command('zeems:updates --refresh')->dailyAt('04:17')->withoutOverlapping();

// Updates of ZeeMS itself: check once a day, and install patch releases
// when automatic updates are turned on in the admin.
Schedule::command('zeems:self-update --refresh --auto')->dailyAt('04:47')->withoutOverlapping();

// The log of what AI assistants did is kept for 90 days.
Schedule::command('model:prune', ['--model' => [AiActivity::class]])->dailyAt('03:41');

// Forms: answers older than each form keeps them are deleted once a day.
Schedule::call(fn () => \App\Models\Form::pruneSubmissions())->name('zeems:forms-prune')->dailyAt('03:53');
