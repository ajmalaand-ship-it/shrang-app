<?php

namespace Tests\Feature\Auth;

use App\Models\AdminSetting;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Notifications\ConfirmGoogleLogin;
use App\Notifications\VerifyEmail;
use App\Services\EmailVerificationPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GoogleIdentityLinkingTest extends TestCase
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
        (require database_path('migrations/2026_05_24_133637_create_credit_transactions_table.php'))->up();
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

    public function test_new_signup_atomically_creates_identity_and_preserves_local_verification(): void
    {
        (require database_path('migrations/2026_12_12_033000_add_country_and_languages_to_users.php'))->up();
        (require database_path('migrations/2026_12_12_190000_add_restricted_region_flags_to_users.php'))->up();
        $this->withHeader('Accept-Language', 'en;q=0.2,ps-AF;q=0.9');
        $this->mock(\App\Services\GeoLiteCountry::class)->shouldReceive('forRequest')->andReturn('AF');
        $this->verificationEnabled();
        $this->googleLogin()->assertRedirect(route('create'));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_identities', 1);
        $user = User::firstOrFail();
        $this->assertSame('AF', $user->signup_country);
        $this->assertSame(0, (int) $user->signup_restricted_region);
        $this->assertSame('AF', $user->last_country);
        $this->assertSame('en', $user->interface_language);
        $this->assertSame('ps-AF', $user->browser_language);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(10, $user->credit_balance);
        $this->assertSame('granted', $user->signup_bonus_status);
        $this->assertTrue($user->is_active);
        $this->assertSame('user', $user->role);
        $this->assertNotEmpty($user->password);
        $this->assertSame('subject-A', $user->socialIdentities()->sole()->provider_subject);
        $this->assertAuthenticatedAs($user);
        Notification::assertNothingSent();
        $this->get(route('verification.notice'))->assertRedirect(route('create'));
        Mail::assertSent(\App\Mail\WelcomeMail::class, 1);
        Mail::assertSent(\App\Mail\WelcomeMail::class, fn ($mail) => $mail->user->hasVerifiedEmail() && $mail->credits === 10);
    }

    public function test_new_signup_with_master_off_still_trusts_verified_google_evidence(): void
    {
        $this->googleLogin()->assertRedirect(route('create'));
        $this->assertNotNull(User::sole()->email_verified_at);
        Notification::assertNothingSent();
    }

    public static function invalidEvidence(): array
    {
        return [
            'string true' => ['email_verified', 'true'], 'integer' => ['email_verified', 1],
            'array' => ['email_verified', ['true']], 'empty subject' => ['sub', ''],
            'missing subject' => ['sub', null], 'numeric subject' => ['sub', 123],
            'empty email' => ['email', ''], 'invalid email' => ['email', 'invalid'],
        ];
    }

    #[DataProvider('invalidEvidence')]
    public function test_invalid_evidence_creates_nothing(string $field, mixed $value): void
    {
        if ($value === null) {
            unset($this->evidence[$field]);
        } else {
            $this->evidence[$field] = $value;
        }
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('social_identities', 0);
        Notification::assertNothingSent();
    }

    public function test_existing_email_collision_never_logs_in_or_links(): void
    {
        $user = $this->user('google@example.test');
        $password = $user->password;
        $this->googleLogin()->assertRedirect(route('auth.google.confirm'));
        $this->assertNotNull(session('google_confirmation'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_identities', 0);
        $this->assertSame($password, $user->fresh()->password);
        Notification::assertSentToTimes($user, ConfirmGoogleLogin::class, 1);
    }

    public function test_linked_subject_wins_even_when_provider_email_matches_another_local_user(): void
    {
        $linked = $this->user('local@example.test');
        $other = $this->user('google@example.test');
        $this->identity($linked);
        $this->googleLogin()->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($linked);
        $this->assertSame('local@example.test', $linked->fresh()->email);
        $this->assertSame('google@example.test', $other->fresh()->email);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('social_identities', 1);
    }

    public function test_inactive_linked_user_is_not_logged_in_or_reactivated(): void
    {
        $user = $this->user();
        $user->update(['is_active' => false]);
        $this->identity($user);
        $this->googleLogin()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_guest_and_wrong_password_cannot_start_linking(): void
    {
        $this->post(route('account.google.connect'), ['current_password' => 'password'])->assertRedirect(route('login'));
        $this->actingAs($this->user())->post(route('account.google.connect'), ['current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password')->assertSessionMissing('google_link_intent')
            ->assertSessionMissing('_old_input.current_password');
        $this->assertSame(0, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_valid_password_and_state_connect_different_email_without_changing_local_trust(): void
    {
        $user = $this->user('local@example.test');
        $other = $this->user('google@example.test');
        $stamp = $user->email_verified_at;
        $this->actingAs($user);
        $before = session()->getId();
        $state = $this->startLink();
        $this->assertNotSame($before, session()->getId());
        $this->assertArrayNotHasKey('current_password', session('google_link_intent'));
        $this->finishLink($state)->assertRedirect(route('account'))->assertSessionHas('success', 'Google sign-in added.');
        $this->assertSame($user->id, SocialIdentity::sole()->user_id);
        $this->assertSame('local@example.test', $user->fresh()->email);
        $this->assertTrue($stamp->equalTo($user->fresh()->email_verified_at));
        $this->assertSame(0, $other->socialIdentities()->count());
        Notification::assertNothingSent();
    }

    public function test_missing_expired_and_mismatched_intent_fail_before_exchange(): void
    {
        $this->actingAs($this->user());
        $this->finishLink('missing')->assertSessionHasErrors('google');
        $state = $this->startLink();
        $this->travel(301)->seconds();
        $this->finishLink($state)->assertSessionHasErrors('google');
        $state = $this->startLink();
        $this->finishLink('mismatch')->assertSessionHasErrors('google');
        $this->assertSame(0, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_intent_is_bound_to_original_user_and_session(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.test');
        $this->actingAs($user);
        $state = $this->startLink();
        $this->actingAs($other);
        $this->finishLink($state)->assertSessionHasErrors('google');
        $this->actingAs($user);
        $state = $this->startLink();
        session()->regenerate();
        session()->save();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->finishLink($state)->assertSessionHasErrors('google');
        $this->assertSame(0, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_consumed_intent_cannot_be_replayed_even_if_session_snapshot_is_restored(): void
    {
        $this->actingAs($this->user());
        $state = $this->startLink();
        $intent = session('google_link_intent');
        $this->finishLink($state)->assertSessionHas('success');
        $this->withSession(['google_link_intent' => $intent, 'state' => $state]);
        session()->save();
        $this->finishLink($state)->assertSessionHasErrors('google');
        $this->assertSame(1, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 1);
    }

    public function test_socialite_state_is_still_required_in_addition_to_link_intent(): void
    {
        $this->actingAs($this->user());
        $state = $this->startLink();
        session()->put('state', 'different-socialite-state');
        session()->save();
        $this->finishLink($state)->assertSessionHasErrors('google');
        $this->assertSame(0, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_link_rejects_unverified_provider_and_preserves_unverified_local_state_when_allowed(): void
    {
        $user = $this->user();
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user);
        $this->evidence['email_verified'] = false;
        $this->finishLink($this->startLink())->assertSessionHasErrors('google');
        $this->assertDatabaseCount('social_identities', 0);
        $this->evidence['email_verified'] = true;
        $this->finishLink($this->startLink())->assertSessionHas('success');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_restricted_unverified_and_inactive_users_cannot_begin_linking(): void
    {
        $this->verificationEnabled();
        $user = $this->user();
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user)->post(route('account.google.connect'), ['current_password' => 'password'])
            ->assertRedirect(route('verification.notice'));
        $user->update(['is_active' => false]);
        $this->actingAs($user)->post(route('account.google.connect'), ['current_password' => 'password'])
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_same_subject_is_idempotent_but_other_subject_and_other_owner_are_rejected(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.test');
        $this->identity($user);
        $this->actingAs($user);
        $this->finishLink($this->startLink())->assertSessionHas('success');
        $this->evidence['sub'] = 'subject-B';
        $this->finishLink($this->startLink())->assertSessionHasErrors('google');
        $this->evidence['sub'] = 'subject-A';
        $this->actingAs($other);
        $this->finishLink($this->startLink())->assertSessionHasErrors('google');
        $this->assertDatabaseCount('social_identities', 1);
        $this->assertSame($user->id, SocialIdentity::sole()->user_id);
    }

    public function test_account_ui_has_password_proof_connected_status_and_no_unlink_route(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get(route('account'))->assertOk()->assertSee('Add Google sign-in')
            ->assertSee('name="current_password"', false)->assertSee('Sign out, then choose Forgot password');
        $this->identity($user);
        $this->get(route('account'))->assertOk()->assertSee('Google sign-in is connected')->assertDontSee('Add Google sign-in');
        foreach (app('router')->getRoutes() as $route) {
            $this->assertFalse(str_contains($route->uri(), 'unlink') || str_contains($route->uri(), 'disconnect'));
        }
    }

    public function test_link_start_password_attempts_are_bounded(): void
    {
        $this->actingAs($this->user());
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('account.google.connect'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        }
        $this->post(route('account.google.connect'), ['current_password' => 'password'])->assertStatus(429);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_database_constraints_prevent_duplicate_subject_and_second_identity(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.test');
        $this->identity($user);
        foreach ([[$other, 'subject-A'], [$user, 'subject-B']] as [$target, $subject]) {
            try {
                $this->identity($target, $subject);
                $this->fail('Expected database uniqueness rejection.');
            } catch (UniqueConstraintViolationException) {
                $this->assertDatabaseCount('social_identities', 1);
            }
        }
    }

    public function test_identity_failure_rolls_back_entire_new_signup(): void
    {
        SocialIdentity::creating(function () {
            throw new UniqueConstraintViolationException('sqlite', 'synthetic conflict', [], new \RuntimeException('Synthetic race'));
        });
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('social_identities', 0);
        Notification::assertNothingSent();
    }

    public function test_user_email_race_failure_is_generic_and_creates_no_identity(): void
    {
        User::creating(function () {
            throw new UniqueConstraintViolationException('sqlite', 'synthetic conflict', [], new \RuntimeException('Synthetic race'));
        });
        $this->googleLogin()->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_subject_is_case_sensitive_and_user_deletion_cascades(): void
    {
        $first = $this->user();
        $second = $this->user('other@example.test');
        $this->identity($first, 'Subject');
        $this->identity($second, 'subject');
        $this->assertDatabaseCount('social_identities', 2);
        $first->delete();
        $this->assertDatabaseCount('social_identities', 1);
        $this->assertSame($second->id, SocialIdentity::sole()->user_id);
    }

    public function test_additive_migration_down_does_not_remove_users(): void
    {
        $this->user();
        $migration = require base_path('database/migrations/2026_09_05_120000_create_social_identities_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('social_identities'));
        $this->assertDatabaseCount('users', 1);
        $migration->up();
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_cache_failure_denies_link_without_provider_exchange(): void
    {
        $this->actingAs($this->user());
        $state = $this->startLink();
        Cache::shouldReceive('add')->once()->andThrow(new \RuntimeException('Synthetic cache failure'));
        $this->finishLink($state)->assertSessionHasErrors('google');
        $this->assertSame(0, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_link_callback_is_throttled_before_provider_work(): void
    {
        $this->actingAs($this->user());
        for ($i = 0; $i < 10; $i++) {
            $this->finishLink('missing')->assertRedirect(route('account'));
        }
        $this->finishLink('missing')->assertStatus(429);
        $this->assertSame(0, $this->exchanges);
    }

    public function test_local_email_change_preserves_link_but_clears_local_verification(): void
    {
        $user = $this->user();
        $identity = $this->identity($user);
        $this->actingAs($user)->patch(route('account.profile'), ['name' => 'Synthetic', 'email' => 'changed@example.test'])
            ->assertRedirect(route('account'));
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame('subject-A', $identity->fresh()->provider_subject);
        $this->assertSame($user->id, $identity->fresh()->user_id);
    }

    public function test_deactivated_account_cannot_complete_pending_link(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $state = $this->startLink();
        User::whereKey($user->id)->update(['is_active' => false]);
        $this->actingAs($user->fresh());
        $this->finishLink($state)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(0, $this->exchanges);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_linked_login_honors_existing_local_sign_in_verification_policy(): void
    {
        $this->verificationEnabled();
        AdminSetting::create(['key' => EmailVerificationPolicy::EXISTING_LOGIN, 'value' => '0', 'cast' => 'bool',
            'group' => 'verification', 'label' => 'existing login', 'is_public' => false]);
        AdminSetting::create(['key' => EmailVerificationPolicy::ACTIVATED_AT, 'value' => now()->toIso8601String(), 'cast' => 'string',
            'group' => 'verification', 'label' => 'activation', 'is_public' => false]);
        $user = $this->user();
        $user->forceFill(['created_at' => now()->subDay(), 'email_verified_at' => null])->save();
        $this->identity($user);
        $this->googleLogin()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue($user->fresh()->is_active);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    private function user(string $email = 'local@example.test'): User
    {
        return User::factory()->create(['email' => $email, 'is_active' => true, 'password' => 'password']);
    }

    private function identity(User $user, string $subject = 'subject-A'): SocialIdentity
    {
        return $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => $subject, 'linked_at' => now()]);
    }

    private function googleLogin()
    {
        $this->get(route('auth.google'))->assertRedirect();

        return $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'synthetic']));
    }

    private function startLink(): string
    {
        $response = $this->post(route('account.google.connect'), ['current_password' => 'password'])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(route('account.google.callback'), $query['redirect_uri']);
        $this->assertNotEmpty(session('google_link_intent'));
        // Carry the regenerated session cookie like a browser across OAuth redirects.
        $this->withCookie(config('session.cookie'), session()->getId());

        return $query['state'];
    }

    private function finishLink(string $state)
    {
        return $this->get(route('account.google.callback', ['state' => $state, 'code' => 'synthetic']));
    }

    private function verificationEnabled(): void
    {
        foreach ([EmailVerificationPolicy::MASTER, EmailVerificationPolicy::RESTRICT] as $key) {
            AdminSetting::create(['key' => $key, 'value' => '1', 'cast' => 'bool', 'group' => 'verification', 'label' => $key, 'is_public' => false]);
        }
    }
}
