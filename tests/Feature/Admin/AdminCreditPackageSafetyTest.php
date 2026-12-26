<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\CreditPackage;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class AdminCreditPackageSafetyTest extends TestCase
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
        (require database_path('migrations/2026_05_24_133852_create_admin_settings_table.php'))->up();
    }

    public function test_price_validation_and_exact_string_to_cents_conversion(): void
    {
        $admin = $this->user('admin');
        foreach (['0', '0.00', '-1', 'abc', '1e2', '1.001', '1,00', '$1.00', '21474836.48'] as $price) {
            $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['price_dollars' => $price]))
                ->assertSessionHasErrors('price_dollars');
        }

        foreach (['0.01' => 1, '1' => 100, '1.5' => 150, '1.50' => 150, '39.99' => 3999, '21474836.47' => 2147483647] as $price => $cents) {
            $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['name' => 'Package '.$price, 'price_dollars' => $price]))
                ->assertSessionHasNoErrors();
            self::assertSame($cents, (int) CreditPackage::query()->where('name', 'Package '.$price)->value('price_cents'));
        }

        $source = file_get_contents(app_path('Http/Controllers/Admin/CreditPackageController.php'));
        self::assertIsString($source);
        self::assertStringNotContainsString('round(', $source);
        self::assertStringNotContainsString('(float)', $source);
        self::assertStringNotContainsString('* 100', $source);
    }

    public function test_credit_validation_enforces_signed_int_storage_bounds(): void
    {
        $admin = $this->user('admin');
        foreach (['0', '-1', '1.5', 'abc', '2147483648'] as $credits) {
            $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['credits' => $credits]))
                ->assertSessionHasErrors('credits');
        }
        foreach ([1, 2147483647] as $credits) {
            $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['name' => 'Credits '.$credits, 'credits' => $credits]))
                ->assertSessionHasNoErrors();
            self::assertSame($credits, (int) CreditPackage::query()->where('name', 'Credits '.$credits)->value('credits'));
        }
    }

    public function test_currency_is_usd_only_normalized_and_not_free_text_in_admin(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['currency' => 'usd']))
            ->assertSessionHasNoErrors();
        self::assertSame('USD', CreditPackage::query()->firstOrFail()->currency);

        foreach (['EUR', 'ABC', 'US'] as $currency) {
            $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['currency' => $currency]))
                ->assertSessionHasErrors('currency');
        }

        $html = $this->actingAs($admin)->get(route('admin.packages.index'))->assertOk()->getContent();
        self::assertStringContainsString('aria-label="Currency">USD', $html);
        self::assertStringNotContainsString('type="text" name="currency"', $html);
    }

    public function test_both_checkout_paths_reject_inactive_package_before_provider_or_order(): void
    {
        $user = $this->user('user');
        $package = $this->package(['is_active' => false]);
        $service = Mockery::mock(PaymentService::class);
        $service->shouldNotReceive('createCheckoutSession');
        $service->shouldNotReceive('createIntent');
        $this->app->instance(PaymentService::class, $service);

        $this->actingAs($user)->post(route('credits.buy'), ['package_id' => $package->id])
            ->assertRedirect(route('credits'))->assertSessionHas('choose_another_pack', true);
        $this->actingAs($user)->postJson(route('credits.checkout'), ['package_id' => $package->id])
            ->assertStatus(422)->assertJson(['error' => 'Package not available']);
        self::assertSame(0, DB::table('payment_orders')->count());
    }

    public function test_active_package_still_reaches_existing_mocked_checkout_with_current_values(): void
    {
        $user = $this->user('user');
        $package = $this->package(['credits' => 150, 'price_cents' => 799, 'currency' => 'USD', 'is_active' => true]);
        $service = Mockery::mock(PaymentService::class);
        $service->shouldReceive('createCheckoutSession')->once()
            ->withArgs(fn (User $buyer, CreditPackage $selected, \Illuminate\Http\Request $request): bool => $buyer->is($user) && $selected->is($package) && $selected->price_cents === 799 && $selected->currency === 'USD')
            ->andReturn('https://checkout.example.test/session');
        $this->app->instance(PaymentService::class, $service);
        $this->actingAs($user)->post(route('credits.buy'), ['package_id' => $package->id])
            ->assertRedirect('https://checkout.example.test/session');
    }

    public function test_explicit_activate_and_deactivate_are_idempotent_and_audited_once_each(): void
    {
        $admin = $this->user('admin');
        $package = $this->package(['is_active' => true]);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->actingAs($admin)->patch(route('admin.packages.state', $package), ['state' => 'deactivate'])
                ->assertSessionHasNoErrors();
        }
        self::assertFalse($package->fresh()->is_active);
        self::assertSame(1, AuditLog::query()->where('action', 'credit_package.deactivated')->count());

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->actingAs($admin)->patch(route('admin.packages.state', $package), ['state' => 'activate'])
                ->assertSessionHasNoErrors();
        }
        self::assertTrue($package->fresh()->is_active);
        self::assertSame(1, AuditLog::query()->where('action', 'credit_package.activated')->count());
        $this->actingAs($admin)->patch(route('admin.packages.state', $package), ['state' => 'flip'])
            ->assertSessionHasErrors('state');
        self::assertTrue($package->fresh()->is_active);

        $source = file_get_contents(app_path('Http/Controllers/Admin/CreditPackageController.php'));
        self::assertIsString($source);
        self::assertStringNotContainsString('!$package->is_active', $source);
        self::assertStringNotContainsString('function toggle', $source);
    }

    public function test_encrypted_create_identity_prevents_same_request_duplicate_but_allows_similar_package(): void
    {
        $admin = $this->user('admin');
        $token = $this->token($admin);
        $payload = $this->payload($token, ['name' => 'Similar']);

        $this->actingAs($admin)->post(route('admin.packages.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.packages.store'), $payload)
            ->assertSessionHas('success', 'Package was already created from this request.');
        self::assertSame(1, CreditPackage::query()->where('name', 'Similar')->count());
        self::assertSame(1, AuditLog::query()->where('action', 'credit_package.created')->count());

        $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['name' => 'Similar']))
            ->assertSessionHasNoErrors();
        self::assertSame(2, CreditPackage::query()->where('name', 'Similar')->count());
        self::assertSame(2, AuditLog::query()->where('action', 'credit_package.created')->count());

        $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($token.'tampered'))
            ->assertSessionHasErrors('create_token');
    }

    public function test_create_and_edit_audits_have_exact_safe_actor_target_and_state(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['name' => 'Starter', 'credits' => 50, 'price_dollars' => '2.99']))
            ->assertSessionHasNoErrors();
        $package = CreditPackage::query()->where('name', 'Starter')->firstOrFail();
        $created = AuditLog::query()->where('action', 'credit_package.created')->firstOrFail();
        self::assertSame($admin->id, $created->actor_id);
        self::assertSame('credit_package', $created->target_type);
        self::assertSame($package->id, $created->target_id);
        self::assertNull($created->before);
        self::assertSame($package->auditState(), $created->after);
        self::assertSame(['name', 'credits', 'price_cents', 'currency', 'is_active', 'sort_order'], array_keys($created->after));

        $this->actingAs($admin)->patch(route('admin.packages.update', $package), $this->payload('', ['name' => 'Creator', 'credits' => 150, 'price_dollars' => '7.99']))
            ->assertSessionHasNoErrors();
        $updated = AuditLog::query()->where('action', 'credit_package.updated')->firstOrFail();
        self::assertSame('Starter', $updated->before['name']);
        self::assertSame(50, $updated->before['credits']);
        self::assertSame(299, $updated->before['price_cents']);
        self::assertSame('Creator', $updated->after['name']);
        self::assertSame(150, $updated->after['credits']);
        self::assertSame(799, $updated->after['price_cents']);
        self::assertArrayNotHasKey('stripe_price_id', $updated->after);
    }

    public function test_package_specific_audit_failure_rolls_back_create_edit_state_and_delete(): void
    {
        $admin = $this->user('admin');
        $package = $this->package(['name' => 'Protected', 'is_active' => true]);
        AuditLog::creating(function (AuditLog $audit): void {
            if (str_starts_with((string) $audit->action, 'credit_package.')) {
                throw new RuntimeException('forced package audit failure');
            }
        });
        $this->withoutExceptionHandling();

        foreach (
            [
                fn () => $this->actingAs($admin)->post(route('admin.packages.store'), $this->payload($this->token($admin), ['name' => 'Must Roll Back'])),
                fn () => $this->actingAs($admin)->patch(route('admin.packages.update', $package), $this->payload('', ['name' => 'Changed'])),
                fn () => $this->actingAs($admin)->patch(route('admin.packages.state', $package), ['state' => 'deactivate']),
                fn () => $this->actingAs($admin)->delete(route('admin.packages.destroy', $package)),
            ] as $request
        ) {
            try {
                $request();
                self::fail('Expected audit failure.');
            } catch (RuntimeException $exception) {
                self::assertSame('forced package audit failure', $exception->getMessage());
            }
        }

        self::assertFalse(CreditPackage::query()->where('name', 'Must Roll Back')->exists());
        $package->refresh();
        self::assertSame('Protected', $package->name);
        self::assertTrue($package->is_active);
        self::assertTrue($package->exists);
    }

    public function test_delete_preserves_used_package_refusal_and_audits_deletable_package(): void
    {
        $admin = $this->user('admin');
        $used = $this->package(['name' => 'Used']);
        DB::table('payment_orders')->insert(['id' => (string) Str::uuid(), 'credit_package_id' => $used->id]);
        $this->actingAs($admin)->delete(route('admin.packages.destroy', $used))->assertSessionHasErrors('delete');
        self::assertTrue($used->fresh()->exists);
        self::assertSame(0, AuditLog::query()->where('action', 'credit_package.deleted')->count());

        $unused = $this->package(['name' => 'Unused']);
        $before = $unused->auditState();
        $this->actingAs($admin)->delete(route('admin.packages.destroy', $unused))->assertSessionHasNoErrors();
        self::assertFalse(CreditPackage::query()->whereKey($unused->id)->exists());
        $audit = AuditLog::query()->where('action', 'credit_package.deleted')->firstOrFail();
        self::assertSame($unused->id, $audit->target_id);
        self::assertSame($before, $audit->before);
        self::assertNull($audit->after);
    }

    public function test_material_confirmations_are_present_and_stripe_price_id_is_not_editable_or_changed(): void
    {
        $admin = $this->user('admin');
        $package = $this->package(['stripe_price_id' => 'price_legacy_preserved']);
        $html = $this->actingAs($admin)->get(route('admin.packages.index'))->assertOk()->getContent();
        self::assertStringContainsString('confirmCreate(this)', $html);
        self::assertStringContainsString('confirmMaterialEdit(this)', $html);
        self::assertStringContainsString('Credits: ', $html);
        self::assertStringContainsString('Price: $', $html);
        self::assertStringContainsString('Deactivate this package?', $html);
        self::assertStringContainsString('changes.length === 0 || ShrangDialog.confirmForm', $html);
        self::assertStringNotContainsString('name="stripe_price_id"', $html);

        $this->actingAs($admin)->patch(route('admin.packages.update', $package), $this->payload('', ['name' => 'Renamed']))
            ->assertSessionHasNoErrors();
        self::assertSame('price_legacy_preserved', $package->fresh()->stripe_price_id);
    }

    public function test_non_admin_cannot_access_package_crud(): void
    {
        $user = $this->user('user');
        $package = $this->package();
        $this->actingAs($user)->get(route('admin.packages.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.packages.store'), $this->payload('invalid'))->assertForbidden();
        $this->actingAs($user)->patch(route('admin.packages.update', $package), $this->payload(''))->assertForbidden();
        $this->actingAs($user)->patch(route('admin.packages.state', $package), ['state' => 'deactivate'])->assertForbidden();
        $this->actingAs($user)->delete(route('admin.packages.destroy', $package))->assertForbidden();
    }

    private function token(User $admin): string
    {
        $html = $this->actingAs($admin)->get(route('admin.packages.index'))->assertOk()->getContent();
        self::assertSame(1, preg_match('/name="create_token" value="([^"]+)"/', $html, $matches));

        return html_entity_decode($matches[1], ENT_QUOTES);
    }

    private function payload(string $token, array $overrides = []): array
    {
        return array_merge([
            'create_token' => $token,
            'name' => 'Test Package',
            'credits' => 50,
            'price_dollars' => '2.99',
            'currency' => 'USD',
            'sort_order' => 1,
        ], $overrides);
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => ucfirst($role),
            'email' => Str::uuid().'@example.test',
            'password' => 'not-used',
            'role' => $role,
            'is_active' => true,
            'credit_balance' => 0,
        ]);
    }

    private function package(array $overrides = []): CreditPackage
    {
        $stripePriceId = $overrides['stripe_price_id'] ?? null;
        unset($overrides['stripe_price_id']);
        $package = CreditPackage::query()->create(array_merge([
            'name' => 'Package',
            'credits' => 50,
            'price_cents' => 299,
            'currency' => 'USD',
            'is_active' => true,
            'sort_order' => 1,
        ], $overrides));
        if ($stripePriceId !== null) {
            DB::table('credit_packages')->where('id', $package->id)->update(['stripe_price_id' => $stripePriceId]);
            $package->refresh();
        }

        return $package;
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
            $table->uuid('id')->primary();
            $table->string('name');
            $table->integer('credits');
            $table->string('stripe_price_id')->nullable();
            $table->integer('price_cents');
            $table->string('currency')->default('USD');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('credit_package_id')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->uuid('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');
        });
    }
}
