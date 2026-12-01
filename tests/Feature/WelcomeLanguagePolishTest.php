<?php

namespace Tests\Feature;

use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\LanguageService;
use App\Services\SignupBonusService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class WelcomeLanguagePolishTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        config(['app.key' => str_repeat('W', 32), 'view.compiled' => '/tmp/shrang-welcome-polish-views', 'analytics.posthog_token' => null, 'logging.default' => 'null']);
        if (! is_dir('/tmp/shrang-welcome-polish-views')) mkdir('/tmp/shrang-welcome-polish-views', 0700);
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') (require $path)->up();
        }
        Http::preventStrayRequests();
        Cache::flush();
        $this->freezeTime();
    }

    private function pending(string $email = 'synthetic-fresh@example.test'): User
    {
        $user = User::factory()->unverified()->create(['email' => $email, 'is_active' => true, 'credit_balance' => 0]);
        $user->forceFill(['signup_bonus_status' => 'pending', 'signup_bonus_ip_hash' => app(SignupBonusService::class)->ipHash('192.0.2.1')])->save();
        return $user;
    }

    public function test_eligible_mail_uses_current_bonus_setting_even_after_mail_was_queued(): void
    {
        $mail = new WelcomeMail($this->pending(), 0);
        $this->assertStringContainsString('Verify your email to get your 20 free credits.', $mail->render());
        app(AdminSettingsService::class)->setPricing('free_tier_bonus', 37, null, 'system');
        $this->assertStringContainsString('Verify your email to get your 37 free credits.', $mail->render());
        $this->assertStringNotContainsString('20 free credits', $mail->render());
        $this->assertDatabaseCount('signup_bonus_decisions', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_pending_normalized_reused_inbox_mail_says_nothing_about_free_credits(): void
    {
        $bonus = app(SignupBonusService::class);
        DB::table('signup_bonus_inboxes')->insert(['email_hash' => $bonus->emailHash('synthetic.test@gmail.com')]);
        $user = $this->pending('Synthetic.Test+1@googlemail.com');
        $mail = new WelcomeMail($user, 0);
        $this->assertStringNotContainsString('free credits', $mail->render());
        $this->assertStringContainsString('Your account is ready.', $mail->render());
        $user->markEmailAsVerified();
        $this->assertSame('blocked_email', $bonus->grant($user));
        $this->assertSame(0, $user->fresh()->credit_balance);
        $this->assertStringNotContainsString('free credits', $mail->render());
        $this->assertSame('Free credits were already given to this email inbox. You can still use Shrang and buy credits anytime.', $bonus->message('blocked_email'));
    }

    public function test_mail_checks_eligibility_again_at_render_time_and_ip_limit_or_disabled_offer_never_promises(): void
    {
        $user = $this->pending();
        $mail = new WelcomeMail($user, 0);
        DB::table('signup_bonus_inboxes')->insert(['email_hash' => app(SignupBonusService::class)->emailHash($user->email)]);
        $this->assertStringNotContainsString('free credits', $mail->render());
        DB::table('signup_bonus_inboxes')->delete();
        for ($i = 0; $i < 3; $i++) DB::table('signup_bonus_decisions')->insert(['ip_hash' => $user->signup_bonus_ip_hash, 'outcome' => 'granted', 'created_at' => now()]);
        $this->assertStringNotContainsString('free credits', $mail->render());
        $this->travel(24)->hours();
        $this->assertStringContainsString('Verify your email', $mail->render());
        app(AdminSettingsService::class)->setPricing('free_tier_bonus', 0, null, 'system');
        $this->assertStringNotContainsString('free credits', $mail->render());
        $this->assertSame(0, $user->fresh()->credit_balance);
    }

    public function test_already_verified_or_handled_mail_does_not_request_verification_and_old_receipts_stay_recorded(): void
    {
        $user = $this->pending(); $mail = new WelcomeMail($user, 0);
        $user->markEmailAsVerified();
        $this->assertStringNotContainsString('Verify your email', $mail->render());
        $user->forceFill(['email_verified_at' => null, 'signup_bonus_status' => 'legacy'])->save();
        $this->assertStringNotContainsString('free credits', $mail->render());
        $this->assertStringContainsString('28 free credits', (new WelcomeMail($user, 28))->render());
    }

    public function test_email_and_create_use_same_thirteen_languages_and_only_native_name_has_auto_direction(): void
    {
        $languages = app(LanguageService::class)->generationLanguages();
        $this->assertCount(13, $languages);
        $this->assertArrayNotHasKey('fa', $languages);
        $html = (new WelcomeMail($this->pending(), 0))->render();
        $this->assertStringContainsString('Shrang supports ', $html);
        foreach ($languages as $names) $this->assertStringContainsString($names['english'], $html);
        $user = User::factory()->create(['is_active' => true, 'credit_balance' => 100, 'role' => 'admin']);
        $response = $this->actingAs($user)->get(route('create'))->assertOk();
        $dom = new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath = new \DOMXPath($dom);
        $rows = $xpath->query('//label[contains(@class,"create-v2__language-row")]');
        $this->assertSame(13, $rows->length);
        foreach ($rows as $row) {
            $this->assertSame('ltr', $row->getAttribute('dir'));
            $spans = $row->getElementsByTagName('span');
            $this->assertSame('auto', $spans->item(0)->getAttribute('dir'));
            $this->assertSame('', $spans->item(1)->getAttribute('dir'));
            $this->assertSame('create-v2__check', $spans->item(2)->getAttribute('class'));
        }
        if ($file = getenv('SHRANG_LANGUAGE_LAYOUT_HTML')) {
            file_put_contents($file, $response->getContent()); chmod($file, 0600);
        }
    }
}
