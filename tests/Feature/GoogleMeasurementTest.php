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
        config(['analytics.meta_pixel_id' => '123456789']);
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
        $this->assertSignupOnce($user, 'fa');

        $order = PaymentOrder::create(['user_id' => $user->id, 'credit_package_id' => $package->id,
            'status' => 'pending', 'stripe_payment_intent_id' => 'pi_test_measurement', 'amount_cents' => 525,
            'currency' => 'USD', 'purchased_credits' => 10]);
        $this->get('/create')->assertOk()->assertDontSee('\u0022event\u0022:\u0022purchase\u0022', false);
        $payload = json_encode(['id' => 'evt_measurement_test', 'type' => 'payment_intent.succeeded', 'livemode' => false,
            'data' => ['object' => ['id' => $order->stripe_payment_intent_id, 'amount_received' => 501, 'currency' => 'usd']]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', "$timestamp.$payload", config('services.stripe.webhook_secret'));
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)
                ->assertOk();
        }
        $this->assertSame('paid', $order->fresh()->status);
        $this->get('/create')->assertOk()->assertSee('purchase_pending')->assertDontSee($order->id, false);
        $this->get('/create')->assertOk()->assertDontSee($order->id, false);
        // A verified received total can differ from the catalog price.
        $openai = ['channel' => 'openai'];
        $expected = [['amount' => 501, 'currency' => 'USD', 'transaction_id' => $order->id]];
        $this->postJson('/account/order-events', $openai)->assertOk()->assertJsonPath('events', $expected);
        $this->postJson('/account/order-events', $openai)->assertOk()->assertJsonPath('events', []);
        $this->travel(31)->seconds();
        $retry = $this->postJson('/account/order-events', $openai)->assertJsonPath('events', $expected);
        $this->postJson('/account/order-events', $openai + ['ack' => $retry->json('batch')])->assertOk();
        $this->travel(31)->seconds();
        $this->postJson('/account/order-events', $openai)->assertJsonPath('events', []);
        $claim = $this->postJson('/account/order-events', ['channel' => 'google'])->assertOk();
        $claim->assertJsonPath('events', [['value' => 5.25, 'currency' => 'USD', 'transaction_id' => $order->id]]);
        $this->postJson('/account/order-events', ['channel' => 'google', 'ack' => $claim->json('batch')])->assertOk();
        $this->postJson('/account/order-events', ['channel' => 'google'])->assertJsonPath('events', []);
        $this->get('/create')->assertOk()->assertDontSee($order->id, false);
        Http::assertNothingSent();
    }

    public function test_late_apple_pay_webhook_survives_polling_and_dispatches_once_per_tag(): void
    {
        config(['analytics.meta_pixel_id' => '123456789']);
        $buyer = User::factory()->create(['is_active' => true, 'song_language' => 'en']);
        $this->actingAs($buyer)->withCredentials()->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted');
        $order = $this->pendingOrder($buyer);
        $return = route('credits', ['success' => 1, 'order' => $order->id]);
        $this->get($return)->assertOk()->assertSee('data-checkout-status="pending"', false);
        $this->postJson('/account/order-events', ['channel' => 'meta'])->assertJsonPath('events', []);

        $action = app(\App\Actions\TopUpCreditsAction::class);
        $action->execute($order->stripe_payment_intent_id, fromStripeWebhook: true);
        $action->execute($order->stripe_payment_intent_id, fromStripeWebhook: true);
        $this->get($return, ['Sec-Fetch-Dest' => 'empty'])->assertOk()->assertSee('data-checkout-status="confirmed"', false);
        $this->get('/create')->assertOk()->assertDontSee($order->id, false);
        $this->assertTrue((bool) $order->fresh()->google_purchase_pending);
        $this->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'denied')
            ->postJson('/account/order-events', ['channel' => 'meta'])->assertForbidden();
        $this->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted');
        $this->actingAs(User::factory()->create(['is_active' => true, 'song_language' => 'en']))->postJson('/account/order-events', ['channel' => 'meta'])
            ->assertOk()->assertJsonPath('events', []);
        $this->actingAs($buyer);
        foreach (['meta', 'google'] as $channel) {
            $payload = compact('channel');
            $claim = $this->postJson('/account/order-events', $payload)->assertOk();
            $claim->assertJsonPath('events', [['value' => 5.25, 'currency' => 'USD', 'transaction_id' => $order->id]]);
            $this->postJson('/account/order-events', $payload)->assertJsonPath('events', []);
            $this->postJson('/account/order-events', $payload + ['ack' => $claim->json('batch')])->assertOk();
            $this->travel(31)->seconds();
            $this->get($return)->assertOk();
            $this->postJson('/account/order-events', $payload)->assertJsonPath('events', []);
        }
        $this->assertFalse((bool) $order->fresh()->google_purchase_pending);
        $this->assertSame(['payment_method' => 'apple_pay'], $order->fresh()->stripe_response);
        Http::assertNothingSent();
    }

    public function test_old_unpaid_and_refunded_orders_never_dispatch_and_lost_claims_recover(): void
    {
        $buyer = User::factory()->create(['is_active' => true, 'song_language' => 'en']);
        $this->actingAs($buyer)->withCredentials()->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted');
        $old = $this->pendingOrder($buyer);
        $old->forceFill(['status' => 'paid', 'paid_at' => now()->subDay(), 'google_purchase_pending' => true])->save();
        $this->pendingOrder($buyer);
        $payload = ['channel' => 'google'];
        foreach ([['status' => 'refunded'], ['refund_status' => 'refunded'], ['refunded_at' => now()], ['refund_amount_cents' => 1]] as $change) {
            $order = $this->pendingOrder($buyer);
            app(\App\Actions\TopUpCreditsAction::class)->execute($order->stripe_payment_intent_id, fromStripeWebhook: true);
            $order->refresh()->update($change);
        }
        $this->postJson('/account/order-events', $payload)->assertOk()->assertJsonPath('events', []);
        $good = $this->pendingOrder($buyer);
        app(\App\Actions\TopUpCreditsAction::class)->execute($good->stripe_payment_intent_id, fromStripeWebhook: true);
        $first = $this->postJson('/account/order-events', $payload)->assertJsonPath('events.0.transaction_id', $good->id);
        $this->travel(31)->seconds();
        $second = $this->postJson('/account/order-events', $payload)->assertJsonPath('events.0.transaction_id', $good->id);
        $this->postJson('/account/order-events', $payload + ['ack' => $first->json('batch')]);
        $this->assertTrue((bool) $good->fresh()->google_purchase_pending);
        $this->postJson('/account/order-events', $payload + ['ack' => $second->json('batch')]);
        $this->assertFalse((bool) $good->fresh()->google_purchase_pending);
        Http::assertNothingSent();
    }

    public function test_openai_requires_consent_and_positive_verified_payment_for_this_buyer(): void
    {
        config(['analytics.meta_pixel_id' => '']);
        $buyer = User::factory()->create(['is_active' => true, 'credit_balance' => 100]);
        $this->actingAs($buyer)->withCredentials()->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted');
        $channel = ['channel' => 'openai'];
        $this->pendingOrder($buyer)->update(['status' => 'failed']);
        $this->pendingOrder($buyer);
        $action = app(\App\Actions\TopUpCreditsAction::class);
        foreach ([[], ['amount' => 0, 'currency' => 'usd'], ['amount' => 525, 'currency' => 'eur']] as $received) {
            $action->execute($this->pendingOrder($buyer)->stripe_payment_intent_id, fromStripeWebhook: true, received: $received);
        }
        $paid = ['amount' => 525, 'currency' => 'usd'];
        $refunded = $this->pendingOrder($buyer);
        $action->execute($refunded->stripe_payment_intent_id, fromStripeWebhook: true, received: $paid);
        $refunded->refresh()->update(['refund_amount_cents' => 1]);
        $this->postJson('/account/order-events', $channel)->assertOk()->assertJsonPath('events', []);
        $order = $this->pendingOrder($buyer);
        $action->execute($order->stripe_payment_intent_id, fromStripeWebhook: true, received: $paid);
        $this->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'denied')
            ->postJson('/account/order-events', $channel)->assertForbidden();
        $this->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted');
        $this->actingAs(User::factory()->create(['is_active' => true]))->postJson('/account/order-events', $channel)
            ->assertOk()->assertJsonPath('events', []);
        $this->actingAs($buyer);
        $claim = $this->postJson('/account/order-events', $channel)->assertOk()->assertJsonCount(1, 'events');
        $this->postJson('/account/order-events', $channel + ['ack' => $claim->json('batch')])->assertOk();
        $action->execute($order->stripe_payment_intent_id, fromStripeWebhook: true, received: $paid);
        $this->postJson('/account/order-events', $channel)->assertJsonPath('events', []);
        Http::assertNothingSent();
    }

    private function pendingOrder(User $buyer): PaymentOrder
    {
        return PaymentOrder::create([
            'user_id' => $buyer->id, 'status' => 'pending', 'amount_cents' => 525,
            'currency' => 'USD', 'purchased_credits' => 10, 'stripe_response' => ['payment_method' => 'apple_pay'],
            'stripe_payment_intent_id' => 'pi_test_'.\Illuminate\Support\Str::uuid(),
        ]);
    }

    public function test_email_signup_with_verification_claims_once_before_the_language_screen(): void
    {
        config(['analytics.meta_pixel_id' => '123456789', 'analytics.signup_conversion' => 'signup-fixture']);
        $this->mock(TurnstileVerifier::class)->shouldReceive('passes')->andReturnTrue();
        \App\Models\AdminSetting::create(['key' => \App\Services\EmailVerificationPolicy::MASTER, 'value' => '1', 'cast' => 'bool', 'label' => 'Verification']);
        app(LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted');
        $this->post('/ps/register', [
            'name' => 'Listener', 'email' => 'listener@example.test',
            'password' => 'fixture-password', 'password_confirmation' => 'fixture-password',
        ])->assertRedirect('/email/verify');
        $user = User::where('email', 'listener@example.test')->sole();
        $pages = [$this->get('/email/verify')->assertOk()];
        $this->get('/email/verify', ['X-Confirmation-Status' => '1'])
            ->assertNoContent()->assertHeader('X-Correct-Address', '0');
        $this->post(route('verification.send'))->assertSessionHas('confirmation_sent', true);
        $resend = $this->get('/email/verify')->assertOk()->assertSee(__('confirmation.sent'));

        $this->get('/create')->assertRedirect('/email/verify');
        $link = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ]);
        $this->get($link)->assertRedirect('/dashboard');
        $this->actingAs($user->refresh())->get('/dashboard')->assertRedirect('/song-language');
        $pages[] = $this->get('/song-language')->assertOk()->assertSee('value="ps" dir="auto" selected', false);
        $pages[] = $this->get('/song-language')->assertOk();
        $this->post('/song-language', ['song_language' => 'en'])->assertRedirect('/dashboard');
        $this->assertSame('en', $user->refresh()->preferred_language);
        $pages[] = $this->get('/dashboard')->assertOk();
        $this->assertRenderedSignupEvents($pages);
        $this->assertRenderedSignupEvents([$pages[0], $resend, $pages[1], $pages[2]]);
    }

    public function test_google_signup_conversions_and_first_song_language(): void
    {
        $this->withUnencryptedCookie(GoogleMeasurement::CONSENT_COOKIE, 'granted');
        $google = (new \Laravel\Socialite\Two\User)->setRaw(['email_verified' => true])->map([
            'id' => 'fixture-subject', 'name' => 'Listener', 'email' => 'fixture@example.test',
        ]);
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver->user')->andReturn($google);
        $this->get('/auth/google/callback')->assertRedirect('/create');
        $this->assertSignupOnce(User::where('email', 'fixture@example.test')->sole(), 'fa-ir');
    }

    private function assertSignupOnce(User $user, string $locale): void
    {
        config(['analytics.meta_pixel_id' => '123456789', 'analytics.signup_conversion' => 'signup-fixture']);
        app(LanguageService::class)->setInterfaceEnabled($locale, true);
        $this->actingAs($user)->get('/create')->assertRedirect('/song-language');
        $this->assertTrue((bool) $user->fresh()->google_signup_pending);
        $pages = [$this->get('/song-language')->assertOk(), $this->get('/song-language')->assertOk()];
        $pages[0]->assertDontSee('\u0022event\u0022:\u0022purchase\u0022', false);
        $song = LanguageService::interfaceProfile($locale)['song_default'];
        $this->post('/song-language', ['song_language' => $song])->assertRedirect('/create')->assertCookie('locale', $locale);
        $this->assertSame($locale, $user->refresh()->preferred_language);
        $this->assertSame($song, $user->song_language);
        $pages[] = $this->get('/create')->assertOk();
        $pages[] = $this->get('/create')->assertOk();
        $this->assertRenderedSignupEvents($pages);
    }

    private function assertRenderedSignupEvents(array $pages): void
    {
        $scripts = [];
        foreach ($pages as $page) {
            $this->assertSame(1, preg_match('~<script>\s*(\(function \(w, d, consent, events, config\).*?)</script>~s', $page->getContent(), $match));
            $scripts[] = $match[1];
        }
        $process = new \Symfony\Component\Process\Process(['node', base_path('tests/Frontend/MetaPixel.test.cjs'), 'signup']);
        $process->setInput(json_encode($scripts, JSON_THROW_ON_ERROR))->run();
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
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
