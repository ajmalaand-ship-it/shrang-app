<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\DashboardController;
use App\Jobs\GenerateSongJob;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\AdminSettingsService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminNavigationDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        $this->createSchema();
        (require database_path('migrations/2026_11_30_100000_add_signup_bonus_protection.php'))->up();
        Cache::clear();
    }

    public function test_admin_navigation_groups_every_existing_destination_once_with_approved_labels(): void
    {
        $admin = $this->user('admin');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        foreach (['People', 'Content', 'Generation', 'Credits &amp; Payments', 'AI &amp; Providers', 'Language', 'Operations', 'Settings'] as $label) {
            $response->assertSee($label, false);
        }
        $response->assertSee('Homepage / Discover');
        $response->assertSee('AI / Models');
        $response->assertSee('Jobs');
        $response->assertDontSee('Generation Jobs');
        $response->assertDontSee('AI Settings');

        preg_match('/<nav class="admin-sidebar__nav">(.*?)<\/nav>/s', $response->getContent(), $match);
        self::assertNotEmpty($match[1] ?? null);
        preg_match_all('/href="([^"]+)"/', $match[1], $links);

        $expectedRoutes = [
            'admin.dashboard',
            'admin.users.index',
            'admin.clips.index',
            'admin.moderation.index',
            'admin.discover.index',
            'admin.jobs.index',
            'admin.error-messages',
            'admin.voice-test.index',
            'admin.pashto-test.index',
            'admin.lyric-sync-test.index',
            'admin.packages.index',
            'admin.payments.index',
            'admin.ai-usage.index',
            'admin.ai.index',
            'admin.language-hints.index',
            'admin.notes.index',
            'admin.analytics.index',
            'admin.audit-log.index',
            'admin.settings.index',
        ];

        self::assertCount(count($expectedRoutes), $links[1]);
        self::assertCount(count($links[1]), array_unique($links[1]));
        foreach ($expectedRoutes as $routeName) {
            self::assertTrue(Route::has($routeName));
            self::assertContains(route($routeName), $links[1]);
        }
    }

    public function test_error_messages_catalog_is_admin_only_and_lists_every_code(): void
    {
        $url = route('admin.error-messages');
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->user('user'))->get($url)->assertForbidden();
        $response = $this->actingAs($this->user('admin'))->get($url)->assertOk();

        $catalog = \App\Services\GenerationErrorCatalog::class;
        foreach ($catalog::MESSAGES as $code => [$user, $admin, $when]) {
            foreach ([$user, $admin, $when] as $message) {
                self::assertNotSame('', trim($message));
            }
            $response->assertSeeTextInOrder([$code, $when, $user, $admin,
                $catalog::retryable($code) || $code === 'invalid_lyrics' ? 'Yes' : 'No']);
        }

        foreach (\App\Services\GenerationFailureDiagnostics::CODES as $code) {
            self::assertNotSame('', $catalog::user($code));
            self::assertNotSame('', $catalog::admin($code));
        }
    }

    public function test_voice_test_keeps_audio_and_votes_private_and_persists_owner_review(): void
    {
        $owner = $this->user('admin');
        $otherAdmin = $this->user('admin');
        $guest = $this->user('user');
        $directory = storage_path('framework/testing/voice-test-'.Str::uuid());
        mkdir($directory, 0700);
        try {
            file_put_contents($directory.'/manifest.json', json_encode([
                'owner_id' => $owner->id, 'cap' => 36, 'calls' => 2, 'takes' => [
                    'ps-male-1' => ['language' => 'ps', 'voice' => 'male', 'label' => 'Current male',
                        'description' => 'Voice: male singer', 'take' => 1, 'status' => 'ready'],
                    'ps-male-2' => ['language' => 'ps', 'voice' => 'male', 'label' => 'Current male',
                        'description' => 'Voice: male singer', 'take' => 2, 'status' => 'blocked', 'reason' => 'SAFETY'],
                ],
            ], JSON_THROW_ON_ERROR));
            file_put_contents($directory.'/ps-male-1.mp3', str_repeat('x', 1024));
            $this->app->instance(\App\Services\VoiceTestExperiment::class, new \App\Services\VoiceTestExperiment(
                new \App\Services\LyricSyncExperiment($directory), $directory,
            ));
            $index = route('admin.voice-test.index');
            $audio = route('admin.voice-test.audio', 'ps-male-1');
            $vote = route('admin.voice-test.vote', 'ps-male-1');
            $this->get($index)->assertRedirect(route('login'));
            $this->actingAs($guest)->get($audio)->assertForbidden();
            $this->actingAs($otherAdmin)->post($vote, ['rating' => 'right'])->assertForbidden();
            $this->actingAs($owner)->get($index)->assertOk()->assertSeeText('Voice: male singer')->assertSeeText('SAFETY');
            $this->get($audio, ['Range' => 'bytes=0-31'])->assertStatus(206)->assertHeader('Content-Type', 'audio/mpeg');
            $this->get(route('admin.voice-test.audio', 'ps-male-2'))->assertNotFound();
            $this->post($vote, ['rating' => 'invalid'])->assertSessionHasErrors('rating');
            $this->post($vote, ['rating' => 'wrong', 'note' => 'Synthetic listening note'])
                ->assertStatus(303)->assertRedirect($index.'#ps-male-1');
            $this->get($index)->assertOk()->assertSeeText('Synthetic listening note')
                ->assertSee('value="wrong" required checked', false);
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($directory);
        }
    }

    public function test_pashto_test_validates_mark_insertions_and_keeps_pairs_blind_until_saved(): void
    {
        $owner = $this->user('admin');
        $otherAdmin = $this->user('admin');
        $member = $this->user('user');
        $directory = storage_path('framework/testing/pashto-test-'.Str::uuid());
        mkdir($directory, 0700);
        try {
            $test = new \App\Services\PashtoTestExperiment(new \App\Services\LyricSyncExperiment($directory), $directory);
            $this->app->instance($test::class, $test);
            $this->app->instance(\App\Services\LyricSyncExperiment::class, new \App\Services\LyricSyncExperiment($directory));
            $sixtyDirectory = $directory.'/sixty';
            mkdir($sixtyDirectory, 0700);
            $threeDirectory = $directory.'/three';
            mkdir($threeDirectory, 0700);
            $poem3Directory = $directory.'/poem3';
            mkdir($poem3Directory, 0700);
            $scriptDirectory = $directory.'/script';
            mkdir($scriptDirectory, 0700);
            $this->app->instance(\App\Http\Controllers\Admin\PashtoTestController::class,
                new \App\Http\Controllers\Admin\PashtoTestController($sixtyDirectory, $threeDirectory, $poem3Directory, $scriptDirectory));

            self::assertSame([1, 5], $test::additions("پَ\nښ", "پَْ\nښَ"));
            self::assertSame([], $test::additions("پَ\nښ ", "پَ\nښ "));
            self::assertNull($test::additions("پَ\nښ ", "پَ\nښ"));
            self::assertNull($test::additions('پَ', 'پُ'));
            self::assertNull($test::additions('پ', 'پٌ'));
            self::assertNull($test::additions('ڤ', 'ڤَ'));
            self::assertSame("ک ی ي ې ۍ ئ،\n\n", $test::normalizeForTest("ك ى ي ې ۍ ئ،\n\n"));
            self::assertNull($test::additions("پ\nښ", "پ\nَښ"));
            $version = ['model' => 'Fixture', 'text' => 'پَ', 'added' => [1], 'accepted' => true];
            $test->write('manifest.json', [
                'owner_id' => $owner->id,
                'poems' => ['classic' => ['name' => 'Fixture poem', 'original' => 'پ', 'flash' => $version, 'pro' => $version]],
                'pairs' => ['p1-classic-1' => ['group' => 1, 'poem' => 'classic', 'take' => 1, 'sides' => ['A' => 'take-right', 'B' => 'take-left']]],
                'calls' => [
                    'take-right' => ['status' => 'ready', 'label' => 'Hidden treatment', 'prompt' => 'Right side instructions'],
                    'take-left' => ['status' => 'ready', 'label' => 'Hidden baseline', 'prompt' => 'Left side instructions'],
                ],
            ]);
            file_put_contents($directory.'/take-right.mp3', str_repeat('x', 1024));

            $index = route('admin.pashto-test.index');
            $audio = route('admin.pashto-test.audio', ['p1-classic-1', 'A']);
            $vote = route('admin.pashto-test.save', ['pairs', 'p1-classic-1']);
            $this->get($index)->assertRedirect(route('login'));
            $this->actingAs($member)->get($audio)->assertForbidden();
            $this->actingAs($otherAdmin)->post($vote, ['choice' => 'A'])->assertForbidden();
            $this->actingAs($owner)->get($index)->assertOk()
                ->assertSee('پ<mark>َ</mark>', false)
                ->assertDontSee('Hidden treatment')->assertDontSee('Right side instructions')
                ->assertDontSee('take-right');
            $this->get($audio, ['Range' => 'bytes=0-31'])->assertStatus(206)
                ->assertHeader('Content-Disposition', 'inline; filename="A.mp3"');
            $this->post($vote, ['choice' => 'C'])->assertSessionHasErrors('choice');
            $this->post($vote, ['choice' => 'A'])->assertStatus(303);
            $this->post($vote, ['choice' => 'B'])->assertStatus(409);
            $this->post(route('admin.pashto-test.save', ['marks', 'classic']), [
                'flash_missing' => 1, 'flash_wrong' => 0, 'pro_missing' => 0, 'pro_wrong' => 0,
                'choice' => 'Pro better', 'note' => 'Fixture note',
            ])->assertStatus(303);
            $this->post(route('admin.pashto-test.save', ['reference', 'classic']), ['text' => 'پَ'])->assertStatus(303);
            $this->get($index)->assertOk()->assertSeeText('Saved answer: A')->assertSeeText('Hidden treatment')
                ->assertSeeText('Right side instructions')->assertSeeText('Fixture note');
            self::assertSame('پَ', $test->read('reviews.json')['reference']['classic']['text']);

            $sixty = new \App\Services\PashtoTestExperiment(new \App\Services\LyricSyncExperiment($directory), $sixtyDirectory);
            $manifest = ['poems' => ['poem-1' => ['name' => 'Fixture poem 1', 'original' => 'پ', 'versions' => [1 => 'B', 2 => 'C', 3 => 'A']]]];
            foreach ([1, 2, 3] as $number) {
                foreach ([1, 2] as $take) {
                    $slot = "poem-1-v{$number}-t{$take}";
                    $manifest['pairs'][$slot] = ['sides' => ['A' => $slot]];
                    $manifest['calls'][$slot] = ['status' => 'ready'];
                }
            }
            $sixty->write('manifest.json', $manifest);
            file_put_contents($sixtyDirectory.'/poem-1-v1-t1.mp3', str_repeat('x', 1024));
            $sixtyAudio = route('admin.pashto-test.sixty-audio', 'poem-1-v1-t1');
            $this->actingAs($otherAdmin)->get($sixtyAudio)->assertForbidden();
            $this->actingAs($owner)->get($index)->assertOk()->assertSeeText('60-second test')
                ->assertSeeText('Song 6')->assertDontSeeText('Which version sounds most like real Pashto?')
                ->assertDontSeeText('Better prompt + harakat');
            $this->get($sixtyAudio, ['Range' => 'bytes=0-31'])->assertStatus(206);
            $url = fn (int $number) => route('admin.pashto-test.sixty-rating', ['poem-1', $number]);
            $this->postJson($url(1), ['rating' => 'Great'])->assertUnprocessable();
            $this->postJson($url(1), ['rating' => 'Good', 'note' => 'One listening note'])
                ->assertOk()->assertJson(['rating' => 'Good', 'result' => null]);
            $this->get($index)->assertOk()->assertSee('aria-pressed="true">Good', false)
                ->assertSee('One listening note')->assertDontSeeText('Better prompt + harakat');
            foreach ([2, 3, 4, 5] as $number) {
                $this->postJson($url($number), ['rating' => 'OK'])->assertOk()->assertJson(['result' => null]);
            }
            $this->postJson($url(6), ['rating' => 'Bad'])->assertOk()->assertJsonStructure(['result']);
            $this->get($index)->assertOk()->assertSeeText("Today's Shrang")->assertSeeText('Better prompt + harakat');
            $this->assertCount(6, $sixty->read('song-ratings.json')['poem-1']);

            $three = new \App\Services\PashtoTestExperiment(new \App\Services\LyricSyncExperiment($directory), $threeDirectory);
            foreach (['three-minute', 'structured-1', 'structured-2'] as $slot) {
                $takes['pairs'][$slot] = ['sides' => ['A' => $slot]];
                $takes['calls'][$slot] = ['status' => 'ready'];
                $takes['poems'][$slot] = ['name' => $slot];
                file_put_contents($threeDirectory.'/'.$slot.'.mp3', str_repeat('x', 1024));
            }
            $three->write('manifest.json', $takes);
            $first = route('admin.pashto-test.three-minute-audio', ['slot' => 'structured-1']);
            $this->actingAs($otherAdmin)->get($first)->assertForbidden();
            $this->actingAs($owner)->get($first, ['Range' => 'bytes=0-31'])->assertStatus(206);
            $this->get($index)->assertOk()->assertSeeText('Structured take 1')->assertSeeText('Structured take 2');
            $ratingRoute = fn (string $slot) => route('admin.pashto-test.three-minute-rating', ['slot' => $slot]);
            $this->post($ratingRoute('structured-1'), ['choice' => 'Good'])->assertStatus(303);
            $this->post($ratingRoute('structured-2'), ['choice' => 'Bad'])->assertStatus(303);
            self::assertSame(['structured-1' => ['choice' => 'Good'], 'structured-2' => ['choice' => 'Bad']],
                $three->read('reviews.json')['marks']);

            $poem3 = new \App\Services\PashtoTestExperiment(new \App\Services\LyricSyncExperiment($directory), $poem3Directory);
            $poem3->write('manifest.json', [
                'cleaned' => 'Fixture clean', 'sent_text' => 'Fixture submitted',
                'calls' => ['poem3-1' => ['status' => 'ready']],
                'pairs' => ['poem3-1' => ['sides' => ['A' => 'poem3-1']]],
                'poems' => ['poem3-1' => ['name' => 'Take 1']],
            ]);
            $poem3->write('poem3-1-provider-text.json', ['text' => ['Fixture returned']]);
            file_put_contents($poem3Directory.'/poem3-1.mp3', str_repeat('x', 1024));
            $this->get($index)->assertOk()->assertSeeTextInOrder(['3-minute check · Poem 3', 'Fixture clean', 'Fixture submitted', 'Fixture returned']);
            $this->get(route('admin.pashto-test.three-minute-audio', 'poem3-1'), ['Range' => 'bytes=0-31'])->assertStatus(206);
            $this->post($ratingRoute('poem3-1'), ['choice' => 'OK'])->assertRedirect($index.'#poem-3');
            self::assertSame('OK', $poem3->read('reviews.json')['marks']['poem3-1']['choice']);

            $script = new \App\Services\PashtoTestExperiment(new \App\Services\LyricSyncExperiment($directory), $scriptDirectory);
            $scriptManifest = ['texts' => ['A' => 'Reference', 'B' => '', 'C' => 'Transliteration'], 'order' => ['c2', 'a1', 'c1', 'a2']];
            foreach ($scriptManifest['order'] as $slot) {
                $scriptManifest['calls'][$slot] = ['status' => 'ready'];
                $scriptManifest['pairs'][$slot] = ['sides' => ['A' => $slot]];
                file_put_contents($scriptDirectory.'/'.$slot.'.mp3', str_repeat('x', 1024));
            }
            $script->write('manifest.json', $scriptManifest);
            $this->get($index)->assertOk()->assertSeeTextInOrder(['Script test', '3-minute check · Poem 3'])
                ->assertDontSee('<td>C · Devanagari</td>', false);
            $this->get(route('admin.pashto-test.sixty-song', ['script', 1]), ['Range' => 'bytes=0-31'])->assertStatus(206);
            foreach ([1, 2, 3] as $number) {
                $this->postJson(route('admin.pashto-test.sixty-rating', ['script', $number]), ['rating' => 'Good'])->assertJson(['result' => null]);
            }
            $this->postJson(route('admin.pashto-test.sixty-rating', ['script', 4]), ['rating' => 'OK'])->assertOk()->assertJsonStructure(['result']);
            $this->get($index)->assertOk()->assertSee('<td>C · Devanagari</td>', false);




        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($directory);
        }
    }

    public function test_long_pashto_setting_defaults_off_and_saves_both_values(): void
    {
        $key = \App\Services\PashtoLongSong::SETTING;
        $settings = app(AdminSettingsService::class);
        self::assertFalse($settings->get($key, false));
        $this->actingAs($this->user('user'))->post(route('admin.ai.update'), ['key' => $key, 'value' => '1'])->assertForbidden();
        $this->actingAs($this->user('admin'))->get(route('admin.ai.index'))->assertOk()->assertSeeText('Pashto harakat (60s and 3min)');
        foreach (['1', '0'] as $value) {
            $this->post(route('admin.ai.update'), ['key' => $key, 'value' => $value])->assertRedirect(route('admin.ai.index'));
            self::assertSame($value === '1', $settings->get($key, false));
        }
    }

    public function test_harakat_judge_reveals_only_after_eight_saved_votes(): void
    {
        $owner = $this->user('admin');
        $otherAdmin = $this->user('admin');
        $directory = storage_path('framework/testing/harakat-judge-'.Str::uuid());
        mkdir($directory, 0700);
        mkdir($directory.'/judge', 0700);
        try {
            $source = new \App\Services\LyricSyncExperiment($directory);
            $test = new \App\Services\PashtoTestExperiment($source, $directory);
            $test->write('manifest.json', ['owner_id' => $owner->id]);
            $judge = new \App\Services\PashtoTestExperiment($source, $directory.'/judge');
            $this->app->instance($test::class, $test);
            $this->app->instance($source::class, $source);
            $this->app->instance(\App\Http\Controllers\Admin\PashtoTestController::class,
                new \App\Http\Controllers\Admin\PashtoTestController($directory, $directory, $directory, $directory, $directory.'/judge'));
            $lines = [];
            foreach (range(1, 8) as $number) {
                $lines['line-'.$number] = ['original' => 'پ', 'choices' => [
                    'X' => ['text' => 'پَ', 'added' => [1], 'model' => 'Fixture A'],
                    'Y' => ['text' => 'پُ', 'added' => [1], 'model' => 'Fixture B'],
                ]];
            }
            $judge->write('manifest.json', ['models' => ['Fixture A', 'Fixture B'], 'poems' => $lines]);
            $index = route('admin.pashto-test.index');
            $rating = fn (int $number) => route('admin.pashto-test.harakat-rating', 'line-'.$number);
            $this->actingAs($otherAdmin)->post($rating(1), ['choice' => 'X'])->assertForbidden();
            $this->actingAs($owner)->get($index)->assertOk()->assertSeeText('Harakat judge')
                ->assertSee('پ<mark>َ</mark>', false)->assertDontSeeText('Fixture A');
            $this->post($rating(1), ['choice' => 'Z'])->assertSessionHasErrors('choice');
            foreach (range(1, 7) as $number) {
                $this->post($rating($number), ['choice' => 'X'])->assertStatus(303);
            }
            $this->get($index)->assertOk()->assertDontSeeText('Fixture A')->assertDontSeeText('Lines won');
            $this->post($rating(8), ['choice' => 'same'])->assertStatus(303);
            $this->get($index)->assertOk()->assertSeeText('Fixture A · 7')
                ->assertSeeText('Fixture B · 0')->assertSeeText('All the same · 1');
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($directory);
        }
    }

    public function test_private_poem_structure_cleans_punctuation_and_preserves_authored_words(): void
    {
        require_once base_path('scripts/experiments/PashtoThreeMinuteText.php');
        $text = \PashtoThreeMinuteText::class;
        self::assertSame("ګډا ګډا، ګډا! نو\r\n\r\nبل کرښ", $text::clean("  ګډا   ګډا،،ګډا!!!نو\r\n\r\nبل  ** کرښ "));
        $short = "one\ntwo\n\nthree\nfour\n\nfive\nsix";
        $shortPlan = $text::structure($short, 2);
        self::assertStringContainsString("[Verse 1]\none\ntwo", $shortPlan);
        self::assertSame(3, substr_count($shortPlan, "[Chorus]\nthree\nfour"));
        $long = $short."\n\nseven\neight\neight";
        $longPlan = $text::structure($long);
        self::assertStringContainsString("[Chorus]\none\ntwo", $longPlan);
        self::assertSame(1, substr_count($longPlan, '[Chorus]'));
        $sungLines = array_values(array_filter(explode("\n", $longPlan), fn ($line) => $line !== '' && ! str_starts_with($line, '[')));
        self::assertSame(preg_split('/\n+/', $long), $sungLines);
        self::assertStringContainsString("[Chorus]\nthree\nfour", $text::structure("one\ntwo\n[Chorus]\nthree\nfour\n\nfive\nsix"));
        self::assertSame(3, substr_count($text::structure("one\ntwo\nthree\nfour\nthree\nfour"), "[Chorus]\nthree\nfour"));
    }

    public function test_three_minute_language_setting_defaults_to_all_and_accepts_explicit_empty_list(): void
    {
        $settings = app(AdminSettingsService::class);
        self::assertSame(\App\Services\LanguageService::SUPPORTED, $settings->threeMinuteLanguages());
        self::assertTrue($settings->threeMinuteAllowed('ps'));
        $route = route('admin.ai.update');
        $key = AdminSettingsService::THREE_MINUTE_LANGUAGES;
        $this->actingAs($this->user('user'))->post($route, ['key' => $key, 'languages' => []])->assertForbidden();
        $this->actingAs($this->user('admin'))->post($route, ['key' => $key, 'languages' => ['ps', 'en']])
            ->assertRedirect(route('admin.ai.index'));
        self::assertTrue($settings->threeMinuteAllowed('ps'));
        self::assertFalse($settings->threeMinuteAllowed('fr'));
        $this->post($route, ['key' => $key])->assertRedirect(route('admin.ai.index'));
        self::assertSame([], $settings->threeMinuteLanguages());
    }

    public function test_non_admin_cannot_access_admin_dashboard(): void
    {
        $this->actingAs($this->user('user'))
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_dashboard_preserves_totals_and_renders_truthful_attention_from_existing_evidence(): void
    {
        $admin = $this->user('admin');
        $this->clip($admin, 'ready');
        $this->clip($admin, 'ready');
        $this->clip($admin, 'failed');
        $this->clip($admin, 'processing');
        $this->job($admin, 'pending');
        $this->job($admin, 'running');
        $this->job($admin, 'failed', 'private lyrics and raw provider failure');

        AiUsageLog::query()->create([
            'id' => (string) Str::uuid(),
            'provider' => 'lyria',
            'capability' => 'song',
            'status' => 'success',
            'provider_cost_usd' => 0.25,
            'created_at' => now()->subHour(),
        ]);
        AiUsageLog::query()->create([
            'id' => (string) Str::uuid(),
            'provider' => 'lyria',
            'capability' => 'song',
            'status' => 'error',
            'error_code' => 'RESOURCE_EXHAUSTED private-provider-detail',
            'provider_cost_usd' => 0,
            'created_at' => now()->subMinutes(30),
        ]);
        PaymentOrder::query()->create($this->paymentAttributes($admin, 'manual_review'));

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSeeText('Total Users');
        $response->assertSeeText('Total Clips');
        $response->assertSeeInOrder(['Ready Clips', '2', 'Failed Clips', '1', 'Processing Clips', '1']);
        $response->assertSeeText('Pending: 1 · Running: 1');
        $response->assertSeeText('GenerateSongJob');
        $response->assertSeeText('Last Lyria success');
        $response->assertSeeInOrder(['Provider errors, 7 days', '1', 'Rate limits / 429, 7 days', '1']);
        $response->assertSeeInOrder(['Flagged for review', '1']);
        $response->assertDontSee('private lyrics and raw provider failure');
        $response->assertDontSee('private-provider-detail');
    }

    public function test_daily_content_filters_and_real_errors_are_disjoint(): void
    {
        $this->travelTo(today()->addHours(12));
        foreach ([
            ['lyria', 'song', 'error', 'provider_rejected', null, now()],
            ['gemini', 'cover', 'error', 'provider_rejected', null, now()],
            ['gemini', 'lyrics', 'timeout', 'timeout', null, now()],
            ['gemini', 'lyrics', 'error', 'provider_rejected', (string) Str::uuid(), now()],
            ['gemini', 'cover', 'error', 'no_image', null, today()->subSecond()],
        ] as [$provider, $capability, $status, $code, $jobId, $createdAt]) {
            AiUsageLog::query()->create([
                'provider' => $provider, 'capability' => $capability, 'status' => $status,
                'error_code' => $code, 'generation_job_id' => $jobId, 'created_at' => $createdAt,
            ]);
        }
        $this->actingAs($this->user('admin'))->get(route('admin.dashboard'))
            ->assertOk()->assertViewHas('stats', fn ($stats) => $stats['content_filter_today'] === 1
                && $stats['real_errors_today'] === 3);
    }

    public function test_jobs_flag_only_coverage_below_half_after_dispatch(): void
    {
        if (! Schema::hasColumn('generation_jobs', 'request_metadata')) {
            Schema::table('generation_jobs', fn (Blueprint $table) => $table->json('request_metadata')->nullable());
        }
        $admin = $this->user('admin');
        foreach ([1, 2] as $marked) {
            $this->job($admin, 'done')->update(['request_metadata' => [
                'pashto_harakat' => ['marked_chunks' => $marked, 'total_chunks' => 4, 'marks_added' => $marked * 10,
                    'completeness' => $marked === 1 ? 79.9 : 80,
                    'chunks' => [['model' => 'gemini-3.1-pro-preview', 'completeness' => 79.9]]],
            ]]);
        }
        $response = $this->actingAs($admin)->get(route('admin.jobs.index'))->assertOk()
            ->assertSeeText('1/4 chunks')->assertSeeText('2/4 chunks')->assertSeeText('10 marks added');
        self::assertSame(1, substr_count($response->getContent(), 'Under 50% marked'));
        self::assertSame(1, substr_count($response->getContent(), 'Under 80% complete'));
        $response->assertSeeText('79.9% complete')->assertSeeText('80% complete');
    }

    public function test_dashboard_truthfully_handles_missing_provider_and_payment_evidence(): void
    {
        $response = $this->actingAs($this->user('admin'))->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSeeText('No success recorded');
        $response->assertSeeInOrder(['Provider errors, 7 days', '0', 'Rate limits / 429, 7 days', '0']);
        $response->assertSeeInOrder(['Flagged for review', '0']);
    }

    public function test_dashboard_attention_has_bounded_queries_and_model_hydration(): void
    {
        $admin = $this->user('admin');
        foreach (range(1, 200) as $index) {
            $this->clip($admin, $index % 2 === 0 ? 'ready' : 'failed');
            $this->job($admin, 'failed', 'raw failure '.$index);
        }

        Cache::clear();
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });
        $retrieved = ['clips' => 0, 'jobs' => 0, 'usage' => 0, 'payments' => 0, 'users' => 0];
        Event::listen('eloquent.retrieved: '.Clip::class, function () use (&$retrieved): void { $retrieved['clips']++; });
        Event::listen('eloquent.retrieved: '.GenerationJob::class, function () use (&$retrieved): void { $retrieved['jobs']++; });
        Event::listen('eloquent.retrieved: '.AiUsageLog::class, function () use (&$retrieved): void { $retrieved['usage']++; });
        Event::listen('eloquent.retrieved: '.PaymentOrder::class, function () use (&$retrieved): void { $retrieved['payments']++; });
        Event::listen('eloquent.retrieved: '.User::class, function () use (&$retrieved): void { $retrieved['users']++; });

        $this->actingAs($admin);
        app(DashboardController::class)->index(app(AdminSettingsService::class))->render();

        // One indexed aggregate for the requested bonus-blocked card.
        self::assertLessThanOrEqual(8, $queries);
        self::assertSame(0, $retrieved['clips']);
        self::assertSame(5, $retrieved['jobs']);
        self::assertLessThanOrEqual(1, $retrieved['usage']);
        self::assertSame(0, $retrieved['payments']);
        self::assertSame(0, $retrieved['users']);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title');
            $table->string('status');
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
            $table->string('status');
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider');
            $table->string('capability');
            $table->decimal('provider_cost_usd', 10, 6)->nullable();
            $table->string('status');
            $table->string('error_code')->nullable();
            $table->string('finish_reason')->nullable();
            $table->uuid('generation_job_id')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->integer('amount_cents');
            $table->string('currency');
            $table->string('status');
            $table->string('refund_status')->nullable();
            $table->timestamps();
        });
        Schema::create('admin_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('cast')->default('string');
            $table->string('group')->default('general');
            $table->string('label');
            $table->boolean('is_public')->default(false);
            $table->uuid('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Admin Test',
            'email' => Str::uuid().'@example.test',
            'password' => 'not-used',
            'role' => $role,
            'is_active' => true,
            'credit_balance' => 0,
        ]);
    }

    private function clip(User $user, string $status): Clip
    {
        return Clip::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'title' => 'Test Clip',
            'status' => $status,
        ]);
    }

    private function job(User $user, string $status, ?string $error = null): GenerationJob
    {
        return GenerationJob::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'job_class' => GenerateSongJob::class,
            'status' => $status,
            'error_message' => $error,
        ]);
    }

    private function paymentAttributes(User $user, ?string $refundStatus): array
    {
        return [
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'amount_cents' => 500,
            'currency' => 'USD',
            'status' => 'paid',
            'refund_status' => $refundStatus,
        ];
    }
}
