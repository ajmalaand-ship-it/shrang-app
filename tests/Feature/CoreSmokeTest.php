<?php

namespace Tests\Feature;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\CreditPackage;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\Support\CoreSmokeServer;
use Tests\TestCase;

class CoreSmokeTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $compiled = sys_get_temp_dir().'/shrang-core-smoke-views-'.getmypid();
        if (! is_dir($compiled)) {
            mkdir($compiled, 0700, true);
        }
        config(['view.compiled' => $compiled]);
        $this->assertStringStartsWith($compiled.'/', $this->app['blade.compiler']->getCompiledPath(resource_path('views/pages/studio/index.blade.php')));
        config(['analytics.posthog_token' => null, 'logging.default' => 'null', 'mail.default' => 'array',
            'cache.default' => 'array', 'session.driver' => 'array', 'session.domain' => null, 'session.secure' => false,
            'services.stripe.secret' => '', 'services.stripe.key' => '', 'app.debug' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('S', 32))]);
        Http::preventStrayRequests();
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            // SQLite stores enum values as text. This migration only widens MySQL's enum.
            if (basename($path) === '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                continue;
            }
            (require $path)->up();
        }
        $this->useIsolatedMediaDisks();
        Bus::fake([GenerateSongJob::class, GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class]);
        DB::table('admin_settings')->updateOrInsert(['key' => 'reel_vinyl_spin_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Vinyl Spin']);
        DB::table('admin_settings')->updateOrInsert(['key' => 'create_v2_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Create v2']);
    }

    public function test_core_product_feature_routes_and_browser(): void
    {
        $user = User::factory()->create(['email' => 'core-smoke@example.test', 'password' => 'Smoke-password-2026', 'name' => 'Core Smoke', 'is_active' => true, 'credit_balance' => 10000]);
        $admin = User::factory()->create(['email' => 'core-admin@example.test', 'password' => 'Smoke-password-2026', 'is_active' => true, 'role' => 'admin']);
        CreditPackage::query()->create(['name' => 'Smoke package', 'credits' => 100, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true]);
        $server = new CoreSmokeServer($this->app, $user, $admin);
        $server->installFakes();
        $this->beforeApplicationDestroyed(fn () => $server->restoreTransport());
        $this->get(route('login'))->assertOk();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Smoke-password-2026'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        foreach (['create', 'dashboard', 'discover', 'credits', 'account'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->patch(route('account.profile'), ['name' => 'Core Smoke saved', 'email' => $user->email])->assertRedirect();
        $this->assertSame('Core Smoke saved', $user->fresh()->name);
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->actingAs($admin);
        foreach (['admin.dashboard', 'admin.jobs.index', 'admin.clips.index', 'admin.settings.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
        Auth::logout();
        Http::assertNothingSent();
        echo "PASS PHP: login/logout, Create/My Clips/Discover/Credits/Account, profile save, Admin pages\n";
        if (getenv('SHRANG_CORE_SMOKE_BROWSER') !== '1') {
            return;
        }
        \Illuminate\Support\Facades\Route::get('/__smoke/legal/{enabled}', function (string $enabled) {
            $key = \App\Services\LegalSettings::LIVE;
            DB::table('admin_settings')->updateOrInsert(['key' => $key], [
                'value' => $enabled, 'cast' => 'bool', 'label' => 'Smoke legal pages',
            ]);
            app(\App\Services\AdminSettingsService::class)->flush($key);

            return response('OK');
        })->whereIn('enabled', ['0', '1']);
        $result = $server->run();
        file_put_contents((getenv('SHRANG_CORE_SMOKE_LOG') ?: sys_get_temp_dir().'/shrang-core-browser.log').'.jobs.json', GenerationJob::get(['job_class', 'status', 'progress_stage', 'error_message'])->toJson());
        $this->assertSame(0, $result, 'Core browser smoke failed; see itemized PASS/FAIL output.');
        $this->assertSame(17, GenerationJob::where('status', 'done')->count());
        $this->assertSame(12, CreditTransaction::where('type', 'debit')->count());
        $this->assertSame(4, GenerationJob::whereNotNull('parent_generation_job_id')->where('credits_charged', 0)->count());
        $this->assertSame(12, DB::table('credit_reservations')->count());
        $this->assertSame(0,(int)CreditTransaction::where('reason','reel_generation')->sum('amount'));
        $this->assertSame(12,(int)CreditTransaction::where('reason','bed_music_generation')->sum('amount'));
        $this->assertSame(24,(int)CreditTransaction::where('reason','song_generation')->sum('amount'));
        $this->assertSame(12,(int)CreditTransaction::where('reason','cover_generation')->sum('amount'));
        $this->assertSame(48,(int)CreditTransaction::where('type','debit')->sum('amount'));
        $this->assertSame(2, PaymentOrder::where('status', 'pending')->count());
        $this->assertSame(0, CreditTransaction::where('type', 'credit')->count());
        $this->assertSame(0, PaymentOrder::where('status', 'paid')->count());
        Http::assertNothingSent();
        echo "PASS PHP: real worker output/billing paths with fake providers; no paid orders or external HTTP\n";
    }
}
