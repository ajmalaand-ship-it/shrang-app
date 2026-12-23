<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Support\Facades\Cache;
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
        foreach (app(Reminders::class)->report(true) as $type => $run) {
            if (in_array($type, $s->enabled, true) && $run['eligible'] && ! $run['sent'] && Cache::add('reminder-alert:'.$type, 1, 86400)) {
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
