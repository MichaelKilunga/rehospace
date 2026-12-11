<?php

use Illuminate\Support\Facades\Schedule;

// Auto-poster: publish due posts, retry failures, queue hand-posted platforms.
Schedule::command('hub:post-due')->everyMinute()->withoutOverlapping(10);

// Server page: keep a 5-minute history of the server snapshot (30 days) for trends and the disk forecast.
Schedule::command('hub:server-sample')->everyFiveMinutes()->withoutOverlapping(5);
