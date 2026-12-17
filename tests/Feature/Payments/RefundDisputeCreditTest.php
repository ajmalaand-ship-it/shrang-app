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
        // Preserve the original reversal-policy regression suite as an explicit comparison.
        config(['services.stripe.adjustment_policy' => 'legacy']);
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

    private function reconciliationFixture(): array
    {
        Schema::dropIfExists('audit_logs');
        Schema::create('audit_logs', function (Blueprint $t): void {
            $t->id();
            foreach (['action', 'target_type', 'target_id', 'actor_type'] as $name) {
                $t->string($name)->nullable();
            }
            $t->json('before')->nullable();
            $t->json('after');
            $t->timestamp('created_at')->nullable();
        });
        [$user, $order] = $this->paidFixture();
        $order->update(['paid_at' => '2026-12-13 08:15:00', 'amount_cents' => 299, 'purchased_credits' => 50]);
        DB::table('credit_transactions')->update(['amount' => 50]);
        DB::table('users')->update(['credit_balance' => 4]);
        DB::table('audit_logs')->insert([
            'target_type' => 'payment_order', 'target_id' => $order->id, 'action' => 'payment.full_refund_requested',
            'after' => json_encode(['provider_refund_id' => 're_example']),
        ]);
        $refund = \Stripe\Refund::constructFrom([
            'id' => 're_example', 'payment_intent' => $order->stripe_payment_intent_id, 'amount' => 299,
            'currency' => 'usd', 'status' => 'succeeded', 'created' => 1797149787,
        ]);

        return [$user, $order, $refund, new \App\Actions\ReconcileConfirmedRefund];
    }

    public function test_reconciled_refund_survives_duplicates_and_delayed_events_without_debit(): void
    {
        [$user, $order, $refund, $action] = $this->reconciliationFixture();
        $ledger = DB::table('credit_transactions')->get();
        $action->execute($order->id, $refund);
        $state = $order->refresh()->getAttributes();
        self::assertSame('refunded', $order->status);
        self::assertSame('refunded', $order->refund_status);
        self::assertSame(299, $order->refund_amount_cents);
        self::assertSame($refund->id, $order->stripe_refund_id);
        self::assertSame($refund->created, $order->refunded_at->timestamp);
        $action->execute($order->id, $refund);
        foreach ([
            ['charge.refunded', ['amount_refunded' => 299]],
            ['refund.updated', ['status' => 'succeeded', 'amount' => 299]],
            ['charge.refunded', ['amount_refunded' => 100]],
            ['charge.dispute.created', []], ['charge.dispute.closed', ['status' => 'lost']],
            ['charge.dispute.closed', ['status' => 'won']],
            ['payment_intent.succeeded', ['id' => $refund->payment_intent]],
        ] as [$type, $data]) {
            $event = $this->event($type, $data + ['payment_intent' => $refund->payment_intent]);
            $this->process($event);
            $this->process($event);
            self::assertSame($state, $order->refresh()->getAttributes());
            $this->assertBalanceAndLedger($user, 4, 1, 0);
        }
        self::assertEquals($ledger, DB::table('credit_transactions')->get());
        self::assertSame(1, DB::table('audit_logs')->where('action', 'payment.refund_reconciled')->count());
    }

    public function test_mismatched_evidence_and_changed_order_are_rejected(): void
    {
        [$user, $order, $refund, $action] = $this->reconciliationFixture();
        foreach (['amount' => 100, 'currency' => 'eur', 'status' => 'pending', 'id' => 're_other',
            'payment_intent' => 'pi_other', 'created' => 1, 'grant' => 49, 'order' => 'disputed'] as $key => $value) {
            $copy = clone $refund;
            DB::table('credit_transactions')->update(['amount' => $key === 'grant' ? $value : 50]);
            if ($key === 'order') {
                $order->update(['refund_status' => $value]);
            } elseif ($key !== 'grant') {
                $copy = \Stripe\Refund::constructFrom([$key => $value] + $refund->toArray());
            }
            try {
                $action->execute($order->id, $copy);
                self::fail('Accepted inconsistent evidence');
            } catch (\LogicException $e) {
                self::assertSame('paid', $order->refresh()->status);
                self::assertNull($order->refunded_at);
                $this->assertBalanceAndLedger($user, 4, 1, 0);
            }
        }
        self::assertSame(1, DB::table('audit_logs')->count());
    }

    private function financialPolicy(): array
    {
        [$user, $order, $refund, $action] = $this->reconciliationFixture();
        config(['services.stripe.adjustment_policy' => null, 'services.stripe.adjustments_since' => 1797149700]);
        $fake = new class extends \App\Services\StripeAdjustmentReader {
            public array $rows = [];
            public bool $pause = false;
            public bool $unavailable = false;

            public function records(array $filter): iterable
            {
                if ($this->unavailable) {
                    throw new \RuntimeException('Synthetic outage.');
                }
                $snapshot = $this->rows;
                if ($this->pause) {
                    $this->pause = false;
                    \Fiber::suspend();
                }

                return $snapshot;
            }
        };
        app()->instance(\App\Services\StripeAdjustmentReader::class, $fake);
        $fake->rows = [['refunds', $refund->toArray()]];

        return [$user, $order, $refund, $fake, $action];
    }

    public function test_financial_only_cumulative_refunds_and_distinct_event_ids(): void
    {
        [$user, $order, $refund, $fake] = $this->financialPolicy();
        $fake->rows[0][1]['amount'] = 99;
        $fake->rows[] = $fake->rows[0];
        $this->process($this->event('refund.created', $refund->toArray()));
        self::assertSame(99, $order->refresh()->refund_amount_cents);
        self::assertSame('paid', $order->status);
        self::assertSame('manual_review', $order->refund_status);
        $fake->rows[] = ['refunds', ['id' => 're_second', 'amount' => 200, 'created' => $refund->created + 12] + $refund->toArray()];
        $charge = ['id' => 'ch_payment', 'payment_intent' => $refund->payment_intent, 'amount_refunded' => 299];
        $event = $this->event('charge.refunded', $charge);
        $this->process($event);
        $this->process($event);
        $this->process($this->event('refund.updated', $refund->toArray()));
        self::assertSame('refunded', $order->refresh()->status);
        self::assertSame(299, $order->refund_amount_cents);
        self::assertSame('re_second', $order->stripe_refund_id);
        self::assertSame($refund->created + 12, $order->refunded_at->timestamp);
        $logs = \App\Models\AuditLog::where('action', 'payment.adjustment_snapshot')->orderBy('id')->get();
        self::assertCount(2, $logs);
        self::assertCount(2, $logs->last()->after['facts']['refunds']);
        $this->assertBalanceAndLedger($user, 4, 1, 0);
    }

    public function test_disputes_do_not_reverse_or_restore_grants_or_clear_refunds(): void
    {
        [$user, $order, $refund, $fake, $historical] = $this->financialPolicy();
        $historical->execute($order->id, $refund);
        $dp = ['id' => 'dp_case', 'status' => 'needs_response'] + $refund->toArray();
        $fake->rows[] = ['disputes', $dp];
        foreach (['created' => 'needs_response', 'updated' => 'under_review', 'closed' => 'lost'] as $event => $status) {
            $fake->rows[1][1]['status'] = $status;
            $this->process($this->event('charge.dispute.'.$event, $dp));
            self::assertSame($status === 'lost' ? 'dispute_lost' : 'disputed', $order->refresh()->refund_status);
        }
        $this->process($this->event('charge.dispute.created', $dp));
        $this->process($this->event('payment_intent.succeeded', ['id' => $refund->payment_intent]));
        self::assertSame('refunded', $order->refresh()->status);
        self::assertSame('dispute_lost', $order->refund_status);
        self::assertSame('re_example', $order->stripe_refund_id);
        self::assertSame(299, $order->refund_amount_cents);
        $this->assertBalanceAndLedger($user, 4, 1, 0);
    }

    public function test_dispute_win_before_open_and_failed_refunds(): void
    {
        [$user, $order, $refund, $fake] = $this->financialPolicy();
        $dp = ['id' => 'dp_win', 'status' => 'won'] + $refund->toArray();
        $fake->rows = [['disputes', $dp]];
        $this->process($this->event('charge.dispute.closed', $dp));
        $this->process($this->event('charge.dispute.created', $dp));
        self::assertSame('dispute_won', $order->refresh()->refund_status);
        foreach (['created' => 'pending', 'failed' => 'failed'] as $type => $status) {
            $fake->rows[1] = ['refunds', ['status' => $status] + $refund->toArray()];
            $this->process($this->event('refund.'.$type, $refund->toArray()));
            self::assertNull($order->refresh()->refund_amount_cents);
            self::assertSame('paid', $order->status);
        }
        $this->assertBalanceAndLedger($user, 4, 1, 0);
    }

    public function test_overlapping_workers_cannot_commit_stale_snapshot_or_regress_processed_event(): void
    {
        [$user, $order, $refund, $fake] = $this->financialPolicy();
        $fake->rows[0][1]['amount'] = 100;
        $event = $this->event('refund.created', $refund->toArray());
        $fake->pause = true;
        $slow = new \Fiber(fn () => $this->process($event));
        $slow->start();
        self::assertTrue($slow->isSuspended());
        $fake->rows[] = ['refunds', ['id' => 're_new', 'amount' => 199, 'created' => $refund->created + 1] + $refund->toArray()];
        $this->process($event);
        self::assertSame(299, $order->refresh()->refund_amount_cents);
        try {
            $slow->resume();
            self::fail('Stale worker committed.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('changed', $e->getMessage());
        }
        self::assertSame('processed', $event->refresh()->status);
        self::assertSame('refunded', $order->refresh()->status);
        self::assertSame(1, DB::table('audit_logs')->where('action', 'payment.adjustment_snapshot')->count());
        $this->assertBalanceAndLedger($user, 4, 1, 0);
    }

    public function test_missing_delivery_catch_up_and_refund_before_grant(): void
    {
        [$user, $order, $refund, $fake] = $this->financialPolicy();
        $this->artisan('shrang:reconcile-stripe-adjustments')->assertSuccessful();
        $this->artisan('shrang:reconcile-stripe-adjustments')->assertSuccessful();
        self::assertSame('refunded', $order->refresh()->status);
        self::assertSame(1, DB::table('audit_logs')->where('action', 'payment.adjustment_snapshot')->count());
        [$second, $pending] = $this->fixture();
        $fake->rows = [['refunds', ['payment_intent' => $pending->stripe_payment_intent_id,
            'amount' => 500, 'id' => 're_early'] + $refund->toArray()]];
        $this->process($this->event('refund.created', $fake->rows[0][1]));
        $this->process($this->event('payment_intent.succeeded', ['id' => $pending->stripe_payment_intent_id]));
        self::assertSame('refunded', $pending->refresh()->status);
        self::assertSame('manual_review', $pending->refund_status);
        self::assertSame(0, (int) $second->refresh()->credit_balance);
        $this->assertBalanceAndLedger($user, 4, 1, 0);
    }

    public function test_provider_failures_invalid_snapshots_and_unsigned_events_preserve_order(): void
    {
        [$user, $order, $refund, $fake] = $this->financialPolicy();
        $this->process($this->event('refund.created', $refund->toArray(), false));
        self::assertSame('paid', $order->refresh()->status);
        foreach ([[], ['amount' => 300], ['currency' => 'eur'], ['payment_intent' => 'pi_other'], ['id' => 're_missing']] as $change) {
            $fake->unavailable = ! $change;
            $fake->rows = [['refunds', $change + $refund->toArray()]];
            $event = $this->event('refund.updated', $refund->toArray());
            try {
                $this->process($event);
                self::fail('Invalid provider evidence accepted.');
            } catch (\RuntimeException $e) {
                self::assertSame('failed', $event->refresh()->status);
                self::assertSame('paid', $order->refresh()->status);
                self::assertNull($order->refund_amount_cents);
            }
        }
        $this->assertBalanceAndLedger($user, 4, 1, 0);
    }

    public function test_partial_refund_before_payment_retries_without_losing_or_duplicating_grant(): void
    {
        [$original, , , $fake] = $this->financialPolicy();
        [$buyer, $pending] = $this->fixture();
        $intent = $pending->stripe_payment_intent_id;
        $fake->rows[0][1]['payment_intent'] = $intent;
        $event = $this->event('refund.created', $fake->rows[0][1]);
        try {
            $this->process($event);
            self::fail('Partial refund finalized before payment.');
        } catch (\RuntimeException $e) {
            self::assertSame('failed', $event->fresh()->status);
            self::assertSame('pending', $pending->fresh()->status);
        }
        $this->process($this->event('payment_intent.succeeded', ['id' => $intent]));
        $this->process($event);
        $this->process($this->event('payment_intent.succeeded', ['id' => $intent]));
        self::assertSame('paid', $pending->fresh()->status);
        self::assertSame(299, $pending->fresh()->refund_amount_cents);
        self::assertSame('processed', $event->fresh()->status);
        self::assertNull($event->fresh()->error_message);
        self::assertSame(4, (int) $original->fresh()->credit_balance);
        $this->assertBalanceAndLedger($buyer, 25, 2, 0);
    }

    public function test_snapshot_insert_failure_rolls_back_order_and_allows_retry(): void
    {
        [$user, $order, $refund] = $this->financialPolicy();
        $event = $this->event('refund.created', $refund->toArray());
        DB::statement("CREATE TRIGGER reject_snapshot BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'synthetic'); END");
        try {
            $this->process($event);
            self::fail('Audit insert failure ignored.');
        } catch (\Illuminate\Database\QueryException $e) {
            self::assertSame('paid', $order->fresh()->status);
            self::assertNull($order->fresh()->stripe_refund_id);
            self::assertSame('failed', $event->fresh()->status);
        } finally {
            DB::statement('DROP TRIGGER reject_snapshot');
        }
        $this->process($event);
        self::assertSame('refunded', $order->fresh()->status);
        $this->assertBalanceAndLedger($user, 4, 1, 0);
    }

    public function test_scheduled_sync_overlapping_webhook_retries_the_newer_state(): void
    {
        [$user, $order, $refund, $fake] = $this->financialPolicy();
        $fake->rows[0][1]['status'] = 'pending';
        $fake->pause = true;
        $sync = app(\App\Actions\SyncStripeAdjustments::class);
        $worker = new \Fiber(fn () => $sync->sync($refund->payment_intent, $refund->id));
        $worker->start();
        self::assertTrue($worker->isSuspended());
        $fake->rows[0][1]['status'] = 'succeeded';
        $this->process($this->event('refund.updated', $refund->toArray()));
        try {
            $worker->resume();
            self::fail('Accepted stale pending snapshot.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('changed', $e->getMessage());
        }
        $sync->sync($refund->payment_intent, $refund->id);
        self::assertSame('refunded', $order->fresh()->status);
        self::assertSame(1, DB::table('audit_logs')->where('action', 'payment.adjustment_snapshot')->count());
        $this->assertBalanceAndLedger($user, 4, 1, 0);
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
