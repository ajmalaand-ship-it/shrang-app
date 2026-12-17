<?php

namespace Tests\Feature\Payments;

use App\Actions\TopUpCreditsAction;
use App\Models\CreditPackage;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PaymentOrderSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['credit_transactions', 'payment_orders', 'credit_packages', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->integer('credit_balance')->default(0);
            $table->timestamps();
        });
        Schema::create('credit_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->integer('credits');
            $table->integer('price_cents');
            $table->string('currency', 10);
            $table->boolean('is_active');
            $table->timestamps();
        });
        $this->createPaymentOrdersTable(true);
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('payment_order_id')->nullable();
            $table->string('type');
            $table->integer('amount');
            $table->string('reason');
            $table->uuid('reference_id')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function test_migration_adds_nullable_snapshots_without_backfill_and_rolls_back_only_them(): void
    {
        Schema::drop('payment_orders');
        $this->createPaymentOrdersTable(false);
        $legacyId = (string) Str::uuid();
        DB::table('payment_orders')->insert($this->orderAttributes($legacyId));

        $migration = require database_path('migrations/2026_09_02_000000_add_purchase_snapshots_to_payment_orders.php');
        $migration->up();

        self::assertTrue(Schema::hasColumns('payment_orders', ['purchased_credits', 'package_name_snapshot']));
        $legacy = DB::table('payment_orders')->where('id', $legacyId)->first();
        self::assertNull($legacy->purchased_credits);
        self::assertNull($legacy->package_name_snapshot);

        $migration->down();
        self::assertFalse(Schema::hasColumn('payment_orders', 'purchased_credits'));
        self::assertFalse(Schema::hasColumn('payment_orders', 'package_name_snapshot'));
        self::assertSame(1, DB::table('payment_orders')->count());
    }

    public function test_checkout_session_snapshots_server_package_before_provider_dispatch(): void
    {
        [$user, $package] = $this->purchaseActors();
        $service = $this->fakePaymentService();

        self::assertSame('https://checkout.example.test/session', $service->createCheckoutSession($user, $package));

        $order = PaymentOrder::query()->sole();
        self::assertTrue($service->checkoutSawPersistedSnapshot);
        $this->assertSnapshot($order, $package);
        self::assertSame('pi_checkout_snapshot', $order->stripe_payment_intent_id);
        self::assertArrayNotHasKey('payment_method_types', $service->checkoutParameters);
        self::assertSame('usd', $service->checkoutParameters['line_items'][0]['price_data']['currency']);
        self::assertSame($order->id, $service->checkoutParameters['metadata']['payment_order_id']);
    }

    public function test_shared_checkout_lock_and_account_scoped_resume(): void
    {
        $this->assertIsolatedTestDatabase();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $dir = sys_get_temp_dir().'/checkout-test-'.Str::uuid();
        config(['cache.default'=>'checkout_test','cache.stores.checkout_test'=>['driver'=>'file','path'=>$dir]]);
        [$user, $package] = $this->purchaseActors();
        $service = $this->fakePaymentService();
        $key = 'checkout:open:'.hash('sha256', $user->id.'|'.$package->id);
        $other = new \Symfony\Component\Process\Process([PHP_BINARY, '-r', <<<'PHP'
            require 'vendor/autoload.php';
            $store = new Illuminate\Cache\FileStore(new Illuminate\Filesystem\Filesystem(), $argv[1]);
            $lock = $store->lock($argv[2], 30);
            if (!$lock->get()) exit(1);
            echo "held\n";
            fgets(STDIN);
            $lock->release();
            PHP, $dir, $key.':creating'], base_path());
        $stream = new \Symfony\Component\Process\InputStream();
        $other->setInput($stream);
        try {
            $other->start();
            self::assertTrue($other->waitUntil(fn ($type,$output) => str_contains($output,'held')));
            try {
                $service->createCheckoutSession($user,$package);
                self::fail('Competing creation must not reach the provider');
            } catch (\Illuminate\Validation\ValidationException $busy) {
                self::assertArrayHasKey('checkout_attempt',$busy->errors());
            }
            self::assertSame(0,PaymentOrder::count());
            $stream->write("done\n");
            $stream->close();
            self::assertSame(0,$other->wait());
            $first = $service->createCheckoutSession($user,$package);
            self::assertSame($first,$service->createCheckoutSession($user,$package));
            self::assertSame(1,PaymentOrder::count());
            self::assertNotSame($first,cache()->get($key)['url']);
            $second = User::forceCreate(['credit_balance'=>0]);
            $service->createCheckoutSession($second,$package);
            self::assertSame(2,PaymentOrder::count());
            PaymentOrder::where('user_id',$user->id)->update(['status'=>'paid','paid_at'=>now()]);
            $service->createCheckoutSession($user,$package);
            self::assertSame(3,PaymentOrder::count());
        } finally {
            $other->stop();
            (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($dir);
        }
    }

    public function test_payment_intent_snapshots_server_package_before_provider_dispatch(): void
    {
        [$user, $package] = $this->purchaseActors();
        $service = $this->fakePaymentService();

        $result = $service->createIntent($user, $package);

        $order = PaymentOrder::query()->sole();
        self::assertTrue($service->intentSawPersistedSnapshot);
        $this->assertSnapshot($order, $package);
        self::assertSame('pi_intent_snapshot', $order->stripe_payment_intent_id);
        self::assertSame($order->id, $result['order_id']);
        self::assertSame($order->id, $service->intentParameters['metadata']['payment_order_id']);
    }

    public function test_later_package_edits_and_deactivation_do_not_change_snapshot_or_grant(): void
    {
        [$user, $package] = $this->purchaseActors();
        $service = $this->fakePaymentService();
        $service->createIntent($user, $package);
        $order = PaymentOrder::query()->sole();

        $package->update(['name' => 'Renamed', 'credits' => 200, 'price_cents' => 999, 'is_active' => false]);
        (new TopUpCreditsAction)->execute('pi_intent_snapshot');

        $order->refresh();
        self::assertSame(150, $order->purchased_credits);
        self::assertSame('Creator', $order->package_name_snapshot);
        self::assertSame('paid', $order->status);
        self::assertSame(150, (int) $user->fresh()->credit_balance);
        self::assertSame(150, (int) DB::table('credit_transactions')->where('payment_order_id', $order->id)->value('amount'));
    }

    public function test_legacy_null_snapshot_initial_grant_fails_closed_without_guessing(): void
    {
        [$user, $package] = $this->purchaseActors();
        $order = PaymentOrder::create($this->orderAttributes((string) Str::uuid(), [
            'user_id' => $user->id,
            'credit_package_id' => $package->id,
            'stripe_payment_intent_id' => 'pi_legacy_null',
        ]));

        (new TopUpCreditsAction)->execute('pi_legacy_null');

        self::assertSame('pending', $order->fresh()->status);
        self::assertSame(0, (int) $user->fresh()->credit_balance);
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    public function test_already_settled_legacy_order_is_not_rewritten(): void
    {
        [$user, $package] = $this->purchaseActors();
        $paidAt = now()->subDay();
        $order = PaymentOrder::create($this->orderAttributes((string) Str::uuid(), [
            'user_id' => $user->id,
            'credit_package_id' => $package->id,
            'stripe_payment_intent_id' => 'pi_legacy_paid',
            'status' => 'paid',
            'paid_at' => $paidAt,
        ]));

        (new TopUpCreditsAction)->execute('pi_legacy_paid');

        $order->refresh();
        self::assertNull($order->purchased_credits);
        self::assertNull($order->package_name_snapshot);
        self::assertSame($paidAt->format('Y-m-d H:i:s'), $order->paid_at->format('Y-m-d H:i:s'));
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    private function fakePaymentService(): PaymentService
    {
        return new class extends PaymentService
        {
            public bool $checkoutSawPersistedSnapshot = false;

            public bool $intentSawPersistedSnapshot = false;

            public array $checkoutParameters = [];

            public array $intentParameters = [];

            protected function createCheckoutSessionAtProvider(array $parameters): object
            {
                $this->checkoutParameters = $parameters;
                $this->checkoutSawPersistedSnapshot = PaymentOrder::query()
                    ->where('purchased_credits', 150)
                    ->where('package_name_snapshot', 'Creator')
                    ->exists();

                return (object) ['id' => 'cs_snapshot', 'payment_intent' => 'pi_checkout_snapshot'.(PaymentOrder::count() > 1 ? PaymentOrder::count() : ''), 'url' => 'https://checkout.example.test/session'];
            }

            protected function createPaymentIntentAtProvider(array $parameters): object
            {
                $this->intentParameters = $parameters;
                $this->intentSawPersistedSnapshot = PaymentOrder::query()
                    ->where('purchased_credits', 150)
                    ->where('package_name_snapshot', 'Creator')
                    ->exists();

                return (object) ['id' => 'pi_intent_snapshot', 'client_secret' => 'secret_for_test_only'];
            }
        };
    }

    private function purchaseActors(): array
    {
        $user = User::create(['id' => (string) Str::uuid(), 'credit_balance' => 0]);
        $package = CreditPackage::create([
            'name' => 'Creator',
            'credits' => 150,
            'price_cents' => 799,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        return [$user, $package];
    }

    private function assertSnapshot(PaymentOrder $order, CreditPackage $package): void
    {
        self::assertSame($package->id, $order->credit_package_id);
        self::assertSame(799, (int) $order->amount_cents);
        self::assertSame('USD', $order->currency);
        self::assertSame(150, $order->purchased_credits);
        self::assertSame('Creator', $order->package_name_snapshot);
    }

    private function createPaymentOrdersTable(bool $withSnapshots): void
    {
        Schema::create('payment_orders', function (Blueprint $table) use ($withSnapshots): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('credit_package_id')->nullable();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->integer('amount_cents');
            $table->string('currency', 10);
            if ($withSnapshots) {
                $table->integer('purchased_credits')->nullable();
                $table->string('package_name_snapshot')->nullable();
            }
            $table->string('status');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    private function orderAttributes(string $id, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'user_id' => (string) Str::uuid(),
            'credit_package_id' => null,
            'stripe_payment_intent_id' => 'pi_'.Str::lower(Str::random(12)),
            'amount_cents' => 799,
            'currency' => 'USD',
            'status' => 'pending',
            'paid_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }
}
