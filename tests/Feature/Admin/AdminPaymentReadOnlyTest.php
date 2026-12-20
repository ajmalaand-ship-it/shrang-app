<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\StripePaymentMethods;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class AdminPaymentReadOnlyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        self::assertSame('testing', app()->environment());
        self::assertSame('isolated', env('SHRANG_TEST_ENVIRONMENT'));
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        $this->createSchema();
    }

    public function test_paid_method_backfill_only_reads_missing_paid_orders_once(): void
    {
        $buyer = $this->user('user', 'Customer');
        $order = $this->payment($buyer, ['stripe_response' => ['payment_method_types' => ['card', 'pix']]]);
        $this->payment($buyer, ['status' => 'pending']);
        $this->partialMock(StripePaymentMethods::class)->shouldReceive('retrieve')
            ->once()->with($order->stripe_payment_intent_id)->andReturn([
                'status' => 'succeeded', 'latest_charge' => ['payment_method_details' => [
                    'type' => 'card', 'card' => ['wallet' => ['type' => 'apple_pay']],
                ]],
            ]);
        $this->artisan('payments:backfill-methods')->assertSuccessful();
        $this->artisan('payments:backfill-methods')->assertSuccessful();
        $updated = $order->fresh();
        self::assertSame('apple_pay', $updated->stripe_response['payment_method']);
        self::assertSame(['card', 'pix'], $updated->stripe_response['payment_method_types']);
        self::assertSame($this->financialState($order), $this->financialState($updated));
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    public function test_method_filter_detail_and_global_warnings_follow_ledger_and_async_age(): void
    {
        $admin = $this->user('admin', 'Owner');
        $buyer = $this->user('user', 'Customer');
        $paid = $this->payment($buyer, ['stripe_response' => ['payment_method' => 'link']]);
        $pix = $this->payment($buyer, ['status' => 'pending', 'paid_at' => null,
            'stripe_response' => ['payment_method' => 'pix', 'payment_async' => true]]);
        $unused = $this->payment($buyer, ['status' => 'pending', 'paid_at' => null,
            'stripe_response' => ['payment_method_types' => ['pix']]]);
        DB::table('payment_orders')->whereIn('id', [$pix->id, $unused->id])->update(['created_at' => now()->subDays(2)]);
        $this->actingAs($admin)->get(route('admin.payments.index', ['method' => 'link', 'status' => 'paid']))
            ->assertOk()->assertSee('Paid but no credits: 1')->assertSee('Pending over 24 h: 1')
            ->assertSee(route('admin.payments.show', $paid), false)
            ->assertDontSee(route('admin.payments.show', $pix), false);
        $this->get(route('admin.payments.index', ['method' => 'pix']))->assertOk()
            ->assertSee(route('admin.payments.show', $pix), false)
            ->assertDontSee(route('admin.payments.show', $unused), false)
            ->assertDontSee(route('admin.payments.show', $paid), false);
        $this->get(route('admin.payments.show', $paid))->assertOk()->assertSeeText('Method')->assertSeeText('Link');

        DB::table('credit_transactions')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $buyer->id, 'payment_order_id' => $paid->id,
            'type' => 'credit', 'amount' => 25, 'reason' => 'stripe_payment',
        ]);
        DB::table('payment_orders')->where('id', $pix->id)->update(['created_at' => now()->subHour()]);
        $this->get(route('admin.payments.index'))->assertOk()
            ->assertDontSee('Paid but no credits')->assertDontSee('Pending over 24 h');
    }

    public function test_payment_history_survives_account_deletion_and_missing_checkout_fields(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer');
        $retained = $this->payment($customer, [
            'status' => 'pending', 'paid_at' => null,
            'stripe_payment_intent_id' => null, 'stripe_response' => null,
        ]);
        DB::table('payment_orders')->where('id', $retained->id)->update(['user_id' => null, 'created_at' => null]);
        $orders = [$retained];
        foreach ([
            ['paid', 'USD', 'card'],
            ['pending', 'PKR', 'link'],
            ['failed', 'SAR', 'amazon_pay'],
            ['refunded', 'EUR', 'cashapp'],
        ] as [$status, $currency, $method]) {
            $orders[] = $this->payment($customer, [
                'status' => $status, 'currency' => $currency,
                'stripe_response' => ['payment_method_types' => [$method]],
            ]);
        }

        $list = $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()
            ->assertSee(route('admin.users.show', $customer), false)
            ->assertSee($customer->email)->assertSee(['USD', 'PKR', 'SAR', 'EUR']);
        foreach ($orders as $order) {
            $list->assertSee(route('admin.payments.show', $order), false);
        }
        $this->get(route('admin.payments.index', ['status' => 'pending']))->assertOk()
            ->assertSee(route('admin.payments.show', $retained), false);
        $this->get(route('admin.payments.show', $retained))->assertOk()->assertSee($retained->id);
    }

    public function test_admin_reviews_history_and_eligible_payment_has_one_full_refund_control_only(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer');
        $eligible = $this->payment($customer);
        $historical = $this->payment($customer, [
            'refund_status' => 'manual_review', 'refund_amount_cents' => 200,
            'stripe_refund_id' => 're_historical_test', 'refund_reason' => 'Historical provider evidence',
            'refunded_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()
            ->assertSee('All Payments')->assertSee($customer->email)
            ->assertSee(route('admin.payments.show', $eligible), false);

        $response = $this->actingAs($admin)->get(route('admin.payments.show', $eligible))->assertOk()
            ->assertSee('Payment Detail')->assertSee('Full Refund')->assertSee('name="reason"', false)
            ->assertSee('minlength="5"', false)->assertSee('maxlength="1000"', false)
            ->assertSee('Refund the full payment of $5.00?', false)
            ->assertSee('verified Stripe webhook confirms the refund')
            ->assertDontSee('name="refund_status"', false)->assertDontSee('name="refund_amount_cents"', false)
            ->assertDontSee('name="credits_adjustment"', false)->assertDontSee('Record Refund / Correction');
        self::assertSame(1, substr_count($response->getContent(), '<form method="POST" action="'.route('admin.payments.refund', $eligible).'"'));
        self::assertSame(1, substr_count($response->getContent(), '>Full Refund</button>'));

        $this->actingAs($admin)->get(route('admin.payments.show', $historical))->assertOk()
            ->assertSee('Manual review')->assertSee('Historical provider evidence')
            ->assertSee('Partial refunds and ambiguous cases require review')
            ->assertDontSee('>Full Refund</button>', false);
    }

    public function test_new_order_uses_package_name_snapshot_and_legacy_display_fallback_is_read_only(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer');
        $packageId = DB::table('credit_packages')->insertGetId([
            'name' => 'Current mutable name',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $snapshotted = $this->payment($customer, [
            'credit_package_id' => $packageId,
            'package_name_snapshot' => 'Purchased Creator',
            'purchased_credits' => 150,
        ]);
        $legacy = $this->payment($customer, [
            'credit_package_id' => $packageId,
            'package_name_snapshot' => null,
            'purchased_credits' => null,
        ]);

        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()
            ->assertSee('Purchased Creator')
            ->assertSee('Current mutable name');
        $this->actingAs($admin)->get(route('admin.payments.show', $snapshotted))->assertOk()
            ->assertSee('Purchased Creator')
            ->assertDontSee('Current mutable name');
        $this->actingAs($admin)->get(route('admin.payments.show', $legacy))->assertOk()
            ->assertSee('Current mutable name');

        self::assertSame('Purchased Creator', $snapshotted->fresh()->package_name_snapshot);
        self::assertNull($legacy->fresh()->package_name_snapshot);
    }

    public function test_admin_filters_expired_checkout_orders_without_relabeling_failed_payments(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer');
        $paid = $this->payment($customer);
        $pending = $this->payment($customer, ['status' => 'pending', 'paid_at' => null]);
        $failed = $this->payment($customer, ['status' => 'failed', 'paid_at' => null]);
        $expired = $this->payment($customer, [
            'status' => 'failed', 'paid_at' => null,
            'stripe_response' => [PaymentOrder::CHECKOUT_OUTCOME_KEY => PaymentOrder::CHECKOUT_EXPIRED_UNPAID],
        ]);
        $orders = compact('paid', 'pending', 'failed') + ['not_completed' => $expired];

        foreach (['all', 'paid', 'pending', 'not_completed'] as $filter) {
            $response = $this->actingAs($admin)->get(route('admin.payments.index', ['status' => $filter]))
                ->assertOk()->assertSee('Not completed');
            foreach ($orders as $status => $order) {
                $url = route('admin.payments.show', $order);
                if ($filter === 'all' || $filter === $status) {
                    $response->assertSee($url, false);
                } else {
                    $response->assertDontSee($url, false);
                }
            }
        }

        $this->get(route('admin.payments.show', $expired))->assertOk()
            ->assertSee('<span class="sh-badge">Not completed</span>', false);
        $this->get(route('admin.payments.show', $failed))->assertOk()->assertDontSee('Not completed');
    }

    public function test_checkout_cleanup_reads_stripe_and_only_closes_eligible_unpaid_orders(): void
    {
        $this->freezeTime();
        config(['services.stripe.secret' => 'sk_test_synthetic']);
        $customer = $this->user('user', 'Customer', 700);
        $orders = [];
        foreach (['expired', 'paid', 'open', 'newer', 'race', 'error', 'legacy'] as $state) {
            $orders[$state] = $this->payment($customer, [
                'stripe_payment_intent_id' => $state === 'legacy' ? 'pi_legacy' : 'cs_test_'.$state,
                'status' => 'pending', 'paid_at' => null,
                'stripe_response' => ['previous' => 'kept'],
            ]);
            $orders[$state]->forceFill(['created_at' => now()->subHours($state === 'newer' ? 25 : 26)])->save();
        }
        $client = Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $client->shouldReceive('request')->times(6)->andReturnUsing(function ($method, $url, $headers, $params) use ($orders) {
            self::assertSame('get', $method);
            $request = basename(parse_url($url, PHP_URL_PATH));
            if ($request === 'sessions') {
                self::assertSame('pi_legacy', $params['payment_intent']);

                return [json_encode(['object' => 'list', 'data' => [], 'has_more' => false]), 200, []];
            }
            $state = substr($request, strlen('cs_test_'));
            self::assertArrayHasKey($state, $orders);
            self::assertNotSame('newer', $state);
            if ($state === 'error') {
                return [json_encode(['error' => ['code' => 'resource_missing', 'message' => 'Synthetic lookup failure']]), 404, []];
            }
            if ($state === 'race') {
                $orders[$state]->update(['status' => 'paid', 'paid_at' => now()]);
            }

            return [json_encode([
                'object' => 'checkout.session', 'id' => $request,
                'status' => $state === 'open' ? 'open' : 'expired',
                'payment_status' => $state === 'paid' ? 'paid' : 'unpaid',
                'payment_intent' => null,
            ]), 200, []];
        });

        \Stripe\ApiRequestor::setHttpClient($client);
        try {
            $this->artisan('payments:close-expired-checkouts')
                ->expectsOutput('Not completed: 1')
                ->expectsOutput('Stripe lookups failed and will be retried: 1')
                ->assertExitCode(1);
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        self::assertTrue($orders['expired']->fresh()->checkoutNotCompleted());
        self::assertSame('kept', $orders['expired']->fresh()->stripe_response['previous']);
        self::assertSame('paid', $orders['race']->fresh()->status);
        foreach (['paid', 'open', 'newer', 'error', 'legacy'] as $state) {
            self::assertSame('pending', $orders[$state]->fresh()->status);
        }
        self::assertSame(700, $customer->fresh()->credit_balance);
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    public function test_non_admin_cannot_access_or_initiate_payment_refund(): void
    {
        $customer = $this->user('user', 'Customer');
        $payment = $this->payment($customer);
        $this->actingAs($customer)->get(route('admin.payments.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.payments.show', $payment))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.payments.refund', $payment), ['reason' => 'Not allowed'])->assertForbidden();
    }

    public function test_reason_is_trimmed_required_and_bounded_before_provider_dispatch(): void
    {
        $admin = $this->user('admin', 'Owner');
        $payment = $this->payment($this->user('user', 'Customer'));
        $service = Mockery::mock(PaymentService::class);
        $service->shouldNotReceive('requestAdminFullRefund');
        $this->app->instance(PaymentService::class, $service);
        foreach (['', '    ', ' four ', str_repeat('x', 1001)] as $reason) {
            $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => $reason])
                ->assertSessionHasErrors('reason');
        }
        self::assertSame(0, AuditLog::query()->where('action', 'like', 'payment.full_refund_request%')->count());
    }

    public function test_success_requests_full_refund_without_changing_local_financial_truth(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer', 700);
        $payment = $this->payment($customer);
        $original = $this->financialState($payment);
        $key = PaymentService::ADMIN_FULL_REFUND_KEY_PREFIX.$payment->id;
        $service = Mockery::mock(PaymentService::class);
        $service->shouldReceive('requestAdminFullRefund')->once()
            ->withArgs(fn (PaymentOrder $target, string $received): bool => $target->is($payment) && $received === $key)
            ->andReturn(['refund_id' => 're_requested_test', 'status' => 'pending']);
        $this->app->instance(PaymentService::class, $service);

        $this->actingAs($admin)->post(route('admin.payments.refund', $payment), [
            'reason' => '  Owner approved full refund  ',
        ])->assertRedirect(route('admin.payments.show', $payment))
            ->assertSessionHas('success', 'Full refund request was sent to Stripe. Final Shrang refund and credit status will update after verified Stripe confirmation.');

        self::assertSame($original, $this->financialState($payment->fresh()));
        self::assertSame(700, $customer->fresh()->credit_balance);
        self::assertSame(0, DB::table('credit_transactions')->count());
        $audit = AuditLog::query()->where('action', 'payment.full_refund_requested')->firstOrFail();
        self::assertSame($admin->id, $audit->actor_id);
        self::assertSame($payment->id, $audit->target_id);
        self::assertSame($key, $audit->after['request_id']);
        self::assertSame('full_refund', $audit->after['request_type']);
        self::assertSame('Owner approved full refund', $audit->after['reason']);
        self::assertSame('re_requested_test', $audit->after['provider_refund_id']);
        self::assertFalse($audit->after['final_financial_truth']);
        self::assertArrayNotHasKey('refund_amount_cents', $audit->after);
        self::assertArrayNotHasKey('credits_adjustment', $audit->after);
    }

    public function test_double_submit_uses_one_server_key_and_one_provider_refund_identity(): void
    {
        $admin = $this->user('admin', 'Owner');
        $payment = $this->payment($this->user('user', 'Customer'));
        $keys = [];
        $providerRefunds = [];
        $service = Mockery::mock(PaymentService::class);
        $service->shouldReceive('requestAdminFullRefund')->twice()->andReturnUsing(
            function (PaymentOrder $target, string $key) use (&$keys, &$providerRefunds): array {
                $keys[] = $key;
                $providerRefunds[$key] ??= 're_provider_created_once';

                return ['refund_id' => $providerRefunds[$key], 'status' => 'pending'];
            }
        );
        $this->app->instance(PaymentService::class, $service);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => 'Duplicate-safe full refund'])
                ->assertSessionHasNoErrors();
        }
        self::assertSame([PaymentService::ADMIN_FULL_REFUND_KEY_PREFIX.$payment->id], array_values(array_unique($keys)));
        self::assertCount(1, $providerRefunds);
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertNull($payment->fresh()->refund_status);
    }

    public function test_timeout_then_retry_reuses_key_and_never_changes_local_truth(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer', 400);
        $payment = $this->payment($customer);
        $keys = [];
        $service = Mockery::mock(PaymentService::class);
        $service->shouldReceive('requestAdminFullRefund')->twice()->andReturnUsing(
            function (PaymentOrder $target, string $key) use (&$keys): array {
                $keys[] = $key;
                if (count($keys) === 1) {
                    throw new RuntimeException('raw provider body must not escape');
                }

                return ['refund_id' => 're_same_operation', 'status' => 'pending'];
            }
        );
        $this->app->instance(PaymentService::class, $service);
        $failed = $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => 'Retry safe request'])
            ->assertSessionHasErrors('refund');
        self::assertStringNotContainsString('raw provider body must not escape', implode(' ', $failed->getSession()->get('errors')->all()));
        $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => 'Retry safe request'])
            ->assertSessionHasNoErrors();
        self::assertCount(1, array_unique($keys));
        self::assertSame(PaymentService::ADMIN_FULL_REFUND_KEY_PREFIX.$payment->id, $keys[0]);
        self::assertSame(400, $customer->fresh()->credit_balance);
        self::assertNull($payment->fresh()->refund_status);
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertSame(1, AuditLog::query()->where('action', 'payment.full_refund_request_failed')->count());
        self::assertSame('provider_request_failed', AuditLog::query()->where('action', 'payment.full_refund_request_failed')->firstOrFail()->after['result']);
    }

    public function test_every_ambiguous_or_ineligible_state_fails_closed(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer');
        $service = Mockery::mock(PaymentService::class);
        $service->shouldNotReceive('requestAdminFullRefund');
        $this->app->instance(PaymentService::class, $service);
        $states = [
            ['status' => 'pending'], ['status' => 'refunded'], ['stripe_payment_intent_id' => null],
            ['paid_at' => null],
            ['stripe_payment_intent_id' => 'cs_not_a_payment_intent'], ['refund_status' => 'refunded'],
            ['refund_status' => 'partially_refunded', 'refund_amount_cents' => 100], ['refund_status' => 'manual_review'],
            ['refund_status' => 'disputed'], ['refund_status' => 'dispute_lost'], ['refund_status' => 'dispute_won'],
            ['stripe_refund_id' => 're_existing'], ['refunded_at' => now()], ['amount_cents' => 0],
        ];
        foreach ($states as $state) {
            $payment = $this->payment($customer, $state);
            $this->actingAs($admin)->get(route('admin.payments.show', $payment))->assertOk()
                ->assertDontSee('>Full Refund</button>', false);
            $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => 'Must fail closed'])
                ->assertSessionHasErrors('refund');
        }
        self::assertSame(0, AuditLog::query()->where('action', 'like', 'payment.full_refund_request%')->count());
    }

    public function test_legacy_payloads_cannot_reach_provider_or_mutate_financial_state(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer', 700);
        $payment = $this->payment($customer);
        $original = $this->financialState($payment);
        $service = Mockery::mock(PaymentService::class);
        $service->shouldNotReceive('requestAdminFullRefund');
        $this->app->instance(PaymentService::class, $service);
        foreach ([
            ['reason' => 'Legacy full refund', 'refund_status' => 'refunded', 'refund_amount_cents' => 500, 'refund_reason' => 'Legacy full refund'],
            ['reason' => 'Legacy partial refund', 'refund_status' => 'partially_refunded', 'refund_amount_cents' => 200, 'refund_reason' => 'Legacy partial refund'],
            ['reason' => 'Legacy dispute rewrite', 'refund_status' => 'disputed', 'refund_reason' => 'Legacy dispute rewrite'],
            ['reason' => 'Legacy credit correction', 'refund_status' => 'manually_corrected', 'credits_adjustment' => -250, 'refund_reason' => 'Legacy credit correction'],
        ] as $payload) {
            $this->actingAs($admin)->post(route('admin.payments.refund', $payment), $payload)->assertSessionHasErrors('refund');
        }
        self::assertSame($original, $this->financialState($payment->fresh()));
        self::assertSame(700, $customer->fresh()->credit_balance);
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertSame(0, AuditLog::query()->where('action', 'like', 'payment.full_refund_request%')->count());
    }

    public function test_source_has_one_route_one_dispatch_and_no_legacy_mutation_structure(): void
    {
        $routes = file_get_contents(base_path('routes/admin.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/PaymentController.php'));
        $service = file_get_contents(app_path('Services/PaymentService.php'));
        $view = file_get_contents(resource_path('views/pages/admin/payments/show.blade.php'));
        self::assertIsString($routes);
        self::assertIsString($controller);
        self::assertIsString($service);
        self::assertIsString($view);
        self::assertSame(1, substr_count($routes, "Route::post('/payments/{payment}/refund'"));
        self::assertSame(1, substr_count($service, 'Refund::create('));
        self::assertSame(1, substr_count($controller, 'requestAdminFullRefund('));
        self::assertStringContainsString("['idempotency_key' => \$idempotencyKey]", $service);
        self::assertStringNotContainsString('CreditService', $controller);
        self::assertStringNotContainsString('manualAdjust(', $controller);
        self::assertStringNotContainsString('name="refund_amount_cents"', $view);
        self::assertStringNotContainsString('credits_adjustment', $view);
        self::assertStringNotContainsString('name="refund_status"', $view);
        self::assertStringNotContainsString('Record Refund / Correction', $view);
        self::assertStringNotContainsString('payment.refund_correction', $controller);
        self::assertStringNotContainsString('$payment->update(', $controller);
        self::assertStringNotContainsString('AdjustPurchasedCreditsAction', $controller);
    }

    private function user(string $role, string $name, int $credits = 0): User
    {
        return User::query()->create(['id' => (string) Str::uuid(), 'name' => $name,
            'email' => Str::uuid().'@example.test', 'password' => 'not-used', 'role' => $role,
            'is_active' => true, 'credit_balance' => $credits]);
    }

    private function payment(User $user, array $overrides = []): PaymentOrder
    {
        return PaymentOrder::query()->create(array_merge([
            'id' => (string) Str::uuid(), 'user_id' => $user->id,
            'stripe_payment_intent_id' => 'pi_'.Str::lower(Str::random(16)), 'amount_cents' => 500,
            'currency' => 'usd', 'status' => 'paid', 'refund_status' => null,
            'refund_amount_cents' => null, 'stripe_refund_id' => null, 'refund_reason' => null,
            'refunded_at' => null, 'paid_at' => now()->subDays(2),
        ], $overrides));
    }

    private function financialState(PaymentOrder $payment): array
    {
        return [
            'status' => $payment->status,
            'refund_status' => $payment->refund_status,
            'refund_amount_cents' => $payment->refund_amount_cents,
            'stripe_refund_id' => $payment->stripe_refund_id,
            'refund_reason' => $payment->refund_reason,
            'refunded_at' => $payment->refunded_at?->toISOString(),
        ];
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role');
            $t->boolean('is_active')->default(true);
            $t->integer('credit_balance')->default(0);
            $t->timestamps();
        });
        Schema::create('credit_packages', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('payment_orders', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id')->nullable();
            $t->unsignedBigInteger('credit_package_id')->nullable();
            $t->string('stripe_payment_intent_id')->nullable();
            $t->integer('amount_cents');
            $t->string('currency');
            $t->integer('purchased_credits')->nullable();
            $t->string('package_name_snapshot')->nullable();
            $t->string('status');
            $t->json('stripe_response')->nullable();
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
            $t->text('reason')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $t): void {
            $t->id();
            $t->uuid('actor_id')->nullable();
            $t->string('actor_type');
            $t->string('action');
            $t->string('target_type')->nullable();
            $t->string('target_id')->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('ip_address')->nullable();
            $t->text('user_agent')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }
}
