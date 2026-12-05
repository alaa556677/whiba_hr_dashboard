<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks (spec 8). Run `php artisan schedule:work` locally, or a cron
| entry `* * * * * php artisan schedule:run` in production.
*/

Schedule::command('attendance:close-day')->dailyAt('00:30')->timezone(config('hr.defaults.timezone'))->withoutOverlapping()->onOneServer();
Schedule::command('documents:expiry-alerts')->dailyAt('09:00')->timezone(config('hr.defaults.timezone'))->onOneServer();
Schedule::command('holidays:upcoming-alerts')->dailyAt('10:00')->timezone(config('hr.defaults.timezone'))->onOneServer();
Schedule::command('leaves:yearly-reset')->yearlyOn(1, 1, '00:10')->timezone(config('hr.defaults.timezone'))->onOneServer();
