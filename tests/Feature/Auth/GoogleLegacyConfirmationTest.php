<?php

namespace Tests\Feature\Auth;

use App\Models\SocialIdentity;
use App\Models\User;
use App\Notifications\ConfirmGoogleLogin;
use App\Services\GoogleAccountConfirmation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Mockery;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GoogleLegacyConfirmationTest extends TestCase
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

    private function legacy(bool $verified = true): User
    {
        return User::factory()->create(['email' => 'google@example.test', 'is_active' => true,
            'email_verified_at' => $verified ? now()->subDay() : null, 'password' => 'unknown-random-password']);
    }

    private function start(): string
    {
        $this->get(route('auth.google'))->assertRedirect();
        $response = $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'synthetic']));
        $this->assertSame(route('auth.google.confirm'), $response->headers->get('Location'));
        $this->withCookie(config('session.cookie'), session()->getId());

        return $this->code();
    }

    private function code(): string
    {
        $sent = Notification::sent(User::where('email', 'google@example.test')->first(), ConfirmGoogleLogin::class)->last();

        return $sent->toMail(User::where('email', 'google@example.test')->first())->templateData['confirmationCode'];
    }

    private function verify(string $code)
    {
        return $this->from(route('auth.google.confirm'))->post(route('auth.google.confirm.verify'), ['code' => $code]);
    }

    public function test_legacy_start_requires_shrang_email_proof_and_stores_only_hash(): void
    {
        $user = $this->legacy();
        $code = $this->start();
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_identities', 0);
        Notification::assertSentToTimes($user, ConfirmGoogleLogin::class, 1);
        Notification::assertSentTo($user, ConfirmGoogleLogin::class, function ($n) use ($user) {
            $this->assertSame($user->email, $n->toMail($user)->to[0]['address']);
            $this->assertNotInstanceOf(ShouldQueue::class, $n);

            return true;
        });
        $id = session('google_confirmation');
        $state = Cache::get('google-confirm:'.$id);
        $this->assertTrue(Hash::check($code, $state['hash']));
        $this->assertArrayNotHasKey('code', $state);
        $this->assertSame(hash('sha256', $user->email), $state['email']);
        $this->assertNotContains($code, array_values($state));
        $this->assertSame(600, $state['expires_at'] - $state['issued_at']);
        $this->assertSame('subject-A', $state['subject']);
        $this->get(route('auth.google.confirm'))->assertOk()->assertSee('Confirm your Shrang account')->assertDontSee($code);
    }

    public function test_correct_code_links_logs_in_and_verifies_only_current_local_email(): void
    {
        $user = $this->legacy(false);
        $password = $user->password;
        $code = $this->start();
        $this->verify($code)->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('social_identities', 1);
        $this->assertSame($user->id, SocialIdentity::sole()->user_id);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame('google@example.test', $user->fresh()->email);
        $this->assertNull(session('google_confirmation'));
    }

    public function test_existing_verification_is_preserved(): void
    {
        $user = $this->legacy();
        $date = $user->email_verified_at;
        $this->verify($this->start())->assertRedirect(route('create'));
        $this->assertTrue($date->equalTo($user->fresh()->email_verified_at));
    }

    public function test_fifth_wrong_attempt_exhausts_shared_intent(): void
    {
        $this->legacy();
        $code = $this->start();
        $id = session('google_confirmation');
        for ($i = 0; $i < 4; $i++) {
            $this->verify('000000')->assertSessionHasErrors('confirmation');
        }
        $this->verify('000000')->assertRedirect(route('login'));
        $this->assertNull(Cache::get('google-confirm:'.$id));
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_expiry_and_wrong_session_reject(): void
    {
        $this->legacy();
        $code = $this->start();
        $id = session('google_confirmation');
        $state = Cache::get('google-confirm:'.$id);
        $state['session'] = hash('sha256', 'different');
        Cache::put('google-confirm:'.$id, $state, 600);
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $state['session'] = hash('sha256', session()->getId());
        Cache::put('google-confirm:'.$id, $state, 600);
        $this->travel(10)->minutes();
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_success_cannot_replay_restored_session(): void
    {
        $this->legacy();
        $code = $this->start();
        $snapshot = session()->all();
        $this->verify($code)->assertRedirect(route('create'));
        Auth::logout();
        $this->withSession($snapshot);
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 1);
    }

    public function test_resend_cooldown_replaces_code_and_limit_is_three(): void
    {
        $user = $this->legacy();
        $old = $this->start();
        $this->from(route('auth.google.confirm'))->post(route('auth.google.confirm.resend'))->assertSessionHasErrors('confirmation');
        Notification::assertSentToTimes($user, ConfirmGoogleLogin::class, 1);
        for ($i = 0; $i < 3; $i++) {
            $this->travel(61)->seconds();
            $this->from(route('auth.google.confirm'))->post(route('auth.google.confirm.resend'))->assertSessionHas('success');
        }
        Notification::assertSentToTimes($user, ConfirmGoogleLogin::class, 4);
        $this->travel(61)->seconds();
        $this->post(route('auth.google.confirm.resend'))->assertSessionHasErrors('confirmation');
        Notification::assertSentToTimes($user, ConfirmGoogleLogin::class, 4);
        $this->verify($old)->assertSessionHasErrors('confirmation');
        $this->verify($this->code())->assertRedirect(route('create'));
    }

    public function test_email_change_invalidates_confirmation(): void
    {
        $user = $this->legacy(false);
        $code = $this->start();
        $user->forceFill(['email' => 'changed@example.test'])->save();
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 0);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_account_deactivation_and_deletion_reject_confirmation(): void
    {
        $user = $this->legacy();
        $code = $this->start();
        $user->forceFill(['is_active' => false])->save();
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertDatabaseCount('social_identities', 0);
        $this->assertGuest();
    }

    public function test_deleted_account_rejects_confirmation(): void
    {
        $user = $this->legacy();
        $code = $this->start();
        $user->delete();
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_conflicting_subject_owner_fails_closed(): void
    {
        $this->legacy(false);
        $code = $this->start();
        $other = User::factory()->create();
        $other->socialIdentities()->create(['provider' => 'google', 'provider_subject' => 'subject-A', 'linked_at' => now()]);
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame($other->id, SocialIdentity::sole()->user_id);
        $this->assertNull(User::where('email', 'google@example.test')->first()->email_verified_at);
    }

    public function test_conflicting_user_subject_fails_closed(): void
    {
        $user = $this->legacy(false);
        $code = $this->start();
        $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => 'different', 'linked_at' => now()]);
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('different', SocialIdentity::sole()->provider_subject);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_same_subject_same_user_is_idempotent(): void
    {
        $user = $this->legacy();
        $code = $this->start();
        $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => 'subject-A', 'linked_at' => now()]);
        $this->verify($code)->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('social_identities', 1);
    }

    public function test_inactive_collision_sends_no_code_and_google_error_renders_once(): void
    {
        $user = $this->legacy();
        $user->forceFill(['is_active' => false])->save();
        $this->get(route('auth.google'))->assertRedirect();
        $response = $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'synthetic']));
        $response->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $message = session('errors')->first('google');
        $html = view('auth.login', ['errors' => session('errors')])->render();
        $this->assertSame(1, substr_count($html, e($message)));
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_missing_intent_routes_fail_closed(): void
    {
        $this->get(route('auth.google.confirm'))->assertRedirect(route('login'));
        $this->verify('123456')->assertRedirect(route('login'));
        $this->post(route('auth.google.confirm.resend'))->assertRedirect(route('login'));
        Notification::assertNothingSent();
    }

    public function test_mail_failure_invalidates_intent_without_login(): void
    {
        $this->legacy();
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Synthetic delivery failure'));
        $this->get(route('auth.google'))->assertRedirect();
        $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'synthetic']))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull(session('google_confirmation'));
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_shared_lock_denies_concurrent_submission(): void
    {
        $this->legacy();
        $code = $this->start();
        $lock = Cache::lock('google-confirm-lock:'.session('google_confirmation'), 30);
        $this->assertTrue($lock->get());
        try {
            $this->verify($code)->assertRedirect(route('login'));
            $this->assertGuest();
            $this->assertDatabaseCount('social_identities', 0);
        } finally {
            $lock->release();
        }
    }

    public function test_resend_invalidates_when_stored_email_changes(): void
    {
        $user = $this->legacy();
        $this->start();
        $id = session('google_confirmation');
        $user->forceFill(['email' => 'other@example.test'])->save();
        $this->travel(61)->seconds();
        $this->post(route('auth.google.confirm.resend'))->assertRedirect(route('login'));
        $this->assertNull(Cache::get('google-confirm:'.$id));
        $this->assertGuest();
    }

    public function test_resend_keeps_expiry_and_failed_attempt_count(): void
    {
        $this->legacy();
        $this->start();
        $id = session('google_confirmation');
        $expiry = Cache::get('google-confirm:'.$id)['expires_at'];
        $snapshot = session()->all();
        $this->verify('000000')->assertSessionHasErrors('confirmation');
        $this->withSession($snapshot);
        $this->travel(61)->seconds();
        $this->post(route('auth.google.confirm.resend'))->assertSessionHas('success');
        $state = Cache::get('google-confirm:'.$id);
        $this->assertSame(1, $state['attempts']);
        $this->assertSame($expiry, $state['expires_at']);
    }

    public function test_conflicting_user_cannot_start_confirmation(): void
    {
        $user = $this->legacy();
        $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => 'other', 'linked_at' => now()]);
        $this->get(route('auth.google'))->assertRedirect();
        $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'synthetic']))->assertRedirect(route('login'));
        Notification::assertNothingSent();
        $this->assertGuest();
    }

    public function test_notification_branding_contains_no_subject(): void
    {
        $user = $this->legacy();
        $code = $this->start();
        $n = Notification::sent($user, ConfirmGoogleLogin::class)->sole();
        $html = $n->toMail($user)->render();
        $this->assertStringContainsString('Shrang', $html);
        $this->assertStringContainsString($code, $html);
        $this->assertStringContainsString('10 minutes', $html);
        $this->assertStringNotContainsString('subject-A', $html);
        $this->assertStringContainsString('ignore this email', $html);
    }

    public function test_cache_failure_fails_closed(): void
    {
        $this->legacy();
        $code = $this->start();
        Cache::shouldReceive('get')->andThrow(new \RuntimeException('Synthetic cache failure'));
        $this->verify($code)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_current_stored_email_is_notification_destination(): void
    {
        $user = $this->legacy();
        $user->forceFill(['email' => 'Stored@example.test'])->save();
        $this->get(route('login'))->assertOk();
        app(GoogleAccountConfirmation::class)->start(request(), $user, 'subject-X');
        Notification::assertSentTo($user, ConfirmGoogleLogin::class, function ($n) {
            $this->assertSame('Stored@example.test', $n->toMail(new User(['email' => 'Stored@example.test']))->to[0]['address']);

            return true;
        });
    }

    public function test_confirmation_routes_retain_web_csrf_and_guest_boundaries(): void
    {
        foreach (['auth.google.confirm.verify', 'auth.google.confirm.resend'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            $this->assertSame(['POST'], $route->methods());
            $this->assertContains('web', $route->gatherMiddleware());
            $this->assertContains('guest',$route->gatherMiddleware());
        }
        $this->actingAs($this->legacy())->get(route('auth.google.confirm'))->assertRedirect();
        Notification::assertNothingSent();
    }
}
