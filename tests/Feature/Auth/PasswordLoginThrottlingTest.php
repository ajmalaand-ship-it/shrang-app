<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class PasswordLoginThrottlingTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const FAILURE = 'These credentials do not match our records.';

    private const THROTTLED = 'Too many login attempts. Please try again in 60 seconds.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        Cache::flush();
        Http::preventStrayRequests();
        Queue::fake();
        $this->rebuildIsolatedMediaSchema();
        $this->freezeTime();
    }

    public function test_five_failures_are_generic_then_even_correct_password_is_blocked_until_expiry(): void
    {
        $user = $this->user();
        $this->failFive($user->email);
        $this->attempt($user->email, 'password')->assertSessionHasErrors(['email' => self::THROTTLED]);
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->attempt($user->email, 'password')->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_and_inactive_accounts_receive_the_same_throttle_response(): void
    {
        foreach (['absent@example.test', $this->user(false)->email] as $email) {
            $this->failFive($email);
            $this->attempt($email, 'password')
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors(['email' => self::THROTTLED])
                ->assertSessionMissing('_old_input.password');
            $this->assertGuest();
        }
    }

    public function test_success_resets_counter_and_regenerates_session_preserving_intended_redirect(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 4; $i++) {
            $this->attempt($user->email)->assertSessionHasErrors(['email' => self::FAILURE]);
        }
        $this->withSession(['url.intended' => route('account')]);
        $oldSession = session()->getId();
        $this->attempt($user->email, 'password')->assertRedirect(route('account'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSession, session()->getId());
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->failFive($user->email);
        $this->attempt($user->email)->assertSessionHasErrors(['email' => self::THROTTLED]);
    }

    public function test_key_normalizes_case_and_whitespace_but_separates_accounts_and_ips(): void
    {
        $user = $this->user();
        $this->failFive($user->email);
        $this->attempt('  '.strtoupper($user->email).'  ')->assertSessionHasErrors(['email' => self::THROTTLED]);
        $this->attempt('another@example.test')->assertSessionHasErrors(['email' => self::FAILURE]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        $this->attempt($user->email, 'password')->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->attempt($user->email, 'password')->assertSessionHasErrors(['email' => self::THROTTLED]);
        $this->assertGuest();
    }

    public function test_inactive_correct_password_is_generic_and_stays_rejected_after_throttle_expires(): void
    {
        $user = $this->user(false);
        for ($i = 0; $i < 5; $i++) {
            $this->attempt($user->email, 'password')->assertSessionHasErrors(['email' => self::FAILURE]);
            $this->assertGuest();
        }
        $this->attempt($user->email, 'password')->assertSessionHasErrors(['email' => self::THROTTLED]);
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->attempt($user->email, 'password')->assertSessionHasErrors(['email' => self::FAILURE]);
        $this->assertGuest();
    }

    public function test_logged_in_user_deactivated_in_database_is_logged_out_on_next_web_request(): void
    {
        $user = $this->user();
        $this->attempt($user->email, 'password')->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->withSession(['synthetic_marker' => 'remove-on-invalidation']);
        $oldSession = session()->getId();
        $oldToken = session()->token();
        User::whereKey($user->id)->update(['is_active' => false]);
        // A new HTTP request resolves its user from the persisted session/database.
        Auth::forgetGuards();
        $this->get(route('account'))->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Unable to continue with this account.'])
            ->assertSessionMissing('synthetic_marker');
        $this->assertGuest();
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
    }

    public function test_login_retains_csrf_middleware_and_rejects_missing_token_when_enforced(): void
    {
        app(Kernel::class);
        $route = app('router')->getRoutes()->getByName('login.store');
        $this->assertContains(PreventRequestForgery::class, app('router')->gatherRouteMiddleware($route));
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $user = $this->user();
        $this->attempt($user->email, 'password')->assertStatus(419);
        $this->assertGuest();
    }

    public function test_limiter_exception_does_not_allow_authentication(): void
    {
        $user = $this->user();
        RateLimiter::shouldReceive('tooManyAttempts')->once()
            ->andThrow(new \RuntimeException('Synthetic cache failure'));
        $this->withoutExceptionHandling();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Synthetic cache failure');

        try {
            $this->attempt($user->email, 'password');
        } finally {
            $this->assertGuest();
        }
    }

    private function user(bool $active = true): User
    {
        return User::factory()->create(['is_active' => $active, 'password' => 'password']);
    }

    private function attempt(string $email, string $password = 'wrong-password')
    {
        return $this->from(route('login'))->post(route('login.store'), compact('email', 'password'));
    }

    private function failFive(string $email): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->attempt($email)->assertRedirect(route('login'))
                ->assertSessionHasErrors(['email' => self::FAILURE]);
            $this->assertGuest();
        }
    }
}
