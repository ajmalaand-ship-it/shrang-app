<?php

namespace Tests\Feature\Auth;

use App\Mail\WelcomeMail;
use App\Models\AdminSetting;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class TurnstileRegistrationTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const SECRET = 'synthetic-private-turnstile-sentinel';

    private const URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        Cache::flush();
        $this->freezeTime();
        config(['turnstile.site_key' => 'synthetic-public-site', 'turnstile.secret_key' => self::SECRET]);
        foreach (['email_verification_enabled' => 1, 'email_verification_restrict_unverified' => 1,
            'email_verification_require_generation' => 1, 'free_tier_bonus' => 28] as $key => $value) {
            AdminSetting::create(['key' => $key, 'value' => (string) $value, 'cast' => 'int', 'group' => 'auth', 'label' => $key]);
        }
        Mail::fake();
        Notification::fake();
        Http::preventStrayRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
    }

    private function form(): array
    {
        return ['name' => 'Synthetic Signup', 'email' => 'signup@example.test', 'password' => 'password123',
            'password_confirmation' => 'password123', 'cf-turnstile-response' => 'synthetic-response-token'];
    }

    private function valid(): array
    {
        return ['success' => true, 'hostname' => 'shrang.com', 'action' => 'register'];
    }

    private function assertNoAccountEffects(): void
    {
        $this->assertSame(0, User::count());
        $this->assertEquals(0, User::sum('credit_balance'));
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        $this->assertGuest();
    }

    public function test_success_preserves_bonus_verification_mail_and_authentication(): void
    {
        (require database_path('migrations/2026_12_12_033000_add_country_and_languages_to_users.php'))->up();
        (require database_path('migrations/2026_12_12_190000_add_restricted_region_flags_to_users.php'))->up();
        $this->withHeader('Accept-Language', 'en;q=0.2,ps-AF;q=0.9');
        $this->mock(\App\Services\GeoLiteCountry::class)->shouldReceive('forRequest')->andReturn('AF');
        Http::fake([self::URL => Http::response($this->valid())]);
        $this->post('/register', $this->form())->assertRedirect(route('verification.notice'));
        $user = User::sole();
        $this->assertSame('AF', $user->signup_country);
        $this->assertSame(0, (int) $user->signup_restricted_region);
        $this->assertSame('AF', $user->last_country);
        $this->assertSame('en', $user->interface_language);
        $this->assertSame('ps-AF', $user->browser_language);
        $this->assertSame(0, $user->credit_balance);
        $this->assertNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
        Mail::assertQueued(WelcomeMail::class, 1);
        Http::assertSent(fn ($r) => $r->url() === self::URL && $r->method() === 'POST'
            && $r['secret'] === self::SECRET && $r['response'] === 'synthetic-response-token'
            && $r['remoteip'] === '192.0.2.10');
        Http::assertSentCount(1);
    }

    public static function rejectedResponses(): array
    {
        return [
            'invalid' => [['success' => false, 'error-codes' => ['invalid-input-response']], 200],
            'expired or reused' => [['success' => false, 'error-codes' => ['timeout-or-duplicate']], 200],
            'wrong hostname' => [['success' => true, 'hostname' => 'other.example', 'action' => 'register'], 200],
            'wrong action' => [['success' => true, 'hostname' => 'shrang.com', 'action' => 'login'], 200],
            'missing hostname' => [['success' => true, 'action' => 'register'], 200],
            'missing action' => [['success' => true, 'hostname' => 'shrang.com'], 200],
            'nonboolean success' => [['success' => 'true', 'hostname' => 'shrang.com', 'action' => 'register'], 200],
            'malformed' => ['not-json', 200],
            'unavailable' => [['success' => true, 'hostname' => 'shrang.com', 'action' => 'register'], 503],
            'redirect' => [[], 302],
        ];
    }

    #[DataProvider('rejectedResponses')]
    public function test_rejected_responses_have_no_account_email_credit_or_analytics_effects(mixed $body, int $status): void
    {
        Http::fake([self::URL => Http::response($body, $status)]);
        $response = $this->from('/register')->post('/register', $this->form());
        $response->assertRedirect('/register')->assertSessionHasErrors([
            'cf-turnstile-response' => "We couldn't verify this signup. Please try again.",
        ])->assertSessionMissing('_old_input.cf-turnstile-response');
        $this->assertNoAccountEffects();
        Http::assertSentCount(1);
    }

    public static function badTokens(): array
    {
        return ['missing' => [null], 'empty' => [''], 'array' => [['bad']], 'oversized' => [str_repeat('x', 2049)]];
    }

    #[DataProvider('badTokens')]
    public function test_bad_tokens_fail_without_network(mixed $token): void
    {
        $form = $this->form();
        $form['cf-turnstile-response'] = $token;
        Http::fake();
        $this->post('/register', $form)->assertSessionHasErrors('cf-turnstile-response');
        $this->assertNoAccountEffects();
        Http::assertNothingSent();
    }

    public function test_network_failure_never_logs_or_renders_remote_details_or_secret(): void
    {
        Log::spy();
        Http::fake(fn () => throw new ConnectionException(self::SECRET.' private remote detail'));
        $this->from('/register')->post('/register', $this->form())->assertSessionHasErrors('cf-turnstile-response');
        $this->assertNoAccountEffects();
        $errors = session('errors');
        $this->assertStringContainsString('verify this signup', $errors->first());
        $page = $this->withSession(['errors' => $errors])->get('/register')->assertOk();
        $page->assertDontSee(self::SECRET)->assertDontSee('private remote detail');
        foreach (['error', 'warning', 'info', 'debug', 'critical'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
    }

    public function test_missing_configuration_fails_closed(): void
    {
        config(['turnstile.secret_key' => null]);
        Http::fake();
        $this->post('/register', $this->form())->assertSessionHasErrors('cf-turnstile-response');
        $this->assertNoAccountEffects();
        Http::assertNothingSent();
    }

    public function test_minute_limit_precedes_siteverify_and_resists_spoofed_forwarded_headers(): void
    {
        Http::fake([self::URL => Http::response(['success' => false])]);
        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders(['X-Forwarded-For' => '198.51.100.'.($i + 1), 'CF-Connecting-IP' => '198.51.100.'.($i + 1)])
                ->post('/register', $this->form())->assertSessionHasErrors('cf-turnstile-response');
        }
        $this->post('/register', $this->form())->assertStatus(429)->assertHeader('Retry-After', '60');
        Http::assertSentCount(5);
        Http::assertSent(fn ($r) => $r['remoteip'] === '192.0.2.10');
        $this->assertNoAccountEffects();
        $this->travel(61)->seconds();
        $this->post('/register', $this->form())->assertSessionHasErrors('cf-turnstile-response');
        Http::assertSentCount(6);
    }

    public function test_hour_limit_survives_minute_resets_and_other_client_can_register(): void
    {
        Http::fake([self::URL => Http::response($this->valid())]);
        // Missing tokens still count as submissions, without using the network.
        $form = $this->form();
        unset($form['cf-turnstile-response']);
        for ($batch = 0; $batch < 4; $batch++) {
            for ($i = 0; $i < 5; $i++) {
                $this->post('/register', $form)->assertSessionHasErrors('cf-turnstile-response');
            }
            $this->travel(61)->seconds();
        }
        $this->post('/register', $form)->assertStatus(429);
        $this->assertNoAccountEffects();
        Http::assertNothingSent();
        // REMOTE_ADDR is the client address resolved by Apache's trusted Cloudflare module.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->post('/register', $this->form())->assertRedirect(route('verification.notice'));
        $this->assertSame(1, User::count());
        Http::assertSent(fn ($r) => $r['remoteip'] === '192.0.2.11');
    }

    public function test_registration_view_exposes_only_public_key_and_login_has_no_challenge(): void
    {
        $this->get('/register')->assertOk()->assertSee('synthetic-public-site')->assertSee('data-action="register"', false)
            ->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false)
            ->assertSee(route('auth.google'), false)->assertDontSee(self::SECRET);
        $this->get('/login')->assertOk()->assertDontSee('cf-turnstile')->assertSee(route('auth.google'), false);
        $this->assertContains('throttle:registration', app('router')->getRoutes()->getByName('register.store')->gatherMiddleware());
        $this->assertNotContains('throttle:registration', app('router')->getRoutes()->getByName('auth.google')->gatherMiddleware());
    }
}
