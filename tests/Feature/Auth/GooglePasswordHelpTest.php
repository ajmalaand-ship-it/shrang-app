<?php

namespace Tests\Feature\Auth;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class GooglePasswordHelpTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const HINT = 'This account is linked to Google. Choose Continue with Google, or Forgot password to set a new password.';

    private const GENERIC = 'These credentials do not match our records.';

    private const CARD = 'Set a password so you can also log in with your email (optional)';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $viewPath = sys_get_temp_dir().'/shrang-google-password-views';
        config(['app.key' => str_repeat('P', 32), 'view.compiled' => $viewPath, 'analytics.posthog_token' => null, 'logging.default' => 'null']);
        if (! is_dir($viewPath)) {
            mkdir($viewPath, 0700);
        }
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
        Schema::create('password_reset_tokens', function ($table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        $this->useIsolatedMediaDisks();
        Cache::flush();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        $this->freezeTime();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.40']);
    }

    private function google(?bool $hasPassword = false, bool $active = true): User
    {
        $user = User::factory()->create(['is_active' => $active, 'password' => 'Synthetic-known-password', 'credit_balance' => 100]);
        $user->forceFill(['has_login_password' => $hasPassword])->save();
        $user->socialIdentities()->create(['provider' => 'google', 'provider_subject' => (string) Str::uuid(), 'linked_at' => now()]);

        return $user->refresh();
    }

    private function login(string $email, string $password = 'wrong-password')
    {
        return $this->from(route('login'))->post(route('login.store'), compact('email', 'password'));
    }

    private function song(User $user, string $type = 'song_audio'): Clip
    {
        $clip = Clip::create(['user_id' => $user->id, 'title' => 'Synthetic ready audio', 'lyrics_input' => 'Synthetic words', 'language' => 'en', 'script_direction' => 'ltr', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
        $job = GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => $type === 'song_audio' ? GenerateSongJob::class : GenerateBedMusicJob::class, 'status' => 'done', 'request_metadata' => ['requested_duration' => 60]]);
        $key = 'synthetic/'.$clip->id.'.mp3';
        Storage::disk('media_private')->put($key, 'synthetic-audio');
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'generation_job_id' => $job->id, 'type' => $type, 'storage_disk' => 'media_private', 'storage_key' => $key, 'duration_seconds' => 60, 'is_primary' => true, 'lifecycle_status' => 'ready']);

        return $clip;
    }

    public function test_all_google_linked_failures_use_owner_wording_regardless_of_password_history(): void
    {
        foreach ([false, null, true] as $state) {
            $user = $this->google($state);
            $hash = $user->password;
            $this->login($user->email)->assertSessionHasErrors(['email' => self::HINT])->assertSessionMissing('_old_input.password');
            $this->assertGuest();
            $this->assertSame($hash, $user->fresh()->password);
        }
        $this->get(route('login'))->assertOk()->assertSee('Continue with Google')->assertSee(route('password.request'));
    }

    public function test_normal_wrong_password_unknown_email_and_inactive_google_stay_generic(): void
    {
        $normal = User::factory()->create(['is_active' => true]);
        foreach ([$normal->email, 'absent-synthetic@example.test', $this->google(active: false)->email] as $email) {
            $this->login($email)->assertSessionHasErrors(['email' => self::GENERIC]);
            $this->assertGuest();
        }
    }

    public function test_google_guidance_uses_the_original_five_attempts_then_sixty_second_throttle(): void
    {
        $user = $this->google();
        for ($i = 0; $i < 5; $i++) {
            $this->login($user->email)->assertSessionHasErrors(['email' => self::HINT]);
        }
        $this->login($user->email)->assertSessionHasErrors(['email' => 'Too many login attempts. Please try again in 60 seconds.']);
        $this->travel(61)->seconds();
        $this->login($user->email)->assertSessionHasErrors(['email' => self::HINT]);
    }

    public function test_forgot_password_sets_first_password_and_removes_optional_cards(): void
    {
        $user = $this->google();
        $clip = $this->song($user);
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('success');
        $token = Notification::sent($user, ResetPassword::class)->sole()->token;
        $this->post(route('password.update'), ['email' => $user->email, 'token' => $token, 'password' => 'Synthetic-first-password', 'password_confirmation' => 'Synthetic-first-password'])->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->has_login_password);
        $this->assertTrue(Hash::check('Synthetic-first-password', $user->fresh()->password));
        $this->login($user->email, 'Synthetic-first-password')->assertRedirect(route('create'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('account'))->assertOk()->assertDontSee(self::CARD)->assertSee('name="current_password"', false);
        $this->get(route('studio.show', $clip))->assertOk()->assertDontSee(self::CARD);
    }

    public function test_one_studio_card_only_on_first_ready_song_and_dismissal_survives_reloads(): void
    {
        $user = $this->google();
        $bed = $this->song($user, 'bed_audio');
        $this->travel(1)->seconds();
        $first = $this->song($user);
        $this->travel(1)->seconds();
        $second = $this->song($user);
        $this->actingAs($user)->get(route('studio.show', $bed))->assertOk()->assertDontSee(self::CARD);
        $response = $this->get(route('studio.show', $first))->assertOk()->assertSee(self::CARD)->assertSee(route('account').'#password-settings');
        $this->assertSame(1, substr_count($response->getContent(), 'data-google-password-reminder'));
        if ($export = getenv('SHRANG_PASSWORD_REMINDER_HTML')) {
            file_put_contents($export, $response->getContent());
            chmod($export, 0600);
        }
        $this->get(route('studio.show', $second))->assertOk()->assertDontSee(self::CARD);
        $this->postJson(route('studio.password-reminder.dismiss', $first))->assertOk()->assertJson(['dismissed' => true]);
        $dismissed = $user->fresh()->password_reminder_dismissed_at;
        $this->assertNotNull($dismissed);
        $this->actingAs($user->fresh())->get(route('studio.show', $first))->assertOk()->assertDontSee(self::CARD);
        $this->get(route('studio.show', $second))->assertOk()->assertDontSee(self::CARD);
        $this->get(route('account'))->assertOk()->assertSee(self::CARD);
        $this->travel(1)->minutes();
        $this->post(route('studio.password-reminder.dismiss', $first))->assertRedirect(route('studio.show', $first));
        $this->assertTrue($dismissed->equalTo($user->fresh()->password_reminder_dismissed_at));
        $this->assertSame(100, $user->fresh()->credit_balance);
    }

    public function test_no_card_before_song_ready_and_no_prompt_for_password_or_non_google_accounts(): void
    {
        foreach ([$this->google(true), User::factory()->create(['is_active' => true])] as $user) {
            $this->actingAs($user)->get(route('studio.show', $this->song($user)))->assertOk()->assertDontSee(self::CARD);
            $this->get(route('account'))->assertOk()->assertDontSee(self::CARD);
        }
        $user = $this->google();
        $clip = $this->song($user);
        $clip->update(['status' => 'processing']);
        $this->actingAs($user)->get(route('studio.show', $clip))->assertOk()->assertDontSee(self::CARD);
        $this->get(route('account'))->assertOk()->assertSee(self::CARD);
    }

    public function test_reminder_dismissal_cannot_target_another_user(): void
    {
        $owner = $this->google();
        $other = $this->google();
        $clip = $this->song($owner);
        $this->actingAs($other)->postJson(route('studio.password-reminder.dismiss', $clip))->assertForbidden();
        $this->assertNull($owner->fresh()->password_reminder_dismissed_at);
        $this->assertNull($other->fresh()->password_reminder_dismissed_at);
    }

    public function test_successful_legacy_password_login_records_proven_state_without_changing_password(): void
    {
        $user = $this->google(null);
        $hash = $user->password;
        $this->login($user->email, 'Synthetic-known-password')->assertRedirect(route('create'));
        $this->assertTrue($user->fresh()->has_login_password);
        $this->assertSame($hash, $user->fresh()->password);
        $this->get(route('account'))->assertOk()->assertDontSee(self::CARD);
    }

    public function test_existing_current_password_validation_is_preserved_and_success_records_password_state(): void
    {
        $user = $this->google();
        $this->actingAs($user)->patch(route('account.password'), ['current_password' => 'wrong', 'password' => 'Synthetic-changed-password', 'password_confirmation' => 'Synthetic-changed-password'])->assertSessionHasErrors('current_password');
        $this->assertFalse($user->fresh()->has_login_password);
        $this->patch(route('account.password'), ['current_password' => 'Synthetic-known-password', 'password' => 'Synthetic-changed-password', 'password_confirmation' => 'Synthetic-changed-password'])->assertRedirect(route('account'));
        $this->assertTrue($user->fresh()->has_login_password);
    }
}
