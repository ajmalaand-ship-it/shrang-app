<?php

namespace App\Jobs;

use App\Mail\ShrangTransactionalMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Reminders;
use App\Services\VitalMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class SendUserEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $auditId) {}

    private function transition(array $from, string $status): ?AuditLog
    {
        return DB::transaction(function () use ($from, $status) {
            $log = AuditLog::where('action', 'user.email')->lockForUpdate()->find($this->auditId);
            if (!$log || !in_array($log->after['status'] ?? null, $from, true)) {
                return null;
            }
            $log->update(['after' => [...$log->after, 'status' => $status, 'updated' => now()->toIso8601String()]]);

            return $log;
        });
    }

    public function handle(): void
    {
        // Claim once, even if a worker receives the same queue item twice.
        $log = $this->transition(['queued'], 'sending');
        if (!$log) {
            return;
        }
        $data = $log->after;
        $user = User::find($log->target_id);
        $row = DB::table('email_sends')->where('id', $data['send_id'])->where('user_id', $log->target_id);
        if (!$user || $user->deletion_started_at || $row->value('recipient') !== Reminders::hash($user->email)
            || Reminders::blocked($user)) {
            $this->transition(['sending'], 'blocked');
            return;
        }
        $mail = (new ShrangTransactionalMail($data['subject'], 'emails.admin-message', ['body' => $data['body']]))
            ->locale($user->preferred_language ?: 'en')->replyTo('support@shrang.com');
        $receipt = Mail::to($user->email)->send($mail);
        VitalMail::checkReceipt($receipt);
        $provider = $receipt?->getOriginalMessage()->getHeaders()->get('X-Resend-Email-ID')?->getBodyAsString();
        $row->update(['sent_at' => now(), 'provider_id' => $provider]);
        $this->transition(['sending'], 'sent');
    }

    public function failed(?\Throwable $error): void
    {
        $this->transition(['queued', 'sending'], 'failed');
    }
}
