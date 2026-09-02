<?php

namespace Tests\Feature\Payments;

use App\Actions\AdjustPurchasedCreditsAction;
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
use Tests\TestCase;

final class RefundDisputeCreditTest extends TestCase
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
            $t->string('stripe_payment_intent_id')->nullable()->unique();
            $t->integer('amount_cents');
            $t->string('currency');
            $t->integer('purchased_credits')->nullable();
            $t->string('package_name_snapshot')->nullable();
            $t->string('status');
            $t->timestamp('paid_at')->nullable();
            $t->string('refund_status')->nullable();
            $t->integer('refund_amount_cents')->nullable();
            $t->string('stripe_refund_id')->nullable();
            $t->text('refund_reason')->nullable();
            $t->timestamp('refunded_at')->nullable();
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

    public function test_purchase_and_duplicate_success_grant_once(): void
    {
        [$user, $order] = $this->fixture();
        $this->process($this->event('payment_intent.succeeded', ['id' => $order->stripe_payment_intent_id]));
        $this->process($this->event('payment_intent.succeeded', ['id' => $order->stripe_payment_intent_id]));
        $this->assertBalanceAndLedger($user, 25, 1, 0);
    }

    public function test_full_refund_and_duplicate_reverse_once_even_into_negative_balance(): void
    {
        [$user, $order] = $this->paidFixture();
        DB::table('users')->where('id', $user->id)->update(['credit_balance' => 5]);
        $object = ['id' => 're_test', 'payment_intent' => $order->stripe_payment_intent_id, 'amount_refunded' => 500];
        $this->process($this->event('charge.refunded', $object));
        $this->process($this->event('charge.refunded', $object));
        $this->assertBalanceAndLedger($user, -20, 1, 1);
        self::assertSame('refunded', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_refund_updated_succeeded_reverses_once(): void
    {
        [$user, $order] = $this->paidFixture();
        $this->process($this->event('refund.updated', ['id' => 're_updated', 'payment_intent' => $order->stripe_payment_intent_id, 'amount' => 500, 'status' => 'succeeded']));
        $this->assertBalanceAndLedger($user, 0, 1, 1);
    }

    public function test_partial_refund_is_flagged_without_credit_reversal(): void
    {
        [$user, $order] = $this->paidFixture();
        $this->process($this->event('refund.updated', ['id' => 're_partial', 'payment_intent' => $order->stripe_payment_intent_id, 'amount' => 200, 'status' => 'succeeded']));
        $this->assertBalanceAndLedger($user, 25, 1, 0);
        self::assertSame('manual_review', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_refund_before_grant_is_flagged_and_later_success_cannot_grant(): void
    {
        [$user, $order] = $this->fixture();
        $this->process($this->event('charge.refunded', ['id' => 're_early', 'payment_intent' => $order->stripe_payment_intent_id, 'amount_refunded' => 500]));
        $this->process($this->event('payment_intent.succeeded', ['id' => $order->stripe_payment_intent_id]));
        $this->assertBalanceAndLedger($user, 0, 0, 0);
        self::assertSame('manual_review', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_dispute_created_and_duplicate_only_flag_order(): void
    {
        [$user, $order] = $this->paidFixture();
        $object = ['id' => 'dp_open', 'payment_intent' => $order->stripe_payment_intent_id, 'status' => 'needs_response'];
        $this->process($this->event('charge.dispute.created', $object));
        $this->process($this->event('charge.dispute.created', $object));
        $this->assertBalanceAndLedger($user, 25, 1, 0);
        self::assertSame('disputed', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_dispute_loss_and_duplicate_reverse_once(): void
    {
        [$user, $order] = $this->paidFixture();
        $object = ['id' => 'dp_lost', 'payment_intent' => $order->stripe_payment_intent_id, 'status' => 'lost'];
        $this->process($this->event('charge.dispute.closed', $object));
        $this->process($this->event('charge.dispute.closed', $object));
        $this->assertBalanceAndLedger($user, 0, 1, 1);
        self::assertSame('dispute_lost', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_dispute_win_restores_only_a_prior_loss_and_only_once(): void
    {
        [$user, $order] = $this->paidFixture();
        $this->process($this->event('charge.dispute.closed', ['id' => 'dp_lost', 'payment_intent' => $order->stripe_payment_intent_id, 'status' => 'lost']));
        $won = ['id' => 'dp_won', 'payment_intent' => $order->stripe_payment_intent_id, 'status' => 'won'];
        $this->process($this->event('charge.dispute.closed', $won));
        $this->process($this->event('charge.dispute.closed', $won));
        self::assertSame(25, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame(1, DB::table('credit_transactions')->where('reason', 'stripe_dispute_restored')->count());
    }

    public function test_dispute_win_without_prior_shrang_reversal_fails_closed(): void
    {
        [$user, $order] = $this->paidFixture();

        $this->process($this->event('charge.dispute.closed', [
            'id' => 'dp_won_without_reversal',
            'payment_intent' => $order->stripe_payment_intent_id,
            'status' => 'won',
        ]));

        $this->assertBalanceAndLedger($user, 25, 1, 0);
        self::assertSame(0, DB::table('credit_transactions')->where('reason', 'stripe_dispute_restored')->count());
        self::assertSame('manual_review', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_refund_after_dispute_loss_fails_closed_without_second_reversal(): void
    {
        [$user, $order] = $this->paidFixture();
        $this->process($this->event('charge.dispute.closed', [
            'id' => 'dp_lost_before_refund',
            'payment_intent' => $order->stripe_payment_intent_id,
            'status' => 'lost',
        ]));

        $this->process($this->event('charge.refunded', [
            'id' => 're_after_dispute',
            'payment_intent' => $order->stripe_payment_intent_id,
            'amount_refunded' => 500,
        ]));

        $this->assertBalanceAndLedger($user, 0, 1, 1);
        self::assertSame('manual_review', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_dispute_loss_after_refund_fails_closed_without_second_reversal(): void
    {
        [$user, $order] = $this->paidFixture();
        $this->process($this->event('charge.refunded', [
            'id' => 're_before_dispute',
            'payment_intent' => $order->stripe_payment_intent_id,
            'amount_refunded' => 500,
        ]));

        $this->process($this->event('charge.dispute.closed', [
            'id' => 'dp_lost_after_refund',
            'payment_intent' => $order->stripe_payment_intent_id,
            'status' => 'lost',
        ]));

        $this->assertBalanceAndLedger($user, 0, 1, 1);
        self::assertSame('manual_review', PaymentOrder::find($order->id)->refund_status);
    }

    public function test_refund_and_dispute_never_modify_unrelated_financial_records(): void
    {
        [$affectedUser, $affectedOrder] = $this->paidFixture();
        [$otherUser, $otherOrder] = $this->paidFixture();
        $otherStatus = $otherOrder->fresh()->status;

        $this->process($this->event('charge.refunded', [
            'id' => 're_scoped_order',
            'payment_intent' => $affectedOrder->stripe_payment_intent_id,
            'amount_refunded' => 500,
        ]));

        self::assertSame(0, (int) DB::table('users')->where('id', $affectedUser->id)->value('credit_balance'));
        self::assertSame(25, (int) DB::table('users')->where('id', $otherUser->id)->value('credit_balance'));
        self::assertSame($otherStatus, PaymentOrder::find($otherOrder->id)->status);
        self::assertSame(0, DB::table('credit_transactions')->where('payment_order_id', $otherOrder->id)->where('type', 'refund')->count());
    }

    public function test_pending_failed_and_unverified_events_do_nothing(): void
    {
        [$user, $order] = $this->fixture();
        foreach (['payment_intent.processing', 'payment_intent.payment_failed'] as $type) {
            $this->process($this->event($type, ['id' => $order->stripe_payment_intent_id]));
        }
        $unverified = $this->event('charge.refunded', ['payment_intent' => $order->stripe_payment_intent_id, 'amount_refunded' => 500], false);
        $this->process($unverified);
        $this->assertBalanceAndLedger($user, 0, 0, 0);
    }

    private function fixture(): array
    {
        $user = User::create(['id' => (string) Str::uuid(), 'credit_balance' => 0]);
        $package = CreditPackage::create(['name' => 'Test', 'credits' => 25, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true]);

        return [$user, PaymentOrder::create(['user_id' => $user->id, 'credit_package_id' => $package->id, 'stripe_payment_intent_id' => 'pi_'.Str::lower(Str::random(12)), 'amount_cents' => 500, 'currency' => 'USD', 'purchased_credits' => 25, 'package_name_snapshot' => 'Test', 'status' => 'pending'])];
    }

    private function paidFixture(): array
    {
        [$user, $order] = $this->fixture();
        $this->process($this->event('payment_intent.succeeded', ['id' => $order->stripe_payment_intent_id]));

        return [$user, $order];
    }

    private function event(string $type, array $object, bool $verified = true): WebhookEvent
    {
        return WebhookEvent::create(['source' => 'stripe', 'event_type' => $type, 'idempotency_key' => 'evt_'.Str::lower(Str::random(16)), 'payload' => ['type' => $type, 'data' => ['object' => $object]], 'signature_verified' => $verified, 'status' => 'received', 'created_at' => now()]);
    }

    private function process(WebhookEvent $event): void
    {
        (new ProcessWebhookJob($event->id))->handle(new TopUpCreditsAction, new AdjustPurchasedCreditsAction);
    }

    private function assertBalanceAndLedger(User $user, int $balance, int $credits, int $refunds): void
    {
        self::assertSame($balance, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame($credits, DB::table('credit_transactions')->where('type', 'credit')->where('reason', 'stripe_payment')->count());
        self::assertSame($refunds, DB::table('credit_transactions')->where('type', 'refund')->count());
    }
}
