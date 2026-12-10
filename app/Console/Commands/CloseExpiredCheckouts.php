<?php

namespace App\Console\Commands;

use App\Models\PaymentOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class CloseExpiredCheckouts extends Command
{
    protected $signature = 'payments:close-expired-checkouts';

    protected $description = 'Close old pending orders whose Stripe Checkout sessions expired unpaid';

    public function handle(): int
    {
        $secret = config('services.stripe.secret');
        if (! is_string($secret) || $secret === '') {
            $this->error('Stripe is unavailable.');

            return self::FAILURE;
        }

        $stripe = new StripeClient($secret);
        $eligibleBefore = now()->subHours(25);
        $closed = 0;
        $errors = 0;
        $pending = PaymentOrder::query()->where('status', 'pending')->whereNull('paid_at')
            ->where('created_at', '<', $eligibleBefore);

        foreach ((clone $pending)->select(['id', 'stripe_payment_intent_id'])->lazyById() as $order) {
            $reference = $order->stripe_payment_intent_id;
            try {
                $session = $this->checkout($stripe, (string) $reference);
            } catch (ApiErrorException) {
                $errors++;

                continue;
            }

            if ($session?->status !== 'expired' || $session->payment_status !== 'unpaid'
                || ($session->payment_intent !== null && ($session->payment_intent->status ?? null) !== 'canceled')) {
                continue;
            }

            // Read Stripe before locking. A concurrent fulfillment or reference change wins.
            $closed += DB::transaction(function () use ($pending, $order, $reference): int {
                $current = (clone $pending)->whereKey($order->id)
                    ->where('stripe_payment_intent_id', $reference)->lockForUpdate()->first();
                if (! $current) {
                    return 0;
                }

                return (int) $current->update([
                    'status' => 'failed',
                    'stripe_response' => [...($current->stripe_response ?? []), PaymentOrder::CHECKOUT_OUTCOME_KEY => PaymentOrder::CHECKOUT_EXPIRED_UNPAID],
                ]);
            });
        }

        $this->info("Not completed: {$closed}");
        if ($errors > 0) {
            $this->warn("Stripe lookups failed and will be retried: {$errors}");
        }

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function checkout(StripeClient $stripe, string $reference): ?Session
    {
        if (preg_match('/^cs_(?:live|test)_[A-Za-z0-9]+$/D', $reference)) {
            return $stripe->checkout->sessions->retrieve($reference, ['expand' => ['payment_intent']]);
        }

        if (preg_match('/^pi_[A-Za-z0-9]+$/D', $reference)) {
            $result = $stripe->checkout->sessions->all([
                'payment_intent' => $reference, 'limit' => 2, 'expand' => ['data.payment_intent'],
            ]);

            // Multiple matches or an intent on its own do not prove expiration.
            return count($result->data) === 1 && ! $result->has_more ? $result->data[0] : null;
        }

        return null;
    }
}
