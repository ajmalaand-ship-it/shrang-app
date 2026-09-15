<?php

namespace Tests\Feature\Analytics;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Payments\PaymentCreditIdempotencyTest;

class ProductPurchaseAnalyticsTest extends PaymentCreditIdempotencyTest
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.posthog_token' => 'synthetic-project', 'analytics.posthog_host' => 'https://analytics.test']);
        Http::preventStrayRequests();
        Http::fake(['analytics.test/*' => Http::response(['status' => 1])]);
    }

    public function test_valid_completed_payment_grants_once_with_traceable_ledger(): void
    {
        parent::test_valid_completed_payment_grants_once_with_traceable_ledger();
        $this->assertPurchase();
    }

    public function test_duplicate_distinct_webhook_events_and_processing_jobs_do_not_grant_twice(): void
    {
        parent::test_duplicate_distinct_webhook_events_and_processing_jobs_do_not_grant_twice();
        $this->assertPurchase();
    }

    private function assertPurchase(): void
    {
        $events = Http::recorded(fn ($r) => $r['event'] === 'credit_purchase_completed');
        self::assertCount(1, $events);
        $p = $events->first()[0]['properties'];
        self::assertSame(25, $p['credits_purchased']);
        self::assertSame(500, $p['amount_cents']);
        self::assertSame('USD', $p['currency']);
        self::assertArrayNotHasKey('stripe_payment_intent_id', $p);
        self::assertArrayNotHasKey('package_name_snapshot', $p);
    }

    public function test_outage_does_not_block_fulfillment(): void
    {
        Http::fake(fn () => throw new ConnectionException('PRIVATE'));
        parent::test_valid_completed_payment_grants_once_with_traceable_ledger();
    }
}
