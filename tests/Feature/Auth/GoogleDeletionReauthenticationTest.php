<?php

namespace Tests\Feature\Auth;

use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\GoogleDeletionReauthentication;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Mockery;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GoogleDeletionReauthenticationTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private array $evidence = ['sub' => 'subject-A', 'email' => 'google@example.test', 'email_verified' => true, 'name' => 'Synthetic User'];

    private int $exchanges = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        Cache::flush();
        $this->rebuildIsolatedMediaSchema();
        (require database_path('migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        Http::preventStrayRequests();
        Notification::fake();
        Mail::fake();
        Queue::fake();
        $this->freezeTime();
        Socialite::shouldReceive('driver')->with('google')->andReturnUsing(function () {
            $provider = Mockery::mock(GoogleProvider::class, [
                request(), 'synthetic-client', 'synthetic-secret', route('auth.google.callback'),
            ])->makePartial()->shouldAllowMockingProtectedMethods();
            $provider->shouldReceive('getAccessTokenResponse')->andReturnUsing(function () {
                $this->exchanges++;

                return ['access_token' => 'synthetic-only'];
            });
            $provider->shouldReceive('getUserByToken')->andReturnUsing(fn () => $this->evidence);
            $provider->shouldReceive('getHttpClient')->never();

            return $provider;
        });
    }

    public function test_linked_subject_succeeds_despite_changed_email_without_identity_writes(): void
    {
        $user = $this->user();
        $identity = $this->identity($user);
        $before = $identity->fresh()->getAttributes();
        $this->user('google@example.test');
        $this->actingAs($user);
        $this->finish($this->start())->assertSessionHas('success', 'Google sign-in verified. You can now delete your account.');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($before, $identity->fresh()->getAttributes());
        $this->assertDatabaseCount('social_identities', 1);
        $proof = session(GoogleDeletionReauthentication::KEY);
        $this->assertSame(now()->addMinutes(5)->timestamp, $proof['expires_at']);
        $this->assertSame($identity->id, $proof['identity_id']);
        $this->assertSame(['user_id', 'identity_id', 'session', 'expires_at'], array_keys($proof));
        $this->get('/account')->assertOk()->assertSee('Verify with Google sign-in')->assertSee('Use password instead')
            ->assertDontSee('autocomplete="current-password" required class="sh-input', false);
        $this->assertSame('local@example.test', $user->fresh()->email);
    }

    public function test_different_subject_and_subject_owned_by_another_user_fail(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->identity($this->user('other@example.test'), 'subject-B');
        $this->actingAs($user);
        foreach (['unknown-subject', 'subject-B'] as $subject) {
            $this->evidence['sub'] = $subject;
            $this->finish($this->start())->assertSessionHasErrors('google')->assertSessionMissing(GoogleDeletionReauthentication::KEY);
        }
        $this->assertDatabaseCount('social_identities', 2);
        $this->assertAuthenticatedAs($user);
    }

    public function test_unlinked_guest_and_inactive_users_cannot_start(): void
    {
        $this->post(route('account.google.verify-deletion'))->assertRedirect(route('login'));
        $user = $this->user();
        $this->actingAs($user)->post(route('account.google.verify-deletion'))->assertSessionHasErrors('google');
        $this->identity($user);
        $user->update(['is_active' => false]);
        $this->actingAs($user->fresh())->post(route('account.google.verify-deletion'))->assertRedirect(route('login'));
        $this->assertSame(0, $this->exchanges);
        $this->assertGuest();
    }

    public function test_state_intent_expiry_and_socialite_state_fail_closed(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->actingAs($user);
        $this->finish('missing')->assertSessionHasErrors('google');
        $this->start();
        $this->finish('wrong')->assertSessionHasErrors('google');
        $state = $this->start();
        $this->travel(300)->seconds();
        $this->finish($state)->assertSessionHasErrors('google');
        $state = $this->start();
        session()->put('state', 'wrong');
        session()->save();
        $this->finish($state)->assertSessionHasErrors('google');
        $state = $this->start();
        session()->put('google_link_intent.mode', 'unknown');
        session()->save();
        $this->finish($state)->assertSessionHasErrors('google');
        $this->assertSame(0, $this->exchanges);
        $this->assertNull(session(GoogleDeletionReauthentication::KEY));
    }

    public function test_user_and_session_binding_and_restored_snapshot_replay(): void
    {
        $user = $this->user();
        $this->identity($user);
        $other = $this->user('other@example.test');
        $this->actingAs($user);
        $state = $this->start();
        $this->actingAs($other);
        $this->finish($state)->assertSessionHasErrors('google');
        $this->actingAs($user);
        $state = $this->start();
        session()->regenerate();
        session()->save();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->finish($state)->assertSessionHasErrors('google');
        $state = $this->start();
        $intent = session('google_link_intent');
        $this->finish($state)->assertSessionHas('success');
        $this->withSession(['google_link_intent' => $intent, 'state' => $state]);
        session()->save();
        $this->finish($state)->assertSessionHasErrors('google')->assertSessionMissing(GoogleDeletionReauthentication::KEY);
        $this->assertSame(1, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 1);
    }

    public function test_deactivation_and_identity_removal_between_start_and_callback_fail(): void
    {
        $user = $this->user();
        $identity = $this->identity($user);
        $this->actingAs($user);
        $state = $this->start();
        $identity->delete();
        $this->finish($state)->assertSessionHasErrors('google');
        $this->identity($user);
        $state = $this->start();
        $user->update(['is_active' => false]);
        $this->actingAs($user->fresh());
        $this->finish($state)->assertRedirect(route('login'));
        $this->assertNull(session(GoogleDeletionReauthentication::KEY));
    }

    public function test_recent_proof_expires_and_cannot_authorize_password_change_or_add_link(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->actingAs($user);
        $this->finish($this->start());
        $this->patch('/account/password', ['password' => 'replacement-password', 'password_confirmation' => 'replacement-password'])->assertSessionHasErrors('current_password');
        $this->assertNull(session('auth.password_confirmed_at'));
        $this->travel(300)->seconds();
        $this->delete('/account')->assertSessionHasErrors('password');
        $this->post(route('account.google.connect'))->assertSessionHasErrors('current_password');
        $this->assertNotNull($user->fresh());
    }

    public function test_recent_proof_is_invalid_in_another_session_or_after_identity_removal(): void
    {
        $user = $this->user();
        $identity = $this->identity($user);
        $this->actingAs($user);
        $this->finish($this->start());
        session()->regenerate();
        session()->save();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->delete('/account')->assertSessionHasErrors('password');
        $this->finish($this->start());
        $identity->delete();
        $this->delete('/account')->assertSessionHasErrors('password');
    }

    public function test_valid_google_proof_allows_no_password_and_is_consumed_after_success(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->actingAs($user);
        $this->finish($this->start());
        $this->mock(AccountDeletionService::class)->shouldReceive('delete')->once()->with(Mockery::on(fn ($u) => $u->id === $user->id))->andReturn('complete');
        $this->delete('/account')->assertRedirect('/')->assertSessionMissing(GoogleDeletionReauthentication::KEY);
        $this->assertGuest();
    }

    public function test_link_intent_cannot_supply_deletion_proof_and_new_start_replaces_old_intent(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->actingAs($user);
        $this->post(route('account.google.connect'), ['current_password' => 'password']);
        $this->withCookie(config('session.cookie'), session()->getId());
        $state = session('state');
        $this->finish($state)->assertSessionHas('success', 'Google sign-in added.');
        $this->delete('/account')->assertSessionHasErrors('password');
        $old = $this->start();
        $this->start();
        $this->finish($old)->assertSessionHasErrors('google');
        $this->assertDatabaseCount('social_identities', 1);
    }

    public function test_cache_failure_denies_proof(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->actingAs($user);
        $state = $this->start();
        Cache::shouldReceive('add')->once()->andThrow(new \RuntimeException('Synthetic failure'));
        $this->finish($state)->assertSessionHasErrors('google')->assertSessionMissing(GoogleDeletionReauthentication::KEY);
        $this->assertSame(0, $this->exchanges);
    }

    public function test_deletion_start_is_throttled_and_provider_failure_fails_closed(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->actingAs($user);
        for ($i = 0; $i < 5; $i++) {
            $this->start();
        }
        $this->post(route('account.google.verify-deletion'))->assertStatus(429);
        $this->assertSame(0, $this->exchanges);
    }

    public function test_provider_exception_cannot_authorize_deletion(): void
    {
        $user = $this->user();
        $this->identity($user);
        $this->actingAs($user);
        $state = $this->start();
        Socialite::swap(Mockery::mock()->shouldReceive('driver')->with('google')->andThrow(new \RuntimeException('Synthetic provider failure'))->getMock());
        $this->finish($state)->assertSessionHasErrors('google')->assertSessionMissing(GoogleDeletionReauthentication::KEY);
        $this->assertDatabaseCount('social_identities', 1);
    }

    private function start(): string
    {
        $response = $this->post(route('account.google.verify-deletion'))->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(route('account.google.callback'), $query['redirect_uri']);
        $this->assertSame('select_account', $query['prompt']);
        $this->assertSame('delete', session('google_link_intent.mode'));
        $this->withCookie(config('session.cookie'), session()->getId());

        return $query['state'];
    }

    private function finish(string $state)
    {
        return $this->get(route('account.google.callback', ['state' => $state, 'code' => 'synthetic']));
    }

    private function user(string $email = 'local@example.test'): User
    {
        return User::factory()->create(['email' => $email, 'is_active' => true, 'password' => 'password']);
    }

    private function identity(User $user, string $subject = 'subject-A'): SocialIdentity
    {
        return $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => $subject, 'linked_at' => now()]);
    }
}
