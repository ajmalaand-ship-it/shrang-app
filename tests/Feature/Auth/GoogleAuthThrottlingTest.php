<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Mockery;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GoogleAuthThrottlingTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private int $exchanges = 0;

    private string $email = 'synthetic-google@example.test';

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

        Socialite::shouldReceive('driver')->with('google')->andReturnUsing(function () {
            // Real Socialite redirect/user/state logic; only network boundaries are mocked.
            $provider = Mockery::mock(GoogleProvider::class, [
                request(), 'synthetic-client', 'synthetic-secret', route('auth.google.callback'),
            ])->makePartial()->shouldAllowMockingProtectedMethods();
            $provider->shouldReceive('getAccessTokenResponse')->andReturnUsing(function () {
                $this->exchanges++;

                return ['access_token' => 'synthetic-test-token'];
            });
            $provider->shouldReceive('getUserByToken')->andReturnUsing(fn () => [
                'sub' => 'synthetic-id', 'email_verified' => true, 'email' => $this->email, 'name' => 'Synthetic User',
            ]);
            // Socialite uses Guzzle directly, so independently deny any unmocked HTTP path.
            $provider->shouldReceive('getHttpClient')->never();

            return $provider;
        });
    }

    public function test_redirect_allows_ten_requests_then_blocks_without_replacing_state_and_recovers(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->beginLogin();
        }
        $state = session('state');
        $this->get(route('auth.google'))->assertStatus(429)->assertHeader('Retry-After', '60');
        $this->assertSame($state, session('state'));
        $this->assertSame(0, $this->exchanges);
        $this->travel(61)->seconds();
        $this->beginLogin();
    }

    public function test_callback_limit_is_generic_independent_of_account_query_and_session(): void
    {
        $user = $this->user(false);
        for ($i = 0; $i < 10; $i++) {
            $this->get(route('auth.google.callback'))->assertRedirect(route('login'));
        }
        $first = $this->getJson(route('auth.google.callback', ['email' => $user->email]));
        $this->assertSame(429, $first->getStatusCode());
        $first->assertJsonPath('message', 'Too Many Attempts.');
        session()->invalidate();
        $second = $this->getJson(route('auth.google.callback', ['email' => 'absent@example.test', 'state' => 'changed']));
        $second->assertStatus(429)->assertExactJson($first->json());
        $this->assertSame(0, $this->exchanges);
        $this->assertGuest();
        $this->travel(61)->seconds();
        $state = $this->beginLogin();
        $this->finishLogin($state)->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertSame(1, $this->exchanges);
        $this->assertGuest();
    }

    public function test_full_entry_bucket_does_not_block_valid_active_callback_and_state_cannot_be_replayed(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 10; $i++) {
            $state = $this->beginLogin();
        }
        $this->get(route('auth.google'))->assertStatus(429);
        $this->finishLogin($state)->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, $this->exchanges);
        $this->assertNull(session('state'));
        $this->post(route('logout'));
        $this->finishLogin($state)->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertSame(1, $this->exchanges);
        $this->assertGuest();
    }

    public function test_missing_mismatched_and_missing_session_state_fail_before_token_exchange(): void
    {
        $this->user();
        $this->beginLogin();
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->beginLogin();
        $this->finishLogin('mismatched')->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->finishLogin('no-session-state')->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertSame(0, $this->exchanges);
        $this->assertGuest();
    }

    public function test_inactive_account_with_valid_state_remains_rejected(): void
    {
        $user = $this->user(false);
        $this->finishLogin($this->beginLogin())->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame(1, $this->exchanges);
    }

    public function test_callback_exhaustion_preserves_pending_state_and_different_ip_has_separate_budget(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 10; $i++) {
            $this->get(route('auth.google.callback'))->assertRedirect(route('login'));
        }
        $state = $this->beginLogin();
        $this->finishLogin($state)->assertStatus(429);
        $this->assertSame($state, session('state'));
        $this->assertSame(0, $this->exchanges);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.3']);
        $this->finishLogin($state)->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, $this->exchanges);
    }

    private function user(bool $active = true): User
    {
        $user = User::factory()->create(['email' => $this->email, 'is_active' => $active]);
        $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => 'synthetic-id', 'linked_at' => now()]);

        return $user;
    }

    private function beginLogin(): string
    {
        $response = $this->get(route('auth.google'));
        $response->assertRedirect();
        $url = parse_url($response->headers->get('Location'));
        $this->assertSame('accounts.google.com', $url['host']);
        parse_str($url['query'], $query);
        $this->assertNotEmpty($query['state']);
        $this->assertSame(session('state'), $query['state']);

        return $query['state'];
    }

    private function finishLogin(string $state)
    {
        return $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'synthetic-code']));
    }
}
