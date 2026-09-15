<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Release expired credit reservations every 5 minutes
Schedule::command('credits:release-expired')->everyFiveMinutes();

// Application-owned temp storage only; never traverses system temp directories.
Schedule::command('media:cleanup-temp --apply')->dailyAt('01:30')->withoutOverlapping();

// Prune failed jobs daily
Schedule::command('queue:prune-failed')->daily();

// Bounded abandonment checks; reuse terminal failure/release, never retry providers.
Schedule::command('generation:monitor-stale')->everyFiveMinutes()->withoutOverlapping();

// Resume only the existing account-deletion journal after in-flight work ends.
Schedule::command('account:deletion-recover --resume')->everyMinute()->withoutOverlapping();

// Analytics never blocks Admin requests or the scheduler's other tasks.
Schedule::command('analytics:refresh')->everyFiveMinutes()->withoutOverlapping(15)->runInBackground();
