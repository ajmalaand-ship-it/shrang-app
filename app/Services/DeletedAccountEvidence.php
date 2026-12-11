<?php

namespace App\Services;

use App\Models\CreditGift;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DeletedAccountEvidence
{
    public static function orderForPayload(array $payload, bool $lock = false): ?PaymentOrder
    {
        $object = (array) ($payload['data']['object'] ?? []);
        $ids = array_values(array_filter([$object['payment_intent'] ?? null, $object['id'] ?? null, $object['payment_details']['order_reference'] ?? null], 'is_string'));
        $orderId = $object['metadata']['payment_order_id'] ?? null;
        if (! $ids && ! is_string($orderId)) {
            return null;
        }
        $query = PaymentOrder::query()->where(function ($q) use ($ids, $orderId) {
            $q->whereIn('stripe_payment_intent_id', $ids);
            if (is_string($orderId)) {
                $q->orWhere('id', $orderId);
            }
        });
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public static function paymentPayload(array $payload): array
    {
        $object = (array) ($payload['data']['object'] ?? []);
        $safe = array_intersect_key($object, array_flip(['id', 'payment_intent', 'amount', 'amount_refunded', 'currency', 'status']));
        if (isset($object['metadata'][CreditGift::ORDER_KEY], $object['metadata']['payment_order_id'])) {
            $safe['metadata'] = array_intersect_key($object['metadata'], array_flip([CreditGift::ORDER_KEY, 'payment_order_id']));
            $safe['amount_received'] = $object['amount_received'] ?? null;
        }
        if (isset($object['payment_details']['order_reference'])) {
            $safe['payment_details'] = ['order_reference' => $object['payment_details']['order_reference']];
        }
        if (isset($object['refunds']['data'])) {
            $safe['refunds']['data'] = array_map(fn ($refund) => array_intersect_key((array) $refund, array_flip(['id', 'amount', 'currency', 'status'])), $object['refunds']['data']);
        }

        return [...array_intersect_key($payload, array_flip(['id', 'type', 'created'])), 'data' => ['object' => $safe]];
    }

    public function relatedPayload(mixed $payload, array $identifiers): bool
    {
        $text = is_string($payload) ? $payload : json_encode($payload);
        foreach ($identifiers as $id) {
            if ($id !== '' && str_contains((string) $text, $id)) {
                return true;
            }
        }

        return false;
    }

    public function minimize(User $user, string $reference, array $clipIds, array $jobIds): void
    {
        $orders = DB::table('payment_orders')->where('user_id', $user->id)->get();
        $orderIds = $orders->pluck('id')->all();
        $personalIds = [$user->id, ...$clipIds, ...$jobIds,
            ...DB::table('media_assets')->where('user_id', $user->id)->pluck('id')->all(),
            ...DB::table('social_identities')->where('user_id', $user->id)->pluck('id')->all()];
        $ids = array_map('strval', array_values(array_filter([...$personalIds, $user->email, ...$orderIds,
            ...DB::table('credit_transactions')->where('user_id', $user->id)->pluck('id')->all(),
            ...DB::table('credit_reservations')->where('user_id', $user->id)->pluck('id')->all(),
            ...$orders->pluck('stripe_payment_intent_id')->all()])));
        foreach (DB::table('webhook_events')->orderBy('id')->cursor() as $event) {
            if (! $this->relatedPayload($event->payload, $ids)) {
                continue;
            }
            if ($event->source === 'stripe') {
                DB::table('webhook_events')->where('id', $event->id)->update(['payload' => json_encode(self::paymentPayload(json_decode($event->payload, true) ?? [])), 'error_message' => null]);
            } else {
                DB::table('webhook_events')->where('id', $event->id)->delete();
            }
        }
        foreach (DB::table('audit_logs')->orderBy('id')->cursor() as $audit) {
            if ($audit->actor_id !== $user->id && ! in_array($audit->target_id, $ids, true)
                && ! $this->relatedPayload($audit->before, $ids) && ! $this->relatedPayload($audit->after, $ids)) {
                continue;
            }
            $change = ['before' => null, 'after' => json_encode(['deleted_account_reference' => $reference]), 'ip_address' => null, 'user_agent' => null];
            if ($audit->actor_id === $user->id) {
                $change['actor_id'] = null;
            }
            if (in_array($audit->target_id, $personalIds, true)) {
                $change['target_type'] = 'deleted_account';
                $change['target_id'] = $reference;
            }
            DB::table('audit_logs')->where('id', $audit->id)->update($change);
        }
        DB::table('payment_orders')->where('user_id', $user->id)->update(['user_id' => null, 'deleted_account_reference' => $reference, 'stripe_response' => null, 'refund_reason' => null]);
        if (Schema::hasTable('credit_gifts')) {
            foreach (CreditGift::where('buyer_id', $user->id)->lockForUpdate()->get() as $gift) {
                PaymentOrder::whereKey($gift->payment_order_id)->update([
                    'stripe_response' => json_encode([CreditGift::ORDER_KEY => $gift->id]),
                ]);
                $gift->update(['buyer_id' => null, 'sender_name' => null, 'message' => null]);
            }
            CreditGift::where('recipient_id', $user->id)->update([
                'recipient_id' => null, 'recipient_email' => null, 'recipient_email_hash' => null, 'message' => null,
            ]);
        }
        foreach (DB::table('credit_transactions')->where('user_id', $user->id)->get() as $transaction) {
            $safeReason = in_array($transaction->reason, ['stripe_payment', 'stripe_refund', 'stripe_dispute_loss', 'stripe_dispute_restored', 'song_generation', 'bed_generation', 'cover_generation', 'reel_generation'], true) ? $transaction->reason : 'account_history';
            DB::table('credit_transactions')->where('id', $transaction->id)->update(['user_id' => null, 'deleted_account_reference' => $reference, 'reason' => $safeReason]);
        }
        DB::table('credit_reservations')->where('user_id', $user->id)->update(['user_id' => null, 'deleted_account_reference' => $reference]);
        DB::table('ai_usage_logs')->where('user_id', $user->id)->orWhereIn('generation_job_id', $jobIds)->update(['user_id' => null, 'generation_job_id' => null, 'error_code' => null]);
        DB::table('clip_reports')->where('reporter_user_id', $user->id)->orWhereIn('reported_clip_id', $clipIds)->delete();
        foreach (['reviewed_by_admin_id', 'resolved_by_admin_id', 'restored_by_admin_id'] as $column) {
            DB::table('clip_reports')->where($column, $user->id)->update([$column => null, 'details' => null, 'moderator_note' => null, 'restore_reason' => null]);
        }
        DB::table('clips')->where('moderated_by_admin_id', $user->id)->update(['moderated_by_admin_id' => null]);
        DB::table('admin_settings')->where('updated_by', $user->id)->update(['updated_by' => null]);
        foreach (['password_reset_tokens', 'password_resets'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('email', $user->email)->delete();
            }
        }
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->whereRaw('CAST(user_id AS CHAR) = ?', [$user->id])->delete();
        }
        if (Schema::hasTable('failed_jobs')) {
            foreach (DB::table('failed_jobs')->orderBy('id')->cursor() as $failed) {
                if ($this->relatedPayload($failed->payload, $ids)) {
                    DB::table('failed_jobs')->where('id', $failed->id)->delete();
                }
            }
        }
    }
}
