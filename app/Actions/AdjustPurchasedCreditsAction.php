<?php

namespace App\Actions;

use App\Models\CreditTransaction;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;

final class AdjustPurchasedCreditsAction
{
    public function execute(WebhookEvent $event): void
    {
        DB::transaction(function () use ($event): void {
            $payload = (array) $event->payload;
            $type = (string) ($payload['type'] ?? '');
            $object = (array) ($payload['data']['object'] ?? []);
            $intentId = (string) ($object['payment_intent'] ?? '');
            if ($intentId === '') {
                return;
            }

            $order = PaymentOrder::query()->where('stripe_payment_intent_id', $intentId)->lockForUpdate()->first();
            if (! $order) {
                return;
            }

            match ($type) {
                'charge.refunded' => $this->refund($order, $event, (int) ($object['amount_refunded'] ?? 0)),
                'refund.updated' => $this->refundUpdated($order, $event, $object),
                'charge.dispute.created' => $this->disputeCreated($order),
                'charge.dispute.closed' => $this->disputeClosed($order, $event, (string) ($object['status'] ?? '')),
                default => null,
            };
        });
    }

    private function refundUpdated(PaymentOrder $order, WebhookEvent $event, array $object): void
    {
        if (($object['status'] ?? null) !== 'succeeded') {
            return;
        }
        $this->refund($order, $event, (int) ($object['amount'] ?? 0));
    }

    private function refund(PaymentOrder $order, WebhookEvent $event, int $amountCents): void
    {
        if ($amountCents !== (int) $order->amount_cents) {
            $order->update([
                'refund_status' => 'manual_review',
                'refund_amount_cents' => $amountCents > 0 ? $amountCents : null,
                'refund_reason' => 'Partial or indeterminate Stripe refund requires manual credit review.',
            ]);

            return;
        }

        if (! $this->reverseGrant($order, $event, 'stripe_refund')) {
            return;
        }
        $order->update([
            'status' => 'refunded',
            'refund_status' => 'refunded',
            'refund_amount_cents' => $amountCents,
            'stripe_refund_id' => (string) (($event->payload['data']['object']['id'] ?? null) ?: $order->stripe_refund_id),
            'refund_reason' => 'Confirmed by signed Stripe webhook.',
            'refunded_at' => $order->refunded_at ?? now(),
        ]);
    }

    private function disputeCreated(PaymentOrder $order): void
    {
        if (! in_array($order->refund_status, ['refunded', 'dispute_lost'], true)) {
            $order->update([
                'refund_status' => 'disputed',
                'refund_reason' => 'Stripe dispute opened; awaiting final outcome.',
            ]);
        }
    }

    private function disputeClosed(PaymentOrder $order, WebhookEvent $event, string $status): void
    {
        if ($status === 'lost') {
            if (! $this->reverseGrant($order, $event, 'stripe_dispute_loss')) {
                return;
            }
            $order->update(['refund_status' => 'dispute_lost', 'refund_reason' => 'Stripe dispute closed as lost.', 'refunded_at' => $order->refunded_at ?? now()]);

            return;
        }

        if ($status !== 'won') {
            return;
        }

        $reversal = CreditTransaction::query()->where('payment_order_id', $order->id)
            ->where('type', 'refund')->where('reason', 'stripe_dispute_loss')->lockForUpdate()->first();
        $restored = CreditTransaction::query()->where('payment_order_id', $order->id)
            ->where('type', 'credit')->where('reason', 'stripe_dispute_restored')->lockForUpdate()->exists();
        if (! $reversal) {
            $order->update([
                'refund_status' => 'manual_review',
                'refund_reason' => 'Dispute win has no traceable Shrang dispute reversal.',
            ]);

            return;
        }
        if (! $restored) {
            $user = $order->user_id === null && $order->deleted_account_reference !== null
                ? null : User::query()->whereKey($order->user_id)->lockForUpdate()->firstOrFail();
            $user?->increment('credit_balance', $reversal->amount);
            CreditTransaction::create([
                'user_id' => $user?->id, ...($order->deleted_account_reference !== null ? ['deleted_account_reference' => $order->deleted_account_reference] : []), 'payment_order_id' => $order->id, 'type' => 'credit',
                'amount' => $reversal->amount, 'reason' => 'stripe_dispute_restored', 'reference_id' => $event->id,
            ]);
        }
        $order->update(['status' => 'paid', 'refund_status' => 'dispute_won', 'refund_reason' => 'Stripe dispute closed as won.']);
    }

    private function reverseGrant(PaymentOrder $order, WebhookEvent $event, string $reason): bool
    {
        $existing = CreditTransaction::query()->where('payment_order_id', $order->id)
            ->where('type', 'refund')->lockForUpdate()->first();
        if ($existing) {
            if ($existing->reason === $reason) {
                return true;
            }

            $order->update([
                'refund_status' => 'manual_review',
                'refund_reason' => 'Conflicting refund and dispute history requires manual review.',
            ]);

            return false;
        }
        $grant = CreditTransaction::query()->where('payment_order_id', $order->id)
            ->where('type', 'credit')->where('reason', 'stripe_payment')->lockForUpdate()->first();
        if (! $grant) {
            $order->update(['status' => 'refunded', 'refund_status' => 'manual_review', 'refund_reason' => 'Refund/dispute preceded a traceable credit grant.']);

            return false;
        }
        $user = $order->user_id === null && $order->deleted_account_reference !== null
                ? null : User::query()->whereKey($order->user_id)->lockForUpdate()->firstOrFail();
        $user?->decrement('credit_balance', $grant->amount);
        CreditTransaction::create([
            'user_id' => $user?->id, ...($order->deleted_account_reference !== null ? ['deleted_account_reference' => $order->deleted_account_reference] : []), 'payment_order_id' => $order->id, 'type' => 'refund',
            'amount' => $grant->amount, 'reason' => $reason, 'reference_id' => $event->id,
        ]);

        return true;
    }
}
