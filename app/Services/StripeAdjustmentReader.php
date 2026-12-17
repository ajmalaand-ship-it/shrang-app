<?php

namespace App\Services;

use RuntimeException;
use Stripe\StripeClient;

/** Read-only. Do not persist raw Stripe objects or expose their exceptions. */
class StripeAdjustmentReader
{
    public function records(array $filter): iterable
    {
        if (app()->environment('testing')) {
            throw new RuntimeException('Fake Stripe adjustment reader required.');
        }
        try {
            $client = new StripeClient(config('services.stripe.secret'));
            foreach (['refunds', 'disputes'] as $kind) {
                foreach ($client->$kind->all($filter + ['limit' => 100])->autoPagingIterator() as $item) {
                    yield [$kind, array_intersect_key($item->toArray(), array_flip([
                        'payment_intent', 'id', 'amount', 'currency', 'created', 'status',
                    ]))];
                }
            }
        } catch (\Throwable) {
            throw new RuntimeException('Stripe adjustment lookup failed.');
        }
    }
}
