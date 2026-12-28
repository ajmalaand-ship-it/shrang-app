<?php

namespace Tests\Feature\Auth;

use App\Models\AdminSetting;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Services\EmailVerificationPolicy;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class EmailChangeVerificationTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        Cache::flush();
        $this->rebuildIsolatedMediaSchema();
        (require database_path('migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        Notification::fake();
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        $this->settings();
    }

    public function test_changed_email_resets_verification_sends_only_to_new_address_and_restricts_session(): void
    {
        $user = $this->user();
        $this->actingAs($user)->patch(route('account.profile'), $this->profile())
            ->assertRedirect(route('verification.notice'));
        $this->assertSame('replacement@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        Notification::assertSentTo($user, VerifyEmail::class, function ($notification, $channels, $notifiable) {
            $mail = $notification->toMail($notifiable);
            $this->assertSame(['replacement@example.test'], array_column($mail->to, 'address'));

            return $channels === ['mail'];
        });
        $this->get(route('verification.notice'))->assertOk();
        $this->get(route('account'))->assertRedirect(route('verification.notice'));
        $this->post(route('create.song'), ['visibility' => 'private', ])->assertRedirect(route('verification.notice'));
        $this->post(route('verification.send'))->assertRedirect()->assertSessionHas('success');
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_old_link_rejected_new_link_verifies_and_replay_does_not_verify_twice(): void
    {
        $user = $this->user();
        $oldUrl = $this->verificationUrl($user);
        $this->actingAs($user)->patch(route('account.profile'), $this->profile());
        Event::fake([Verified::class]);
        $this->get($oldUrl)->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertNull($user->fresh()->email_verified_at);
        Event::assertNotDispatched(Verified::class);
        $newUrl = $this->verificationUrl($user->fresh());
        $this->get($newUrl)->assertRedirect(route('dashboard'));
        $stamp = $user->fresh()->email_verified_at;
        $this->assertNotNull($stamp);
        Auth::forgetGuards();
        $this->actingAs($user->fresh())->get(route('account'))->assertOk();
        $this->get($newUrl)->assertRedirect(route('login'));
        $this->assertTrue($stamp->equalTo($user->fresh()->email_verified_at));
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_same_email_and_trimmed_whitespace_preserve_verification_without_notification(): void
    {
        $user = $this->user();
        $stamp = $user->email_verified_at;
        foreach ([$user->email, '  '.$user->email.'  '] as $email) {
            $this->actingAs($user)->patch(route('account.profile'), $this->profile($email))
                ->assertRedirect(route('account'));
            $this->assertTrue($stamp->equalTo($user->fresh()->email_verified_at));
        }
        Notification::assertNothingSent();
    }

    public function test_case_only_stored_change_requires_reverification(): void
    {
        $user = $this->user();
        $this->actingAs($user)->patch(route('account.profile'), $this->profile(strtoupper($user->email)))
            ->assertRedirect(route('verification.notice'));
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_unverified_user_can_change_when_policy_allows_and_generation_gate_still_blocks(): void
    {
        $this->settings(restrict: false);
        $user = $this->user(false);
        $this->actingAs($user)->patch(route('account.profile'), $this->profile())
            ->assertRedirect(route('verification.notice'));
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->post(route('create.song'), ['visibility' => 'private', ])->assertRedirect(route('verification.notice'));
        $this->get($this->verificationUrl($user->fresh()))->assertRedirect(route('dashboard'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        Queue::assertNothingPushed();
    }

    public function test_restricted_unverified_user_keeps_existing_notice_and_resend_access(): void
    {
        $user = $this->user(false);
        $this->actingAs($user)->patch(route('account.profile'), $this->profile())
            ->assertRedirect(route('verification.notice'));
        $this->assertSame('original@example.test', $user->fresh()->email);
        $this->get(route('verification.notice'))->assertOk();
        $this->post(route('verification.send'))->assertRedirect();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_notice_changes_only_the_unverified_address_and_invalidates_old_mail(): void
    {
        $user = $this->user(false);
        $before = $this->verificationUrl($user);
        $next = User::factory()->make()->email;
        $this->actingAs($user)->get(route('verification.notice'))->assertSee($user->email);
        $this->post(route('verification.send'), ['change_address' => 1, 'corrected_email' => $next])
            ->assertSessionHas('success', __('confirmation.sent'));
        self::assertSame($next, $user->fresh()->email);
        self::assertFalse($user->fresh()->hasVerifiedEmail());
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->get($before);
        self::assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resending_to_the_same_address_keeps_the_previous_signed_link_valid(): void
    {
        $user = $this->user(false);
        $before = $this->verificationUrl($user);
        $this->travel(1)->minute();
        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('confirmation_sent', true);
        $this->get(route('verification.notice'))->assertSee(__('confirmation.sent'));
        $this->get($before)->assertRedirect();
        self::assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_unique_collision_preserves_original_address_and_verification(): void
    {
        $user = $this->user();
        User::factory()->create(['email' => 'replacement@example.test', 'is_active' => true]);
        $this->actingAs($user)->patch(route('account.profile'), $this->profile())->assertSessionHasErrors('email');
        $this->assertSame('original@example.test', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_master_off_still_clears_verification_without_sending(): void
    {
        $this->settings(master: false);
        $user = $this->user();
        $this->actingAs($user)->patch(route('account.profile'), $this->profile())->assertRedirect(route('account'));
        $this->assertNull($user->fresh()->email_verified_at);
        $this->get(route('account'))->assertOk();
        Notification::assertNothingSent();
    }

    public function test_notification_dispatch_failure_keeps_new_email_unverified_and_allows_resend(): void
    {
        $user = $this->user();
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Synthetic dispatch failure'));
        $this->actingAs($user)->patch(route('account.profile'), $this->profile())
            ->assertRedirect(route('verification.notice'))->assertSessionHas('error');
        $this->assertSame('replacement@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Notification::fake();
        $this->get(route('verification.notice'))->assertOk();
        $this->post(route('verification.send'))->assertRedirect();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    private function user(bool $verified = true): User
    {
        return User::factory()->create(['email' => 'original@example.test', 'is_active' => true,
            'email_verified_at' => $verified ? now()->subDay() : null]);
    }

    private function profile(string $email = 'replacement@example.test'): array
    {
        return ['name' => 'Synthetic User', 'email' => $email];
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]);
    }

    private function settings(bool $master = true, bool $restrict = true): void
    {
        foreach ([EmailVerificationPolicy::MASTER => $master,
            EmailVerificationPolicy::RESTRICT => $restrict, EmailVerificationPolicy::GENERATION => true] as $key => $value) {
            AdminSetting::updateOrCreate(['key' => $key], ['value' => $value ? '1' : '0', 'cast' => 'bool',
                'group' => 'verification', 'label' => $key, 'is_public' => false]);
            Cache::forget('admin_setting:'.$key);
        }
    }
}
