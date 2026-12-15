<?php

namespace Tests\Feature\Payments;

use App\Actions\TopUpCreditsAction;
use App\Jobs\ProcessWebhookJob;
use App\Models\WebhookEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WebhookSignatureTest extends TestCase
{
    private const SIGNING_SECRET = 'test-only-webhook-signing-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'logging.default' => 'null',
            'services.stripe.webhook_secret' => self::SIGNING_SECRET,
        ]);

        Schema::dropIfExists('webhook_events');
        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source');
            $table->string('event_type');
            $table->string('idempotency_key')->unique();
            $table->json('payload');
            $table->boolean('signature_verified')->default(false);
            $table->string('status')->default('received');
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        // Webhook inserts look up the related order; the table always exists in the real schema.
        Schema::dropIfExists('payment_orders');
        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('deleted_account_reference')->nullable();
        });
        Queue::fake();
    }

    public function test_missing_signature_is_rejected_without_storing_an_event(): void
    {
        $response = $this->postRawWebhook($this->fakeEventPayload('evt_missing_signature'));

        $response->assertStatus(400);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_forged_signature_is_rejected_without_storing_an_event(): void
    {
        $response = $this->postRawWebhook(
            $this->fakeEventPayload('evt_forged_signature'),
            't='.time().',v1=forged-signature',
        );

        $response->assertStatus(400);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_invalid_signature_does_not_dispatch_processing_job(): void
    {
        $this->postRawWebhook(
            $this->fakeEventPayload('evt_invalid_not_dispatched'),
            't='.time().',v1=forged-signature',
        );

        Queue::assertNotPushed(ProcessWebhookJob::class);
    }

    public function test_extra_checkout_events_are_acknowledged_without_credit_changes(): void
    {
        $topUp = $this->mock(\App\Actions\TopUpCreditsAction::class);
        $topUp->shouldNotReceive('execute');
        foreach (['checkout.session.completed', 'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed', 'checkout.session.expired',
            'payment_intent.requires_action', 'payment_intent.payment_failed'] as $i => $type) {
            $id = 'evt_extra_'.$i;
            $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type,
                'data' => ['object' => ['id' => $i < 4 ? 'cs_example' : 'pi_example', 'payment_intent' => 'pi_example']]]);
            $this->postRawWebhook($payload, $this->signPayload($payload))->assertOk();
            $event = WebhookEvent::where('idempotency_key', $id)->sole();
            (new ProcessWebhookJob($event->id))->handle($topUp);
            self::assertSame('processed', $event->refresh()->status);
            self::assertNull($event->error_message);
        }
        Queue::assertPushed(ProcessWebhookJob::class, 6);
    }

    public function test_duplicate_valid_event_is_stored_and_dispatched_only_once(): void
    {
        $payload = $this->fakeEventPayload('evt_duplicate');
        $signature = $this->signPayload($payload);

        $this->postRawWebhook($payload, $signature)->assertOk();
        $this->postRawWebhook($payload, $signature)->assertOk();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('webhook_events', [
            'idempotency_key' => 'evt_duplicate',
            'signature_verified' => true,
        ]);
        Queue::assertPushed(ProcessWebhookJob::class, 1);
    }

    public function test_duplicate_key_race_returns_success_without_duplicate_dispatch(): void
    {
        $payload = $this->fakeEventPayload('evt_racing_duplicate');
        $eventName = 'eloquent.creating: '.WebhookEvent::class;

        Event::listen($eventName, function (WebhookEvent $event): void {
            WebhookEvent::withoutEvents(function () use ($event): void {
                WebhookEvent::create([
                    'source' => 'stripe',
                    'event_type' => $event->event_type,
                    'idempotency_key' => $event->idempotency_key,
                    'payload' => $event->payload,
                    'signature_verified' => true,
                    'status' => 'received',
                    'created_at' => now(),
                ]);
            });
        });

        try {
            $this->postRawWebhook($payload, $this->signPayload($payload))->assertOk();
        } finally {
            Event::forget($eventName);
        }

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('webhook_events', [
            'idempotency_key' => 'evt_racing_duplicate',
            'signature_verified' => true,
        ]);
        Queue::assertNotPushed(ProcessWebhookJob::class);
    }

    public function test_valid_locally_signed_event_is_accepted(): void
    {
        $payload = $this->fakeEventPayload('evt_valid_signature');

        $response = $this->postRawWebhook($payload, $this->signPayload($payload));

        $response->assertOk();
        $this->assertDatabaseHas('webhook_events', [
            'idempotency_key' => 'evt_valid_signature',
            'signature_verified' => true,
            'status' => 'received',
        ]);
        Queue::assertPushed(ProcessWebhookJob::class, 1);
    }

    public function test_worker_refuses_to_process_an_unverified_stored_event(): void
    {
        $event = WebhookEvent::create([
            'source' => 'stripe',
            'event_type' => 'payment_intent.succeeded',
            'idempotency_key' => 'evt_legacy_unverified',
            'payload' => [
                'type' => 'payment_intent.succeeded',
                'data' => ['object' => ['id' => 'pi_test_only']],
            ],
            'signature_verified' => false,
            'status' => 'received',
            'created_at' => now(),
        ]);
        $topUp = $this->mock(TopUpCreditsAction::class);
        $topUp->shouldNotReceive('execute');

        (new ProcessWebhookJob($event->id))->handle($topUp);

        $this->assertDatabaseHas('webhook_events', [
            'id' => $event->id,
            'signature_verified' => false,
            'status' => 'received',
        ]);
    }

    private function postRawWebhook(string $payload, ?string $signature = null)
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($signature !== null) {
            $server['HTTP_STRIPE_SIGNATURE'] = $signature;
        }

        return $this->call(
            'POST',
            route('webhooks.stripe'),
            [],
            [],
            [],
            $server,
            $payload,
        );
    }

    private function fakeEventPayload(string $eventId): string
    {
        return json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => 'customer.created',
            'data' => [
                'object' => [
                    'id' => 'cus_test_only',
                    'object' => 'customer',
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function signPayload(string $payload): string
    {
        $timestamp = time();
        $signature = hash_hmac(
            'sha256',
            $timestamp.'.'.$payload,
            self::SIGNING_SECRET,
        );

        return "t={$timestamp},v1={$signature}";
    }
}
