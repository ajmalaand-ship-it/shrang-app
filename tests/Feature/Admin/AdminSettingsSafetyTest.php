<?php

namespace Tests\Feature\Admin;

use App\Models\AdminSetting;
use App\Models\User;
use App\Services\AdminSettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminSettingsSafetyTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'logging.default' => 'null']);

        foreach (['audit_logs', 'admin_settings', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->integer('credit_balance')->default(0);
            $table->string('preferred_language')->default('en');
            $table->timestamps();
        });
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
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type')->nullable();
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->uuid('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at');
        });

        $this->admin = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'test-only-password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->admin->forceFill(['email_verified_at' => now()])->save();

        foreach ($this->settings() as $setting) {
            AdminSetting::create($setting);
        }
    }

    public function test_artwork_rollout_is_audited_and_does_not_publish_the_admin_gallery(): void
    {
        $member = new User(['role'=>'user']);
        $key = \App\Services\ArtworkDirection::KEY;
        self::assertFalse(\App\Services\ArtworkDirection::enabled($member));
        self::assertTrue(\App\Services\ArtworkDirection::enabled($this->admin));
        $this->get(route('admin.artwork'))->assertRedirect();
        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee($key)->assertSeeText(__('artwork.switch'))->assertSee(route('admin.artwork'));
        foreach ([1,0] as $value) {
            $this->post(route('admin.settings.update'),compact('key','value'))->assertSessionHasNoErrors()->assertRedirect();
            self::assertSame((bool)$value,\App\Services\ArtworkDirection::enabled($member));
            $this->assertDatabaseHas('audit_logs',['action'=>'ai.settings.updated','actor_id'=>$this->admin->id]);
        }
        $this->admin->role='user';
        $this->get(route('admin.artwork'))->assertForbidden();
        $this->get(route('admin.artwork.image',1))->assertForbidden();
    }

    public function test_artwork_is_local_modern_and_varied_without_changing_legacy_directions(): void
    {
        $builder=app(\App\Services\PromptService::class);
        $recent=[];
        foreach (['en','ps','fa_af','fa_ir','ar','ur','hi','es','pt','ja','ko','de','fr'] as $language) {
            $look=\App\Services\ArtworkDirection::choose($recent);
            self::assertNotContains($look,array_slice($recent,0,3));
            array_unshift($recent,$look);
            $params=['language'=>$language,'style'=>'watercolor','visual_theme'=>'Rain at dusk','visual_direction'=>'An empty terrace'];
            self::assertStringNotContainsString('20–35',$builder->buildCoverPrompt($params));
            $prompt=$builder->buildCoverPrompt($params+['art_look'=>$look]);
            foreach (['20–35','watercolor','An empty terrace','Rain at dusk','No text','central vertical crop','headscarves optional'] as $part) {
                self::assertStringContainsString($part,$prompt);
            }
            self::assertStringNotContainsString('traditional cultural style',$prompt);
            if (!in_array($language,['ps','fa_af'])) self::assertStringNotContainsString('Afghan',$prompt);
        }
    }

    public function test_song_length_prices_render_defaults_without_writes_and_can_be_saved_safely(): void
    {
        $before = AdminSetting::count();
        $page = $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk();
        self::assertSame($before, AdminSetting::count());
        $service = app(AdminSettingsService::class);
        foreach ([30 => 6, 60 => 8, 180 => 10] as $seconds => $default) {
            $key = 'credit_cost_song_'.$seconds;
            $page->assertSee($key);
            self::assertSame($default, $service->songCreditCost($seconds));
            foreach (['-1', '1.5', 'invalid'] as $value) {
                $this->post(route('admin.settings.update'), compact('key', 'value'))->assertSessionHasErrors('value');
            }
            self::assertFalse(AdminSetting::where('key', $key)->exists());
            $this->post(route('admin.settings.update'), ['key' => $key, 'value' => 29])->assertSessionHasNoErrors()->assertRedirect();
            self::assertSame(29, $service->songCreditCost($seconds));
            self::assertSame('int', AdminSetting::where('key', $key)->value('cast'));
        }
        self::assertSame('10', AdminSetting::where('key', 'credit_cost_song')->value('value'));
    }

    public function test_retired_pashto_preparation_setting_cannot_be_enabled(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()
            ->assertDontSee('pashto_preparation_enabled', false);
        $this->from(route('admin.settings.index'))->post(route('admin.settings.update'), [
            'key' => 'pashto_preparation_enabled', 'value' => '1',
        ])->assertSessionHasErrors('key');
        $this->assertDatabaseMissing('admin_settings', ['key' => 'pashto_preparation_enabled']);
    }

    public function test_settings_page_renders_only_active_controls_with_units_and_current_values(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.settings.index'));

        $response->assertOk()
            ->assertSee('Email verification is currently')
            ->assertSee('ACTIVE')
            ->assertDontSee('USD/day')
            ->assertSee('Moved to Songs and pronunciation')
            ->assertDontSee('lyrics_max_chars');
        $this->get(route('admin.song-controls'))->assertOk()->assertSee('lyrics_max_chars')->assertSee('characters');
        $response
            ->assertSee('MB')
            ->assertSee('name="value[]"', false)
            ->assertSee('value="23"', false)
            ->assertSee('confirmChangedSettings', false)
            ->assertDontSee('Keep OFF')
            ->assertDontSee('maintenance_mode')
            ->assertDontSee('Free tier daily song limit')
            ->assertDontSee('Free tier daily bed music limit')
            ->assertDontSee('provider_api_key');
    }

    public function test_unknown_and_dead_setting_keys_are_rejected_before_persistence(): void
    {
        foreach (['unknown_setting', 'maintenance_mode', 'free_tier_daily_song'] as $key) {
            $this->actingAs($this->admin)->post(route('admin.settings.update'), [
                'key' => $key,
                'value' => '1',
            ])->assertSessionHasErrors('key');
        }

        $this->assertDatabaseMissing('admin_settings', ['key' => 'unknown_setting']);
        self::assertSame('0', AdminSetting::where('key', 'maintenance_mode')->value('value'));
    }

    public function test_financial_settings_reject_malformed_and_negative_values(): void
    {
        foreach (array_keys(\App\Services\PricingService::DEFAULTS) as $key) {
            foreach (['not-a-number', '-1', '1.5'] as $value) {
                $this->actingAs($this->admin)->post(route('admin.settings.update'), compact('key', 'value'))
                    ->assertSessionHasErrors('value');
            }
        }
    }

    public function test_valid_non_negative_financial_values_are_accepted(): void
    {
        foreach (array_keys(\App\Services\PricingService::DEFAULTS) as $key) {
            $this->actingAs($this->admin)->post(route('admin.settings.update'), [
                'key' => $key,
                'value' => '0',
            ])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.index'));
            self::assertSame('0', AdminSetting::where('key', $key)->value('value'));
        }
    }

    public function test_superseded_spend_cap_is_not_editable_or_displayed(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.index'))
            ->assertOk()->assertDontSee('daily_spend_cap_usd');
        $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'key' => 'daily_spend_cap_usd', 'value' => '50',
        ])->assertSessionHasErrors('key');
    }

    public function test_lyrics_and_upload_size_require_positive_integers(): void
    {
        foreach (['lyrics_max_chars', 'upload_video_max_mb'] as $key) {
            foreach (['0', '-1', 'invalid', '2.5'] as $value) {
                $this->actingAs($this->admin)->post(route('admin.settings.update'), compact('key', 'value'))
                    ->assertSessionHasErrors('value');
            }
            $this->actingAs($this->admin)->post(route('admin.settings.update'), [
                'key' => $key,
                'value' => '1',
            ])->assertSessionHasNoErrors();
        }
    }

    public function test_upload_boolean_and_formats_are_strictly_controlled(): void
    {
        $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'key' => 'upload_video_enabled',
            'value' => 'sometimes',
        ])->assertSessionHasErrors('value');
        $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'key' => 'upload_video_enabled',
            'value' => '0',
        ])->assertSessionHasNoErrors();

        foreach ([[[], 'value'], [['mp4', 'avi'], 'value.1'], [['php'], 'value.0']] as [$formats, $errorKey]) {
            $this->actingAs($this->admin)->post(route('admin.settings.update'), [
                'key' => 'upload_video_formats',
                'value' => $formats,
            ])->assertSessionHasErrors($errorKey);
        }
        $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'key' => 'upload_video_formats',
            'value' => ['webm', 'mp4'],
        ])->assertSessionHasNoErrors();
        self::assertSame('mp4,webm', AdminSetting::where('key', 'upload_video_formats')->value('value'));
    }

    public function test_verification_controls_have_current_wording_and_changed_only_confirmation(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.settings.index'));

        $response->assertOk()
            ->assertSee('Master switch for verification enforcement')
            ->assertSee('role="switch"', false)
            ->assertSee('ask(settingsCopy.confirm', false)
            ->assertDontSee('Keep OFF');
    }

    public function test_ai_modes_keep_allowlists_and_changed_only_confirmation(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.song-controls'));
        $response->assertOk()
            ->assertSee('provider generation path')
            ->assertSee('data-original="dev_pro_60"', false)
            ->assertSee('control.value === control.dataset.original', false);

        $this->actingAs($this->admin)->post(route('admin.ai.update'), [
            'key' => 'lyria_song_mode',
            'value' => 'unsupported_mode',
        ])->assertSessionHasErrors('value');
        $this->actingAs($this->admin)->post(route('admin.ai.update'), [
            'key' => 'lyria_song_mode',
            'value' => 'vertex_lyria3_pro',
        ])->assertSessionHasNoErrors();
        $log = \App\Models\AuditLog::where('action', 'ai.settings.updated')->sole();
        self::assertSame(['lyria_song_mode' => 'dev_pro_60'], $log->before);
        self::assertSame(['lyria_song_mode' => 'vertex_lyria3_pro'], $log->after);
        self::assertSame(['lyria song mode: dev_pro_60 → vertex_lyria3_pro'],
            app(\App\Services\AuditLogPresenter::class)->present($log)['changes']);
        $this->post(route('admin.ai.update'), [
            'key' => 'lyria_song_mode', 'value' => 'vertex_lyria3_pro',
        ])->assertSessionHasNoErrors();
        self::assertSame(1, \App\Models\AuditLog::where('action', 'ai.settings.updated')->count());
    }

    public function test_registration_bonus_uses_the_canonical_config_fallback(): void
    {
        AdminSetting::where('key', 'free_tier_bonus')->delete();
        app(AdminSettingsService::class)->flush('free_tier_bonus');

        $fallback = app(AdminSettingsService::class)->get('free_tier_bonus', config('credits.free_tier.registration_bonus', 10));
        self::assertSame((int) config('credits.free_tier.registration_bonus'), $fallback);
        self::assertSame(10, $fallback);
    }

    public function test_every_supported_ai_mode_can_be_saved_for_song_and_bed_independently(): void
    {
        $modes = ['dev_clip_30', 'dev_pro_60', 'dev_pro_180', 'vertex_002_30', 'vertex_lyria3_pro'];

        foreach (['lyria_song_mode', 'lyria_bed_mode'] as $key) {
            foreach ($modes as $mode) {
                $otherKey = $key === 'lyria_song_mode' ? 'lyria_bed_mode' : 'lyria_song_mode';
                $otherValue = AdminSetting::where('key', $otherKey)->value('value');

                $this->actingAs($this->admin)->post(route('admin.ai.update'), [
                    'key' => $key,
                    'value' => $mode,
                ])->assertSessionHasNoErrors()->assertRedirect(route('admin.ai.index'));

                self::assertSame($mode, AdminSetting::where('key', $key)->value('value'));
                self::assertSame($otherValue, AdminSetting::where('key', $otherKey)->value('value'));
            }
        }
    }

    private function settings(): array
    {
        $rows = [
            ['free_tier_bonus', '23', 'int', 'credits', 'Registration bonus credits'],
            ['credit_cost_song', '10', 'int', 'credits', 'Credits per song generation'],
            ['credit_cost_bed', '5', 'int', 'credits', 'Credits per bed music generation'],
            ['credit_cost_cover', '3', 'int', 'credits', 'Credits per cover generation'],
            ['credit_cost_reel', '5', 'int', 'credits', 'Credits per reel generation'],
            ['credit_cost_upload', '2', 'int', 'credits', 'Credits per audio upload'],
            ['daily_spend_cap_usd', '50', 'int', 'limits', 'Daily AI spend cap (USD)'],
            ['lyrics_max_chars', '5000', 'int', 'limits', 'Lyrics max characters'],
            ['upload_video_enabled', '1', 'bool', 'reels', 'Uploaded video enabled'],
            ['upload_video_formats', 'mp4,mov,webm', 'string', 'reels', 'Uploaded video formats'],
            ['upload_video_max_mb', '100', 'int', 'reels', 'Uploaded video max size (MB)'],
            ['maintenance_mode', '0', 'bool', 'features', 'Maintenance mode'],
            ['free_tier_daily_song', '2', 'int', 'limits', 'Free tier daily song limit'],
            ['free_tier_daily_bed', '1', 'int', 'limits', 'Free tier daily bed music limit'],
            ['lyria_song_mode', 'dev_pro_60', 'string', 'ai', 'Lyria song mode'],
            ['lyria_bed_mode', 'dev_pro_180', 'string', 'ai', 'Lyria bed mode'],
            ['email_verification_enabled', '1', 'bool', 'verification', 'Email Verification'],
            ['email_verification_restrict_unverified', '1', 'bool', 'verification', 'Restrict Unverified Users'],
            ['email_verification_require_generation', '1', 'bool', 'verification', 'Require Verification for AI Generation'],
            ['email_verification_allow_existing_login', '1', 'bool', 'verification', 'Allow Existing Unverified Users to Sign In for Verification'],
            ['provider_api_key', 'test-only-secret-sentinel', 'string', 'provider', 'Provider API Key'],
        ];

        return array_map(fn (array $row): array => [
            'key' => $row[0],
            'value' => $row[1],
            'cast' => $row[2],
            'group' => $row[3],
            'label' => $row[4],
            'is_public' => false,
        ], $rows);
    }
}
