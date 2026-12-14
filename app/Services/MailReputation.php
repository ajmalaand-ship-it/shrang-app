<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class MailReputation
{
    private const FILE = 'mail-reputation.json';

    public function __construct(private OwnerAlertState $state) {}

    private function recent(array $messages): array
    {
        $since = now()->subDays(7)->timestamp;

        return array_filter($messages, fn ($row) => $row['sent'] >= $since);
    }

    public function metrics(): array
    {
        $messages = $this->recent($this->state->read(self::FILE)['messages'] ?? []);
        $total = count($messages);
        $rates = [];
        foreach (['bounce_rate' => 'email.bounced', 'complaint_rate' => 'email.complained'] as $key => $event) {
            $count = count(array_column($messages, $event));
            $percent = $total ? 100 * $count / $total : 0;
            $danger = $key === 'bounce_rate' ? $percent > 3 : $count > 0;
            $rates[$key] = [
                'value' => $total ? number_format($percent, 2).'%' : '—',
                'color' => $danger ? 'red' : (! $total || $percent >= 2 ? 'amber' : 'green'),
            ];
        }

        return $rates;
    }

    public function unsafe(): bool
    {
        return in_array('red', array_column($this->metrics(), 'color'), true);
    }

    // The settings row serializes webhook, hourly and Admin changes. Only hashes and timestamps go to disk.
    public function record(?string $id = null, ?string $event = null, ?string $created = null): void
    {
        $reason = DB::transaction(function () use ($id, $event, $created) {
            $settings = Reminders::settings(true);
            $data = $this->state->read(self::FILE);
            $messages = $data['messages'] ?? [];
            $complaint = false;
            if ($id !== null) {
                $key = hash('sha256', $id);
                $time = $created ? min(now()->timestamp, Carbon::parse($created)->timestamp) : now()->timestamp;
                $messages[$key]['sent'] = min($messages[$key]['sent'] ?? $time, $time);
                $complaint = $event === 'email.complained' && ! isset($messages[$key][$event]);
                $messages[$key][$event] ??= now()->timestamp;
            }
            $messages = $this->recent($messages);
            $high = count(array_column($messages, 'email.bounced')) * 100 > count($messages) * 3;
            $pause = $high || $complaint || array_column($messages, 'email.complained');
            if ($pause && $settings->sending_enabled) {
                DB::table('reminder_settings')->where('id', 1)->update(['sending_enabled' => false]);
            }
            $this->state->write(self::FILE, ['messages' => $messages, 'high' => $high]);
            if ($complaint) {
                return 'A spam complaint arrived.';
            }
            if ($high && (! ($data['high'] ?? false) || $settings->sending_enabled)) {
                return 'The 7-day bounce rate exceeded 3%.';
            }

            return null;
        });

        if ($reason === null) {
            return;
        }
        $owner = app(OwnerAlertRecipient::class)->current();
        if (! $owner) {
            Log::error('Reminder safety alert has no owner destination.');

            return;
        }
        VitalMail::send('Reminder safety', fn () => Mail::to($owner)->send(new ShrangTransactionalMail('Shrang reminders paused', 'emails.owner-alert', [
            'sections' => [['label' => 'Reminders paused', 'summary' => $reason, 'lines' => []]],
            'occurredAt' => now()->utc()->format('Y-m-d H:i:s').' UTC',
            'adminUrl' => route('admin.email'),
        ])));
    }
}
