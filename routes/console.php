<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('listings:expire')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('listings:send-expiry-reminders')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('otp:prune')->daily()->withoutOverlapping();
Schedule::command('media:cleanup-orphans')->daily()->withoutOverlapping();
Schedule::command('imports:recover-stale')->hourly()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->withoutOverlapping();
Schedule::command('queue:monitor media,notifications,default --max=1000')->everyFiveMinutes();
