<?php

namespace Tests\Feature\Auth;

use App\Mail\WelcomeMail;
use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\User;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Services\EmailVerificationPolicy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationRestorationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['turnstile.secret_key' => 'synthetic-turnstile-secret']);
        Http::preventStrayRequests();
        Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
            'success' => true, 'hostname' => 'shrang.com', 'action' => 'register',
        ])]);

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('preferred_language')->default('en');
            $table->string('locale')->nullable();
            $table->integer('credit_balance')->default(0);
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_30_100000_add_signup_bonus_protection.php'))->up();
        (require database_path('migrations/2026_11_30_110000_track_google_password_setup.php'))->up();
        Schema::create('admin_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('cast')->default('string');
            $table->string('group')->default('general');
            $table->string('label');
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->uuid('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title');
            $table->text('lyrics_input')->nullable();
            $table->string('language')->default('en');
            $table->string('script_direction')->default('ltr');
            $table->string('status')->default('draft');
            $table->string('visibility')->default('private');
            $table->json('ai_metadata')->nullable();
            $table->string('cover_image_key')->nullable();
            $table->string('slug')->nullable();
            $table->boolean('allow_download')->default(true);
            $table->boolean('lyrics_public')->default(true);
            $table->timestamps();
        });
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id');
            $table->uuid('user_id');
            $table->string('type');
            $table->boolean('is_primary')->default(false);
            $table->string('lifecycle_status')->default('ready');
            $table->timestamps();
        });
        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('parent_generation_job_id')->nullable();
            $table->timestamp('audio_saved_at')->nullable();
            $table->unsignedInteger('cover_sequence')->nullable();
            $table->string('progress_stage')->nullable();
            $table->text('retry_request')->nullable();
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('clip_id')->nullable();
            $table->string('job_class');
            $table->string('status')->default('pending');
            $table->integer('credits_reserved')->default(0);
            $table->integer('credits_charged')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('generation_job_id')->unique();
            $table->integer('amount');
            $table->string('status');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('type');
            $table->integer('amount');
            $table->string('reason')->nullable();
            $table->uuid('reference_id')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->uuid('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        (require base_path('database/migrations/2026_09_05_120000_create_social_identities_table.php'))->up();
    }

    public function test_homepage_song_choice_survives_signup_and_email_verification(): void
    {
        $this->setVerificationSettings(master: true);
        Mail::fake();
        Notification::fake();
        $this->get('/register?lang=ar')->assertOk();
        $this->post(route('register.store'), $this->registrationData())->assertRedirect(route('verification.notice'));
        $this->get($this->verificationUrl(User::firstOrFail()))
            ->assertRedirect(route('create', ['lang' => 'ar']))->assertSessionMissing('url.intended');
    }

    public function test_homepage_bed_choice_survives_signup_and_ignores_untrusted_choices(): void
    {
        Mail::fake();
        Notification::fake();
        $this->get('/register?lang[]=ar&mode=invalid')->assertRedirect('/register?mode=invalid')->assertStatus(301)->assertSessionMissing('url.intended');
        $this->get('/register?mode=invalid')->assertOk()->assertSessionMissing('url.intended');
        $this->get('/register?mode=bed')->assertOk();
        $this->post(route('register.store'), $this->registrationData())
            ->assertRedirect(route('create', ['mode' => 'bed']))->assertSessionMissing('url.intended');
    }

    public function test_master_off_preserves_registration_welcome_credits_and_access(): void
    {
        Mail::fake();
        Notification::fake();

        $response = $this->post(route('register.store'), $this->registrationData());

        $response->assertRedirect(route('create'));
        $user = User::where('email', 'verify-test@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, $user->credit_balance);
        $this->assertAuthenticatedAs($user);
        Mail::assertNotSent(WelcomeMail::class);
        Notification::assertNothingSent();
        $this->get(route('create'))->assertOk();
    }

    public function test_registration_sends_only_confirmation_then_one_welcome_on_verification(): void
    {
        $this->setVerificationSettings(master: true);
        Mail::fake();
        Notification::fake();

        $response = $this->post(route('register.store'), $this->registrationData());

        $user = User::where('email', 'verify-test@example.com')->firstOrFail();
        $response->assertRedirect(route('verification.notice'));
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, $user->credit_balance);
        Mail::assertNotSent(WelcomeMail::class);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('<title>Verify Email — Shrang</title>', false)
            ->assertSee('Verify your email')->assertSee('Send again')->assertSee('Change email address')->assertSee('Log out');
        $url = $this->verificationUrl($user);
        $this->get($url)->assertRedirect();
        $this->get($url)->assertRedirect();
        Mail::assertSent(WelcomeMail::class, 1);
        Mail::assertSent(WelcomeMail::class, fn ($mail) => $mail->user->hasVerifiedEmail());
    }

    public function test_valid_guest_signed_link_verifies_once_redirects_to_login_and_never_authenticates(): void
    {
        $this->setVerificationSettings(master: true);
        $user = $this->userFactory()->unverified()->create();
        $url = $this->verificationUrl($user);

        $this->assertGuest();
        $this->get($url)
            ->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Email verified successfully. You can now log in.');
        $this->assertGuest();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $verifiedAt = $user->fresh()->email_verified_at->toISOString();

        $this->get($url)
            ->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Email already verified. You can log in.');
        $this->assertGuest();
        $this->assertSame($verifiedAt, $user->fresh()->email_verified_at->toISOString());
    }

    public function test_authenticated_signed_link_shows_dashboard_success_once(): void
    {
        $user = $this->userFactory()->unverified()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);

        $response = $this->get($this->verificationUrl($user));
        $this->assertAuthenticatedAs($user);

        $response
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', 'Email verified successfully. Your account is now verified.');
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Email verified successfully.')
            ->assertSeeText('Your account is now verified.');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeText('Email verified successfully.')
            ->assertDontSeeText('Your account is now verified.');
    }

    public function test_invalid_expired_and_wrong_account_links_are_refused(): void
    {
        $this->setVerificationSettings(master: true);
        $user = $this->userFactory()->unverified()->create();
        $other = $this->userFactory()->unverified()->create();

        $invalid = $this->verificationUrl($user).'broken';
        $this->get($invalid)
            ->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertSessionMissing('success');
        $this->assertNull($user->fresh()->email_verified_at);

        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ]);
        $this->get($expired)
            ->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertSessionMissing('success');
        $this->assertNull($user->fresh()->email_verified_at);

        $wrongHash = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($other->getEmailForVerification()),
        ]);
        $this->get($wrongHash)
            ->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertSessionMissing('success');
        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_all_three_transactional_emails_use_shrang_presentation_and_preserve_links_and_send_directly(): void
    {
        $user = $this->userFactory()->unverified()->create(['name' => 'Mail Test']);

        $welcome = new WelcomeMail($user, 20);
        $welcomeContent = $welcome->content();
        $this->assertSame('emails.welcome', $welcomeContent->view);
        $welcomeHtml = view($welcomeContent->view, $welcomeContent->with)->render();
        $this->assertNotInstanceOf(ShouldQueue::class, $welcome);
        $this->assertStringContainsString('Hi Mail Test, welcome to Shrang.', $welcomeHtml);
        $this->assertStringContainsString('20 free credits', $welcomeHtml);
        $this->assertStringContainsString('/create', $welcomeHtml);

        $verification = new VerifyEmail;
        $verificationMail = $verification->toMail($user);
        $verificationHtml = view($verificationMail->viewName, $verificationMail->templateData)->render();
        $this->assertNotInstanceOf(ShouldQueue::class, $verification);
        $this->assertCount(1, $verificationMail->to);
        $this->assertTrue($verificationMail->hasTo($user->email));
        $this->assertStringContainsString(__('confirmation.message'), $verificationHtml);
        $this->assertStringContainsString('Confirm my email', $verificationHtml);
        $this->assertStringContainsString('/email/verify/'.$user->id, $verificationHtml);
        $this->assertStringContainsString('signature=', $verificationHtml);

        $reset = new ResetPassword('safe-test-token');
        $resetMail = $reset->toMail($user);
        $resetHtml = view($resetMail->viewName, $resetMail->templateData)->render();
        $this->assertNotInstanceOf(ShouldQueue::class, $reset);
        $this->assertStringContainsString('Reset your password', $resetHtml);
        $this->assertStringContainsString('Choose a new password', $resetHtml);
        $this->assertStringContainsString('/reset-password/safe-test-token', $resetHtml);
        $this->assertStringContainsString('60 minutes', $resetHtml);

        $this->assertFileExists(public_path('favicons/shrang-mark-flat.png'));

        foreach ([$welcomeHtml, $verificationHtml, $resetHtml] as $html) {
            $this->assertStringContainsString(rtrim(config('app.url'), '/').'/favicons/shrang-mark-flat.png', $html);
            $this->assertStringNotContainsString('shrang-mark-flat-2x.png', $html);
            if ($html === $verificationHtml) {
                $this->assertStringNotContainsString('The Shrang team', $html);
                $this->assertStringContainsString(__('confirmation.ignore'), $html);
                $this->assertSame(2, substr_count($html, 'href='));
            } else {
                $this->assertStringContainsString('The Shrang team', $html);
                $this->assertStringContainsString('shrang.com', $html);
            }
            $this->assertStringNotContainsString('Laravel', $html);
        }
    }

    public function test_existing_password_reset_endpoint_uses_shrang_notification_without_changing_security_flow(): void
    {
        Notification::fake();
        $user = $this->userFactory()->create();
        $token = null;

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('success');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$token): bool {
            $token = $notification->token;
            $mail = $notification->toMail($user);
            $html = view($mail->viewName, $mail->templateData)->render();

            return str_contains($html, 'Choose a new password')
                && str_contains($html, '/reset-password/')
                && ! str_contains($html, 'Laravel');
        });
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);

        $this->post(route('password.update'), [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect(route('login'))->assertSessionHas('success');
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_resend_has_no_daily_mail_quota_and_skips_verified_accounts(): void
    {
        $this->setVerificationSettings(master: true);
        Notification::fake();
        $user = $this->userFactory()->unverified()->create();
        $this->actingAs($user);

        foreach (range(1, 6) as $_) {
            $this->post(route('verification.send'))->assertRedirect()->assertSessionHas('success');
        }
        Notification::assertSentToTimes($user, VerifyEmail::class, 6);
        // The route still protects against abusive HTTP traffic.
        $this->post(route('verification.send'))->assertStatus(429);
        $this->travel(61)->seconds();
        $this->post(route('verification.send'))->assertSessionHas('success');
        Notification::assertSentToTimes($user, VerifyEmail::class, 7);

        $verified = $this->userFactory()->create();
        $this->actingAs($verified)->post(route('verification.send'))
            ->assertRedirect(route('create'))->assertSessionHas('info');
        Notification::assertNotSentTo($verified, VerifyEmail::class);
    }

    public function test_master_and_restriction_toggles_control_access_without_affecting_verified_users(): void
    {
        $unverified = $this->userFactory()->unverified()->create();
        $verified = $this->userFactory()->create();

        $this->actingAs($unverified)->get(route('create'))->assertOk();

        $this->setVerificationSettings(master: true, restrict: true);
        $this->actingAs($unverified)->get(route('create'))->assertRedirect(route('verification.notice'));
        $this->actingAs($verified)->get(route('create'))->assertOk();

        $this->setVerificationSettings(master: true, restrict: false);
        $this->actingAs($unverified)->get(route('create'))->assertOk();
    }

    public function test_existing_unverified_login_transition_setting_is_enforced_without_disabling_account(): void
    {
        $old = $this->userFactory()->unverified()->create([
            'password' => 'password',
            'created_at' => now()->subDay(),
        ]);
        $this->setVerificationSettings(master: true, existingLogin: false, activatedAt: now());

        $this->post(route('login.store'), ['email' => $old->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertTrue($old->fresh()->is_active);

        $this->setVerificationSettings(master: true, existingLogin: true, activatedAt: now());
        $this->post(route('login.store'), ['email' => $old->email, 'password' => 'password'])
            ->assertRedirect(route('create'));
        $this->get(route('create'))->assertRedirect(route('verification.notice'));
    }

    public function test_all_provider_cost_routes_are_blocked_before_jobs_credits_or_dispatch(): void
    {
        $this->setVerificationSettings(master: true, restrict: false, generation: true);
        Bus::fake();
        Http::fake();
        $user = $this->userFactory()->unverified()->create(['credit_balance' => 100]);
        $clip = Clip::create([
            'user_id' => $user->id,
            'title' => 'Protected clip',
            'lyrics_input' => 'lyrics',
            'language' => 'en',
            'status' => 'ready',
            'visibility' => 'private',
        ]);
        $this->actingAs($user);

        foreach ([
            ['post', route('create.song')],
            ['post', route('create.bed')],
            ['post', route('studio.cover', $clip)],
            ['post', route('studio.reel', $clip)],
            ['post', route('studio.audio.regenerate', $clip)],
        ] as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('verification.notice'));
        }

        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertSame(100, $user->fresh()->credit_balance);
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_generation_toggle_off_preserves_controller_validation_path(): void
    {
        $this->setVerificationSettings(master: true, restrict: false, generation: false);
        $user = $this->userFactory()->unverified()->create(['credit_balance' => 100]);

        $this->actingAs($user)->post(route('create.song'))
            ->assertSessionHasErrors(['lyrics', 'language']); // Step 7 removed the legal checkbox from the accepted Create contract.
    }

    public function test_admin_can_save_only_the_four_owner_controls_and_activation_boundary(): void
    {
        $admin = $this->userFactory()->create(['role' => 'admin']);
        $payload = [
            EmailVerificationPolicy::MASTER => '1',
            EmailVerificationPolicy::RESTRICT => '1',
            EmailVerificationPolicy::GENERATION => '1',
            EmailVerificationPolicy::EXISTING_LOGIN => '1',
        ];

        $this->actingAs($admin)->post(route('admin.settings.email-verification.update'), $payload)
            ->assertRedirect(route('admin.settings.index'));

        foreach (array_keys($payload) as $key) {
            $this->assertDatabaseHas('admin_settings', ['key' => $key, 'value' => '1', 'cast' => 'bool']);
        }
        $this->assertDatabaseHas('admin_settings', ['key' => EmailVerificationPolicy::ACTIVATED_AT]);
        $this->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Email Verification')->assertSee('Restrict Unverified Users')
            ->assertSee('Require Verification for AI Generation')
            ->assertSee('Allow Existing Unverified Users to Sign In for Verification');

        $this->post(route('admin.settings.email-verification.update'), [
            ...$payload,
            EmailVerificationPolicy::MASTER => 'sometimes',
        ])->assertSessionHasErrors(EmailVerificationPolicy::MASTER);

        $this->post(route('admin.settings.update'), [
            'key' => EmailVerificationPolicy::MASTER,
            'value' => '0',
        ])->assertSessionHasErrors('key');
        $this->assertDatabaseHas('admin_settings', ['key' => EmailVerificationPolicy::MASTER, 'value' => '1']);
    }

    private function setVerificationSettings(
        bool $master,
        bool $restrict = true,
        bool $generation = true,
        bool $existingLogin = true,
        mixed $activatedAt = null,
    ): void {
        $values = [
            EmailVerificationPolicy::MASTER => $master,
            EmailVerificationPolicy::RESTRICT => $restrict,
            EmailVerificationPolicy::GENERATION => $generation,
            EmailVerificationPolicy::EXISTING_LOGIN => $existingLogin,
        ];
        foreach ($values as $key => $value) {
            AdminSetting::updateOrCreate(['key' => $key], [
                'value' => $value ? '1' : '0', 'cast' => 'bool', 'group' => 'verification',
                'label' => $key, 'is_public' => false,
            ]);
            cache()->forget("admin_setting:{$key}");
        }
        if ($activatedAt) {
            AdminSetting::updateOrCreate(['key' => EmailVerificationPolicy::ACTIVATED_AT], [
                'value' => $activatedAt->toIso8601String(), 'cast' => 'string', 'group' => 'verification',
                'label' => 'activation', 'is_public' => false,
            ]);
            cache()->forget('admin_setting:'.EmailVerificationPolicy::ACTIVATED_AT);
        }
    }

    private function userFactory()
    {
        return User::factory()->state([
            'is_active' => true,
            'role' => 'user',
            'credit_balance' => 0,
            'preferred_language' => 'en',
        ]);
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);
    }

    private function registrationData(): array
    {
        return [
            'name' => 'Verification Test',
            'cf-turnstile-response' => 'synthetic-token',
            'email' => 'verify-test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'language' => 'en',
        ];
    }
}
