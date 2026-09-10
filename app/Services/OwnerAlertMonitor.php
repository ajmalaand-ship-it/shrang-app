<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class OwnerAlertMonitor
{
    public function __construct(private OwnerAlertState $state, private OwnerAlertRecipient $recipient, private OwnerFailureSignals $signals) {}

    public function run(array $system, bool $reportOnly = false, bool $test = false): array
    {
        return $this->state->locked(function () use ($system, $reportOnly, $test): array {
            $issues = $test ? ['test' => 'This is the owner alert delivery check. No production failure was triggered.'] : $this->signals->collect($system);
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
                if ($now - ($history[$area] ?? 0) >= 21600) {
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
            try {
                Mail::send((new ShrangTransactionalMail('Shrang needs attention', 'emails.owner-alert', [
                    'issues' => $due, 'occurredAt' => now()->utc()->format('Y-m-d H:i:s').' UTC',
                    'adminUrl' => url('/admin'),
                ]))->to($email));
            } catch (\Throwable) {
                Log::error('Owner alert delivery failed; cooldown retained to prevent duplicate delivery.');
                throw new \RuntimeException('Owner alert delivery failed. Check mail delivery.');
            }

            return ['areas' => array_keys($issues), 'sent' => true];
        }) ?? ['areas' => [], 'sent' => false, 'busy' => true];
    }
}
