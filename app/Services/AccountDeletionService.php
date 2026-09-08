<?php

namespace App\Services;

use App\Models\AccountDeletion;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
            $clips = Clip::where('user_id', $user->id)->get();
            $jobs = GenerationJob::where('user_id', $user->id)->pluck('id')->all();
            $id = (string) Str::uuid();
            $manifest = ['files' => $this->media->manifest($id, $user->id, $clips->pluck('id')->all(), $jobs),
                'clips' => $clips->pluck('visibility', 'id')->all(), 'jobs' => $jobs,
                'was_active' => $user->is_active, 'closing_credit_balance' => $user->credit_balance];
            $operation = AccountDeletion::create(['id' => $id, 'user_id' => $user->id, 'state' => 'staging', 'manifest' => $manifest]);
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
                $user->delete();
                $current->update(['user_id' => null, 'state' => 'db_committed', 'failure_code' => null]);
            }, 3);
        } catch (Throwable $error) {
            if (in_array($operation->fresh()->state, ['db_committed', 'purge_required', 'complete'], true)) {
                return $this->finish($operation->id);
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
            if (! in_array($operation->state, ['staging', 'staged', 'restore_required'], true)) {
                throw new \RuntimeException('Committed deletion cannot restore personal data.');
            }
            $manifest = $operation->manifest;
            $this->media->restore($manifest['files']);
            foreach ($manifest['clips'] as $clip => $visibility) {
                DB::table('clips')->where('id', $clip)->update(['visibility' => $visibility]);
            }
            DB::table('users')->where('id', $operation->user_id)->update(['deletion_started_at' => null, 'is_active' => $manifest['was_active']]);
            $operation->update(['state' => 'aborted', 'user_id' => null, 'manifest' => null, 'failure_code' => 'account_deletion_aborted']);
        });
    }

    private function blockers(User $user): void
    {
        if (GenerationJob::where('user_id', $user->id)->whereNotIn('status', ['done', 'failed', 'cancelled'])->exists()
            || Clip::where('user_id', $user->id)->whereNotIn('status', ['draft', 'ready', 'failed'])->exists()
            || DB::table('credit_reservations')->where('user_id', $user->id)->whereNotIn('status', ['committed', 'released', 'expired'])->exists()
            || DB::table('reels')->whereIn('clip_id', Clip::where('user_id', $user->id)->select('id'))->whereIn('status', ['pending', 'processing'])->exists()) {
            $this->blocked();
        }
        $orders = DB::table('payment_orders')->where('user_id', $user->id)->lockForUpdate()->get();
        foreach ($orders as $order) {
            if (! in_array($order->status, ['paid', 'failed', 'refunded'], true)
                || ($order->refund_status !== null && ! in_array($order->refund_status, ['refunded', 'dispute_lost', 'dispute_won'], true))) {
                $this->blocked();
            }
            if ($order->refund_status === null && DB::table('audit_logs')->where('target_type', 'payment_order')->where('target_id', $order->id)
                ->whereIn('action', ['payment.full_refund_request_started', 'payment.full_refund_requested', 'payment.full_refund_request_failed'])->exists()) {
                $this->blocked();
            }
        }
        $ids = array_values(array_filter([$user->id, $user->email, ...$orders->pluck('id')->all(), ...$orders->pluck('stripe_payment_intent_id')->all()]));
        foreach (DB::table('webhook_events')->where('status', '!=', 'processed')->cursor() as $event) {
            if ($this->evidence->relatedPayload($event->payload, $ids)) {
                $this->blocked();
            }
        }
        $this->queue->assertIdle([$user->id, $user->email, ...GenerationJob::where('user_id', $user->id)->pluck('id')->all()]);
    }

    private function blocked(): never
    {
        throw ValidationException::withMessages(['account' => 'Account deletion cannot proceed while work or a payment is still processing. Please try again after it is resolved.']);
    }
}
