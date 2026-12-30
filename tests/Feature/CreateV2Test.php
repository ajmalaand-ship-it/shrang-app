<?php
namespace Tests\Feature;
use App\Models\AdminSetting;
use App\Models\User;
use App\Services\AdminSettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class CreateV2Test extends TestCase
{
    use BuildsIsolatedMediaSchema;
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        (require database_path('migrations/2026_05_24_133957_create_audit_logs_table.php'))->up();
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ps', true);
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('fa', true);
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary(); $table->uuid('user_id'); $table->uuid('generation_job_id')->unique();
            $table->integer('amount'); $table->string('status'); $table->timestamp('expires_at')->nullable();
            $table->timestamp('committed_at')->nullable(); $table->timestamp('released_at')->nullable(); $table->timestamps();
        });
        AdminSetting::create(['key'=>'credit_cost_song','value'=>'10','cast'=>'int','group'=>'credits']);
        AdminSetting::create(['key'=>'credit_cost_bed','value'=>'5','cast'=>'int','group'=>'credits']);
        Http::preventStrayRequests();
    }

    public function test_new_steps_audience_and_shared_form(): void
    {
        $settings = app(AdminSettingsService::class);
        $settings->set(AdminSettingsService::CREATE_V2_KEY, 1);
        $settings->set('credit_cost_bed', 6);
        \App\Models\CreditPackage::create(['name'=>'Small', 'credits'=>90, 'price_cents'=>425, 'currency'=>'USD', 'is_active'=>true]);
        \App\Models\CreditPackage::create(['name'=>'Starter', 'credits'=>120, 'price_cents'=>500, 'currency'=>'USD', 'is_active'=>true]);
        \App\Models\CreditPackage::create(['name'=>'Creator', 'credits'=>200, 'price_cents'=>800, 'currency'=>'USD', 'is_active'=>true]);
        $settings->set('auto_cover_enabled', 1);
        foreach (array_keys(config('interface.locales')) as $locale) {
            $labels = require lang_path($locale.'/steps.php');
            self::assertArrayHasKey('short_lyrics_warning', require lang_path($locale.'/create.php'));
            self::assertSame(array_keys(__('steps', [], 'en')), array_keys($labels));
            self::assertStringContainsString(':x', $labels['step']);
            self::assertStringContainsString(':y', $labels['step']);
        }
        $settings->set(AdminSettingsService::NEW_VOICE_CHOICES, 'on');
        $settings->set(\App\Services\LegalSettings::LIVE, 1);
        $member = User::factory()->create(['role'=>'user','credit_balance'=>200,'is_active'=>true]);
        $admin = User::factory()->create(['role'=>'admin','credit_balance'=>200,'is_active'=>true]);
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            foreach (['old'=>$member, 'steps'=>$admin] as $key=>$user) {
                $user->forceFill(['preferred_language'=>$locale])->save();
                $response = $this->actingAs($user)->get(route('create'))->assertOk();
                $response->assertSee(__('create_start.pronunciation_note', [], $locale))
                    ->assertSee('data-pronunciation-note target="_blank" rel="noopener noreferrer"', false)
                    ->assertSee(($locale === 'en' ? '' : '/'.$locale).'/help/languages-and-pronunciation/pronunciation-tips');
                if ($key === 'steps') $response->assertSee('data-new-steps', false)->assertSee(__('steps.start', [], $locale));
                else $response->assertDontSee('data-new-steps', false);
                $dom = new \DOMDocument();
                @$dom->loadHTML($response->getContent());
                $createLabel = __('seo.titles.create_title', [], $locale);
                if ($locale === 'ps') self::assertSame('جوړ کړئ', $createLabel);
                self::assertStringContainsString($createLabel, $dom->getElementsByTagName('title')->item(0)->textContent);
                self::assertSame($createLabel, trim($dom->getElementById('create-v2-page-title')->textContent));
                $wizard = $dom->getElementById('create-v2');
                $labels = json_decode($wizard->getAttribute('data-labels'), true);
                foreach ($labels['style_descriptions'] as $language => $cards) {
                    self::assertSame(array_keys(array_filter(json_decode($wizard->getAttribute('data-styles'), true)[$language],
                        fn ($key) => $key !== '', ARRAY_FILTER_USE_KEY)), array_keys($cards));
                    foreach ($cards as $style => $description) {
                        self::assertNotEmpty($description, "$language/$style");
                    }
                }
                self::assertNotSame($labels['style_descriptions']['ar']['pop'], $labels['style_descriptions']['fa_af']['modern_pop']);
                $response->assertSee('data-action-line', false);
                self::assertSame(3, substr_count($response->getContent(), 'class="offer-pack"'));
                if ($directory = getenv('SHRANG_WIZARD_BROWSER_DIR')) {
                    file_put_contents("$directory/$key-$locale.html", $response->getContent());
                    if ($key === 'steps') file_put_contents("$directory/bed-$locale.html", $this->get(route('create',['mode'=>'bed']))->assertOk()->getContent());
                }
            }
        }
        foreach (['1','0'] as $value) {
            $this->actingAs($admin)->post(route('admin.settings.update'), ['key'=>AdminSettingsService::CREATE_STEPS,'value'=>$value])->assertSessionHasNoErrors();
            $response = $this->actingAs($member)->get(route('create'))->assertOk();
            self::assertSame((bool)$value, str_contains($response->getContent(), 'data-new-steps'));
        }
    }

    public function test_regular_member_has_localized_writer_actions_in_every_interface(): void
    {
        $settings = app(AdminSettingsService::class);
        $settings->set(AdminSettingsService::CREATE_V2_KEY, 1);
        $settings->set(\App\Services\LegalSettings::LIVE, 1);
        $user = User::factory()->create(['name' => 'Demo', 'credit_balance' => 14, 'is_active' => true, 'role' => 'user']);
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $user->forceFill(['preferred_language' => $locale])->save();
            $response = $this->actingAs($user)->get(route('create'))->assertOk()
                ->assertDontSee('Morning breaks across the hills')
                ->assertDontSee('د سهار وږمه چې راشي')
                ->assertDontSee('create-v2-quick', false)
                ->assertDontSee('data-quick-cost', false)
                ->assertSee('data-first-guide=', false)
                ->assertSee('data-step-help aria-haspopup="dialog"', false)
                ->assertSee('data-help-nav', false)->assertSee('data-help-menu', false)
                ->assertSee('id="create-v2-next"', false)
                ->assertSee('data-legal-acceptance', false)
                ->assertSee('id="create-v2-write" hidden', false)
                ->assertSee('aria-describedby="create-v2-writer-error"', false);
            foreach (['write_mine', 'empty_idea', 'again'] as $key) {
                $this->assertTrue(app('translator')->hasForLocale('ui.lyrics_writer.'.$key, $locale));
            }
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
            $labels = json_decode($dom->getElementById('create-v2')->getAttribute('data-labels'), true, flags: JSON_THROW_ON_ERROR);
            $checks = json_decode($dom->getElementById('create-v2-check')->getAttribute('data-copy'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame((require lang_path($locale.'/create_start.php'))['check'], $checks);
            self::assertSame(array_keys((require lang_path('en/create_start.php'))['check']), array_keys($checks));
            self::assertSame($checks['hint'], $dom->getElementById('create-v2-lyrics-hint')->textContent);
            foreach ([':length', ':n', ':m'] as $placeholder) {
                self::assertStringContainsString($placeholder, $checks['fit']);
            }
            $examples = $labels['sound_examples'];
            $local = require lang_path($locale.'/sound_examples.php');
            self::assertSame(array_keys(require lang_path('en/sound_examples.php')), array_keys($local));
            foreach (\App\Services\LanguageService::SUPPORTED as $song) {
                self::assertCount(2, $examples[$song]);
                self::assertContains($examples[$song][0], $local);
                self::assertSame(in_array($song, ['ps', 'fa_af', 'fa'], true), $examples[$song][0] === $local['rubab']);
                self::assertStringNotContainsString(':example', $examples[$song][1]);
            }
            self::assertSame($examples['fa_af'], $examples['fa']);
            self::assertSame($local['santur'], $examples['fa_ir'][0]);
            self::assertSame($local['bhangra'], $examples['hi'][0]);
            self::assertSame($local['bossa'], $examples['pt'][0]);
            if ($directory = getenv('SHRANG_WRITER_BROWSER_DIR')) {
                file_put_contents($directory.'/'.$locale.'.html', $response->getContent());
            }
        }
        Http::assertNothingSent();
    }

    public function test_empty_text_boxes_give_directions_in_the_selected_language(): void
    {
        $expected = [
            'en' => [
                'Type or paste your poem or lyrics. Put each line on its own line.',
                'You chose to let Shrang write the poem. Write your idea here in a few words — for example: a song for my mother.',
            ],
            'ps' => [
                'خپل شعر یا د سندرې متن ولیکئ یا پیسټ کړئ. هره مسره په جلا کرښه ولیکئ.',
                'تاسو انتخاب کړه چې شرنګ درته شعر ولیکي. خپله مفکوره دلته په څو کلمو کې ولیکئ — د بېلګې په توګه: زما د مور لپاره سندره.',
            ],
        ];
        foreach (array_keys(config('interface.locales')) as $locale) {
            foreach (['lyrics_example', 'idea_example'] as $index => $key) {
                $this->assertTrue(app('translator')->hasForLocale('create_start.'.$key, $locale));
                $text = __('create_start.'.$key, [], $locale);
                $this->assertStringNotContainsString("\n", $text);
                if (isset($expected[$locale])) {
                    $this->assertSame($expected[$locale][$index], $text);
                }
            }
        }
    }

    public function test_flag_defaults_off_for_users_but_admin_always_sees_v2(): void
    {
        $user=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'user']);
        $admin=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'admin']);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertSee('create-flow-page',false)->assertDontSee('id="create-v2"',false);
        $this->actingAs($admin)->get(route('create'))->assertOk()->assertSee('id="create-v2"',false)->assertDontSee('data-mode="upload"',false)->assertDontSee('lyria-3',false);
    }
    public function test_wizard_renders_one_form_seven_steps_and_no_unapproved_controls(): void
    {
        app(AdminSettingsService::class)->set(AdminSettingsService::CREATE_V2_KEY, 1);
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'user']);
        $response = $this->actingAs($user)->get(route('create', ['lang' => 'en']))->assertOk();
        $dom = new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath = new \DOMXPath($dom);
        self::assertSame(1, $xpath->query('//*[@id="create-v2"]//form[@id="create-v2-song-form"]')->length);
        self::assertSame(0, $xpath->query('//*[@id="create-v2"]//form[@id="reading-form"]')->length);
        self::assertSame(7, $xpath->query('//*[@id="create-v2-wizard"]/section[@data-step or @data-choice-screen]')->length);
        $response->assertSeeInOrder(['id="create-v2-heading-1"', 'data-choice-screen hidden', 'id="create-v2-heading-2"'], false);
        self::assertSame(5, $xpath->query('//*[@data-step="6"]//*[@data-edit-step]')->length);
        self::assertSame(1, $xpath->query('//*[@data-step="2"]//*[@data-edit-step="1"]')->length);
        self::assertSame(0, $xpath->query('//*[@data-language-choice]')->length);
        self::assertSame(1, $xpath->query('//*[@id="create-v2-selected-language"]')->length);
        self::assertSame(3, $xpath->query('//input[@name="voice"]')->length);
        self::assertSame(1, $xpath->query('//*[@id="create-v2-bed" and @disabled]')->length);
        $response->assertDontSee('name="legal"', false)->assertSee('name="visibility" required', false);
        if ($directory = getenv('SHRANG_WIZARD_BROWSER_DIR')) {
            // The reload fixture represents plain /create, without an explicit language deep link.
            file_put_contents($directory.'/wizard.html', $this->get(route('create'))->assertOk()->getContent());
            $user->forceFill(['credit_balance' => 5])->save();
            $poor = $this->get(route('create', ['lang'=>'en']))->assertOk();
            file_put_contents($directory.'/poor.html', $poor->getContent());
        }
    }

    #[DataProvider('voiceSettingModes')]
    public function test_ai_page_initial_voice_save_and_no_change_save_with_required_label(string $mode): void
    {
        \Illuminate\Support\Facades\DB::table('admin_settings')->whereNull('label')->update(['label' => 'Existing test setting']);
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->string('label')->nullable(false)->change();
        });
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $key = AdminSettingsService::NEW_VOICE_CHOICES;
        $before = \Illuminate\Support\Facades\DB::table('admin_settings')->orderBy('id')->get()->all();
        $this->actingAs($admin)->get(route('admin.ai.index'))->assertOk();
        $payload = ['key' => $key, 'value' => $mode, 'lyrics_model' => 'do-not-change'];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post(route('admin.ai.update'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('admin.ai.index'));
            $this->get(route('admin.ai.index'))->assertOk()->assertSee('value="'.$mode.'" selected', false);
            $this->assertDatabaseHas('admin_settings', ['key' => $key, 'value' => $mode, 'label' => 'New voice choices', 'is_public' => false]);
            self::assertSame($mode, app(AdminSettingsService::class)->newVoiceChoices());
        }
        self::assertEquals($before, \Illuminate\Support\Facades\DB::table('admin_settings')->where('key','!=',$key)->orderBy('id')->get()->all());
    }

    public static function voiceSettingModes(): array
    {
        return [['off'], ['preview'], ['on']];
    }

    public function test_final_voice_choices_have_no_samples_and_bed_has_no_voice_controls(): void
    {
        $admin = User::factory()->create(['credit_balance'=>200, 'role' => 'admin', 'is_active' => true]);
        $user = User::factory()->create(['credit_balance'=>200, 'role' => 'user', 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.ai.update'), ['key' => AdminSettingsService::NEW_VOICE_CHOICES, 'value' => 'preview'])
            ->assertRedirect(route('admin.ai.index'));
        $response = $this->get(route('create', ['lang' => 'ps']))->assertOk()->assertSee('data-voice-choices', false)
            ->assertDontSee('voice-samples', false);
        if ($directory = getenv('SHRANG_VOICE_BROWSER_DIR')) {
            file_put_contents($directory.'/preview.html', $response->getContent());
        }
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $values = [];
        foreach ($xpath->query('//input[@name="voice"]') as $input) {
            $values[] = $input->getAttribute('value');
        }
        self::assertSame(['no_preference', 'male', 'female', 'duet', 'choir'], $values);
        self::assertSame(0, $xpath->query('//*[@id="create-v2-bed"]//*[@name="voice"]')->length);
        self::assertSame(0, $xpath->query('//*[@data-voice-choices]//button | //*[@data-voice-choices]//audio')->length);
        $this->get('/create/voice-samples/ps/deep_male')->assertNotFound();
        $this->actingAs($user)->get(route('create'))->assertOk()->assertDontSee('data-voice-choices', false)
            ->assertSee('name="voice" value="male"', false);
        $this->post(route('admin.ai.update'), ['key' => AdminSettingsService::NEW_VOICE_CHOICES, 'value' => 'on'])->assertForbidden();
        app(AdminSettingsService::class)->set(AdminSettingsService::NEW_VOICE_CHOICES, 'on', $admin->id);
        $this->get(route('create'))->assertOk()->assertSee('data-voice-choices', false)->assertSee('value="choir"', false);
    }

    public function test_voice_prompts_match_the_approved_wording(): void
    {
        $builder = app(\App\Services\PromptService::class);
        $base = ['language' => 'en', 'lyrics' => 'Synthetic words', 'pronunciation_notes' => ''];
        self::assertStringNotContainsString('Voice:', $builder->buildSongPrompt([...$base, 'voice' => 'no_preference']));
        self::assertStringContainsString("Voice: male vocal, male singer, male voice\nImportant: use a male singer only.",
            $builder->buildSongPrompt([...$base, 'voice' => 'male']));
        self::assertStringContainsString("Voice: female vocal, female singer, female voice\nImportant: use a female singer only.",
            $builder->buildSongPrompt([...$base, 'voice' => 'female']));
        foreach (['deep_male'=>'male','warm_male'=>'male','soft_female'=>'female','strong_female'=>'female'] as $old=>$canonical) {
            self::assertSame($builder->buildSongPrompt([...$base, 'voice' => $canonical]),
                $builder->buildSongPrompt([...$base, 'voice' => $old]));
        }
        foreach (\App\Services\SongVoices::PROMPTS as $voice => $words) {
            self::assertStringContainsString($words, $builder->buildSongPrompt([...$base, 'voice' => $voice]));
        }
    }

    public function test_sound_description_is_in_style_only_and_keeps_the_existing_field_contract(): void
    {
        app(AdminSettingsService::class)->set(AdminSettingsService::CREATE_V2_KEY, 1);
        $user = User::factory()->create(['credit_balance'=>200,'is_active'=>true,'role'=>'user']);
        $response = $this->actingAs($user)->withSession(['_old_input'=>['creative_direction'=>'Soft rubab, slow and emotional']])->get(route('create', ['lang'=>'en']))->assertOk();
        $dom = new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath = new \DOMXPath($dom);
        self::assertSame(1, $xpath->query('//*[@data-step="3"]//input[@name="creative_direction" and @maxlength="500"]')->length);
        self::assertSame(1, $xpath->query('//input[@name="creative_direction"]')->length);
        self::assertSame(0, $xpath->query('//*[@id="create-v2-more-options"]//*[@name="creative_direction"]')->length);
        self::assertSame(1, $xpath->query('//*[@data-review-value="style" and @data-ph-sensitive]')->length);
        $response->assertSee('Describe the sound')->assertSee('Optional — instruments, mood, tempo')
            ->assertSee('placeholder="Warm acoustic guitar"', false)->assertSee('Or try “Upbeat pop chorus”')->assertSee('value="Soft rubab, slow and emotional"', false);
    }

    public function test_wizard_omits_retired_pronunciation_controls_and_keeps_narration_separate(): void
    {
        $user = User::factory()->create(['credit_balance'=>200,'is_active'=>true,'role'=>'admin']);
        $response = $this->actingAs($user)->get(route('create', ['lang'=>'en']))->assertOk()->assertDontSee('data-pashto-preparation', false);
        $dom = new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath = new \DOMXPath($dom);
        self::assertSame(0, $xpath->query('//*[@data-step="6"]//*[@data-pashto-preparation]')->length);
        $this->postJson('/create/pronunciation-preview', ['lyrics' => 'مثال'])->assertNotFound();
        self::assertSame(1, $xpath->query('//*[@id="create-v2"]//form[@id="create-v2-song-form"]')->length);
        self::assertSame(1, $xpath->query('//*[@id="create-v2"]//form[@id="reading-form"]')->length);
    }

    public function test_guest_language_defaults_to_interface_before_a_song_exists(): void
    {
        foreach (config('interface.locales') as $locale => $profile) {
            $this->assertGuest();
            app()->setLocale($locale);
            $default = \App\Services\LanguageService::interfaceProfile()['song_default'];
            self::assertSame($profile['song_default'], \App\Http\Controllers\Creation\CreateController::initialLanguage(null, $default));
            $this->assertTrue(app('translator')->hasForLocale('create_start.poem', $locale));
        }
    }

    public function test_language_order_defaults_to_interface_and_prioritizes_last_song(): void
    {
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ar', true);
        foreach (['ar', 'ps', 'en'] as $locale) {
            $user = User::factory()->create(['credit_balance'=>200,'role'=>'admin', 'preferred_language'=>$locale, 'is_active'=>true]);
            $this->actingAs($user)->get(route('create'))->assertOk()
                ->assertSee('name="language" value="'.$locale.'" checked', false);
            $clip = $user->clips()->create(['title'=>'Fixture', 'language'=>'ur', 'script_direction'=>'rtl',
                'status'=>'ready', 'visibility'=>'private', 'slug'=>(string) Str::uuid()]);
            $clip->mediaAssets()->create(['user_id'=>$user->id, 'type'=>'song_audio', 'storage_disk'=>'media_private',
                'storage_key'=>'synthetic/song.wav', 'lifecycle_status'=>'ready', 'is_primary'=>true]);
            $html = $this->get(route('create'))->assertOk()->getContent();
            self::assertStringNotContainsString('data-first-guide=', $html);
            self::assertStringContainsString('name="language" value="ur" checked', $html);
            preg_match_all('/name="language" value="([^"]+)"/', $html, $codes);
            self::assertSame([$locale, 'ur'], array_slice($codes[1], 0, 2));
        }
    }

    public function test_language_step_shows_one_selected_card_and_twelve_other_languages(): void
    {
        $user = User::factory()->create(['credit_balance'=>200,'is_active'=>true,'role'=>'admin']);
        $response = $this->actingAs($user)->get(route('create', ['lang'=>'ps']))->assertOk();
        $dom = new \DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent()); $xpath = new \DOMXPath($dom);
        self::assertSame(1, $xpath->query('//*[@id="create-v2-selected-language" and @data-language="ps"]')->length);
        self::assertSame(1, $xpath->query('//input[@name="language" and @value="ps" and @checked]/parent::label[@hidden]')->length);
        $rows = $xpath->query('//*[@class="create-v2__language-row" and not(@hidden)]');
        self::assertSame(12, $rows->length);
        $codes = array_map(fn ($row) => $row->getElementsByTagName('input')->item(0)->getAttribute('value'), iterator_to_array($rows));
        self::assertNotContains('ps', $codes);
        self::assertSame(['en','ar','fa_af','fa_ir','fr','de','hi','ja','ko','pt','es','ur'], $codes);
        $response->assertSee('Your song language')->assertSee('Choose another language')->assertDontSee('Suggested for you')->assertDontSee('data-language-choice', false);
    }

    public function test_three_minute_allowlist_rejects_disallowed_submission_before_job_creation(): void
    {
        AdminSetting::create(['key' => AdminSettingsService::THREE_MINUTE_LANGUAGES, 'value' => '["ps"]', 'cast' => 'json', 'group' => 'ai']);
        app(AdminSettingsService::class)->flush(AdminSettingsService::THREE_MINUTE_LANGUAGES);
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin']);
        $this->actingAs($user)->get(route('create', ['lang' => 'en']))->assertOk()
            ->assertSee("data-three-minute-languages='[\"ps\"]'", false);
        $this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'language' => 'en',
            'lyrics' => 'Synthetic lyrics', 'song_length' => 180])->assertSessionHasErrors('song_length');
        self::assertSame(0, \App\Models\GenerationJob::count());
    }

    public function test_server_validation_maps_fields_back_to_their_wizard_step(): void
    {
        app(AdminSettingsService::class)->set(AdminSettingsService::CREATE_V2_KEY, 1);
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'user']);
        foreach (['language'=>1,'lyrics'=>2,'style'=>3,'creative_direction'=>3,'voice'=>4,'song_length'=>5,'title'=>6] as $field => $step) {
            $input = ['submission_token'=>(string) Str::uuid(),'language'=>'en','lyrics'=>'Synthetic old lyrics','song_length'=>'180','title'=>'Retained title'];
            $input[$field] = match ($field) { 'lyrics' => '', 'style' => ['invalid'], 'song_length' => 31, 'title' => str_repeat('x', 201), 'creative_direction' => str_repeat('x', 501), default => 'invalid' };
            $this->actingAs($user)->from(route('create'))->post(route('create.song'), ['visibility' => 'private'] + $input)->assertSessionHasErrors($field);
            $this->withCookie(config('session.cookie'), session()->getId());
            $response = $this->get(route('create', ['lang'=>'en']))->assertOk();
            $response->assertSee('data-error-step="'.$step.'"', false);
            if ($directory = getenv('SHRANG_WIZARD_BROWSER_DIR')) file_put_contents($directory.'/error-'.$field.'.html', $response->getContent());
        }
    }

    public function test_v2_exposes_all_thirteen_language_cards_and_new_language_styles(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('create', ['lang' => 'en']))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $cards = $xpath->query('//form[@id="create-v2-song-form"]//input[@name="language"]');
        self::assertSame(['en', 'ar', 'fa_af', 'fa_ir', 'fr', 'de', 'hi', 'ja', 'ko', 'ps', 'pt', 'es', 'ur'], array_map(fn ($node) => $node->getAttribute('value'), iterator_to_array($cards)));
        $styles = json_decode($xpath->query('//*[@id="create-v2"]')->item(0)->getAttribute('data-styles'), true, flags: JSON_THROW_ON_ERROR);
        $prompts = app(\App\Services\PromptService::class);
        foreach ($styles as $code => $options) {
            self::assertArrayNotHasKey('recitation', $options);
        }
        self::assertSame($prompts->pashtoOptions(forCreate: true, mangay: true) + ['qawwali'=>'Qawwali'], $styles['ps']);
        self::assertSame([
            '',
            'modern_ghazal', 'modern_emotional', 'modern_chaharpareh',
            'slow_ghazal', 'fast_ghazal', 'modern_tappa', 'attan_wedding', 'rubab_tabla', 'sitar_mangay',
            'romantic', 'sad_migration', 'wedding_song', 'patriotic', 'qawwali',
        ], array_keys($styles['ps']));
        self::assertArrayNotHasKey('lullaby', $prompts->pashtoOptions());
        self::assertSame('Lullaby', $prompts->getStylesForLanguage('ps')['lullaby']);
        self::assertSame('غزل', __('ui.music_style_labels.ps_modern_ghazal', [], 'ps'));
        foreach (array_keys(config('interface.locales')) as $locale) {
            self::assertTrue(app('translator')->hasForLocale('ui.music_style_labels.ps_modern_ghazal', $locale));
            self::assertStringContainsString(':count', __('ui.music_style_labels.modern_ghazal_fit', [], $locale));
        }
        foreach (array_diff_key($styles, ['ps' => true]) as $options) {
            self::assertArrayNotHasKey('modern_ghazal', $options);
        }
        self::assertSame('ټپې', __('ui.music_style_labels.ps_modern_tappa', [], 'ps'));
        self::assertSame('Soft music', $styles['ps']['modern_chaharpareh']);
        self::assertArrayNotHasKey('chaharpareh', $styles['ps']);
        foreach (['fa_af', 'ur'] as $language) {
            self::assertSame('Chaharpareh', $styles[$language]['chaharpareh']);
            self::assertSame('Modern Chaharpareh', $styles[$language]['modern_chaharpareh']);
        }
        self::assertArrayNotHasKey('chaharpareh', $styles['en']);
        foreach (['en','ps','fa','fa-ir','ur','ar','hi','de','es','fr','pt','ja','ko'] as $locale) {
            self::assertSame($locale === 'ps' ? 'ولسي ټپې' : 'Folk Tappa', __('ui.music_style_labels.ps_tappa', [], $locale));
            foreach (['modern_emotional', 'modern_chaharpareh'] as $style) {
                self::assertSame($style, $prompts::styleForReuse($style, null, 'ps'));
                $name = __($prompts->styleTranslation('ps', $style), [], $locale);
                self::assertDoesNotMatchRegularExpression('/pop|پاپ|بوب|ポップ|팝|पॉप/iu', $name);
            }
            foreach (array_keys($styles['ps']) as $option) {
                self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale($option === 'qawwali' ? 'ui.music_style_labels.qawwali' : 'ui.music_style_labels.ps_'.($option ?: 'automatic'), $locale));
            }
        }
        foreach (['de' => ['Deutsch', 'German'], 'es' => ['Español', 'Spanish'], 'fr' => ['Français', 'French'], 'pt' => ['Português', 'Portuguese'], 'ja' => ['日本語', 'Japanese'], 'ko' => ['한국어', 'Korean']] as $code => [$native, $english]) {
            $label = $xpath->query('//input[@name="language" and @value="'.$code.'"]/parent::label')->item(0);
            self::assertStringContainsString($native, $label->textContent);
            self::assertStringContainsString($english, $label->textContent);
            $expected = match ($code) {
                'es' => ['pop' => 'Pop', 'reggaeton' => 'Reggaeton', 'ballad' => 'Ballad', 'salsa' => 'Salsa', 'cumbia' => 'Cumbia', 'merengue' => 'Merengue', 'flamenco' => 'Flamenco', 'acoustic' => 'Acoustic', 'rnb' => 'R&B', 'rock' => 'Rock'],
                'pt' => ['pop' => 'Pop', 'bossa_nova' => 'Bossa Nova', 'ballad' => 'Ballad', 'acoustic' => 'Acoustic', 'rnb' => 'R&B', 'rock' => 'Rock'],
                default => ['pop' => 'Pop', 'ballad' => 'Ballad', 'acoustic' => 'Acoustic', 'rnb' => 'R&B', 'rock' => 'Rock'],
            };
            self::assertSame($expected, $styles[$code]);
            $old = $this->withSession(['_old_input' => ['language' => $code]])->get(route('create', ['lang' => 'en']))->assertOk();
            $old->assertSee('name="language" value="'.$code.'" checked', false);
        }
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => 'user']);
        $v1 = $this->actingAs($user)->get(route('create', ['lang' => 'en']))->assertOk();
        foreach (['de', 'es', 'fr', 'pt', 'ja', 'ko'] as $code) {
            $v1->assertSee('value="'.$code.'"', false);
        }
    }

    public function test_v2_has_exactly_one_song_length_group(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin', 'locale' => 'ps', 'preferred_language' => 'ps']);
        $response = $this->actingAs($admin)->get(route('create'))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        self::assertSame(1, $xpath->query('//*[@id="create-v2-pashto"]')->length);
        self::assertSame(5, $xpath->query('//input[@name="song_length"]')->length);
        self::assertSame(1, $xpath->query('//input[@name="song_length" and @value="300"]')->length);
        self::assertSame(5, $xpath->query('//form[@id="create-v2-song-form"]//*[@id="create-v2-pashto"]//input[@name="song_length" and @type="radio"]')->length);
        self::assertSame(1, $xpath->query('//input[@name="song_length" and @value="60"]')->length);
        self::assertSame(0, $xpath->query('//input[@name="generation_mode"] | //*[@id="create-song-form"]')->length);
        if ($fixture = getenv('SHRANG_DURATION_BROWSER_FIXTURE')) {
            file_put_contents($fixture, $response->getContent());
            chmod($fixture, 0600);
            $old = $this->withSession(['_old_input' => ['song_length' => '30', 'language' => 'ps']])
                ->get(route('create'))->assertOk();
            file_put_contents($fixture.'.old-30.html', $old->getContent());
            chmod($fixture.'.old-30.html', 0600);
        }
    }

    public function test_enabled_flag_uses_interface_language_and_balance_after(): void
    {
        AdminSetting::create(['key'=>AdminSettingsService::CREATE_V2_KEY,'value'=>'1','cast'=>'bool','group'=>'generation']); app(AdminSettingsService::class)->flush(AdminSettingsService::CREATE_V2_KEY);
        $user=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'user','locale'=>'en','preferred_language'=>'ps']);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertSee('id="create-v2"',false)->assertSee('name="language" value="ps" checked',false)->assertSeeText('کریډیټ پاتې کېږي');
    }
    public static function interfaceDefaults(): array
    {
        return [
            'admin Pashto' => ['admin', 'ps', 'en', 'ps'],
            'admin Dari' => ['admin', 'fa', 'en', 'fa_af'],
            'admin English' => ['admin', 'en', 'ps', 'en'],
            'enabled user Pashto' => ['user', 'ps', 'en', 'ps'],
            'enabled user Dari' => ['user', 'fa', 'en', 'fa_af'],
            'enabled user English' => ['user', 'en', 'ps', 'en'],
            'unsupported interface fallback' => ['admin', 'unsupported', 'ps', 'en'],
        ];
    }

    #[DataProvider('interfaceDefaults')]
    public function test_v2_defaults_to_current_interface_not_saved_song_language(string $role, string $interface, string $saved, string $expected): void
    {
        if ($role === 'user') {
            AdminSetting::create(['key' => AdminSettingsService::CREATE_V2_KEY, 'value' => '1', 'cast' => 'bool', 'group' => 'generation']);
        }
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => $role, 'locale' => $saved, 'preferred_language' => $interface]);
        $response = $this->actingAs($user)->get(route('create', ['lang' => $interface]))->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $checked = (new \DOMXPath($dom))->query('//form[@id="create-v2-song-form"]//input[@name="language" and @checked]');
        self::assertSame(1, $checked->length);
        self::assertSame($expected, $checked->item(0)->getAttribute('value'));
        $xpath = new \DOMXPath($dom);
        self::assertSame($expected, $xpath->query('//*[@id="create-v2-selected-language"]')->item(0)->getAttribute('data-language'));
        self::assertSame(12, $xpath->query('//*[@class="create-v2__language-row" and not(@hidden)]')->length);
        self::assertSame($saved, $user->fresh()->locale);
    }

    public function test_v2_validation_error_keeps_chosen_language_over_interface_default(): void
    {
        $admin = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => 'admin', 'locale' => 'en', 'preferred_language' => 'ps']);
        $this->actingAs($admin)->from(route('create'))->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(), 'language' => 'fa_ir', 'legal' => '1',
        ])->assertRedirect(route('create'))->assertSessionHasErrors('lyrics');
        $this->get(route('create'))->assertOk()->assertSee('name="language" value="fa_ir" checked', false);
    }

    public function test_v1_still_uses_saved_song_language_when_interface_differs(): void
    {
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'role' => 'user', 'locale' => 'en', 'preferred_language' => 'ps']);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertSee('create-flow-page', false)
            ->assertSee('<option value="en" selected>', false)->assertDontSee('id="create-v2"', false);
    }

    public function test_account_hides_song_default_and_saves_interface_without_changing_stored_locale(): void
    {
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true, 'locale' => 'fa_ir', 'preferred_language' => 'en']);
        $this->actingAs($user)->get(route('account'))->assertOk()->assertSee('name="preferred_language"', false)
            ->assertDontSee('name="locale"', false)->assertDontSee('Default language for new songs');
        $this->patch(route('account.preferences'), ['preferred_language' => 'ps'])->assertRedirect(route('account'))->assertSessionHasNoErrors();
        self::assertSame('ps', $user->fresh()->preferred_language);
        self::assertSame('fa_ir', $user->fresh()->locale);
        // A stale form cannot overwrite the retained song-default data either.
        $this->patch(route('account.preferences'), ['preferred_language' => 'fa', 'locale' => 'en'])->assertSessionHasNoErrors();
        self::assertSame('fa', $user->fresh()->preferred_language);
        self::assertSame('fa_ir', $user->fresh()->locale);
    }

    public function test_v2_recovers_from_invalid_flashed_length_input(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->withSession(['_old_input' => ['language' => 'en', 'song_length' => [30]]])
            ->get(route('create', ['lang' => 'en']))->assertOk()
            ->assertSee('name="song_length" value="60" checked', false);
    }

    public function test_v2_validates_pashto_option_server_side(): void
    {
        $admin=User::factory()->create(['credit_balance'=>20,'is_active'=>true,'role'=>'admin']);
        $base=['submission_token'=>(string)Str::uuid(),'lyrics'=>'زما زړه ټپه وایي','language'=>'ps','legal'=>'1'];
        $this->actingAs($admin)->post(route('create.song'),['visibility' => 'private', ...$base,'song_length'=>'31'])->assertSessionHasErrors('song_length');
        $this->post(route('create.song'),['visibility' => 'private', ...$base,'submission_token'=>(string)Str::uuid(),'language'=>'en','lyrics'=>'Original English words','pashto_mode'=>'dev_pro_60'])->assertSessionHasErrors('pashto_mode');
        $this->post(route('create.song'),['visibility' => 'private', ...$base,'submission_token'=>(string)Str::uuid(),'pashto_mode'=>'unsupported'])->assertSessionHasErrors('pashto_mode');
    }
}
