<?php

namespace App\Console\Commands;

use App\Actions\SyncStripeAdjustments;
use App\Services\StripeAdjustmentReader;
use Illuminate\Console\Command;

final class ReconcileStripeAdjustments extends Command
{
    protected $signature = 'shrang:reconcile-stripe-adjustments';

    protected $description = 'Repair missed adjustment notifications from Stripe financial records';

    public function handle(StripeAdjustmentReader $reader, SyncStripeAdjustments $sync): int
    {
        $since = (string) config('services.stripe.adjustments_since');
        if (! ctype_digit($since) || (int) $since < 1 || (int) $since > time()) {
            $this->error('Invalid adjustment reconciliation start.');
            return self::FAILURE;
        }
        $intents = [];
        $exceptions = 0;
        foreach ($reader->records(['created' => ['gte' => (int) $since]]) as [, $record]) {
            if (empty($record['payment_intent'])) {
                $exceptions++;
                continue;
            }
            $intents[$record['payment_intent']] = $record['id'];
        }
        foreach ($intents as $intent => $id) {
            try {
                $sync->sync($intent, $id);
            } catch (\Throwable) {
                $exceptions++;
            }
        }
        $this->line('Payment intents checked '.count($intents).', exceptions '.$exceptions);

        return $exceptions ? self::FAILURE : self::SUCCESS;
    }
}
