<?php

namespace App\Jobs;

use App\Actions\AdjustPurchasedCreditsAction;
use App\Actions\TopUpCreditsAction;
use App\Models\WebhookEvent;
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
                    if ($event->source === 'stripe' && \App\Services\GoogleMeasurement::enabled()) {
                        $topUp->execute($intentId, $sessionId, fromStripeWebhook: true);
                    } else {
                        $topUp->execute($intentId, $sessionId);
                    }
                }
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
}
