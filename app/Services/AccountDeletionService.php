<?php

namespace App\Services;

use App\Mail\AccountDeletedMail;
use App\Models\AccountDeletion;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AccountDeletionService
{
    public function __construct(private AccountDeletionMedia $media, private AccountQueueGuard $queue, private DeletedAccountEvidence $evidence) {}

    public function delete(User $requested): string
    {
        $operation = DB::transaction(function () use ($requested) {
            $user = User::whereKey($requested->id)->lockForUpdate()->first();
            if (! $user) {
                return null;
            }
            $existing = AccountDeletion::where('user_id', $user->id)->first();
            if ($existing) {
                return $existing;
            }
            $this->blockers($user);
            // Redis reservation expiry can precede the worker's hard timeout.
            $notBefore = 0;
            foreach (GenerationJob::where('user_id', $user->id)->where('status', 'running')->get() as $running) {
                $timeout = match (class_basename($running->job_class)) {
                    'GenerateCoverImageJob' => 180,
                    'GenerateReelJob' => ($running->request_metadata['scene_style'] ?? '') === Reels\ReelScenes::WIDE
                        ? Reels\ReelScenes::WIDE_TIMEOUT : 300,
                    default => 600,
                };
                $notBefore = max($notBefore, ($running->started_at ?? $running->created_at)->timestamp + $timeout + 30);
            }
            $this->reconcileInternalWork($user);
            $clips = Clip::where('user_id', $user->id)->get();
            $jobs = GenerationJob::where('user_id', $user->id)->pluck('id')->all();
            $id = (string) Str::uuid();
            $manifest = ['files' => $this->media->manifest($id, $user->id, $clips->pluck('id')->all(), $jobs),
                'clips' => $clips->pluck('visibility', 'id')->all(), 'jobs' => $jobs,
                'was_active' => $user->is_active, 'closing_credit_balance' => $user->credit_balance, 'not_before' => $notBefore];
            $operation = AccountDeletion::create(['id' => $id, 'user_id' => $user->id, 'state' => 'waiting', 'manifest' => $manifest]);
            $user->forceFill(['deletion_started_at' => now(), 'is_active' => false])->save();
            // Deny public delivery while staging/recovery is in progress.
            DB::table('clips')->where('user_id', $user->id)->update(['visibility' => 'private']);

            return $operation;
        }, 3);
        if (! $operation) {
            return 'absent';
        }
        if (in_array($operation->state, ['db_committed', 'purge_required', 'complete'], true)) {
            return $this->finish($operation->id);
        }
        if ($operation->state === 'waiting') {
            $preparation = DB::transaction(function () use ($operation) {
                $user = User::whereKey($operation->user_id)->lockForUpdate()->first();
                $operation = AccountDeletion::whereKey($operation->id)->lockForUpdate()->firstOrFail();
                if ($operation->state !== 'waiting') {
                    return null;
                }
                if (! $user) {
                    return 'accepted';
                }
                $idle = $this->queue->quiesce([$user->id, $user->email, ...$operation->manifest['jobs']]);
                if (! $idle || now()->timestamp < ($operation->manifest['not_before'] ?? 0)) {
                    $manifest = $operation->manifest;
                    try {
                        $this->media->stage(array_values(array_filter($manifest['files'], fn ($file) => $file['disk'] === config('media.public_disk'))));
                    } catch (Throwable) {
                        if ($manifest['accepted'] ?? false) {
                            return 'accepted';
                        }
                        try {
                            $this->restore($operation->id);
                        } catch (Throwable) {
                            $operation->update(['state' => 'restore_required', 'failure_code' => 'account_restore_failed']);
                        }

                        return 'recovery_required';
                    }
                    $manifest['accepted'] = true;
                    $operation->update(['manifest' => $manifest]);

                    return 'accepted';
                }
                try {
                    DB::transaction(function () use ($operation, $user) {
                        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                        $current = AccountDeletion::whereKey($operation->id)->lockForUpdate()->firstOrFail();
                        if ($current->state !== 'waiting') {
                            return;
                        }
                        $manifest = $current->manifest;
                        $fresh = $this->media->manifest($current->id, $user->id, array_keys($manifest['clips']), $manifest['jobs']);
                        $files = [];
                        foreach (array_merge($manifest['files'], $fresh) as $file) {
                            $files[$file['disk'].':'.$file['key']] = $file;
                        }
                        $manifest['files'] = array_values($files);
                        $current->update(['state' => 'staging', 'manifest' => $manifest, 'failure_code' => null]);
                    });
                } catch (Throwable) {
                    if ($operation->fresh()->manifest['accepted'] ?? false) {
                        return 'accepted';
                    }
                    $this->restore($operation->id);

                    return 'recovery_required';
                }

                return null;
            });
            if ($preparation !== null) {
                return $preparation;
            }
            $operation->refresh();
        }
        if ($operation->state === 'restore_required') {
            return 'recovery_required';
        }
        try {
            DB::transaction(function () use ($operation): void {
                $current = AccountDeletion::whereKey($operation->id)->lockForUpdate()->firstOrFail();
                if ($current->state !== 'staging') {
                    return;
                }
                $this->media->stage($current->manifest['files']);
                $current->update(['state' => 'staged']);
            });
            DB::transaction(function () use ($operation): void {
                $current = AccountDeletion::whereKey($operation->id)->lockForUpdate()->firstOrFail();
                if ($current->state !== 'staged') {
                    return;
                }
                $user = User::whereKey($current->user_id)->lockForUpdate()->firstOrFail();
                $this->blockers($user);
                $manifest = $current->manifest;
                $this->evidence->minimize($user, $current->id, array_keys($manifest['clips']), $manifest['jobs']);
                $recipient = $user->email;
                $recipientLocale = $user->preferredLocale();
                $user->delete();
                $current->update(['user_id' => null, 'state' => 'db_committed', 'failure_code' => null]);
                // Registered once by the locked staged -> committed transition.
                // Capture only the address; mail must never depend on the deleted model.
                DB::afterCommit(static function () use ($recipient, $recipientLocale): void {
                    try {
                        VitalMail::send('Account deletion', fn () => Mail::to($recipient)->send(new AccountDeletedMail($recipientLocale)));
                    } catch (Throwable) {
                        // Mail failure cannot reverse committed deletion or expose the address.
                        Log::warning('Account deletion confirmation could not be sent.');
                    }
                });
            }, 3);
        } catch (Throwable $error) {
            if (in_array($operation->fresh()->state, ['db_committed', 'purge_required', 'complete'], true)) {
                return $this->finish($operation->id);
            }
            if ($operation->fresh()->manifest['accepted'] ?? false) {
                $operation->update(['state' => 'waiting', 'failure_code' => 'account_deletion_retry']);

                return 'accepted';
            }
            try {
                $this->restore($operation->id);
            } catch (Throwable) {
                AccountDeletion::whereKey($operation->id)->update(['state' => 'restore_required', 'failure_code' => 'account_restore_failed']);
                Log::error('Account deletion requires recovery', ['operation_id' => $operation->id, 'failure_code' => 'account_restore_failed']);
            }

            return 'recovery_required';
        }

        return $this->finish($operation->id);
    }

    public function finish(string $id): string
    {
        try {
            return DB::transaction(function () use ($id) {
                $operation = AccountDeletion::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($operation->state === 'complete') {
                    return 'complete';
                }
                if (! in_array($operation->state, ['db_committed', 'purge_required'], true)) {
                    return 'recovery_required';
                }
                $manifest = $operation->manifest;
                $this->media->purge($manifest['files']);
                $operation->update(['state' => 'complete', 'failure_code' => null,
                    'manifest' => ['closing_credit_balance' => $manifest['closing_credit_balance']]]);

                return 'complete';
            });
        } catch (Throwable) {
            AccountDeletion::whereKey($id)->whereIn('state', ['db_committed', 'purge_required'])
                ->update(['state' => 'purge_required', 'failure_code' => 'account_purge_failed']);
            Log::error('Account deletion requires recovery', ['operation_id' => $id, 'failure_code' => 'account_purge_failed']);

            return 'recovery_required';
        }
    }

    public function restore(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $operation = AccountDeletion::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($operation->state === 'aborted') {
                return;
            }
            if (! in_array($operation->state, ['waiting', 'staging', 'staged', 'restore_required'], true)) {
                throw new \RuntimeException('Committed deletion cannot restore personal data.');
            }
            $manifest = $operation->manifest;
            if ($manifest['accepted'] ?? false) {
                throw new \RuntimeException('Accepted account deletion must finish; restoration is unavailable.');
            }
            $this->media->restore($manifest['files']);
            foreach ($manifest['clips'] as $clip => $visibility) {
                DB::table('clips')->where('id', $clip)->update(['visibility' => ($manifest['accepted'] ?? false) ? 'private' : $visibility]);
            }
            DB::table('users')->where('id', $operation->user_id)->update(['deletion_started_at' => null, 'is_active' => $manifest['was_active']]);
            $operation->update(['state' => 'aborted', 'user_id' => null, 'manifest' => null, 'failure_code' => 'account_deletion_aborted']);
        });
    }

    private function reconcileInternalWork(User $user): void
    {
        $held = DB::table('credit_reservations')->where('user_id', $user->id)->where('status', 'held')->pluck('generation_job_id');
        if (DB::table('credit_transactions')->where('user_id', $user->id)->where('type', 'debit')->whereIn('reference_id', $held)->exists()) {
            $this->blocked('A credit charge needs review before this account can be deleted.');
        }
        foreach (GenerationJob::where('user_id', $user->id)->whereIn('status', ['pending', 'running'])->get() as $job) {
            app(GenerationTerminalService::class)->fail($job->id, 'account_deletion_requested');
        }
        foreach (DB::table('credit_reservations')->where('user_id', $user->id)->where('status', 'held')->get() as $reservation) {
            app(CreditService::class)->releaseReservation($reservation->generation_job_id);
        }
        Clip::where('user_id', $user->id)->where('status', 'processing')->update(['status' => 'failed']);
        DB::table('reels')->whereIn('clip_id', Clip::where('user_id', $user->id)->select('id'))
            ->whereIn('status', ['pending', 'processing'])->update(['status' => 'failed']);
    }

    private function blockers(User $user): void
    {
        $orders = DB::table('payment_orders')->where('user_id', $user->id)->lockForUpdate()->get();
        foreach ($orders as $order) {
            $traceable = DB::table('credit_transactions')->where('payment_order_id', $order->id)->where('reason', 'stripe_payment')->where('type', 'credit')->count() === 1;
            if ($order->refund_status === 'disputed' && ! $traceable) {
                $this->blocked('A payment dispute is still open. Please try again after it is resolved.');
            }
            if ($order->refund_status !== null && ! in_array($order->refund_status, ['refunded', 'dispute_lost', 'dispute_won', 'disputed'], true)) {
                $this->blocked('A payment needs review before this account can be deleted.');
            }
            if ($order->refund_status === null && DB::table('audit_logs')->where('target_type', 'payment_order')->where('target_id', $order->id)
                ->whereIn('action', ['payment.full_refund_request_started', 'payment.full_refund_requested', 'payment.full_refund_request_failed'])->exists()) {
                $this->blocked('A refund is still being processed. Please try again after it finishes.');
            }
        }
        $ids = array_values(array_filter([$user->id, $user->email, ...$orders->pluck('id')->all(), ...$orders->pluck('stripe_payment_intent_id')->all()]));
        foreach (DB::table('webhook_events')->where('status', '!=', 'processed')->cursor() as $event) {
            if ($event->source === 'stripe' && $this->evidence->relatedPayload($event->payload, $ids)
                && in_array($event->event_type, ['payment_intent.succeeded', ...\App\Actions\SyncStripeAdjustments::EVENTS], true)) {
                $payload = is_string($event->payload) ? json_decode($event->payload, true) : (array) $event->payload;
                $relatedOrder = DeletedAccountEvidence::orderForPayload($payload ?? []);
                $traceable = $relatedOrder && DB::table('credit_transactions')->where('payment_order_id', $relatedOrder->id)->where('reason', 'stripe_payment')->where('type', 'credit')->count() === 1;
                if (! $traceable) {
                    $this->blocked('A payment update needs review before this account can be deleted.');
                }
            }
        }

    }

    private function blocked(string $message): never
    {
        throw ValidationException::withMessages(['account' => $message]);
    }
}
