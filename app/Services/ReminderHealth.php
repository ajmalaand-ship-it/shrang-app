<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class ReminderHealth
{
    public function heartbeat(): void
    {
        Cache::put('scheduler:last-run', now()->timestamp, 3600);
    }

    public function fresh(): bool
    {
        return now()->timestamp - (int) Cache::get('scheduler:last-run', 0) <= 600;
    }

    public function check(): void
    {
        $s = Reminders::settings();
        if (! Reminders::senderReady() || ! $s->sending_enabled || ! $s->enabled || ! $s->cutoff || now()->subDay()->lt($s->cutoff)) {
            return;
        }
        $owner = app(OwnerAlertRecipient::class)->current();
        if (! $owner) {
            return;
        }
        $sections = [];
        $reminders = app(Reminders::class);
        $runs = $reminders->report(true);
        $now = now()->utc();
        [$remaining, $awayRemaining] = $reminders->remainingSlots($s, $now);
        foreach ($runs as $type => $run) {
            if (! in_array($type, $s->enabled, true) || ! $run['eligible'] || $run['sent']) {
                continue;
            }
            // The hourly queue command saves its report only after a successful scan.
            $limited = $remaining <= 0 || ($type === 'we_miss_you' && $awayRemaining <= 0);
            if ($limited && $run['last'] >= $now->copy()->startOfHour()->toDateTimeString()
                && empty($run['skipped']['configuration']) && ! app(MailReputation::class)->unsafe()
                && ! DB::table('email_sends')->where('type', $type)->whereNull('sent_at')
                    ->where('reserved_at', '>=', $now->copy()->subDay())->exists()) {
                continue;
            }
            if (Cache::add('reminder-alert:'.$type, 1, 86400)) {
                $sections[] = ['label' => __('email_admin.'.$type, [], 'en'), 'summary' => __('email_admin.stalled', ['count' => $run['eligible']], 'en'), 'lines' => []];
            }
        }
        if ($sections) {
            VitalMail::send('Reminder health', fn () => Mail::to($owner)->send(new ShrangTransactionalMail(__('email_admin.alert', [], 'en'), 'emails.owner-alert', [
                'sections' => $sections, 'occurredAt' => now()->utc()->toDateTimeString().' UTC', 'adminUrl' => route('admin.email'),
            ])));
        }
    }
}
