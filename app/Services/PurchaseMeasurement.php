<?php

namespace App\Services;

use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PurchaseMeasurement
{
    private const KEY = 'purchase_delivery';

    // Called only inside the first successful Stripe payment transaction. Legacy
    // pending flags have no delivery record and can never trigger a backfill.
    public static function prepare(PaymentOrder $order, User $buyer, array $received): void
    {
        if (ReportAccounts::internal($buyer) || $order->refund_status || $order->refunded_at || $order->refund_amount_cents) {
            return;
        }

        $channels = ['google' => []];
        if (filled(config('analytics.meta_pixel_id'))) {
            $channels['meta'] = [];
        }
        // Keep the received minor units from Stripe, independent of package pricing.
        if (filled(config('analytics.openai_pixel_id')) && is_int($received['amount'] ?? null)
            && $received['amount'] > 0 && is_string($received['currency'] ?? null)
            && strtoupper($received['currency']) === $order->currency) {
            $channels['openai'] = ['amount' => $received['amount']];
        }
        $order->forceFill([
            'google_purchase_pending' => true,
            'stripe_response' => [...($order->stripe_response ?? []), self::KEY => $channels],
        ]);
    }

    private static function eligible(User $buyer): Builder
    {
        return PaymentOrder::query()->where('user_id', $buyer->id)
            ->where('google_purchase_pending', true)->whereNotNull('stripe_response->'.self::KEY)
            ->where('status', 'paid')->whereNotNull('paid_at')->where('currency', 'USD')
            ->where('amount_cents', '>', 0)->whereNull('refund_status')->whereNull('refunded_at')
            ->where(fn ($query) => $query->whereNull('refund_amount_cents')->orWhere('refund_amount_cents', 0));
    }

    public static function pending(User $buyer): bool
    {
        return ! ReportAccounts::internal($buyer) && self::eligible($buyer)->exists();
    }

    // A page can disappear between the response and execution. Lease each tag
    // independently and retire its event only after the browser queues the call.
    public static function deliver(User $buyer, string $channel, ?string $ack): array
    {
        return DB::transaction(function () use ($buyer, $channel, $ack) {
            $events = [];
            $retry = null;
            $batch = (string) Str::uuid();
            $orders = self::eligible($buyer)->whereNotNull('stripe_response->'.self::KEY.'->'.$channel)
                ->orderBy('id')->lockForUpdate()->get();
            foreach ($orders as $order) {
                $metadata = $order->stripe_response;
                $lease = $metadata[self::KEY][$channel];
                if ($ack !== null) {
                    if (($lease['batch'] ?? null) !== $ack) {
                        continue;
                    }
                    unset($metadata[self::KEY][$channel]);
                } else {
                    $wait = ($lease['until'] ?? 0) - now()->timestamp;
                    if ($wait > 0) {
                        $retry = min($retry ?? $wait, $wait);
                        continue;
                    }
                    $metadata[self::KEY][$channel] = [...$lease, 'batch' => $batch, 'until' => now()->timestamp + 30];
                    $events[] = [
                        ...($channel === 'openai' ? ['amount' => $lease['amount']] : ['value' => (int) $order->amount_cents / 100]),
                        'currency' => $order->currency,
                        'transaction_id' => (string) $order->id,
                    ];
                }
                if (empty($metadata[self::KEY])) {
                    unset($metadata[self::KEY]);
                }
                $order->forceFill([
                    'stripe_response' => $metadata ?: null,
                    'google_purchase_pending' => isset($metadata[self::KEY]),
                ]);
                $order->timestamps = false;
                $order->saveQuietly();
            }

            return ['events' => $events, 'batch' => $events ? $batch : null, 'retry' => $retry];
        }, 3);
    }
}
