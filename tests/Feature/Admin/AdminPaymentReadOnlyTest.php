<?php

namespace Tests\Feature\Admin;

use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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

    public function test_authorized_admin_can_review_payment_index_and_historical_detail(): void
    {
        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer');
        $payment = $this->payment($customer);

        $this->actingAs($admin)->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('All Payments')
            ->assertSee($customer->email)
            ->assertSee(route('admin.payments.show', $payment), false);

        $this->actingAs($admin)->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee('Payment Detail')
            ->assertSee('Manual review')
            ->assertSee('Historical provider evidence')
            ->assertSee('Payment review remains available.')
            ->assertSee('Manual payment mutation is currently disabled')
            ->assertSee('verified provider/webhook accounting')
            ->assertDontSee('Record Refund / Correction')
            ->assertDontSee('name="refund_status"', false)
            ->assertDontSee('name="refund_amount_cents"', false)
            ->assertDontSee('name="credits_adjustment"', false)
            ->assertDontSee('name="refund_reason"', false)
            ->assertDontSee(route('admin.payments.refund', $payment), false);
    }

    public function test_non_admin_cannot_access_payment_review(): void
    {
        $customer = $this->user('user', 'Customer');
        $payment = $this->payment($customer);

        $this->actingAs($customer)->get(route('admin.payments.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.payments.show', $payment))->assertForbidden();
    }

    public function test_legacy_mutation_requests_fail_closed_before_every_financial_side_effect(): void
    {
        Http::fake();
        Http::preventStrayRequests();

        $controllerSource = file_get_contents(app_path('Http/Controllers/Admin/PaymentController.php'));
        self::assertIsString($controllerSource);
        self::assertStringNotContainsString('Stripe\\', $controllerSource);
        self::assertStringNotContainsString('CreditService', $controllerSource);
        self::assertStringNotContainsString('->update(', $controllerSource);
        self::assertStringNotContainsString('AuditLog::create', $controllerSource);

        $admin = $this->user('admin', 'Owner');
        $customer = $this->user('user', 'Customer', 700);
        $payment = $this->payment($customer);
        $originalPayment = $payment->fresh()->getRawOriginal();

        $attempts = [
            ['refund_status' => 'refunded', 'refund_amount_cents' => null, 'refund_reason' => 'Blocked full refund'],
            ['refund_status' => 'partially_refunded', 'refund_amount_cents' => 200, 'refund_reason' => 'Blocked partial refund'],
            ['refund_status' => 'manually_corrected', 'refund_amount_cents' => 300, 'refund_reason' => 'Blocked correction'],
            ['refund_status' => 'disputed', 'refund_amount_cents' => 400, 'refund_reason' => 'Blocked dispute'],
            ['refund_status' => 'refunded', 'refund_amount_cents' => 500, 'refund_reason' => 'Blocked credit adjustment', 'credits_adjustment' => -250],
        ];

        foreach ($attempts as $attempt) {
            $this->actingAs($admin)->post(route('admin.payments.refund', $payment), $attempt)
                ->assertStatus(409)
                ->assertSeeText('Manual payment mutations are disabled. Payment refund and dispute state is managed through verified provider/webhook accounting.');

            self::assertSame($originalPayment, $payment->fresh()->getRawOriginal());
            self::assertSame(700, $customer->fresh()->credit_balance);
            self::assertSame(0, DB::table('credit_transactions')->count());
            self::assertSame(0, DB::table('audit_logs')->where('action', 'payment.refund_correction')->count());
        }

        Http::assertNothingSent();
    }

    private function user(string $role, string $name, int $credits = 0): User
    {
        return User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'email' => Str::uuid().'@example.test',
            'password' => 'not-used',
            'role' => $role,
            'is_active' => true,
            'credit_balance' => $credits,
        ]);
    }

    private function payment(User $user): PaymentOrder
    {
        return PaymentOrder::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'stripe_payment_intent_id' => 'pi_historical_test',
            'amount_cents' => 500,
            'currency' => 'usd',
            'status' => 'paid',
            'refund_status' => 'manual_review',
            'refund_amount_cents' => 200,
            'stripe_refund_id' => 're_historical_test',
            'refund_reason' => 'Historical provider evidence',
            'refunded_at' => now()->subDay(),
            'paid_at' => now()->subDays(2),
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->timestamps();
        });
        Schema::create('credit_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->unsignedBigInteger('credit_package_id')->nullable();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->integer('amount_cents');
            $table->string('currency');
            $table->string('status');
            $table->json('stripe_response')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('refund_status')->nullable();
            $table->integer('refund_amount_cents')->nullable();
            $table->string('stripe_refund_id')->nullable();
            $table->text('refund_reason')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('payment_order_id')->nullable();
            $table->string('type');
            $table->integer('amount');
            $table->text('reason')->nullable();
            $table->string('reference_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->string('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
}
