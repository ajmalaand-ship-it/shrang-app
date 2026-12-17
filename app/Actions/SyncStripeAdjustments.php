<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\CreditGift;
use App\Models\PaymentOrder;
use App\Models\WebhookEvent;
use App\Services\StripeAdjustmentReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class SyncStripeAdjustments
{
    public const EVENTS = [
        'charge.refunded', 'refund.created', 'refund.updated', 'refund.failed',
        'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed',
    ];

    private const ACTION = 'payment.adjustment_snapshot';

    public function __construct(private StripeAdjustmentReader $reader) {}

    public function handle(WebhookEvent $event): void
    {
        $payload = $event->payload;
        $object = $payload['data']['object'] ?? [];
        if ($event->source !== 'stripe' || ! $event->signature_verified
            || ! in_array($payload['type'] ?? '', self::EVENTS, true)
            || $event->event_type !== $payload['type'] || empty($object['id'])) {
            throw new RuntimeException('Invalid adjustment event.');
        }

        $this->sync($object['payment_intent'] ?? '', $payload['type'] === 'charge.refunded' ? null : $object['id'],
            $payload['type'] === 'charge.refunded' ? (int) ($object['amount_refunded'] ?? 0) : 0,
            $payload['type'] === 'charge.refunded' ? ($object['metadata'] ?? []) : []);
    }

    /** Read both complete provider lists outside the order lock. A competing commit invalidates this read. */
    public function sync(string $intent, ?string $expected = null, int $chargeTotal = 0, array $metadata = []): void
    {
        if (! str_starts_with($intent, 'pi_')) {
            throw new RuntimeException('Missing payment association.');
        }
        $order = PaymentOrder::where('stripe_payment_intent_id', $intent)->first();
        $gift = $metadata[CreditGift::ORDER_KEY] ?? null;
        $giftOrder = $metadata['payment_order_id'] ?? null;
        if (! $order && Str::isUuid($gift) && Str::isUuid($giftOrder)) {
            $candidate = PaymentOrder::find($giftOrder);
            if ($candidate?->status === 'pending' && ($candidate->stripe_response[CreditGift::ORDER_KEY] ?? null) === $gift
                && ! str_starts_with((string) $candidate->stripe_payment_intent_id, 'pi_')) {
                $order = $candidate;
            }
        }
        if (! $order) {
            throw new RuntimeException('Payment association unavailable.');
        }
        $history = AuditLog::where('target_type', 'payment_order')->where('target_id', $order->id)
            ->where('action', self::ACTION)->orderByDesc('id');
        $version = (clone $history)->value('id');
        $facts = ['refunds' => [], 'disputes' => []];
        foreach ($this->reader->records(['payment_intent' => $intent]) as [$kind, $row]) {
            $id = $row['id'] ?? '';
            if (! isset($facts[$kind]) || ! str_starts_with($id, $kind === 'refunds' ? 're_' : 'dp_')
                || ($row['payment_intent'] ?? null) !== $intent || ($row['currency'] ?? null) !== strtolower($order->currency)
                || ! is_int($row['amount'] ?? null) || $row['amount'] < 1 || ! is_int($row['created'] ?? null)
                || $row['created'] < 1 || empty($row['status'])) {
                throw new RuntimeException('Inconsistent adjustment evidence.');
            }
            $fact = array_intersect_key($row, array_flip(['created', 'amount', 'currency', 'status']));
            if (isset($facts[$kind][$id]) && $facts[$kind][$id] != $fact) {
                throw new RuntimeException('Conflicting adjustment evidence.');
            }
            $facts[$kind][$id] = $fact;
        }
        if (($expected && ! isset($facts['refunds'][$expected]) && ! isset($facts['disputes'][$expected]))
            || (! $facts['refunds'] && ! $facts['disputes'])
            || $chargeTotal > array_sum(array_column($facts['refunds'], 'amount'))) {
            throw new RuntimeException('Incomplete adjustment evidence.');
        }

        DB::transaction(function () use ($order, $intent, $history, $version, $facts): void {
            $locked = PaymentOrder::lockForUpdate()->findOrFail($order->id);
            $last = (clone $history)->lockForUpdate()->first();
            $earlyFull = ! $locked->paid_at && $locked->status === 'pending'
                && array_sum(array_column(array_filter($facts['refunds'], fn ($r) => $r['status'] === 'succeeded'), 'amount'))
                    === (int) $locked->amount_cents;
            if ($earlyFull && $order->stripe_payment_intent_id !== $intent
                && $locked->stripe_payment_intent_id === $order->stripe_payment_intent_id
                && ($locked->stripe_response[CreditGift::ORDER_KEY] ?? null) === $order->stripe_response[CreditGift::ORDER_KEY]) {
                $locked->stripe_payment_intent_id = $intent;
            }
            if ($locked->stripe_payment_intent_id !== $intent || $locked->currency !== $order->currency
                || $locked->amount_cents !== $order->amount_cents || (! $earlyFull
                    && $locked->status !== 'refunded' && ($locked->status !== 'paid' || ! $locked->paid_at))
                || $last?->id !== $version) {
                throw new RuntimeException('Payment pending or changed. Retry from fresh evidence.');
            }
            $previous = $last?->after['facts'] ?? [];
            foreach ($previous as $kind => $items) {
                foreach ($items as $id => $old) {
                    $new = $facts[$kind][$id] ?? null;
                    if (! $new || $old['created'] !== $new['created'] || $old['amount'] !== $new['amount']
                        || (in_array($old['status'], ['won', 'lost', 'warning_closed', 'succeeded'], true)
                            && $old['status'] !== $new['status'])) {
                        throw new RuntimeException('Adjustment history conflict. Review required.');
                    }
                }
            }
            if ($previous == $facts && ($last->after['refund_status'] ?? null) === $locked->refund_status
                && (int) $locked->refund_amount_cents === ($last->after['total_cents'] ?? null)) {
                return;
            }
            $this->apply($locked, $facts);
        }, 3);
    }

    private function apply(PaymentOrder $order, array $facts): void
    {
        $refunds = $facts['refunds'];
        $settled = array_filter($refunds, fn ($r) => $r['status'] === 'succeeded');
        ksort($settled);
        uasort($settled, fn ($a, $b) => $a['created'] <=> $b['created']);
        $total = array_sum(array_column($settled, 'amount'));
        $full = $total === (int) $order->amount_cents;
        if ($total > (int) $order->amount_cents || $total < (int) $order->refund_amount_cents
            || ($order->status === 'refunded' && ! $full)
            || ($order->stripe_refund_id && ! isset($settled[$order->stripe_refund_id]))) {
            throw new RuntimeException('Refund total or reference conflict. Review required.');
        }

        $statuses = array_column($facts['disputes'], 'status');
        $lost = in_array('lost', $statuses, true);
        $open = array_diff($statuses, ['won', 'lost', 'warning_closed']);
        if (($order->refund_status === 'dispute_lost' && ! $lost)
            || ($order->refund_status === 'disputed' && ! $statuses)) {
            throw new RuntimeException('Missing dispute evidence.');
        }
        $review = count($settled) !== count($refunds) || ($total && ! $full);
        $state = match (true) {
            $lost => 'dispute_lost',
            (bool) $open => 'disputed',
            $review => 'manual_review',
            $full => 'refunded',
            default => 'dispute_won',
        };
        if (! $order->paid_at && $full) {
            $state = 'manual_review';
        }
        if (isset($order->stripe_response[CreditGift::ORDER_KEY])) {
            $gift = CreditGift::where('payment_order_id', $order->id)->lockForUpdate()->sole();
            if ($gift->status === 'claimed' && ($lost || $total)) {
                $state = 'manual_review';
            } elseif ($lost || $total) {
                $gift->update(['status' => 'cancelled']);
            }
        }
        $before = $order->only(['status', 'refund_status', 'refund_amount_cents', 'stripe_refund_id', 'refunded_at']);
        $changes = ['refund_status' => $state];
        if ($total) {
            $latest = array_key_last($settled);
            $changes += [
                'status' => $full ? 'refunded' : 'paid', 'refund_amount_cents' => $total,
                'stripe_refund_id' => $latest, 'refunded_at' => now()->setTimestamp($settled[$latest]['created']),
            ];
        }
        $order->update($changes);
        AuditLog::create([
            'actor_type' => 'system', 'action' => self::ACTION, 'target_type' => 'payment_order',
            'target_id' => $order->id, 'before' => $before,
            'after' => ['facts' => $facts, 'credits_changed' => false, 'review_dispute' => (bool) $statuses,
                'refund_status' => $state, 'total_cents' => $total],
            'created_at' => now(),
        ]);
    }
}
