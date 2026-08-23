<?php

namespace App\Actions;

use App\Models\CreditTransaction;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TopUpCreditsAction
{
    public function execute(string $paymentIntentId, ?string $sessionId = null): void
    {
        DB::transaction(function () use ($paymentIntentId, $sessionId) {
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

            $package = $order->creditPackage;
            if (! $package || ! $package->is_active
                || (int) $order->amount_cents !== (int) $package->price_cents
                || strtoupper((string) $order->currency) !== strtoupper((string) $package->currency)) {
                Log::error('TopUpCreditsAction: package/order validation failed', ['order_id' => $order->id]);

                return;
            }

            $user = User::where('id', $order->user_id)->lockForUpdate()->first();
            if (! $user) {
                return;
            }

            $user->increment('credit_balance', $package->credits);

            CreditTransaction::create([
                'user_id' => $user->id,
                'payment_order_id' => $order->id,
                'type' => 'credit',
                'amount' => $package->credits,
                'reason' => 'stripe_payment',
                'reference_id' => $order->id,
            ]);

            $order->update([
                'status' => 'paid',
                'paid_at' => now(),
                'stripe_payment_intent_id' => $paymentIntentId,
            ]);

            Log::info('TopUpCreditsAction: credits added', [
                'user_id' => $user->id,
                'credits' => $package->credits,
            ]);
        });
    }
}
