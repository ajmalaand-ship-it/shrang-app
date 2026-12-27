<?php

namespace App\Services;

use App\Jobs\NotifyIndexNow;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

final class ScheduleHealth
{
    public const ADJUSTMENTS = 'shrang:reconcile-stripe-adjustments';

    public const ADJUSTMENTS_CRON = '40 3 * * *';

    public const COMMANDS = [
        self::ADJUSTMENTS,
        'credits:release-expired', 'payments:close-expired-checkouts', 'queue:prune-failed',
        'generation:monitor-stale', 'account:deletion-recover --resume', 'reminders:monitor',
        'reminders:queue', 'covers:cards', 'music:prepare',
    ];

    public const CALLBACKS = [
        'clip-file-expiry',
        'help-helper-retention', NotifyIndexNow::class,
    ];

    public function __construct(private OwnerAlertState $state) {}

    public static function name(Event $event): ?string
    {
        if ($event instanceof CallbackEvent) {
            if (! in_array($event->description, self::CALLBACKS, true)) {
                return null;
            }

            return $event->description === NotifyIndexNow::class ? 'indexnow' : $event->description;
        }
        preg_match("~(?:^|\\s)[\"']?artisan[\"']?\\s+(.+)$~", $event->command ?? '', $matches);
        $command = $matches[1] ?? '';

        return in_array($command, self::COMMANDS, true) ? explode(' ', $command)[0] : null;
    }

    public function completed(string $name): void
    {
        $file = "schedule-$name.json";
        $runs = $this->state->read($file)['runs'] ?? [];
        $runs[] = now()->timestamp;
        $this->state->write($file, ['runs' => array_slice($runs, -30)]);
    }

    public function issues(Schedule $schedule, bool $dashboard = false): array
    {
        $since = $this->state->read('schedule-start.json')['runs'][0] ?? null;
        if (! $since) {
            $this->completed('start');
            $since = now()->timestamp;
        }
        $tasks = ['media:cleanup-temp' => '0 * * * *'];
        foreach ($schedule->events() as $event) {
            // On-demand preparation has no fixed completion slot.
            if (($name = self::name($event)) && $name !== 'music:prepare') {
                $tasks[$name] = $event->expression;
            }
        }
        $issues = [];
        $activation = $this->state->read('stripe-adjustments.json')['activated_at'] ?? null;
        // HTTP does not load routes/console.php. Only the CLI watchdog can
        // certify registration. Still check actual success and failure slots here.
        if ($dashboard && $activation && ! $schedule->events()) {
            $tasks[self::ADJUSTMENTS] = self::ADJUSTMENTS_CRON;
        }
        if ($activation && ! isset($tasks[self::ADJUSTMENTS])) {
            $issues['schedule-'.self::ADJUSTMENTS] = 'Financial reconciliation is missing from the schedule.';
        }
        foreach ($tasks as $name => $expression) {
            $due = (new CronExpression($expression))->getPreviousRunDate(now()->subMinutes(10), 0, true);
            // A later success cannot hide a missed slot on fast schedules.
            $next = (new CronExpression($expression))->getNextRunDate($due)->getTimestamp();
            $runs = $this->state->read("schedule-$name.json")['runs'] ?? [];
            $covered = array_filter($runs, fn ($at) => $at >= $due->getTimestamp() && $at < $next);
            $start = $since;
            if ($name === self::ADJUSTMENTS) {
                $start = max($since, (int) $activation);
                $failed = $this->state->read('schedule-'.$name.'-failure.json')['runs'] ?? [];
                if ($failed && max($failed) > ($runs ? max($runs) : 0)) {
                    $issues["schedule-$name"] = 'Daily financial reconciliation failed. Review the payment exceptions.';
                    continue;
                }
            }
            if ($due->getTimestamp() > $start && ! $covered) {
                $issues["schedule-$name"] = "Missed scheduled run for $name at ".$due->format('Y-m-d H:i T').'.';
            }
        }

        return $issues;
    }
}
