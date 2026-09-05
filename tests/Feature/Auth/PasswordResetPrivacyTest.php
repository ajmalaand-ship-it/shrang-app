<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class PasswordResetPrivacyTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const MESSAGE = 'If an account exists for that email, you will receive password reset instructions.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        Cache::flush();
        $this->rebuildIsolatedMediaSchema();
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Notification::fake();
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        $this->freezeTime();
    }

    public function test_existing_missing_and_throttled_requests_have_identical_public_responses(): void
    {
        $user = $this->user();
        $first = $this->requestReset($user->email);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $tokenRow = DB::table('password_reset_tokens')->first();
        $firstPage = $this->get(route('password.request'))->assertOk()->getContent();
        $repeat = $this->requestReset($user->email);
        $repeatPage = $this->get(route('password.request'))->assertOk()->getContent();
        $missing = $this->requestReset('missing@example.test');
        $missingPage = $this->get(route('password.request'))->assertOk()->getContent();
        foreach ([$repeat, $missing] as $response) {
            $this->assertSame($first->getStatusCode(), $response->getStatusCode());
            $this->assertSame($first->headers->get('Location'), $response->headers->get('Location'));
            $this->assertSame($first->getContent(), $response->getContent());
        }
        $this->assertSame($firstPage, $repeatPage);
        $this->assertSame($firstPage, $missingPage);
        Notification::assertCount(1);
        $this->assertEquals($tokenRow, DB::table('password_reset_tokens')->first());
        $this->assertDatabaseCount('password_reset_tokens', 1);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_missing_account_gets_no_notification_or_token(): void
    {
        $this->requestReset('missing@example.test');
        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_invalid_email_retains_syntax_validation(): void
    {
        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'invalid'])
            ->assertRedirect(route('password.request'))->assertSessionHasErrors('email')->assertSessionMissing('success');
        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_broker_throttle_expires_without_changing_public_response(): void
    {
        $this->assertSame(60, config('auth.passwords.users.throttle'));
        $user = $this->user();
        $this->requestReset($user->email);
        $this->requestReset($user->email);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $this->travel(61)->seconds();
        $this->requestReset($user->email);
        Notification::assertSentToTimes($user, ResetPassword::class, 2);
        $this->assertDatabaseCount('password_reset_tokens', 1);
    }

    public function test_valid_token_and_url_still_reset_password_and_token_cannot_be_reused(): void
    {
        $user = $this->user();
        $this->requestReset($user->email);
        $token = Notification::sent($user, ResetPassword::class)->first()->token;
        $notification = Notification::sent($user, ResetPassword::class)->first();
        $url = $notification->toMail($user)->templateData['actionUrl'];
        $this->get($url)->assertOk();
        $this->post(route('password.update'), $this->resetData($user, $token))
            ->assertRedirect(route('login'))->assertSessionHas('success');
        $this->assertTrue(Hash::check('replacement-password-123', $user->fresh()->password));
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->post(route('password.update'), $this->resetData($user, $token))->assertSessionHasErrors('email');
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'replacement-password-123'])
            ->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_and_expired_tokens_cannot_change_password(): void
    {
        $user = $this->user();
        $originalHash = $user->password;
        $this->requestReset($user->email);
        $token = Notification::sent($user, ResetPassword::class)->first()->token;
        $this->post(route('password.update'), $this->resetData($user, 'invalid-token'))->assertSessionHasErrors('email');
        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertSame(60, config('auth.passwords.users.expire'));
        $this->travel(61)->minutes();
        $this->post(route('password.update'), $this->resetData($user, $token))->assertSessionHasErrors('email');
        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertGuest();
    }

    public function test_inactive_unverified_account_has_same_response_and_stays_blocked_after_reset(): void
    {
        $user = $this->user(false);
        $this->requestReset($user->email);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $token = Notification::sent($user, ResetPassword::class)->first()->token;
        $this->post(route('password.update'), $this->resetData($user, $token))->assertRedirect(route('login'));
        $this->assertFalse($user->fresh()->is_active);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'replacement-password-123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_delivery_exception_is_account_neutral_and_logs_only_fixed_message(): void
    {
        $user = $this->user();
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Synthetic delivery failure'));
        Log::shouldReceive('warning')->once()->with('Password reset request could not be completed.');
        $this->requestReset($user->email);
        $this->assertGuest();
    }

    private function user(bool $active = true): User
    {
        return User::factory()->create(['email' => 'synthetic@example.test', 'is_active' => $active,
            'email_verified_at' => $active ? now() : null, 'password' => 'original-password']);
    }

    private function requestReset(string $email)
    {
        return $this->from(route('password.request'))->post(route('password.email'), compact('email'))
            ->assertRedirect(route('password.request'))->assertSessionHas('success', self::MESSAGE)
            ->assertSessionHasNoErrors();
    }

    private function resetData(User $user, string $token): array
    {
        return ['email' => $user->email, 'token' => $token, 'password' => 'replacement-password-123',
            'password_confirmation' => 'replacement-password-123'];
    }
}
