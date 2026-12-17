<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\CreditGift;
use App\Models\CreditTransaction;
use App\Models\PaymentOrder;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Operator-only exception. Supply a freshly retrieved Stripe refund, never request input. */
final class ReconcileConfirmedRefund
{
    public const REASON = 'Confirmed full refund reconciled with original credits preserved.';

    public function execute(string $orderId, \Stripe\Refund $refund): void
    {
        DB::transaction(function () use ($orderId, $refund): void {
            $order = PaymentOrder::lockForUpdate()->findOrFail($orderId);
            $request = AuditLog::where('target_type', 'payment_order')->where('target_id', $orderId)
                ->where('action', 'payment.full_refund_requested')->sole();
            if ($refund->status !== 'succeeded' || ! is_string($refund->id) || ! str_starts_with($refund->id, 're_')
                || ($request->after['provider_refund_id'] ?? null) !== $refund->id
                || ! is_string($refund->payment_intent) || $refund->payment_intent !== $order->stripe_payment_intent_id
                || $refund->amount !== 299 || (int) $order->amount_cents !== 299
                || $refund->currency !== 'usd' || strtoupper($order->currency) !== 'USD'
                || ! is_int($refund->created) || gmdate('Y-m-d', $refund->created) !== '2026-12-13'
                || $order->paid_at?->utc()->toDateString() !== '2026-12-13'
                || isset($order->stripe_response[CreditGift::ORDER_KEY]) || ! $order->user_id
                || PaymentOrder::where('stripe_refund_id', $refund->id)->whereKeyNot($orderId)->exists()) {
                throw new LogicException('Refund evidence mismatch.');
            }

            $grant = CreditTransaction::where('payment_order_id', $orderId)->lockForUpdate()->sole();
            if ($grant->type !== 'credit' || $grant->reason !== 'stripe_payment'
                || $grant->user_id !== $order->user_id || (int) $grant->amount !== 50 || $order->purchased_credits !== 50) {
                throw new LogicException('Unexpected grant.');
            }

            if ($order->status === 'refunded' && $order->refund_status === 'refunded'
                && $order->stripe_refund_id === $refund->id && $order->refund_reason === self::REASON
                && $order->refunded_at?->timestamp === $refund->created && (int) $order->refund_amount_cents === 299) {
                return;
            }
            if ($order->status !== 'paid' || $order->refund_status !== null || $order->refund_reason !== null
                || $order->refund_amount_cents !== null || $order->refunded_at !== null || $order->stripe_refund_id !== null) {
                throw new LogicException('Order changed since review.');
            }

            $order->update([
                'status' => 'refunded', 'refund_status' => 'refunded', 'refund_amount_cents' => 299,
                'stripe_refund_id' => $refund->id, 'refund_reason' => self::REASON,
                'refunded_at' => now()->setTimestamp($refund->created),
            ]);
            AuditLog::create([
                'actor_type' => 'system', 'action' => 'payment.refund_reconciled',
                'target_type' => 'payment_order', 'target_id' => $orderId, 'created_at' => now(),
                'before' => ['status' => 'paid'],
                'after' => ['status' => 'refunded', 'refund_amount_cents' => 299, 'credits_changed' => false],
            ]);
        });
    }
}
