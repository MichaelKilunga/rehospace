<?php

use Illuminate\Support\Facades\Schedule;

// Auto-poster: publish due posts, retry failures, queue hand-posted platforms.
Schedule::command('hub:post-due')->everyMinute()->withoutOverlapping(10);
