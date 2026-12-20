<?php

namespace Tests\Feature;

use App\Models\AdminSetting;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\SignupBonusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class SignupBonusProtectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('B', 32)), 'logging.default' => 'null', 'view.compiled' => '/tmp/signup-bonus-test-views']);
        if (! is_dir('/tmp/signup-bonus-test-views')) {
            mkdir('/tmp/signup-bonus-test-views', 0700);
        }
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
        foreach (SignupBonusService::LIMITS as $key => $value) {
            AdminSetting::create(['key' => $key, 'value' => (string) $value, 'cast' => 'int', 'label' => $key, 'group' => 'auth']);
        }
        Http::preventStrayRequests();
        Notification::fake();
        Mail::fake();
        $this->freezeTime();
    }

    private function bonus(): SignupBonusService
    {
        return app(SignupBonusService::class);
    }

    private function pending(string $email, string $ip = '192.0.2.1', bool $verified = true): User
    {
        $user = User::factory()->create(['email' => $email, 'is_active' => true, 'credit_balance' => 0,
            'email_verified_at' => $verified ? now() : null])->forceFill([
                'signup_bonus_status' => 'pending', 'signup_bonus_ip_hash' => $this->bonus()->ipHash($ip),
            ]);
        $user->save();

        return $user;
    }

    public function test_pending_account_keeps_its_pre_rollout_offer(): void
    {
        $user = User::factory()->unverified()->create(['credit_balance' => 0, 'is_active' => true]);
        $user->forceFill(['created_at' => now()->subDay(), 'signup_bonus_status' => 'pending',
            'signup_bonus_ip_hash' => $this->bonus()->ipHash('192.0.2.2')])->save();
        $user->markEmailAsVerified();
        $this->assertSame('granted', $this->bonus()->grant($user));
        $this->assertSame(20, $user->fresh()->credit_balance);
    }

    public function test_bonus_waits_for_verification_and_is_idempotent_with_one_ledger_entry(): void
    {
        $user = $this->pending('first@example.test', verified: false);
        $this->assertSame('pending', $this->bonus()->grant($user));
        $this->assertSame(0, $user->fresh()->credit_balance);
        $this->assertSame('Your first full song is free. Verify your email to get your 10 free credits.', $this->bonus()->message('pending'));
        $user->markEmailAsVerified();
        $this->assertSame('granted', $this->bonus()->grant($user));
        $this->assertSame('granted', $this->bonus()->grant($user));
        $this->assertSame(10, $user->fresh()->credit_balance);
        $this->assertDatabaseCount('credit_transactions', 1);
        $this->assertDatabaseCount('signup_bonus_decisions', 1);
    }

    public function test_gmail_aliases_and_case_share_one_retained_hash_after_account_deletion(): void
    {
        $first = $this->pending('First.Last+offer@googlemail.com');
        $this->assertSame('granted', $this->bonus()->grant($first));
        $first->delete();
        $again = $this->pending('FIRSTLAST@gmail.com', '192.0.2.2');
        $this->assertSame('blocked_email', $this->bonus()->grant($again));
        $this->assertSame(0, $again->fresh()->credit_balance);
        $this->assertStringContainsString('still use Shrang', $this->bonus()->message('blocked_email'));
        $stored = DB::table('signup_bonus_inboxes')->sole();
        $this->assertSame($this->bonus()->emailHash('firstlast@gmail.com'), $stored->email_hash);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $stored->email_hash);
        $this->assertSame(['email_hash'], array_keys((array) $stored));
        $this->assertSame($this->bonus()->emailHash('Name@Example.test'), $this->bonus()->emailHash('name@example.test'));
        $this->assertNotSame($this->bonus()->emailHash('first.last+tag@example.test'), $this->bonus()->emailHash('firstlast@example.test'));
    }

    public function test_ip_limit_is_rolling_counts_only_grants_and_cannot_be_reset_by_deletion(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $user = $this->pending("user$i@example.test");
            $this->assertSame('granted', $this->bonus()->grant($user));
            $user->delete();
        }
        $blocked = $this->pending('four@example.test');
        $this->assertSame('blocked_ip', $this->bonus()->grant($blocked));
        $this->assertSame(0, $blocked->fresh()->credit_balance);
        $this->assertSame(1, $this->bonus()->blockedCount());
        $this->assertSame('granted', $this->bonus()->grant($this->pending('other@example.test', '192.0.2.2')));
        $this->travel(24)->hours();
        $this->assertSame('granted', $this->bonus()->grant($this->pending('tomorrow@example.test')));
        $this->assertSame(0, $this->bonus()->blockedCount());
    }

    public function test_admin_limit_change_and_missing_ip_fail_closed_for_bonus_only(): void
    {
        app(AdminSettingsService::class)->set('signup_bonus_ip_limit', 1);
        $this->assertSame('granted', $this->bonus()->grant($this->pending('one@example.test')));
        $this->assertSame('blocked_ip', $this->bonus()->grant($this->pending('two@example.test')));
        $missing = $this->pending('missing@example.test')->forceFill(['signup_bonus_ip_hash' => null]);
        $missing->save();
        $this->assertSame('blocked_ip', $this->bonus()->grant($missing));
        $this->assertTrue($missing->fresh()->is_active);
    }

    public function test_legacy_balances_remain_unchanged_and_inboxes_are_seeded(): void
    {
        Schema::drop('signup_bonus_inboxes');
        Schema::drop('signup_bonus_decisions');
        Schema::drop('signup_bonus_state');
        Schema::table('users', fn ($table) => $table->dropColumn(['signup_bonus_status', 'signup_bonus_ip_hash']));
        $legacy = User::factory()->unverified()->create(['email' => 'Old.Email+tag@gmail.com', 'credit_balance' => 28]);
        (require database_path('migrations/2026_11_30_100000_add_signup_bonus_protection.php'))->up();
        $legacy->refresh()->markEmailAsVerified();
        $this->assertSame('legacy', $this->bonus()->grant($legacy));
        $this->assertSame(28, $legacy->fresh()->credit_balance);
        $this->assertSame('blocked_email', $this->bonus()->grant($this->pending('oldemail@googlemail.com')));
    }

    public function test_signed_verification_grants_once_and_replay_does_not_reaward(): void
    {
        $user = $this->pending('verify@example.test', verified: false);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($url)->assertRedirect();
        $this->assertSame(10, $user->fresh()->credit_balance);
        $this->get($url)->assertRedirect();
        $this->assertDatabaseCount('signup_bonus_decisions', 1);
    }

    public function test_alert_uses_strict_floor_then_seven_day_average_including_zero_days(): void
    {
        app(AdminSettingsService::class)->set('signup_bonus_alert_floor', 2);
        $this->bonus()->grant($this->pending('a@example.test'));
        $this->bonus()->grant($this->pending('b@example.test'));
        $this->assertNull($this->bonus()->alert());
        $this->bonus()->grant($this->pending('c@example.test'));
        $this->assertNotNull($this->bonus()->alert());
        DB::table('signup_bonus_state')->update(['started_at' => now()->subDays(7)]);
        // 28 older grants / 7 = 4; threshold 12, today's three must not inflate baseline.
        for ($i = 0; $i < 28; $i++) {
            DB::table('signup_bonus_decisions')->insert(['outcome' => 'granted', 'created_at' => now()->subDays(2)]);
        }
        $this->assertNull($this->bonus()->alert());
        for ($i = 0; $i < 10; $i++) {
            DB::table('signup_bonus_decisions')->insert(['outcome' => 'granted', 'created_at' => now()]);
        }
        $this->assertStringContainsString('threshold is 12', $this->bonus()->alert());
    }

    public function test_four_real_registrations_work_but_only_three_verified_inboxes_get_bonus_despite_spoofed_headers(): void
    {
        foreach (['email_verification_enabled', 'email_verification_restrict_unverified', 'email_verification_require_generation'] as $key) {
            \App\Models\AdminSetting::updateOrCreate(['key' => $key], ['value' => '1', 'cast' => 'bool', 'label' => $key]);
            app(AdminSettingsService::class)->flush($key);
        }
        $this->mock(\App\Services\TurnstileVerifier::class)->shouldReceive('passes')->times(4)->andReturn(true);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99']);
        for ($i = 0; $i < 4; $i++) {
            $this->withHeaders(['CF-Connecting-IP' => '198.51.100.'.($i + 1), 'X-Forwarded-For' => '198.51.100.'.($i + 1)])
                ->post(route('register.store'), ['name' => 'Synthetic Signup', 'email' => "real$i@example.test", 'password' => 'synthetic-password', 'password_confirmation' => 'synthetic-password', 'cf-turnstile-response' => 'synthetic'])
                ->assertRedirect(route('verification.notice'));
            $user = User::where('email', "real$i@example.test")->firstOrFail();
            $this->assertSame(0, $user->credit_balance);
            $this->get(route('create'))->assertRedirect(route('verification.notice'));
            $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
            $this->assertSame($i < 3 ? 10 : 0, $user->fresh()->credit_balance);
            if ($i === 3) $this->assertSame('blocked_ip', $user->fresh()->signup_bonus_status);
            \Illuminate\Support\Facades\Auth::logout();
        }
        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('credit_transactions', 3);
    }

    public function test_ledger_failure_rolls_back_claim_balance_and_decision(): void
    {
        $user = $this->pending('rollback@example.test');
        Schema::drop('credit_transactions');
        try {
            $this->bonus()->grant($user);
            $this->fail('A missing ledger must reject the entire grant.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertSame('pending', $user->fresh()->signup_bonus_status);
            $this->assertSame(0, $user->fresh()->credit_balance);
            $this->assertDatabaseCount('signup_bonus_inboxes', 0);
            $this->assertDatabaseCount('signup_bonus_decisions', 0);
        }
    }

    public function test_admin_can_edit_limits_with_audit_and_dashboard_counts_blocked_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.settings.update'), ['key' => 'signup_bonus_ip_limit', 'value' => 0])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'signup_bonus.setting.updated']);
        $this->assertSame('blocked_ip', $this->bonus()->grant($this->pending('blocked@example.test')));
        $this->get(route('admin.dashboard', ['section' => 'activity']))->assertOk()->assertSee('Bonus blocked')->assertViewHas('stats', fn ($stats) => $stats['bonus_blocked'] === 1);
        $this->post(route('admin.settings.update'), ['key' => 'signup_bonus_alert_floor', 'value' => -1])->assertSessionHasErrors('value');
    }
}
