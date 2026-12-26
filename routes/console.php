<?php

use Illuminate\Support\Facades\Schedule;

// Auto-poster: publish due posts, retry failures, queue hand-posted platforms.
Schedule::command('hub:post-due')->everyMinute()->withoutOverlapping(10);

// Music under the videos of the next two days (switch "post_music").
Schedule::command('hub:mix-music')->everyFiveMinutes()->withoutOverlapping(20);

// Server page: keep a 5-minute history of the server snapshot (30 days) for trends and the disk forecast.
Schedule::command('hub:server-sample')->everyFiveMinutes()->withoutOverlapping(5);

// Pinterest: renew the connection before it runs out, even on days nothing is pinned (owner gets an SMS if it fails).
Schedule::call(function () {
    $acc = \App\Models\PlatformAccount::for('pinterest');
    if (! $acc || ! $acc->refresh_token) {
        return;
    }
    try {
        app(\App\Services\Pinterest::class)->token($acc);
    } catch (\Throwable $e) {
        \App\Models\AuditLog::record('platform.refresh_failed', 'pinterest', ['error' => mb_substr($e->getMessage(), 0, 200)]);
        app(\App\Services\Sms::class)->owner('RehoSpace: the Pinterest connection could not renew. Open /admin and press Connect Pinterest.', 'pin-refresh-'.now()->format('Ymd'));
    }
})->name('pinterest-refresh')->dailyAt('05:10');

// Facebook and Instagram: does our connection still work? (Home shows the answer.)
Schedule::call(fn () => app(\App\Services\AccountHealth::class)->watch())->name('account-health')->hourlyAt(17);

// Familia ya RehoSpace: send waiting message SMS in batches.
Schedule::command('hub:send-messages')->everyMinute()->withoutOverlapping(10);

// Central payments: follow app payments whose webhook was missed, retell apps that did not answer.
Schedule::command('hub:payments-tick')->everyTwoMinutes()->withoutOverlapping(10);

// Learning store: check pending payments with Snippe, close the stale ones.
Schedule::command('hub:store-sync')->everyMinute()->withoutOverlapping(10);

// Reho Academy: live class reminders (about an hour before) and renewal reminders (09:00, Dar es Salaam).
Schedule::command('hub:academy-remind')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('hub:academy-remind --renewals')->dailyAt('06:00');   // 09:00 EAT (server runs UTC)

// Programmes: pay reminders and releasing unpaid places.
Schedule::command('hub:programmes-tick')->hourly()->withoutOverlapping(10);

// Free courses: the next lesson by SMS when it is due.
Schedule::command('hub:learn-drip')->everyThirtyMinutes()->withoutOverlapping(10);

// Support contracts ending within 14 days: next payment link by SMS.
Schedule::command('hub:order-renewals')->dailyAt('06:15')->withoutOverlapping(10);   // 09:15 EAT

// People who left a number: remind the owner after a day without a call, send due follow-up SMS (daytime only).
Schedule::command('hub:lead-watch')->hourlyAt(5)->withoutOverlapping(10);

// Visitors report: drop visits older than the privacy page promises.
Schedule::call(fn () => \App\Services\Visitors::prune())->name('visitors-prune')->dailyAt('00:40');

Schedule::command('workspace:post-due')->everyMinute()->withoutOverlapping(10);

// RehoSpace accounts: "your plan ends in 7 days / tomorrow" by SMS (switch account_reminders, off).
Schedule::command('hub:account-reminders')->dailyAt('09:15')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(30);
