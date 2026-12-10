<?php

namespace App\Actions;

use App\Models\CreditTransaction;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TopUpCreditsAction
{
    public function execute(string $paymentIntentId, ?string $sessionId = null, bool $fromStripeWebhook = false): void
    {
        DB::transaction(function () use ($paymentIntentId, $sessionId, $fromStripeWebhook) {
            $order = PaymentOrder::where('stripe_payment_intent_id', $paymentIntentId)
                ->lockForUpdate()
                ->first();

            if (! $order && $sessionId) {
                $order = PaymentOrder::where('stripe_payment_intent_id', $sessionId)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $order) {
                Log::warning('TopUpCreditsAction: order not found', [
                    'intent' => $paymentIntentId,
                    'session' => $sessionId,
                ]);

                return;
            }

            if ($order->status === 'paid') {
                Log::info('TopUpCreditsAction: already processed', ['order_id' => $order->id]);

                return;
            }

            if ($order->status !== 'pending') {
                Log::warning('TopUpCreditsAction: order is not grantable', ['order_id' => $order->id, 'status' => $order->status]);

                return;
            }

            $purchasedCredits = $order->purchased_credits;
            if (! is_int($purchasedCredits) || $purchasedCredits < 1
                || (int) $order->amount_cents < 1
                || strtoupper((string) $order->currency) !== 'USD') {
                Log::error('TopUpCreditsAction: immutable order terms unavailable', ['order_id' => $order->id]);

                return;
            }

            $user = User::where('id', $order->user_id)->lockForUpdate()->first();
            if (! $user && $order->deleted_account_reference === null) {
                return;
            }

            $user?->increment('credit_balance', $purchasedCredits);

            CreditTransaction::create([
                'user_id' => $user?->id, ...($order->deleted_account_reference !== null ? ['deleted_account_reference' => $order->deleted_account_reference] : []),
                'payment_order_id' => $order->id,
                'type' => 'credit',
                'amount' => $purchasedCredits,
                'reason' => 'stripe_payment',
                'reference_id' => $order->id,
            ]);

            if ($fromStripeWebhook && $user && \App\Services\GoogleMeasurement::enabled()) {
                $order->forceFill(['google_purchase_pending' => true]);
            }
            $order->update([
                'status' => 'paid',
                'paid_at' => now(),
                'stripe_payment_intent_id' => $paymentIntentId,
            ]);

            Log::info('TopUpCreditsAction: credits added', [
                'user_id' => $user?->id, ...($order->deleted_account_reference !== null ? ['deleted_account_reference' => $order->deleted_account_reference] : []),
                'credits' => $purchasedCredits,
            ]);
        });
    }
}
