<?php

namespace App\Actions;

use App\Models\CreditGift;
use App\Models\CreditTransaction;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\CreditGifts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TopUpCreditsAction
{
    public function execute(string $paymentIntentId, ?string $sessionId = null, bool $fromStripeWebhook = false, ?array $giftPayment = null, ?string $receipt = null, array $received = []): void
    {
        $giftOrderId = DB::transaction(function () use ($paymentIntentId, $sessionId, $fromStripeWebhook, $giftPayment, $receipt, $received): ?string {
            $order = PaymentOrder::where('stripe_payment_intent_id', $paymentIntentId)
                ->lockForUpdate()
                ->first();

            if (! $order && $sessionId) {
                $order = PaymentOrder::where('stripe_payment_intent_id', $sessionId)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $order && $giftPayment !== null) {
                $order = PaymentOrder::lockForUpdate()->find($giftPayment['order_id']);
            }

            if (! $order) {
                Log::warning('TopUpCreditsAction: order not found', [
                    'intent' => $paymentIntentId,
                    'session' => $sessionId,
                ]);

                return null;
            }

            $giftId = $order->stripe_response[CreditGift::ORDER_KEY] ?? null;
            if ($giftId !== null && (! $fromStripeWebhook || $giftPayment === null
                || $giftPayment['id'] !== $giftId || $giftPayment['order_id'] !== $order->id
                || $giftPayment['amount'] !== (int) $order->amount_cents
                || $giftPayment['currency'] !== strtolower($order->currency)
                || ($order->stripe_payment_intent_id !== null && str_starts_with($order->stripe_payment_intent_id, 'pi_')
                    && $order->stripe_payment_intent_id !== $paymentIntentId))) {
                return null;
            }
            if ($giftPayment !== null && $giftId === null) {
                return null;
            }

            if ($order->status === 'paid') {
                Log::info('TopUpCreditsAction: already processed', ['order_id' => $order->id]);

                return $giftId === null ? null : $order->id;
            }

            if ($order->status !== 'pending' || ($giftId !== null && $order->refund_status !== null)) {
                Log::warning('TopUpCreditsAction: order is not grantable', ['order_id' => $order->id, 'status' => $order->status]);

                return null;
            }

            $purchasedCredits = $order->purchased_credits;
            if (! is_int($purchasedCredits) || $purchasedCredits < 1
                || (int) $order->amount_cents < 1
                || strtoupper((string) $order->currency) !== 'USD') {
                Log::error('TopUpCreditsAction: immutable order terms unavailable', ['order_id' => $order->id]);

                return null;
            }

            $user = User::where('id', $order->user_id)->lockForUpdate()->first();
            if (! $user && $order->deleted_account_reference === null) {
                return null;
            }

            if ($giftId !== null) {
                app(CreditGifts::class)->confirm($order);
            } else {
                $user?->increment('credit_balance', $purchasedCredits);

                // The order and buyer are locked. Only the transaction granting credits
                // schedules a send, and a rollback discards the callback.
                if ($fromStripeWebhook && $user?->email && ! $order->refund_status && ! $order->refund_amount_cents) {
                    $first = ! CreditTransaction::where('user_id', $user->id)->where('reason', 'stripe_payment')
                        ->lockForUpdate()->first(['id']);
                    $balance = (int) $user->credit_balance;
                    DB::afterCommit(fn () => \App\Services\PurchaseThanks::send($order->id, $balance, $first, $receipt));
                }

                CreditTransaction::create([
                    'user_id' => $user?->id, ...($order->deleted_account_reference !== null ? ['deleted_account_reference' => $order->deleted_account_reference] : []),
                    'payment_order_id' => $order->id,
                    'type' => 'credit',
                    'amount' => $purchasedCredits,
                    'reason' => 'stripe_payment',
                    'reference_id' => $order->id,
                ]);
            }

            if ($fromStripeWebhook && $user && \App\Services\GoogleMeasurement::enabled()) {
                \App\Services\PurchaseMeasurement::prepare($order, $user, $giftPayment ?? $received);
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

            return $giftId === null ? null : $order->id;
        }, 3);

        if ($giftOrderId !== null) {
            app(CreditGifts::class)->sendNotification($giftOrderId);
        }
    }
}
