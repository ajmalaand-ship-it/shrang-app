<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class OwnerAlertMonitor
{
    // Areas with their own cooldown so an escalation is not silenced by the earlier, milder alert.
    private const LABELS = ['file_expiry' => 'File expiry', 'signup_bonus' => 'Signup bonus activity', 'storage_critical' => 'Storage (critical)', 'queue_unresolved' => 'Queue (not auto-resolved)', 'media_exposure' => 'Media exposure'];

    public function __construct(private OwnerAlertState $state, private OwnerAlertRecipient $recipient, private OwnerFailureSignals $signals) {}

    public function run(array $system, bool $reportOnly = false, bool $test = false, bool $schedulesOnly = false): array
    {
        return $this->state->locked(function () use ($system, $reportOnly, $test, $schedulesOnly): array {
            $issues = $test ? ['test' => 'This is the owner alert delivery check. No production failure was triggered.'] :
                ($schedulesOnly ? app(ScheduleHealth::class)->issues(app(\Illuminate\Console\Scheduling\Schedule::class)) : $this->signals->collect($system));
            if ($reportOnly) {
                return ['areas' => array_keys($issues), 'sent' => false];
            }
            $email = $this->recipient->forDelivery();
            if ($email === null) {
                throw new \RuntimeException('Set Owner Alert Email in Admin Settings.');
            }
            $history = $this->state->read('cooldown.json');
            $due = [];
            $now = now()->timestamp;
            foreach ($issues as $area => $reason) {
                $newCode = str_starts_with($area, 'generation_new_');
                $interval = $area === 'generation_recent' ? 900 : 21600;
                if ($newCode ? ! isset($history[$area]) : $now - ($history[$area] ?? 0) >= $interval) {
                    $due[$area] = $reason;
                }
            }
            if ($due === []) {
                return ['areas' => array_keys($issues), 'sent' => false];
            }
            // Reserve before transport: ambiguous acceptance or a crash must not create a mail storm.
            foreach ($due as $area => $reason) {
                $history[$area] = $now;
            }
            $this->state->write('cooldown.json', $history);
            // The first line of a reason is its summary; further lines are its details.
            $sections = [];
            foreach ($due as $area => $reason) {
                $lines = explode("\n", $reason);
                $sections[] = ['label' => self::LABELS[$area] ?? (str_starts_with($area, 'generation_') ? 'Generation reliability' : ucfirst($area)), 'summary' => array_shift($lines), 'lines' => $lines];
            }
            try {
                VitalMail::send('Owner alert', fn () => Mail::send((new ShrangTransactionalMail('Shrang needs attention', 'emails.owner-alert', [
                    'sections' => $sections, 'occurredAt' => now()->utc()->format('Y-m-d H:i:s').' UTC',
                    'adminUrl' => url('/admin'),
                ]))->to($email)));
            } catch (\Throwable) {
                Log::error('Owner alert delivery failed; cooldown retained to prevent duplicate delivery.');
                throw new \RuntimeException('Owner alert delivery failed. Check mail delivery.');
            }

            return ['areas' => array_keys($issues), 'sent' => true];
        }) ?? ['areas' => [], 'sent' => false, 'busy' => true];
    }
}
