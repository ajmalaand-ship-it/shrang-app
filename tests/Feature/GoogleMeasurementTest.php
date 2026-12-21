<?php

namespace Tests\Feature;

use App\Models\CreditPackage;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\GoogleMeasurement;
use App\Services\LanguageService;
use App\Services\TurnstileVerifier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\Support\CoreSmokeServer;
use Tests\TestCase;

final class GoogleMeasurementTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
        config([
            'analytics.google_measurement' => true,
            'services.stripe.key' => 'pk_test_measurement_fixture',
            'services.stripe.secret' => 'sk_test_measurement_fixture',
            'services.stripe.webhook_secret' => 'whsec_measurement_fixture',
        ]);
        $this->useIsolatedMediaDisks();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
    }

    public function test_region_defaults_and_admin_exclusion(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '81.2.69.160'])
            ->get('/')->assertOk()->assertSee('GTM-MR3CRWQ5')->assertSee(\Illuminate\Support\Js::from(['default' => 'denied', 'choice' => null, 'prompt' => true])->toHtml(), false)
            ->assertDontSee('https://www.googletagmanager.com/ns.html', false)
            ->assertSee('id="measurement-consent"', false);
        $this->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted')->get('/')
            ->assertOk()->assertSee('https://www.googletagmanager.com/ns.html', false);
        $this->unencryptedCookies = [];
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get('/')
            ->assertOk()->assertSee('https://www.googletagmanager.com/ns.html', false);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee('GTM-MR3CRWQ5')->assertDontSee('measurement-consent');
    }

    public function test_meta_pixel_uses_only_the_shared_consent_and_conversion_batch(): void
    {
        config(['analytics.meta_pixel_id' => '']);
        $this->get('/')->assertOk()->assertDontSee('fbevents.js')->assertDontSee('fbq(');
        config(['analytics.meta_pixel_id' => '123456789']);
        $html = $this->get('/')->assertOk()->assertSee('fbevents.js')->assertSee('123456789')->getContent();
        $this->get('/privacy')->assertOk()->assertSee('We use the Meta Pixel to measure how well our ads work.');
        $this->actingAs(User::factory()->create(['is_active' => true]))->get('/create')->assertOk()->assertSee('fbevents.js');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))
            ->get('/admin')->assertOk()->assertDontSee('fbevents.js')->assertDontSee('123456789');

        preg_match('~<script>\s*(\(function \(w, d, consent, events, config\).*?)</script>~s', $html, $match);
        $process = new \Symfony\Component\Process\Process(['node', base_path('tests/Frontend/MetaPixel.test.cjs')]);
        $process->setInput($match[1])->run();
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
    }

    public function test_signup_first_touch_and_signed_test_payment_are_claimed_once(): void
    {
        $this->mock(TurnstileVerifier::class)->shouldReceive('passes')->andReturnTrue();
        app(LanguageService::class)->setInterfaceEnabled('ar', true);
        $package = CreditPackage::create(['name' => 'Measurement fixture', 'credits' => 10, 'price_cents' => 525, 'currency' => 'USD', 'is_active' => true]);
        if (getenv('SHRANG_MEASUREMENT_BROWSER') === '1') {
            $this->runMeasurementBrowser($package);
            return;
        }

        $landing = $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get('/ar?utm_source=first-ad&utm_campaign=launch')->assertOk();
        $campaign = $landing->getCookie(GoogleMeasurement::CAMPAIGN_COOKIE);
        $this->assertNotNull($campaign);
        $this->withCookie(GoogleMeasurement::CAMPAIGN_COOKIE, $campaign->getValue());
        $this->post('/register?utm_source=second-ad', [
            'name' => 'Measurement Listener', 'email' => 'measurement@example.test',
            'password' => 'fixture-password', 'password_confirmation' => 'fixture-password',
        ])->assertRedirect();
        $user = User::where('email', 'measurement@example.test')->sole();
        $this->assertSame(['utm_source' => 'first-ad', 'utm_campaign' => 'launch'], $user->first_campaign);
        $this->get('/create')->assertOk()->assertSee('\u0022event\u0022:\u0022sign_up\u0022', false)->assertDontSee('\u0022event\u0022:\u0022purchase\u0022', false);
        $this->get('/create')->assertOk()->assertDontSee('\u0022event\u0022:\u0022sign_up\u0022', false);

        $order = PaymentOrder::create(['user_id' => $user->id, 'credit_package_id' => $package->id,
            'status' => 'pending', 'stripe_payment_intent_id' => 'pi_test_measurement', 'amount_cents' => 525,
            'currency' => 'USD', 'purchased_credits' => 10]);
        $this->get('/create')->assertOk()->assertDontSee('\u0022event\u0022:\u0022purchase\u0022', false);
        $payload = json_encode(['id' => 'evt_measurement_test', 'type' => 'payment_intent.succeeded', 'livemode' => false,
            'data' => ['object' => ['id' => $order->stripe_payment_intent_id]]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', "$timestamp.$payload", config('services.stripe.webhook_secret'));
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)
                ->assertOk();
        }
        $this->assertSame('paid', $order->fresh()->status);
        $this->get('/create')->assertOk()->assertSee('\u0022event\u0022:\u0022purchase\u0022', false)->assertSee('5.25', false)
            ->assertSee($order->id, false)->assertSee('USD', false);
        $this->get('/create')->assertOk()->assertDontSee('\u0022event\u0022:\u0022purchase\u0022', false)->assertDontSee($order->id, false);
        Http::assertNothingSent();
    }

    private function runMeasurementBrowser(CreditPackage $package): void
    {
        $member = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['email' => 'measurement-admin@example.test', 'password' => 'fixture-password', 'role' => 'admin', 'is_active' => true]);
        $server = new CoreSmokeServer($this->app, $member, $admin);
        $server->installFakes();
        $this->beforeApplicationDestroyed(fn () => $server->restoreTransport());
        Route::get('/__measurement/order', function () use ($package) {
            $user = User::where('email', 'measurement-browser@example.test')->sole();
            $order = PaymentOrder::where('user_id', $user->id)->where('credit_package_id', $package->id)->sole();
            return response()->json(['id' => $order->id, 'reference' => $order->stripe_payment_intent_id]);
        });
        $this->assertSame(0, $server->run('tests/Frontend/GoogleMeasurement.test.py'));
        $this->assertSame(['utm_source' => 'first-ad'], User::where('email', 'measurement-browser@example.test')->sole()->first_campaign);
        Http::assertNothingSent();
    }
}
