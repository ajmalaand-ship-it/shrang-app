<?php

namespace App\Jobs;

use App\Actions\AdjustPurchasedCreditsAction;
use App\Actions\TopUpCreditsAction;
use App\Models\CreditGift;
use App\Models\PaymentOrder;
use App\Models\WebhookEvent;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(private readonly string $webhookEventId) {}

    public function handle(TopUpCreditsAction $topUp, ?AdjustPurchasedCreditsAction $adjust = null): void
    {
        $event = WebhookEvent::findOrFail($this->webhookEventId);
        if ($event->status === 'processed') {
            return;
        }
        if (! $event->signature_verified) {
            Log::warning('Rejected unverified Stripe webhook event', [
                'webhook_event_id' => $this->webhookEventId,
            ]);

            return;
        }
        $event->update(['status' => 'processing']);
        try {
            $payload = $event->payload;
            $type = $payload['type'] ?? '';
            if ($type === 'payment_intent.succeeded') {
                $intentId = $payload['data']['object']['id'] ?? null;
                $sessionId = $payload['data']['object']['payment_details']['order_reference'] ?? null;
                if ($intentId) {
                    $object = $payload['data']['object'];
                    $metadata = $object['metadata'] ?? [];
                    if ($event->source === 'stripe' && is_string($metadata[CreditGift::ORDER_KEY] ?? null)
                        && is_string($metadata['payment_order_id'] ?? null)
                        && \Illuminate\Support\Str::isUuid($metadata[CreditGift::ORDER_KEY])
                        && \Illuminate\Support\Str::isUuid($metadata['payment_order_id'])) {
                        $topUp->execute($intentId, $sessionId, fromStripeWebhook: true, giftPayment: [
                            'id' => $metadata[CreditGift::ORDER_KEY],
                            'order_id' => $metadata['payment_order_id'],
                            'amount' => $object['amount_received'] ?? null,
                            'currency' => $object['currency'] ?? null,
                        ]);
                    } elseif ($event->source === 'stripe' && \App\Services\GoogleMeasurement::enabled()) {
                        $topUp->execute($intentId, $sessionId, fromStripeWebhook: true);
                    } else {
                        $topUp->execute($intentId, $sessionId);
                    }
                }
            } elseif ($event->source === 'stripe' && in_array($type, [
                'payment_intent.requires_action', 'payment_intent.payment_failed',
                'checkout.session.completed', 'checkout.session.async_payment_succeeded',
                'checkout.session.async_payment_failed', 'checkout.session.expired',
            ], true)) {
                $this->pixEvent($payload, $topUp);
            } elseif (in_array($type, ['charge.refunded', 'refund.updated', 'charge.dispute.created', 'charge.dispute.closed'], true)) {
                ($adjust ?? app(AdjustPurchasedCreditsAction::class))->execute($event);
            }
            $event->update([
                'status' => 'processed',
                'processed_at' => now(),
            ]);
        } catch (\Exception $e) {
            $event->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            Log::error('ProcessWebhookJob failed', [
                'webhook_event_id' => $this->webhookEventId,
                'exception' => $e::class,
                'failure_code' => 'webhook_processing_failure',
            ]);
            throw $e;
        }
    }

    private function pixEvent(array $payload, TopUpCreditsAction $topUp): void
    {
        $type = $payload['type'];
        $object = $payload['data']['object'] ?? [];
        $checkout = str_starts_with($type, 'checkout.session.');
        $paid = $type === 'checkout.session.async_payment_succeeded';
        $expired = $type === 'checkout.session.expired';
        $failed = $expired || in_array($type, ['checkout.session.async_payment_failed', 'payment_intent.payment_failed'], true);
        if ($checkout && (($object['mode'] ?? null) !== 'payment'
            || ($object['payment_status'] ?? null) !== ($paid ? 'paid' : 'unpaid'))) {
            return;
        }

        $session = $checkout ? ($object['id'] ?? null) : ($object['payment_details']['order_reference'] ?? null);
        $intent = $checkout ? ($object['payment_intent'] ?? null) : $object;
        $id = is_array($intent) ? ($intent['id'] ?? null) : $intent;
        if (($checkout && (! is_string($session) || ! str_starts_with($session, 'cs_')))
            || ((! $expired || $id !== null) && (! is_string($id) || ! str_starts_with($id, 'pi_')))) {
            return;
        }
        $refs = array_filter([$session, $id], 'is_string');
        $matches = PaymentOrder::whereIn('stripe_payment_intent_id', $refs)->get();
        $order = $matches->count() === 1 ? $matches->first() : null;
        if (! $order || $order->paid_at || ! in_array($order->status, ['pending', 'failed'], true)) {
            return;
        }
        $metadata = $object['metadata'] ?? [];
        if (isset($metadata['payment_order_id']) && $metadata['payment_order_id'] !== $order->id) {
            return;
        }

        $pix = $order->stripe_response['pix'] ?? [];
        $intentData = is_array($intent) ? $intent : [];
        $qr = $intentData['next_action']['pix_display_qr_code'] ?? null;
        $method = $intentData['last_payment_error']['payment_method']['type'] ?? $intentData['payment_method']['type'] ?? null;
        if ($method !== null && $method !== 'pix') {
            return;
        }
        $knownPix = $pix && ($id === null || ($pix['intent'] ?? null) === $id);
        if (! $checkout) {
            if ($failed ? (! $knownPix && $method !== 'pix') : ! is_array($qr)) {
                return;
            }
        } elseif (! $knownPix && ! $qr && $method !== 'pix' && ($object['payment_method_types'] ?? []) !== ['pix']) {
            // Mixed-method sessions need proof of the selection. Never look up an
            // abandoned Checkout with no intent or a completed card payment.
            if (! $id || ! in_array('pix', $object['payment_method_types'] ?? [], true)) {
                return;
            }
            $intentData = app(PaymentService::class)->pixIntent($id);
            if (! $intentData) {
                return;
            }
            $qr = $intentData['next_action']['pix_display_qr_code'] ?? null;
        }

        if ($paid) {
            if (($object['amount_total'] ?? null) !== (int) $order->amount_cents
                || ($object['currency'] ?? null) !== strtolower($order->currency)) {
                return;
            }
            $gift = isset($metadata[CreditGift::ORDER_KEY]) ? [
                'id' => $metadata[CreditGift::ORDER_KEY], 'order_id' => $metadata['payment_order_id'] ?? null,
                'amount' => $object['amount_total'], 'currency' => $object['currency'],
            ] : null;
            $topUp->execute($id, $session, fromStripeWebhook: true, giftPayment: $gift);

            return;
        }

        $this->recordPixStatus($order, $refs, $id, $type, $payload['created'] ?? now()->timestamp,
            $qr['expires_at'] ?? null, $failed, $expired || ($intentData['last_payment_error']['code'] ?? null) === 'payment_method_expired');
    }

    private function recordPixStatus(PaymentOrder $order, array $refs, ?string $id, string $type,
        int $created, ?int $expiresAt, bool $failed, bool $expired): void
    {
        DB::transaction(function () use ($order, $refs, $created, $id, $failed, $expired, $expiresAt, $type) {
            $current = PaymentOrder::whereKey($order->id)->whereIn('stripe_payment_intent_id', $refs)
                ->whereNull('paid_at')->lockForUpdate()->first();
            if (! $current || ! in_array($current->status, ['pending', 'failed'], true)) {
                return;
            }
            $data = $current->stripe_response ?? [];
            $previous = $data['pix'] ?? [];
            // Only a newer QR can reopen a failed attempt. Late pending events
            // must never undo a failure, and a paid order is excluded above.
            $last = $previous['created'] ?? 0;
            if ($last > $created || ($current->status === 'failed'
                && (! $previous || $type !== 'payment_intent.requires_action' || $created <= $last))) {
                return;
            }
            $expires = $expiresAt ?? $previous['expires_at'] ?? null;
            $data['pix'] = ['intent' => $id ?? $previous['intent'] ?? null, 'created' => $created, 'expires_at' => $expires];
            if ($failed) {
                $timedOut = $expired || ($expires && $expires <= $created);
                $data[PaymentOrder::CHECKOUT_OUTCOME_KEY] = $timedOut ? PaymentOrder::CHECKOUT_EXPIRED_UNPAID : 'pix_failed';
            } else {
                unset($data[PaymentOrder::CHECKOUT_OUTCOME_KEY]);
            }
            $current->update(['status' => $failed ? 'failed' : 'pending', 'stripe_response' => $data]);
        }, 3);
    }
}
