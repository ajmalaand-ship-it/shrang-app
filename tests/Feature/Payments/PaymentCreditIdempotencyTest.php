<?php

namespace Tests\Feature\Payments;

use App\Actions\TopUpCreditsAction;
use App\Jobs\ProcessWebhookJob;
use App\Models\CreditPackage;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentCreditIdempotencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['credit_transactions', 'webhook_events', 'payment_orders', 'credit_packages', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->integer('credit_balance')->default(0);
            $t->timestamps();
        });
        Schema::create('credit_packages', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->integer('credits');
            $t->integer('price_cents');
            $t->string('currency');
            $t->boolean('is_active');
            $t->timestamps();
        });
        Schema::create('payment_orders', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('credit_package_id')->nullable();
            $t->json('stripe_response')->nullable();
            $t->string('stripe_payment_intent_id')->nullable()->unique();
            $t->integer('amount_cents');
            $t->string('currency');
            $t->integer('purchased_credits')->nullable();
            $t->string('package_name_snapshot')->nullable();
            $t->string('status');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('payment_order_id')->nullable();
            $t->string('type');
            $t->integer('amount');
            $t->string('reason');
            $t->uuid('reference_id')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('webhook_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('source');
            $t->string('event_type');
            $t->string('idempotency_key')->unique();
            $t->json('payload');
            $t->boolean('signature_verified');
            $t->string('status');
            $t->text('error_message')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function test_verified_webhooks_record_pix_then_the_actual_wallet_without_replaying_credit(): void
    {
        [$user, $order] = $this->purchaseFixture();
        foreach ([
            'payment_intent.requires_action' => ['next_action' => ['type' => 'pix_display_qr_code']],
            'payment_intent.payment_failed' => [],
            'payment_intent.succeeded' => ['latest_charge' => ['payment_method_details' => [
                'type' => 'card', 'card' => ['wallet' => ['type' => 'google_pay']],
            ]]],
        ] as $type => $details) {
            $event = $this->event('evt_'.$type, $type, $order->stripe_payment_intent_id);
            $payload = $event->payload;
            $payload['data']['object'] += $details;
            $event->update(['payload' => $payload]);
            $job = new ProcessWebhookJob($event->id);
            $job->handle(new TopUpCreditsAction);
            $job->handle(new TopUpCreditsAction);

            $pending = $type !== 'payment_intent.succeeded';
            $report = $order->fresh()->stripe_response;
            self::assertSame($pending ? 'pix' : 'google_pay', $report['payment_method']);
            self::assertSame($type === 'payment_intent.requires_action', $report['payment_async']);
            self::assertSame($pending ? 0 : 1, DB::table('credit_transactions')->count());
        }
    }

    public function test_valid_completed_payment_grants_once_with_traceable_ledger(): void
    {
        [$user, $order] = $this->purchaseFixture();
        $event = $this->event('evt_success', 'payment_intent.succeeded', $order->stripe_payment_intent_id);
        $job = new ProcessWebhookJob($event->id);
        $action = new TopUpCreditsAction;
        $job->handle($action);
        $job->handle($action);

        self::assertSame(25, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame('paid', DB::table('payment_orders')->where('id', $order->id)->value('status'));
        self::assertSame(1, DB::table('credit_transactions')->where('payment_order_id', $order->id)->where('type', 'credit')->count());
        self::assertSame(25, (int) DB::table('credit_transactions')->where('payment_order_id', $order->id)->value('amount'));
    }

    public function test_duplicate_distinct_webhook_events_and_processing_jobs_do_not_grant_twice(): void
    {
        [$user, $order] = $this->purchaseFixture();
        $action = new TopUpCreditsAction;
        foreach (['evt_first', 'evt_duplicate_intent'] as $eventId) {
            $event = $this->event($eventId, 'payment_intent.succeeded', $order->stripe_payment_intent_id);
            (new ProcessWebhookJob($event->id))->handle($action);
        }
        self::assertSame(25, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame(1, DB::table('credit_transactions')->where('payment_order_id', $order->id)->count());
    }

    public function test_completed_event_does_not_grant_when_immutable_order_amount_is_invalid(): void
    {
        [$user, $order] = $this->purchaseFixture();
        DB::table('payment_orders')->where('id', $order->id)->update(['amount_cents' => 0]);
        $event = $this->event('evt_invalid_terms', 'payment_intent.succeeded', $order->stripe_payment_intent_id);
        (new ProcessWebhookJob($event->id))->handle(new TopUpCreditsAction);
        self::assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertSame('pending', DB::table('payment_orders')->where('id', $order->id)->value('status'));
    }

    #[DataProvider('nonCompletedTypes')]
    public function test_pending_or_failed_payment_event_grants_no_credits(string $type): void
    {
        [$user, $order] = $this->purchaseFixture();
        $event = $this->event('evt_'.str_replace('.', '_', $type), $type, $order->stripe_payment_intent_id);
        (new ProcessWebhookJob($event->id))->handle(new TopUpCreditsAction);
        self::assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame('pending', DB::table('payment_orders')->where('id', $order->id)->value('status'));
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    public static function nonCompletedTypes(): array
    {
        return [['payment_intent.processing'], ['payment_intent.payment_failed']];
    }

    private function purchaseFixture(): array
    {
        $user = User::create(['id' => (string) Str::uuid(), 'credit_balance' => 0]);
        $package = CreditPackage::create(['name' => 'Test package', 'credits' => 25, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true]);
        $order = PaymentOrder::create(['user_id' => $user->id, 'credit_package_id' => $package->id, 'stripe_payment_intent_id' => 'pi_'.Str::lower(Str::random(12)), 'amount_cents' => 500, 'currency' => 'USD', 'purchased_credits' => 25, 'package_name_snapshot' => 'Test package', 'status' => 'pending']);

        return [$user, $order];
    }

    private function event(string $eventId, string $type, string $intentId): WebhookEvent
    {
        return WebhookEvent::create(['source' => 'stripe', 'event_type' => $type, 'idempotency_key' => $eventId, 'payload' => ['type' => $type, 'data' => ['object' => ['id' => $intentId]]], 'signature_verified' => true, 'status' => 'received', 'created_at' => now()]);
    }
}
