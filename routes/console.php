<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduler — run `php artisan schedule:work` locally or add the cron entry
| `* * * * * cd /path-to-app && php artisan schedule:run >> /dev/null 2>&1` in production.
*/

Schedule::command('monitoring:dispatch')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('notifications:digests immediate')->hourly(); // flush alerts held during quiet hours
Schedule::command('notifications:digests daily_digest')->dailyAt('08:00');
Schedule::command('notifications:digests weekly_digest')->weeklyOn(1, '08:00');
Schedule::command('offers:check-expiring')->dailyAt('07:00');
Schedule::command('providers:sync')->hourly();
Schedule::command('currency:refresh')->dailyAt('03:00');
Schedule::command('monitoring:prune')->weekly();
Schedule::command('queue:prune-failed --hours=720')->daily();
