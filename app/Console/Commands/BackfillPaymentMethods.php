<?php

namespace App\Console\Commands;

use App\Models\PaymentOrder;
use App\Services\StripePaymentMethods;
use Illuminate\Console\Command;
use Throwable;

class BackfillPaymentMethods extends Command
{
    protected $signature = 'payments:backfill-methods';

    protected $description = 'Read Stripe payment methods for paid orders missing Admin reporting metadata';

    public function handle(StripePaymentMethods $methods): int
    {
        $saved = $unresolved = 0;
        $orders = PaymentOrder::where('status', 'paid')->whereNull('stripe_response->payment_method')
            ->whereNotNull('user_id')->lazyById(100);
        foreach ($orders as $order) {
            try {
                if ($methods->backfill($order)) {
                    $saved++;
                    continue;
                }
            } catch (Throwable) {
                // Do not expose Stripe responses or customer data.
            }
            $unresolved++;
        }
        $this->info("Saved $saved. Unresolved $unresolved.");

        return $unresolved ? self::FAILURE : self::SUCCESS;
    }
}
