<?php

use App\Services\ScheduleHealth;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new \App\Jobs\NotifyIndexNow)->everyFiveMinutes();

// Release expired credit reservations every 5 minutes
Schedule::command('credits:release-expired')->everyFiveMinutes();

// media:cleanup-temp is now owned by shrang-temp-cleanup.timer (hourly).
// One service runs this existing command as shrang and the safe /tmp pass as root.
// Keep application cleanup running until the owner installs that root service.
if (! config('temporary.system_timer', false)) {
    Schedule::command('media:cleanup-temp --apply')->hourly()->withoutOverlapping();
}

Schedule::command('payments:close-expired-checkouts')->hourly()->withoutOverlapping()->runInBackground();

// Prune failed jobs daily
Schedule::command('queue:prune-failed')->daily();
// A database cascade can remove song evidence without going through WordDictionary.
Schedule::command('shrang:recount-pronunciation --quiet')->dailyAt('03:20')->withoutOverlapping()->runInBackground();

// Bounded abandonment checks; reuse terminal failure/release, never retry providers.
Schedule::command('generation:monitor-stale')->everyFiveMinutes()->withoutOverlapping();

// Resume only the existing account-deletion journal after in-flight work ends.
Schedule::command('account:deletion-recover --resume')->everyMinute()->withoutOverlapping();

Schedule::call(function (): void {
    $retention = app(\App\Services\FileRetention::class);
    if ($retention->options()['enabled'] && ! ($retention->state()['stopped'] ?? false)) {
        \App\Jobs\ProcessClipFileExpiry::dispatch();
    } else {
        app(ScheduleHealth::class)->completed('clip-file-expiry');
    }
})->name('clip-file-expiry')->everyFifteenMinutes()->withoutOverlapping();

Schedule::call(fn () => \App\Models\HelpHelperConversation::where('created_at', '<', now()->subDays(90))->delete())
    ->name('help-helper-retention')->daily()->withoutOverlapping();

\Illuminate\Support\Facades\Artisan::command('reminders:queue', function (\App\Services\Reminders $reminders) {
    $reminders->schedule();
});
Artisan::command('reminders:locations', function (\App\Services\Reminders $reminders, \App\Services\ReminderLocation $locations) {
    $reminders->fillLocations($locations);
});
Artisan::command('reminders:monitor', function (\App\Services\ReminderHealth $health) {
    $health->heartbeat();
    if (now()->minute === 15) {
        $health->check();
    }
});
Schedule::command('reminders:monitor')->everyMinute();
Artisan::command('scheduler:health', function (\App\Services\ReminderHealth $health) {
    if (!$health->fresh()) {
        $this->error('Scheduler heartbeat missing or older than 10 minutes.');
        return 1;
    }
    $this->info('PASS scheduler heartbeat within 10 minutes');
    return 0;
});
Schedule::command('reminders:queue')->hourly()->withoutOverlapping()->runInBackground();

Artisan::command('covers:cards', function (\App\Services\CardCover $cards) {
    $count = $failed = 0;
    $root = $cards::disk()->path('');
    foreach ($cards::eligible()->lazyByIdDesc(100) as $asset) {
        foreach ($cards::WIDTHS as $width) {
            if ($cards::disk()->exists($cards::key($asset, $width))) {
                continue;
            }
            if (disk_free_space($root) < 5 * 1024 ** 3) {
                $this->error('Insufficient space for cover copies.');
                return 1;
            }
            try {
                $cards->build($asset->id);
                foreach ($cards::WIDTHS as $size) {
                    if (! $cards::disk()->exists($cards::key($asset, $size))) {
                        throw new \RuntimeException('Missing copy');
                    }
                }
                $count++;
            } catch (\Throwable) {
                $failed++;
            }
            usleep(350000);
            break;
        }
    }
    $this->info("Built $count cover pairs, $failed unavailable");
    return $failed ? 1 : 0;
})->purpose('Build missing cover sizes slowly outside generation queues');

Schedule::command('covers:cards')->everyThirtyMinutes()->withoutOverlapping()->runInBackground();

if (app()->environment('production') && config('services.stripe.adjustments_since') === null) {
    $activation = app(\App\Services\OwnerAlertState::class)->read('stripe-adjustments.json');
    config(['services.stripe.adjustments_since' => $activation['since'] ?? null]);
}
if (config('services.stripe.adjustments_since') !== null) {
    Schedule::command(ScheduleHealth::ADJUSTMENTS)->cron(ScheduleHealth::ADJUSTMENTS_CRON)->timezone('UTC')->withoutOverlapping()
        ->onFailure(static fn () => app(ScheduleHealth::class)->completed(ScheduleHealth::ADJUSTMENTS.'-failure'));
}

Artisan::command('music:prepare', function (\App\Services\MusicLibrary $library) {
    $library->process();
});
Schedule::command('music:prepare')->everyMinute()->runInBackground()->withoutOverlapping(70)
    ->when(fn () => in_array('pending', array_column(app(\App\Services\MusicLibrary::class)->catalog()['pieces'],'state'),true));

// Register on every boot so background schedule:finish also records successful exits.
foreach (Schedule::events() as $event) {
    $name = ScheduleHealth::name($event);
    if ($name && ! in_array($name, ['clip-file-expiry', 'indexnow'], true)) {
        $event->onSuccess(static fn () => app(ScheduleHealth::class)->completed($name));
    }
}

Artisan::command('scheduler:watch {--report-only}', function (\App\Services\OwnerAlertMonitor $monitor) {
    $result = $monitor->run([], reportOnly: $this->option('report-only'), schedulesOnly: true);
    $this->line(json_encode($result, JSON_THROW_ON_ERROR));
});

Artisan::command('scheduler:scratch-complete', function (ScheduleHealth $health) {
    $health->completed('media:cleanup-temp');
});
