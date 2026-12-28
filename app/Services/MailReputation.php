<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class MailReputation
{
    private const FILE = 'mail-reputation.json';

    public function __construct(private OwnerAlertState $state) {}

    private const HARD = 'hard_bounce';

    private const BLOCKED = [self::HARD, 'repeated_transient'];

    public static function countUndeliverable(): int
    {
        return DB::table('email_suppressions')->whereIn('reason', self::BLOCKED)->count();
    }

    public static function undeliverable(string $email): bool
    {
        return self::blockedHashes([Reminders::hash($email)]) !== [];
    }

    public static function hardBounce(string $email): bool
    {
        return DB::table('email_suppressions')->where('identity', Reminders::hash($email))
            ->where('reason', self::HARD)->exists();
    }

    private static function blockedHashes(array $hashes): array
    {
        // Some isolated legacy fixtures predate the reminders migration.
        if (app()->environment('testing') && ! \Illuminate\Support\Facades\Schema::hasTable('email_suppressions')) {
            return [];
        }

        return DB::table('email_suppressions')->whereIn('reason', self::BLOCKED)
            ->whereIn('identity', $hashes)->pluck('identity')->all();
    }

    public static function suppress(string $email, string $event, bool $hard, ?string $transientId = null): void
    {
        $row = ['identity' => Reminders::hash($email), 'reason' => $hard ? self::HARD : $event, 'created_at' => now()];
        if ($hard) {
            // Upgrade a reminder-only suppression. Later soft events cannot downgrade it.
            DB::table('email_suppressions')->upsert([$row], ['identity'], ['reason']);
        } elseif ($transientId !== null) {
            // A retried webhook for the same Resend message is not another bounce.
            DB::transaction(function () use ($row, $transientId) {
                DB::table('email_suppressions')->insertOrIgnore($row);
                $query = DB::table('email_suppressions')->where('identity', $row['identity']);
                $current = $query->lockForUpdate()->firstOrFail();
                if (in_array($current->reason, self::BLOCKED, true)) {
                    return;
                }
                $hash = hash('sha256', $transientId);
                if ($current->first_transient_hash === null) {
                    $query->update(['first_transient_hash' => $hash]);
                } elseif ($current->first_transient_hash !== $hash) {
                    $query->update(['reason' => 'repeated_transient']);
                }
            }, 3);
        } else {
            DB::table('email_suppressions')->insertOrIgnore($row);
        }
    }

    // Check at transport time, including queued mail. Never apply reminder quotas
    // or unsubscribe preferences to account or other vital messages.
    public static function filterRecipients(MessageSending $event): ?bool
    {
        $mail = $event->message;
        if (($event->data['__laravel_mailable'] ?? null) === \App\Mail\ReminderMail::class) {
            $data = $event->data['contentData'];
            if (count($mail->getTo()) !== 1 || $mail->getCc() || $mail->getBcc()
                || count($mail->getFrom()) !== 1 || $mail->getFrom()[0]->getAddress() !== config('mail.marketing.address')
                || ! Reminders::mayDeliver($mail->getTo()[0]->getAddress(), $data['type'], $data['isSample'], $data['id'] ?? '')) {
                return false;
            }
        }
        $groups = ['To' => $mail->getTo(), 'Cc' => $mail->getCc(), 'Bcc' => $mail->getBcc()];
        $hash = static fn ($address) => Reminders::hash($address->getAddress());
        $blocked = self::blockedHashes(array_map($hash, array_merge(...array_values($groups))));
        if (! $blocked) {
            return null;
        }
        $remaining = 0;
        foreach ($groups as $name => $addresses) {
            $allowed = array_values(array_filter($addresses, static fn ($address) => ! in_array($hash($address), $blocked, true)));
            $remaining += count($allowed);
            if (count($allowed) !== count($addresses)) {
                $mail->getHeaders()->remove($name);
                if ($allowed) {
                    $mail->{$name}(...$allowed);
                }
            }
        }

        return $remaining ? null : false;
    }

    private function recent(array $messages): array
    {
        $since = now()->subDays(7)->timestamp;

        return array_filter($messages, fn ($row) => $row['sent'] >= $since);
    }

    private function marketing(array $messages): array
    {
        $address = Reminders::marketingAddress();
        if (! $address) {
            return [];
        }
        $sender = Reminders::hash($address);

        return array_filter($messages, fn ($row) => ($row['sender'] ?? null) === $sender);
    }

    private function high(array $messages): bool
    {
        $bounces = count(array_column($messages, 'email.bounced'));

        return $bounces >= 3 && $bounces * 100 > count($messages) * 3;
    }

    public function metrics(): array
    {
        $messages = $this->recent($this->state->read(self::FILE)['messages'] ?? []);
        $all = $messages;
        $messages = $this->marketing($all);
        $total = count($messages);
        $rates = [];
        foreach (['bounce_rate' => 'email.bounced', 'complaint_rate' => 'email.complained'] as $key => $event) {
            $count = count(array_column($messages, $event));
            $percent = $total ? 100 * $count / $total : 0;
            $danger = $key === 'bounce_rate' ? $this->high($messages) : $count > 0;
            $rates[$key] = [
                'value' => $total ? number_format($percent, 2).'%' : '—',
                'color' => $danger ? 'red' : (! $total || $percent >= 2 ? 'amber' : 'green'),
            ];
        }

        $rates['all_bounces'] = [
            'value' => $all ? number_format(100 * count(array_column($all, 'email.bounced')) / count($all), 2).'%' : '—',
            'color' => 'info',
        ];

        return $rates;
    }

    public function unsafe(): bool
    {
        return in_array('red', array_column($this->metrics(), 'color'), true);
    }

    // The settings row serializes webhook, hourly and Admin changes. Only hashes and timestamps go to disk.
    public function record(?string $id = null, ?string $event = null, ?string $created = null, ?string $from = null): void
    {
        $reason = DB::transaction(function () use ($id, $event, $created, $from) {
            $settings = Reminders::settings(true);
            $data = $this->state->read(self::FILE);
            $messages = $data['messages'] ?? [];
            $complaint = false;
            if ($id !== null) {
                $key = hash('sha256', $id);
                $time = $created ? min(now()->timestamp, Carbon::parse($created)->timestamp) : now()->timestamp;
                $messages[$key]['sent'] = min($messages[$key]['sent'] ?? $time, $time);
                $wasComplaint = isset($messages[$key]['email.complained'], $messages[$key]['sender']);
                if ($from && preg_match('/(?:^|<)([^<>\s]+@[^<>\s]+)>?$/D', trim($from), $match)) {
                    $messages[$key]['sender'] ??= Reminders::hash($match[1]);
                }
                $messages[$key][$event] ??= now()->timestamp;
                $complaint = ! $wasComplaint && isset($messages[$key]['email.complained'])
                    && $this->marketing([$messages[$key]]) !== [];
            }
            $messages = $this->recent($messages);
            $marketing = $this->marketing($messages);
            $high = $this->high($marketing);
            $pause = $high || $complaint || array_column($marketing, 'email.complained');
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
