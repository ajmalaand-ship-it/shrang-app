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
        $viewPath = sys_get_temp_dir().'/shrang-welcome-polish-views';
        config(['app.key' => str_repeat('W', 32), 'view.compiled' => $viewPath, 'logging.default' => 'null']);
        if (! is_dir($viewPath)) mkdir($viewPath, 0700);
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
        $this->assertStringContainsString('Confirm your email to get your 10 free credits.', $mail->render());
        app(AdminSettingsService::class)->setPricing('free_tier_bonus', 37, null, 'system');
        $this->assertStringContainsString('Confirm your email to get your 37 free credits.', $mail->render());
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
        $this->assertStringContainsString('welcome to Shrang.', $mail->render());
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
        $this->assertStringContainsString('Confirm your email', $mail->render());
        app(AdminSettingsService::class)->setPricing('free_tier_bonus', 0, null, 'system');
        $this->assertStringNotContainsString('free credits', $mail->render());
        $this->assertSame(0, $user->fresh()->credit_balance);
    }

    public function test_already_verified_or_handled_mail_does_not_request_verification_and_old_receipts_stay_recorded(): void
    {
        $user = $this->pending(); $mail = new WelcomeMail($user, 0);
        $user->markEmailAsVerified();
        $this->assertStringNotContainsString('Confirm your email', $mail->render());
        $user->forceFill(['email_verified_at' => null, 'signup_bonus_status' => 'legacy'])->save();
        $this->assertStringNotContainsString('free credits', $mail->render());
        $this->assertStringContainsString('28 free credits', (new WelcomeMail($user, 28))->render());
    }

    public function test_create_restores_song_language_chip_and_pashto_lengths(): void
    {
        $user = User::factory()->create(['is_active' => true, 'credit_balance' => 100, 'role' => 'admin']);
        $this->actingAs($user)->withSession(['_old_input' => ['language' => 'ps']])->get(route('create'))
            ->assertOk()
            ->assertSeeText('پښتو')
            ->assertSeeText('These exact words will be sung. Put each line on its own line.')
            ->assertSee(__('create_start.lyrics_example', [], 'ps'))
            ->assertSee('id="create-v2-pashto" data-length-support="experimental"', false)
            ->assertSee('data-admin-lengths', false)
            ->assertDontSee('name="song_length" value="30" checked', false)
            ->assertSee('name="song_length" value="60" checked', false)
            ->assertSeeText('Short and clear.')
            ->assertSee('data-length-tag="30" data-experimental="Short"', false)
            ->assertSee('data-length-tag="60" data-experimental="Short song"', false)
            ->assertSeeText('A little more room for your words.')
            ->assertSeeText('A full song with room to unfold.');
    }

    public function test_admin_support_level_controls_song_length_guidance(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'credit_balance' => 100, 'role' => 'admin']);
        $this->actingAs($admin);

        $settings = app(AdminSettingsService::class);
        $levels = $settings->songLanguageSupport();
        $this->assertSame(
            ['en', 'hi', 'de', 'es', 'fr', 'pt', 'ja', 'ko'],
            array_keys(array_filter($levels, fn ($level) => $level === 'supported')),
        );
        $this->assertSame(['ps', 'fa_af', 'fa_ir', 'ur', 'ar'], array_keys(array_filter($levels, fn ($level) => $level === 'experimental')));

        $this->assertSongLengthGuidance('ur', 'experimental', 'Short song', 'A little more room for your words.');
        $this->assertSongLengthGuidance('en', 'supported', 'Recommended', 'A little more room for your words.');
        $this->get(route('admin.song-controls'))->assertOk()->assertSeeText('Song language support')->assertSee('name="support_levels[ur]"', false);

        $levels['ur'] = 'supported';
        $this->post(route('admin.ai.update'), [
            'key' => AdminSettingsService::SONG_LANGUAGE_SUPPORT,
            'support_levels' => $levels,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.ai.index'))
            ->assertSessionHas('success', 'Song language support saved.');
        $this->assertSame($levels, $settings->songLanguageSupport());

        $this->assertSongLengthGuidance('ur', 'supported', 'Recommended', 'A little more room for your words.');
        $this->assertSongLengthGuidance('ps', 'experimental', 'Short song', 'A little more room for your words.');
    }

    public function test_admin_word_limits_are_saved_and_passed_to_create(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'credit_balance' => 100, 'role' => 'admin']);
        $this->actingAs($admin);
        $settings = app(AdminSettingsService::class);
        $this->assertSame([30 => 30, 60 => 50, 180 => 150], $settings->lyricWordLimits());
        $this->get(route('admin.song-controls'))->assertOk()->assertSeeText('Words that fit')
            ->assertSeeText('Approved settings: Slow 3, Fast 4')
            ->assertSee('<small id="tappa-approved">Approved settings</small>', false);

        $request = ['key' => AdminSettingsService::LYRIC_WORD_LIMITS, 'word_limits' => [30 => '30', 60 => '65', 180 => '150']];
        $this->post(route('admin.ai.update'), $request)->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.ai.index'))->assertSessionHas('success', 'Word limits saved.');
        $this->assertSame([30 => 30, 60 => 65, 180 => 150], $settings->lyricWordLimits());
        $response = $this->get(route('create'))->assertOk()
            ->assertSee("data-word-limits='".json_encode([30 => 30, 60 => 65, 180 => 150])."'", false);
        if ($file = getenv('SHRANG_LANGUAGE_LAYOUT_HTML')) {
            $response = $this->legacyLanguageLayout();
            file_put_contents(dirname($file).'/create-custom-word-limits.html', $response->getContent());
        }

        self::assertSame(['slow' => 3, 'fast' => 4], $settings->ghazalLimits());
        $request['word_limits'] += ['slow' => 2, 'fast' => 5];
        $this->post(route('admin.ai.update'), $request)->assertSessionHasNoErrors();
        self::assertSame(['slow' => 2, 'fast' => 5], $settings->ghazalLimits());
        $this->get(route('create'))->assertSee('data-ghazal-limits=\'{"slow":2,"fast":5}\'', false);
        self::assertSame(AdminSettingsService::TAPPA_DEFAULTS, $settings->tappaSettings());
        $request['word_limits'] += ['tappa' => 5, 'modern_tappa' => 6, 'tappa_60' => 2, 'tappa_30' => 1, 'tappa_call' => 0];
        $this->post(route('admin.ai.update'), $request)->assertSessionHasNoErrors();
        $this->get(route('admin.song-controls'))->assertOk()->assertSeeText('Tappa middle call');
        self::assertSame(['tappa' => 5, 'modern_tappa' => 6, 'tappa_60' => 2, 'tappa_30' => 1, 'tappa_call' => 0], $settings->tappaSettings());
        $this->get(route('create'))->assertSee("data-tappa-limits='".json_encode($settings->tappaSettings())."'", false);
        $request['word_limits']['tappa_60'] = 0;
        $this->post(route('admin.ai.update'), $request)->assertSessionHasErrors('word_limits.tappa_60');
        self::assertSame(2, $settings->tappaSettings()['tappa_60']);
        $request['word_limits']['slow'] = 1;
        $this->post(route('admin.ai.update'), $request)->assertSessionHasErrors('word_limits.slow');
        $request['word_limits'][60] = 0;
        $this->post(route('admin.ai.update'), $request)->assertSessionHasErrors('word_limits.60');
        $this->assertSame(65, $settings->lyricWordLimits()[60]);
    }

    private function assertSongLengthGuidance(string $language, string $level, string $tag, string $hint): void
    {
        $response = $this->withSession(['_old_input' => ['language' => $language]])->get(route('create'))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame($level, $xpath->evaluate('string(//*[@id="create-v2-pashto"]/@data-length-support)'));
        $this->assertSame($tag, $xpath->evaluate('string(//*[@data-length-tag="60"])'));
        $this->assertSame($hint, $xpath->evaluate('string(//*[@data-length-description="60"])'));
    }

    public function test_welcome_email_uses_words_first_copy_and_create_lists_every_language_with_its_own_direction(): void
    {
        $languages = app(LanguageService::class)->generationLanguages();
        $this->assertCount(13, $languages);
        $this->assertArrayNotHasKey('fa', $languages);
        $html = (new WelcomeMail($this->pending(), 0))->render();
        $this->assertStringContainsString('Turn your poem or lyrics into a song', $html);
        $this->assertStringNotContainsString(count($languages).' languages', $html);
        $user = User::factory()->create(['is_active' => true, 'credit_balance' => 100, 'role' => 'admin']);
        $response = $this->actingAs($user)->get(route('create'))->assertOk();
        $dom = new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath = new \DOMXPath($dom);
        $rows = $xpath->query('//label[contains(@class,"create-v2__language-row")]');
        $this->assertSame(13, $rows->length);
        foreach ($rows as $row) {
            $this->assertSame('ltr', $row->getAttribute('dir'));
            $spans = $row->getElementsByTagName('span');
            $code = $row->getElementsByTagName('input')->item(0)->getAttribute('value');
            $this->assertSame(app(LanguageService::class)->getDirection($code)->value, $spans->item(0)->getAttribute('dir'));
            $this->assertSame('', $spans->item(1)->getAttribute('dir'));
            $this->assertSame('create-v2__check', $spans->item(2)->getAttribute('class'));
        }
        if ($file = getenv('SHRANG_LANGUAGE_LAYOUT_HTML')) {
            $response = $this->legacyLanguageLayout();
            file_put_contents($file, $response->getContent()); chmod($file, 0600);
        }
    }

    // The legacy browser journey uses Continue and the language chip. Admins now
    // have the new steps, exercised separately by CreateSteps.test.py.
    private function legacyLanguageLayout()
    {
        DB::table('admin_settings')->updateOrInsert(['key'=>AdminSettingsService::CREATE_V2_KEY], ['label'=>'Create', 'value'=>'1', 'cast'=>'bool']);
        app(AdminSettingsService::class)->flush(AdminSettingsService::CREATE_V2_KEY);
        $member = User::factory()->create(['is_active'=>true, 'credit_balance'=>100, 'role'=>'user']);
        $actor = auth()->user();
        $response = $this->actingAs($member)->get(route('create'))->assertOk()
            ->assertSee('id="create-v2"',false)->assertDontSee('data-new-steps', false);
        $this->actingAs($actor);

        return $response;
    }
}
