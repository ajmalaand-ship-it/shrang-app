<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\Pashto\DariSungSpelling;
use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\WordDictionary;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class DariPronunciationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'synthetic', 'ai.gemini.api_key' => 'synthetic',
        ]);
        $paths = array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => ! str_ends_with($path, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values(array_map(
            fn ($path) => 'database/migrations/'.basename($path), $paths,
        ))]));
        Http::preventStrayRequests();
    }

    public function test_small_words_are_limited_to_the_trial_until_enabled(): void
    {
        $this->seed(\Database\Seeders\KabuliDariSeeder::class);
        $this->actingAs(User::factory()->create(['role'=>'admin', 'is_active'=>true]));
        $url = '/admin/dari-pronunciation/settings';
        $this->postJson($url, ['kabuli_vowels'=>'yeh'])->assertOk();
        $this->get('/admin/pronunciation/dari')->assertOk()->assertSee('Kabuli small words')->assertSee('Only me');
        $this->postJson($url, ['kabuli_small_words'=>'invalid'])->assertUnprocessable();
        $s = app(AdminSettingsService::class);
        $sample = "به خانه به پیشِ که چه نه\nبه او به دل";
        $expected = "بَخانه بَپےشِ کی چی نَ\nبَ او بَ دل";
        $before = DariSungSpelling::local($sample);
        self::assertNotSame($expected, $before);
        $this->postJson($url, ['kabuli_small_words'=>'nobody'])->assertOk();
        self::assertSame($before, DariSungSpelling::local($sample, ownerTrial:true));
        $this->postJson($url, ['kabuli_small_words'=>'admin'])->assertOk();
        foreach ([true,false] as $four) {
            self::assertSame($expected, DariSungSpelling::local($sample, four:$four, ownerTrial:true));
            self::assertSame($before, DariSungSpelling::local($sample, four:$four));
        }
        $this->postJson($url, ['kabuli_small_words'=>'everyone'])->assertOk();
        self::assertSame('yeh', $s->pashtoControls('fa_af')['kabuli_vowels']);
        foreach ([true,false] as $four) {
            $out = app(SingingPipeline::class)->prepare($sample, 60, '', null, [], language:'fa_af', four:$four, mark:false);
            self::assertSame($expected, $out['lyrics']);
            self::assertSame($sample, $out['original']);
        }
        self::assertSame('خانَ گِریَ هَمےشَ دِیدَ سِتارَ', DariSungSpelling::local('خانه گریه همیشه دیده ستاره'));
        self::assertSame('اَگَرچی هَرچی آنچی بَلکی چُنانکی', DariSungSpelling::local('اگرچه هرچه آنچه بلکه چنانکه'));
        self::assertSame('بے‌صدا', \App\Services\Pashto\KabuliSmallWords::render('بی‌صدا', [], 'yeh'));
        self::assertSame('ماه راه کوه نگاه ده بهتر بهار بهانه', \App\Services\Pashto\KabuliSmallWords::render('ماه راه کوه نگاه ده بهتر بهار بهانه', []));
        self::assertSame("بَ، پیش\nبَ\nخانَ", \App\Services\Pashto\KabuliSmallWords::render("به، پیش\nبه\nخانه", []));
        $dictionary = new WordDictionary('fa_af');
        $dictionary->save('خانه', 'خَانه', 'خانه', 'خَانه');
        self::assertSame('خَانه', DariSungSpelling::local('خانه'));
        Http::assertNothingSent();
    }

    public function test_one_dari_direction_and_owner_readings_for_both_singers(): void
    {
        $service = app(\App\Services\PromptService::class);
        $expected = 'Afghan Dari, as sung in Kabul. Keep ē and ō long and open.';
        $settings = app(AdminSettingsService::class);
        $settings->updatePashtoPronunciation('test', fn ($saved) => ['kabuli_vowels'=>'yeh'] + $saved, 'fa_af');
        DB::table('dari_words')->whereIn('word', ['خیز','امید'])->delete();
        DB::table('dari_words')->insert(['word'=>'خیز','base_form'=>'خیز','marked'=>'خیز','source'=>'suggest',
            'review_readings'=>json_encode(['kabuli'=>['status'=>'verified','marked'=>'خیز','latin'=>'khēz']])]);
        foreach ([false, true] as $four) {
            $song = app(SingingPipeline::class)->prepare('امید خیز پیش', 60, '', null, [], language:'fa_af', mark:false, four:$four);
            self::assertSame('اُمّےد خےز پےش', $song['lyrics']);
            self::assertSame(1, substr_count($song['prompt'], $expected));
        }
        foreach ([30, 60, 180] as $seconds) {
            foreach (array_unique([...array_keys($service->getStylesForLanguage('fa_af')), 'recitation', '']) as $style) {
                $prompt = $service->buildSongPrompt(['language'=>'fa_af', 'style'=>$style, 'lyrics'=>'ق ح ء',
                    'generation_mode'=>\App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES[$seconds],
                    'voice'=>'male', 'creative_direction'=>'Soft test flute', 'dari_pronunciation'=>true]);
                self::assertSame(1, substr_count($prompt, $expected));
                self::assertStringContainsString('Soft test flute', $prompt);
                self::assertDoesNotMatchRegularExpression('/Persian|Farsi|Iranian|Tehran/i', $prompt);
                self::assertStringNotContainsString('Fatha (zabar)', $prompt);
                self::assertSame($prompt, \App\Services\Pashto\KabuliDari::singerPrompt($prompt));
            }
        }
        $d = new WordDictionary('fa_af');
        $legacy = "Language: Dari Persian as spoken in Afghanistan, with Afghan/Dari pronunciation and musical feeling\n"
            .\App\Services\Pashto\KabuliDari::RULES."\nCreative direction: Soft test flute\nLyrics:\nق ح ء";
        self::assertSame("Language: ".$expected."\nCreative direction: Soft test flute\nLyrics:\nق ح ء",
            \App\Services\Pashto\KabuliDari::singerPrompt($legacy));
        $d->save('خیز', 'خِیز', 'خیز', 'خِیز');
        $d->save('امید', 'اُمید', singAs:'اُمید');
        self::assertSame('اُمید خِیز', DariSungSpelling::local('امید خیز'));
        Http::assertNothingSent();
    }

    public function test_final_kabuli_readings_after_dictionary_and_letter_rules(): void
    {
        $this->seed(\Database\Seeders\KabuliDariSeeder::class);
        $this->actingAs(User::factory()->create(['role'=>'admin', 'is_active'=>true]));
        $sample = 'عاشق عَاج عاج‌ها عالم عادت عاقبت ساعت شعار دعا چه کسی چه وقت هر چه خویش سیب';
        foreach (['local', 'prepared'] as $path) {
            $response = $this->postJson('/admin/dari-pronunciation/try-it',
                ['sample'=>$sample, 'seconds'=>180, 'path'=>$path, 'line'=>1])->assertOk();
            foreach (['text', 'four'] as $field) {
                $text = preg_replace('/\s+/u', ' ', $response->json($field));
                self::assertStringContainsString('آشِق آج آج‌ها آلم آدت آقبت', $text);
                self::assertMatchesRegularExpression('/سا[ءع]ت ش[ءع]ار د[ءع]ا/u', $text);
                self::assertSame(3, substr_count($text, 'چِه'));
                self::assertStringContainsString('خویش سیب', $text);
                self::assertDoesNotMatchRegularExpression('/اا|اآ|چَه|[ېۆ]/u', $text);
            }
        }

        $groups = [[], []];
        foreach (array_slice(file(database_path('data/kabuli-dari-approved.tsv'), FILE_IGNORE_NEW_LINES), 1) as $line) {
            [$word, $marked, $latin, , $reading] = explode("\t", $line);
            $open = preg_match('/[ēō]/u', $latin);
            if (count($groups[$open]) >= 100 || $word === 'می' || str_starts_with($word, 'عا')) continue;
            self::assertSame(substr_count($latin, 'ē'), substr_count($reading, 'ې'));
            self::assertSame(substr_count($latin, 'ō'), substr_count($reading, 'ۆ'));
            $groups[$open][$word] = $marked;
        }
        foreach ($groups as $pairs) {
            self::assertCount(100, $pairs);
            foreach (array_chunk($pairs, 8, true) as $chunk) {
                $input = implode(' ', array_keys($chunk));
                $expected = implode(' ', $chunk);
                foreach ([true, false] as $four) {
                    self::assertSame($expected, DariSungSpelling::local($input, four:$four));
                    $result = app(SingingPipeline::class)->prepare($input, 60, '', null, [],
                        language:'fa_af', mark:false, four:$four);
                    self::assertSame($expected, $result['lyrics']);
                }
            }
        }
        Http::assertNothingSent();
    }

    public function test_kabuli_vowels_are_consistent_without_changing_the_iranian_route(): void
    {
        $source = 'رُوْز اِمْرُوز کُوْه گُوش دُوست رُوْی مُوی بُوی زُور پِیْش دِیر هِیچ بِی سِیْر';
        $plain = ['kabuli_vowels' => 'plain', 'safety'=>['phrases'=>false]];
        self::assertSame('روز اِمروز کوه گوش دوست روی موی بوی زور پیش دیر هیچ بی سیر', DariSungSpelling::render($source, $plain));
        self::assertSame('پِیر شِیرین زِیبا دِیدن دُور نُور خُوب بُود', DariSungSpelling::render('پِیر شِیرین زِیبا دِیدن دُور نُور خُوب بُود', $plain));
        self::assertSame('روی روی روی دیر دیر پیش پیش', DariSungSpelling::render('رُوی روی رُوْی دِیر دیر پیش پِیْش', $plain));
        self::assertSame('دۆست‌هایم پېشِ', DariSungSpelling::render('دُوست‌هایم پِیشِ', ['kabuli_vowels'=>'distinct']));
        self::assertSame('دےر روز', DariSungSpelling::render('دِیر رُوز', ['kabuli_vowels'=>'yeh']));
        self::assertSame('چِه کسی چِه وقت اگرچه بچه کوچه', DariSungSpelling::render('چَه کسی چه وقت اگرچه بچه کوچه', $plain));
        self::assertSame('آشِق آج آلم آدت آقبت', DariSungSpelling::render('عاشق عَاج عالم عادت عاقبت', $plain));
        self::assertSame('آج‌ها آب اَتْر', DariSungSpelling::render('عَاج‌ها عآب عِطر', $plain));
        self::assertSame('سَنگ سَنگِ سَنگ', DariSungSpelling::render('سَنگ سِنگِ سُنگ', $plain));
        self::assertSame('شیر شِیر', DariSungSpelling::render('شیر شِیر', $plain));
        self::assertFalse(SingingPipeline::applies('fa_ir', 60, true));
    }

    public function test_kabuli_wine_and_prefix_use_different_readings_for_both_singers(): void
    {
        $d = new WordDictionary('fa_af');
        DB::table('dari_words')->where('word', 'می')->delete();
        $d->save('می', 'مَی', null, 'مَی');
        $source = "می روم نمی‌روم میروم نمی روم می‌رسد میوه میز میان می سرخ";
        foreach ([true,false] as $four) {
            $result = app(SingingPipeline::class)->prepare($source, 60, '', null, [], language:'fa_af', mark:false, four:$four);
            self::assertSame('می روم نَمی‌روم میروم نَمی روم می‌رسد میوَه میز میان مَی سرخ', $result['lyrics']);
            $verbs = app(SingingPipeline::class)->prepare('می کشانی می نشانی', 60, '', null, [], language:'fa_af', mark:false, four:$four);
            self::assertSame('می کشانی می نشانی', $verbs['lyrics']);
            self::assertSame($source, $result['original']);
        }
        $this->assertDatabaseHas('dari_words', ['word'=>'می', 'source'=>'admin', 'sing_as'=>'مَی']);
        Http::assertNothingSent();
    }

    public function test_kabuli_agreement_and_admin_vowel_setting_are_dari_only(): void
    {
        $owner = User::factory()->create(['role'=>'admin', 'is_active'=>true]);
        $this->actingAs($owner);
        $settings = app(AdminSettingsService::class);
        $other = $settings->pashtoControls('ps');
        $d = new WordDictionary('fa_af');
        foreach (['برگ'=>'verified','برگها'=>'waiting'] as $word=>$status) {
            DB::table('dari_words')->where('word',$word)->delete();
            $marked = 'بَ'.mb_substr($word,1);
            DB::table('dari_words')->insert(['word'=>$word, 'base_form'=>$word, 'source'=>'suggest', 'marked'=>$marked,
                'review_readings'=>json_encode(['kabuli'=>compact('status','marked')+['latin'=>'barg']])]);
        }
        self::assertSame(['برگ'], array_keys($d->lookup('برگ برگها')));
        $this->get('/admin/pronunciation/dari?source=admin&search=برگ')->assertOk()->assertSee('barg');
        $this->get('/admin/pronunciation/dari?source=learned&search=برگ')->assertOk()->assertDontSee('barg');
        $this->get('/admin/pronunciation/dari?source=waiting')->assertOk()->assertSee('barg')->assertSee('kabuli_vowels');
        $this->postJson('/admin/dari-pronunciation/settings', ['kabuli_vowels'=>'invalid'])->assertUnprocessable();
        foreach (['distinct'=>'رۆز پېش مې روم', 'yeh'=>'روز پےش مے روم', 'plain'=>'روز پیش می روم'] as $value=>$expected) {
            $this->postJson('/admin/dari-pronunciation/settings', ['kabuli_vowels'=>$value])->assertOk();
            self::assertSame($expected, DariSungSpelling::local('روز پیش می روم'));
        }
        self::assertSame($other, $settings->pashtoControls('ps'));
        $d->save('برگ', 'بِرگ', 'برگ', 'بِرگ');
        self::assertSame('بِرگ',DariSungSpelling::local('بَرگ'));
        Http::assertNothingSent();
    }

    public function test_dari_base_form_protects_imports_and_keeps_the_approved_joiner_choice(): void
    {
        DB::table('dari_words')->where('source', 'suggest')->update(['source' => 'admin']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $d = new WordDictionary('fa_af');
        $d->save('کتاب', 'کِتاب');
        $this->postJson('/admin/dari-pronunciation/words', ['word' => 'كِتـابُ'])->assertUnprocessable()
            ->assertJsonPath('errors.existing_word.0', 'کتاب');
        self::assertSame('کی', $d->baseForm("ك\u{200C}ي"));
        self::assertNotNull($d->importWord('كِتاب', 'كِتاب', 'کتاب'));
        self::assertSame('کِتاب', $d->lookup('كتاب')['کتاب']['marked']);
        self::assertCount(0, $d->duplicateGroups());
        foreach (['میروم', 'می‌روم'] as $spelling) {
            self::assertSame('مې‌رَوَم', $d->lookup($spelling)['میروم']['sing_as']);
        }
    }

    public function test_pashto_initial_s_rule_never_changes_dari(): void
    {
        $line = 'سْپِین';
        Http::fake(['https://api.openai.com/*' => fn (Request $request) => $this->openAi($line)]);
        $prepared = app(SingingPipeline::class)->prepare($line, 60, '', null, [], language: 'fa_af');
        self::assertArrayNotHasKey('spoken-s', $prepared['marking']['rules_sent']);
        self::assertStringStartsWith('سْ', $prepared['lyrics']);
    }

    public function test_existing_dari_singing_bytes_are_unchanged_at_all_lengths(): void
    {
        DB::table('dari_words')->where('source', 'suggest')->update(['source' => 'admin']);
        $source = "خانه شاه آه\nخیال عشق عمر صبح";
        $marked = "خَانَه شَاهْ آهْ\nخَیَالْ عِشْقْ عُمَرْ صُبْحْ";
        Http::fake(['https://api.openai.com/*' => fn (Request $request) => $this->openAi($marked)]);
        foreach ([30, 60, 180] as $seconds) {
            $prepared = app(SingingPipeline::class)->prepare($source, $seconds, '', null, [], language: 'fa_af');
            self::assertSame($source, $prepared['original']);
            self::assertArrayNotHasKey('spoken-cluster', $prepared['marking']['rules_sent']);
            self::assertArrayNotHasKey('local_rules', $prepared['marking']);
            // Captured from the pre-Pashto pipeline at 446a47e with the same fake response.
            self::assertSame('57111ffdc4627ff958539a8462c2149eb806473c6e1557846d584da13775f8ed',
                hash('sha256', $prepared['lyrics']), 'Dari singing text at '.$seconds.' seconds');
        }
    }

    public function test_admin_controls_and_dictionary_are_separate_from_pashto(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = User::factory()->create(['is_active' => true]);
        $settings = app(AdminSettingsService::class);
        $pashto = $settings->pashtoPronunciation();
        foreach ([30, 60, 180] as $length) {
            self::assertTrue(SingingPipeline::applies('fa_af', $length, true));
            self::assertTrue(SingingPipeline::applies('fa_af', $length));
        }
        self::assertFalse(SingingPipeline::applies('fa_ir', 60, true));
        $this->actingAs($member)->get('/admin/pronunciation/dari')->assertForbidden();
        $this->actingAs($admin)->get('/admin/pronunciation/dari')->assertOk()
            ->assertSee('Moved to Songs and pronunciation')->assertSee('/admin/dari-pronunciation/words', false);
        $this->get('/admin/songs-and-pronunciation?language=fa_af')->assertOk()->assertSee('Admins only');
        $this->postJson('/admin/dari-pronunciation/settings', ['lengths' => [30 => false, 60 => true, 180 => true], 'audience' => 'all'])->assertOk();
        self::assertTrue(SingingPipeline::applies('fa_af', 60));
        self::assertFalse(SingingPipeline::applies('fa_af', 30));
        $this->postJson('/admin/dari-pronunciation/settings', ['lengths' => [30 => false, 60 => true, 180 => true], 'audience' => 'admin'])->assertOk();
        self::assertFalse(SingingPipeline::applies('fa_af', 30, true));
        self::assertFalse(SingingPipeline::applies('fa_af', 60));
        self::assertTrue(SingingPipeline::applies('fa_af', 60, true));
        self::assertSame($pashto, $settings->pashtoPronunciation());
        $this->postJson('/admin/dari-pronunciation/rules', ['text' => 'Mark ezafe with zer.', 'enabled' => true])->assertOk();
        self::assertCount(1, $settings->pashtoControls('fa_af')['rules']);
        $this->putJson('/admin/dari-pronunciation/words/شیر', ['word' => 'شیر', 'marked' => 'شِیر', 'sing_as' => 'شېر'])->assertOk();
        $this->assertDatabaseHas('dari_words', ['word' => 'شیر', 'sing_as' => 'شېر']);
        $this->assertDatabaseMissing('pashto_words', ['word' => 'شیر']);
        $this->postJson('/admin/dari-pronunciation/words/not-guided', ['word' => 'شیر', 'confirmed' => true])->assertOk();
        self::assertSame([], (new WordDictionary('fa_af'))->lookup('شیر'));
        $this->assertDatabaseHas('dari_words', ['word' => 'شیر', 'source' => WordDictionary::NOT_GUIDED]);
    }

    public function test_admin_can_choose_two_different_configured_marking_providers(): void
    {
        config(['ai.pashto.claude_key' => 'synthetic']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get('/admin/songs-and-pronunciation?language=fa_af')->assertOk()
            ->assertSee('Main provider')->assertSee('Backup provider')->assertSee('Claude Fable 5.2');
        $lengths = ['lengths' => [30 => true, 60 => true, 180 => true], 'audience' => 'admin'];
        $this->postJson('/admin/dari-pronunciation/settings', $lengths + [
            'main_provider' => 'claude', 'backup_provider' => 'claude',
        ])->assertUnprocessable();
        $this->postJson('/admin/dari-pronunciation/settings', $lengths + [
            'main_provider' => 'claude', 'backup_provider' => 'gemini',
        ])->assertOk();
        self::assertSame(['main' => 'claude', 'backup' => 'gemini'],
            app(AdminSettingsService::class)->harakatProviders('fa_af'));
        self::assertSame(['main' => 'openai', 'backup' => 'gemini'],
            app(AdminSettingsService::class)->harakatProviders('ps'));
    }

    public function test_unprepared_lyrics_cannot_reach_lyria(): void
    {
        Http::fake();
        foreach (['ps', 'fa_af', 'ur'] as $code) {
            try {
                app(\App\Services\AI\LyriaProvider::class)->generateMusic([
                    'language' => $code, 'lyrics' => 'ښکلی وطن', 'pashto_singing' => true, 'dari_pronunciation' => true,
                ]);
                self::fail('The provider accepted unprepared lyrics.');
            } catch (\LogicException $exception) {
                self::assertStringContainsString('without pronunciation', $exception->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_latin_lyrics_are_converted_before_normal_marking_and_keep_display_text(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'credit_balance' => 1000]));
        Queue::fake();
        $roman = 'Ta chi Gul ghware Gul';
        $converted = 'ته چې ګل غواړې ګل';
        Http::fake([
            'https://api.openai.com/v1/responses' => fn (Request $r) => $this->openAi(
                $r['input'] === $roman ? $converted : 'تَه چې ګُل غواړې ګُل'),
            'https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []]),
        ]);
        $this->post(route('create.song'), ['visibility' => 'private', 'lyrics' => $roman,
            'language' => 'ps', 'submission_token' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasNoErrors();
        app()->call([Queue::pushed(GenerateSongJob::class)->sole(), 'handle']);
        $job = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        self::assertSame($roman, $job->clip->lyrics_input);
        self::assertSame($converted, $job->request_metadata['pronunciation']['conversion']);
        self::assertSame($converted, $job->request_metadata['pashto_singing']['ai_harakat'][0]['input']);
        self::assertFalse($job->request_metadata['pashto_skipped_for_language']);
        self::assertStringNotContainsString($roman, $job->request_metadata['lyrics_sent_to_lyria']);
    }

    public function test_latin_dari_keeps_line_boundaries_and_uses_backup(): void
    {
        $input = "[Verse 1]\nDel e man\nBahaar";
        $converted = "[Verse 1]\nدل من\nبهار";
        Http::fake([
            'https://api.openai.com/*' => $this->openAi('دل'),
            'https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
                ['text' => json_encode(['marked_lyrics' => $converted])],
            ]]]]]),
        ]);
        $decision = new \App\Services\Pashto\SongPronunciation($input, 'fa_af', 60, false, []);
        self::assertSame($converted, $decision->source);
        self::assertSame('Bahaar', $decision->captions($input, 'بهار'));
        self::assertTrue($decision->enabled);
        self::assertStringContainsString('invalid transliteration', implode(' ', $decision->report()['issues']));
        Http::assertSentCount(2);
    }

    public function test_conversion_failure_retains_source_and_records_both_causes(): void
    {
        Http::fake(['https://api.openai.com/*' => Http::response([], 429),
            'https://generativelanguage.googleapis.com/*' => Http::response([], 503)]);
        $decision = new \App\Services\Pashto\SongPronunciation('Ta chi Gul ghware Gul', 'ps', 60, false, []);
        self::assertSame('Ta chi Gul ghware Gul', $decision->source);
        self::assertTrue($decision->skipPashto);
        self::assertSame(1, $decision->report()['partial']);
        self::assertCount(4, $decision->report()['issues']);
        Http::assertSentCount(2);
    }

    public function test_empty_marking_uses_backup_and_reports_the_reason(): void
    {
        Http::fake([
            'https://api.openai.com/*' => $this->openAi(''),
            'https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
                ['text' => json_encode(['marked_lyrics' => 'نَن رَاغَلی'])],
            ]]]]]),
        ]);
        $decision = new \App\Services\Pashto\SongPronunciation('نن راغلی', 'ps', 60, false, []);
        $result = $decision->prepare('نن راغلی', 60, '', null, []);
        self::assertSame('gemini', $result['marking']['chunks'][0]['provider']);
        self::assertContains('Chunk 1: openai empty result', $decision->report()['issues']);
        // The empty response has no score. The backup's valid but low result gets one coverage retry.
        self::assertSame(['openai', 'gemini', 'gemini'], array_column($result['marking']['chunks'][0]['attempts'], 'provider'));
        Http::assertSentCount(3);
    }

    public function test_missing_keys_do_not_disable_dictionary_letter_rules_or_final_readings(): void
    {
        config(['ai.pashto.openai_key' => '', 'ai.gemini.api_key' => '']);
        (new WordDictionary('fa_af'))->save('شیر', 'شِیر', 'شیر', singAs: 'شېر');
        $decision = new \App\Services\Pashto\SongPronunciation('شیر و صبر', 'fa_af', 60, false, []);
        $prepared = $decision->prepare('شیر و صبر', 60, '', null, [], language: 'fa_af');
        self::assertStringContainsString('شیر', $prepared['lyrics']);
        self::assertStringContainsString('سَبر', $prepared['lyrics']);
        self::assertStringContainsString('openai missing key', implode(' ', $decision->report()['issues']));
        self::assertStringContainsString('gemini missing key', implode(' ', $decision->report()['issues']));
        Http::assertNothingSent();
    }

    public static function lengths(): iterable
    {
        foreach ([30, 60, 180] as $seconds) {
            yield ['ps', 'ps', $seconds];
            yield ['fa_af', 'fa_af', $seconds];
        }
        yield ['fa_af', 'ps', 60];
        yield ['ps', 'fa_af', 60];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('lengths')]
    public function test_member_marking_and_outbound_route(string $chosen, string $expected, int $seconds): void
    {
        DB::table('dari_words')->where('source', 'suggest')->update(['source' => 'admin']);
        $this->actingAs(User::factory()->create(['is_active' => true, 'credit_balance' => 1000, 'last_country' => 'AF']));
        Queue::fake();
        DB::table('admin_settings')->updateOrInsert(['key' => 'create_v2_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Create v2']);
        $ps = $expected === 'ps';
        $source = $ps ? 'نن راغلی دی دوستان' : 'این باغ من از گل است';
        Http::fake([
            'https://api.openai.com/v1/responses' => fn (Request $r) => $this->openAi(strtr($r['input'], ['نن' => 'نَن', 'باغ' => 'باغِ'])),
            'https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [], 'steps' => []]),
        ]);
        $this->post(route('create.song'), [
            'visibility' => 'private', 'lyrics' => $source, 'language' => $chosen, 'song_length' => $seconds,
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasNoErrors();
        app()->call([Queue::pushed(GenerateSongJob::class)->sole(), 'handle']);
        $job = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        $meta = $job->request_metadata;
        self::assertSame($source, $job->clip->lyrics_input);
        self::assertSame($expected, $meta['singing_language']);
        self::assertSame($seconds, $meta['requested_duration']);
        self::assertSame($ps && $seconds !== 30, $meta['effective_model'] === SingingPipeline::MODEL);
        $data = $meta[$ps ? 'pashto_singing' : 'dari_pronunciation'];
        self::assertStringContainsString($ps ? 'نَن' : 'باغِ', $data['ai_harakat'][0]['output']);
        if (! $ps) {
            self::assertGreaterThan(0, $data['completeness']);
            self::assertArrayHasKey('letter_rule_words', $data);
        }
    }

    public function test_job_details_keep_contextual_readings_in_both_languages(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true, 'credit_balance' => 1000]));
        Queue::fake();
        $d = new WordDictionary('fa_af');
        $d->removeGuidance('گل');
        (new \App\Services\Pashto\TwoMeanings($d))->save('گل', [
            ['marked' => 'گِل', 'hint' => 'mud'], ['marked' => 'گُل', 'hint' => 'flower'],
        ], true);
        Http::fake([
            'https://api.openai.com/v1/responses' => fn (Request $r) => $this->openAi(strtr($r['input'], ['خوله' => 'خُوله', 'گل' => 'گُل'])),
            'https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []]),
        ]);
        foreach (['ps' => 'زما خوله خلاصه ده', 'fa_af' => 'این باغ من از گل است'] as $language => $source) {
            $this->post(route('create.song'), [
                'visibility' => 'private', 'lyrics' => $source, 'language' => $language, 'song_length' => 60,
                'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            ])->assertSessionHasNoErrors();
            app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
        }
        $details = $this->get('/admin/jobs')->assertOk();
        $text = strip_tags($details->getContent());
        self::assertTrue(str_contains($text, 'Two meanings: خوله → خُوله (mouth)'));
        self::assertTrue(str_contains($text, 'Two meanings: گل → گُل (flower)'));
    }

    public function test_valid_marking_and_admin_override_reach_the_enabled_dari_song(): void
    {
        DB::table('dari_words')->where('source', 'suggest')->update(['source' => 'admin']);
        DB::table('dari_words')->insert(['word' => 'شیر', 'source' => 'learned', 'marked' => 'شُیر']);
        (new WordDictionary('fa_af'))->save('شیر', 'شِیر', 'شیر', singAs: 'شېر');
        $this->actingAs(User::factory()->create([
            'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'credit_balance' => 1000,
        ]));
        Http::fake([
            'https://api.openai.com/v1/responses' => function (Request $request) {
                self::assertStringContainsString('Kabuli Dari', $request['instructions']);

                if ($request['input'] === 'و') {
                    return $this->openAi('وَ');
                }

                return $this->openAi('باغِ نو و شُیر');
            },
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => function (Request $request) {
                $prompt = data_get($request->data(), 'contents.0.parts.0.text');
                self::assertSame(1, substr_count($prompt, \App\Services\Pashto\KabuliDari::SINGER));
                self::assertStringNotContainsString(\App\Services\Pashto\KabuliDari::RULES, $prompt);
                self::assertStringContainsString('باغِ نَوْ وَ شیر', $prompt);

                return Http::response(['candidates' => []]);
            },
        ]);
        Queue::fake();
        $this->post(route('create.song'), ['visibility' => 'private',
            'title' => 'Synthetic Dari check', 'lyrics' => 'باغ نو و شیر', 'language' => 'fa_af', 'song_length' => 60,
            'submission_token' => '4aa24695-272d-494d-b59f-bb2fd500b2db',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $worker = Queue::pushed(GenerateSongJob::class)->sole();
        app()->call([$worker, 'handle']);
        $song = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        $report = $song->request_metadata['dari_pronunciation'];
        self::assertSame('marked', $report['status']);
        self::assertSame('باغِ نو و شُیر', $report['ai_harakat'][0]['output']);
        $this->assertDatabaseMissing('dari_word_candidates', ['word' => 'شیر']);
        self::assertFalse($report['fallback']);
        self::assertSame(2, $report['dictionary_hits']);
        Http::assertSentCount(3);
    }

    public function test_changed_letters_are_rejected_and_unmarked_lyrics_are_preserved(): void
    {
        DB::table('dari_words')->where('source', 'suggest')->update(['source' => 'admin']);
        Http::fake([
            'https://api.openai.com/v1/responses' => $this->openAi('داغِ نو'),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode(['marked_lyrics' => 'باغِ تو'])]]]]],
            ]),
        ]);

        $prepared = app(SingingPipeline::class)->prepare('باغ نو', 60, '', null, [], language: 'fa_af');
        self::assertSame('باغ نَوْ', $prepared['lyrics']);
        self::assertFalse($prepared['marking']['applied']);
        self::assertTrue($prepared['marking']['fallback']);
        self::assertSame(['openai', 'gemini'], array_column($prepared['marking']['chunks'][0]['attempts'], 'provider'));
        Http::assertSentCount(2);
    }

    public function test_gemini_can_supply_valid_marks_after_an_invalid_openai_response(): void
    {
        DB::table('dari_words')->where('source', 'suggest')->update(['source' => 'admin']);
        Http::fake([
            'https://api.openai.com/v1/responses' => $this->openAi('داغِ نو'),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode(['marked_lyrics' => 'باغِ نَو'])]]]]],
            ]),
        ]);

        $prepared = app(SingingPipeline::class)->prepare('باغ نو', 60, '', null, [], language: 'fa_af');
        self::assertSame('باغِ نَوْ', $prepared['lyrics']);
        self::assertTrue($prepared['marking']['fallback_provider']);
        self::assertFalse($prepared['marking']['fallback']);
        Http::assertSentCount(2);
    }

    public function test_kabuli_final_heh_and_guided_readings_reach_the_prompt(): void
    {
        DB::table('dari_words')->whereIn('word', ['خنده', 'بچه', 'کوه'])->update(['source' => 'admin']);
        DB::table('dari_words')->where('word', 'کوه')->update(['sing_as' => 'کۆهْ']);
        Http::fake([
            'https://api.openai.com/v1/responses' => function (Request $request) {
                foreach (["Kasra (zer) = 'i'", "Ezafe = '-i'", 'majhul', 'verb prefix', 'Keep ق and غ distinct'] as $rule) {
                    self::assertStringContainsString($rule, $request['instructions']);
                }

                if ($request['input'] === "در\nبر\nو\nراه") {
                    return $this->openAi("دَر\nبَر\nوَ\nراهْ");
                }

                return $this->openAi('خندِه در خانِه، بچه بر کوه و راه');
            },
        ]);
        $source = 'خنده در خانه، بچه بر کوه و راه';
        $prepared = app(SingingPipeline::class)->prepare($source, 60, '', null, [], language: 'fa_af');
        self::assertSame('خندَه در خانَه، بچَه بر کوه و راه', $prepared['after_harakat']);
        self::assertSame('خَندَه دَر خانَه، بَچَه بَر کوهْ وَ راهْ', $prepared['lyrics']);
        self::assertStringNotContainsString("Fatha (zabar) before final silent ه = 'a'", $prepared['prompt']);
        self::assertStringNotContainsString("Ezafe = '-i'", $prepared['prompt']);
        self::assertSame($source, $prepared['original']);
        Http::assertSentCount(2);
    }

    public function test_dari_fills_unique_missing_words_and_sends_only_the_remainder_to_backup(): void
    {
        $source = 'باغ لب باغ را با ما تا این آن او از';
        Http::fake([
            'https://api.openai.com/*' => fn (Request $request) => $this->openAi(
                $request['input'] === "باغ\nلب" ? "باغْ\nلب" : $source.'ْ'
            ),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode(['marked_lyrics' => 'لَب'])]]]]],
            ]),
        ]);
        $prepared = app(SingingPipeline::class)->prepare($source, 60, '', null, [], language: 'fa_af');
        self::assertSame('باغْ لَب باغْ را با ما تا این آن او ازْ', $prepared['lyrics']);
        self::assertTrue($prepared['marking']['fallback_provider']);
        self::assertSame(0, $prepared['marking']['missing_count']);
        Http::assertSentCount(3);
    }

    public function test_dari_prefixes_preserve_the_stem_marks_and_non_verbs(): void
    {
        self::assertSame('مې‌گُویی نَمې‌شَوَد مېرَوَم مې رَفْت میوه میهن میان میدان میز',
            \App\Services\Pashto\KabuliDari::verbPrefixes('مِی‌گُویی نَمِی‌شَوَد میرَوَم می رَفْت میوه میهن میان میدان میز'));
    }

    public function test_final_heh_is_marked_even_when_the_model_response_is_invalid(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => $this->openAi('نوشتم'),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-*:generateContent' => Http::response([], 503),
        ]);
        $prepared = app(SingingPipeline::class)->prepare('پرده و هْ', 60, '', null, [], language: 'fa_af');
        self::assertSame('پردَه و هْ', $prepared['lyrics']);
        self::assertTrue($prepared['marking']['fallback']);
        Http::assertSentCount(2);
    }

    public function test_seed_suggestions_can_be_edited_approved_and_deleted(): void
    {
        $this->assertDatabaseCount('dari_words', 150);
        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($owner)->get('/admin/pronunciation/dari?source=suggest&search=روز')->assertOk()
            ->assertSee('Suggested')->assertSee('رۆز')->assertSee('Approve');
        $this->putJson('/admin/dari-pronunciation/words/روز', [
            'word' => 'روز', 'marked' => 'رُوز', 'sing_as' => 'رۆزْ', 'suggestion' => true,
        ])->assertOk();
        $this->postJson('/admin/dari-pronunciation/words/suggestion', ['word' => 'روز'])->assertUnprocessable();
        $this->assertDatabaseHas('dari_words', ['word' => 'روز', 'source' => 'admin', 'sing_as' => 'رۆزْ']);
        $this->assertDatabaseMissing('dari_words', ['word' => 'روز', 'source' => WordDictionary::SUGGESTED]);
        $this->deleteJson('/admin/dari-pronunciation/words/suggestion', ['word' => 'روزانه', 'confirmed' => true])->assertOk();
        $this->assertDatabaseMissing('dari_words', ['word' => 'روزانه']);
    }

    public function test_a_reading_learns_after_three_distinct_poems(): void
    {
        $dictionary = new WordDictionary('fa_af');
        $user = User::factory()->create();
        foreach (['باغ نو', 'باغ نو', 'باغ روشن', 'باغ زیبا'] as $index => $poem) {
            $job = GenerationJob::create(['user_id' => $user->id, 'job_class' => GenerateSongJob::class, 'status' => 'done']);
            $dictionary->recordSong($job->id, $poem, 'باغِ');
            if ($index < 3) {
                $this->assertDatabaseMissing('dari_words', ['word' => 'باغ', 'source' => 'learned']);
            }
        }
        $this->assertDatabaseHas('dari_words', ['word' => 'باغ', 'source' => 'learned', 'marked' => 'باغِ', 'seen_count' => 3]);
    }

    public function test_kabuli_import_approves_only_new_words_and_preserves_existing_readings(): void
    {
        $this->seed(\Database\Seeders\KabuliDariSeeder::class);
        $approved = DB::table('dari_words')->where('source', 'admin');
        self::assertSame(795, $approved->count());
        self::assertSame(795, (clone $approved)->distinct()->count('word'));
        self::assertSame(0, (clone $approved)->whereIn('word', ['آیینه', 'شیشه', 'که'])->count());
        $dictionary = new WordDictionary('fa_af');
        $words = $dictionary->lookup('دیوانه دلسوز می‌خندم');
        self::assertSame('دېوانَه', $words['دیوانه']['sing_as']);
        self::assertSame('دِلْسۆزْ', $words['دلسوز']['sing_as']);
        self::assertSame('مې‌خَنْدَم', $words['میخندم']['sing_as']);

        $dictionary->save('دیوانه', 'دِیوانَه', 'دیوانه');
        (clone $approved)->where('word', 'قلم')->update(['source' => 'learned']);
        $this->seed(\Database\Seeders\KabuliDariSeeder::class);
        self::assertSame('دِیوانَه', $dictionary->lookup('دیوانه')['دیوانه']['marked']);
        self::assertSame([], $dictionary->lookup('قلم'));
        self::assertSame('learned', $dictionary->existing('قلم')->source);
        self::assertSame(794, $approved->count());
    }

    public function test_owner_can_compare_and_choose_a_dari_reading(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get('/admin/pronunciation/dari')->assertOk()
            ->assertSeeTextInOrder(['Needs owner review (3)', 'Your version', 'AI version', 'shēsha', 'shīsha']);
        $this->post('/admin/dari-pronunciation/words', [
            'word' => 'شیشه', 'marked' => 'شیشَه', 'sing_as' => 'شېشَه',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('dari_words', ['word' => 'شیشه', 'source' => 'admin', 'sing_as' => 'شېشَه']);
        $this->get('/admin/pronunciation/dari')->assertOk()
            ->assertSeeText('Needs owner review (2)')->assertDontSeeText('shīsha');
    }

    public function test_dari_sung_spelling_follows_the_dictionary_and_keeps_the_source(): void
    {
        $dictionary = new WordDictionary('fa_af');
        $dictionary->save('حدیث', 'حَدیث', singAs: 'حَدېث');
        app(AdminSettingsService::class)->updatePashtoPronunciation('test', fn ($saved) => ['audience' => 'admin'] + $saved, 'fa_af');
        $source = 'حضور بغض ظلم صبر طلوع حدیث عشق قلم';
        $marked = 'حُضور بُغْض ظُلْم صَبْر طُلوع حَدیث عِشْق قَلَم';
        Http::fake(['https://api.openai.com/v1/responses' => $this->openAi($marked)]);
        $result = app(SingingPipeline::class)->prepare($source, 60, '', null, [], language: 'fa_af');

        self::assertSame($source, $result['original']);
        self::assertSame($marked, $result['after_harakat']);
        self::assertSame('هُزور بُغز زُلم سَبر تُلو حَدیث اِشْق قَلَم', $result['lyrics']);
        self::assertStringContainsString($result['lyrics'], $result['prompt']);
        self::assertStringContainsString(\App\Services\Pashto\KabuliDari::SINGER, $result['prompt']);
        self::assertStringNotContainsString('Afghan Kabuli q', $result['prompt']);
        self::assertSame('حَدېث', $dictionary->lookup('حدیث')['حدیث']['sing_as']);
        Http::assertSentCount(1);
    }

    public function test_dari_sung_spelling_keeps_vowels_and_every_word_across_long_lines(): void
    {
        self::assertSame('هُزورِ بُغزِ سَدا زَره ت', DariSungSpelling::render('حُضورِ بُغْضِ صَداً ذَرهٌ ط'));
        self::assertSame('اِلم مَءنی دُءا سابت زاهر زَر تَن', DariSungSpelling::render('عِلم مَعنی دُعا ثابت ظاهر ضَر طَن'));
        $line = 'یک دو سه چهار پنج، شش هفت هشت نه ده یازده دوازده سیزده';
        $source = $line."\n\n".str_repeat('مې‌روم ', 79);
        $sung = DariSungSpelling::render($source, ['kabuli_vowels'=>'distinct']);
        self::assertStringStartsWith("یک دو سه چهار پنج،\nشش", $sung);
        self::assertSame(WordDictionary::words($source), WordDictionary::words($sung));
        self::assertStringContainsString("\n\n", $sung);
        foreach (explode("\n", $sung) as $phrase) {
            self::assertLessThanOrEqual(12, count(WordDictionary::words($phrase)));
        }
    }

    public function test_member_dari_song_uses_local_spelling_when_admin_rolls_back(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'credit_balance' => 100]));
        (new WordDictionary('fa_af'))->save('عشق', 'عِشق', singAs: 'عِشق');
        $source = 'حضور و بغض، عشق و صبر';
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => function (Request $request) {
            self::assertStringContainsString('هُزور و بُغز، عِشق و سَبر', data_get($request->data(), 'contents.0.parts.0.text'));

            return Http::response(['candidates' => []]);
        }]);
        Queue::fake();
        $this->post(route('create.song'), ['visibility' => 'private',
            'lyrics' => $source, 'language' => 'fa_af', 'submission_token' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasNoErrors();
        app()->call([Queue::pushed(GenerateSongJob::class)->sole(), 'handle']);
        $song = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        self::assertSame($source, $song->clip->lyrics_input);
        self::assertStringContainsString('هُزور و بُغز، عِشق و سَبر', $song->request_metadata['lyrics_sent_to_lyria']);
        Http::assertSentCount(1);
    }

    public function test_shortened_dari_reel_uses_selected_original_lines(): void
    {
        \Illuminate\Support\Facades\Storage::fake('media_private');
        $this->actingAs(User::factory()->create(['is_active' => true, 'credit_balance' => 100]));
        DB::table('admin_settings')->updateOrInsert(['key' => 'create_v2_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Create v2']);
        $source = implode("\n\n", array_fill(0, 5, 'حضور تو در دلم نور و صفاست'));
        $audio = new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi',
            '-i', 'sine=frequency=440:duration=3', '-f', 'mp3', 'pipe:1']);
        $audio->mustRun();
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response([
            'candidates' => [['content' => ['parts' => [['inlineData' => [
                'mimeType' => 'audio/mp3', 'data' => base64_encode($audio->getOutput()),
            ]]]]]],
        ])]);
        Queue::fake();
        $this->post(route('create.song'), ['visibility' => 'private',
            'lyrics' => $source, 'language' => 'fa_af', 'song_length' => 30,
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasNoErrors();
        app()->call([Queue::pushed(GenerateSongJob::class)->sole(), 'handle']);
        $job = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        self::assertSame('done', $job->status);
        self::assertSame($source, $job->clip->lyrics_input);
        $selected = $job->request_metadata['song_first_lyrics']['lyrics'];
        self::assertStringContainsString('حضور', $selected);
        self::assertStringContainsString('هُزور', $job->request_metadata['lyrics_sent_to_lyria']);
        self::assertSame($selected, \App\Services\Reels\ClipLyricTiming::lyrics($job->clip));
    }

    public function test_final_h_is_consonantal_and_final_ayn_adds_no_vowel(): void
    {
        self::assertSame('هُزور سُبْح، رُوحْ وازحِ فَتْح!', DariSungSpelling::render('حضور صُبْح، رُوحْ واضحِ فَتْح!'));
        self::assertSame('هَق هَسَن هَسَح', DariSungSpelling::render('حَق حَسَن حَسَح'));
        self::assertSame('تُلو شُرو شَمْءْ', DariSungSpelling::render('طُلوعْ شُروعَ شَمْع'));
        self::assertSame('رُوح‌هَا', DariSungSpelling::render('رُوح‌هَا'));
    }

    public function test_final_consonant_readings_reach_both_dari_paths_without_changing_originals(): void
    {
        $seeder = \Database\Seeders\DariFinalConsonantsSeeder::class;
        $this->seed($seeder);
        $this->seed($seeder);
        $source = 'صبح روح صلح فتح شمع شروع';
        $sung = 'سُبْح رُوح سُلْح فَتْح شَمْءْ شُرو';
        $entries = (new WordDictionary('fa_af'))->lookup($source);
        self::assertCount(6, $entries);
        self::assertSame($sung, DariSungSpelling::local($source));
        self::assertSame('سُبْح', DariSungSpelling::local('صبحِ'));
        $prepared = app(SingingPipeline::class)->prepare($source, 60, '', null, [], language: 'fa_af');
        self::assertSame($source, $prepared['original']);
        self::assertSame($sung, $prepared['lyrics']);
        self::assertStringContainsString($sung, $prepared['prompt']);
        self::assertStringNotContainsString('pronounce ح as a clear h', $prepared['prompt']);
        Http::assertNothingSent();
    }

    private function coverageSample(int $marks): string
    {
        return str_repeat('بَ', $marks).str_repeat('ب', 101 - $marks);
    }

    private function backupMarking(string $marked): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => json_encode(['marked_lyrics' => $marked])],
        ]]]]]);
    }

    public function test_harakat_minimum_uses_the_song_score_and_only_retries_low_chunks(): void
    {
        $source = $this->coverageSample(0);
        $high = $this->coverageSample(94);
        $low = $this->coverageSample(41);
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => $this->openAi(
                str_replace($source, substr_count($r['input'], $source) === 2 ? $low : $high, $r['input'])
            ),
            'https://generativelanguage.googleapis.com/*' => fn () => $this->backupMarking($high."\n".$high),
        ]);
        $mark = fn ($text) => app(\App\Services\Pashto\Harakat::class)->apply($text, [], minimum: 80);
        self::assertEquals(94, $mark($source)['completeness']);
        Http::assertSentCount(1);
        $result = $mark($source."\n".$source."\n".$source."\n".$source."\n".$source);
        self::assertSame([1, 2], array_map(fn ($chunk) => count($chunk['attempts']), $result['chunks']));
        self::assertSame(['openai', 'gemini'], array_column($result['chunks'], 'provider'));
        self::assertSame($high."\n".$high, $result['ai_harakat'][1]['output']);
        self::assertSame(5, substr_count($result['text'], $high));
        Http::assertSentCount(4);
    }

    public function test_harakat_minimum_does_not_retry_at_the_threshold_or_for_preview(): void
    {
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => $this->openAi(str_replace(
                $this->coverageSample(0), $this->coverageSample(substr_count($r['input'], "\n") === 2 ? 94 : 59), $r['input']
            )),
        ]);
        $marker = app(\App\Services\Pashto\Harakat::class);
        $source = $this->coverageSample(0);
        $result = $marker->apply(implode("\n", array_fill(0, 5, $source)), [], minimum: 80);
        self::assertEquals(80, $result['completeness']);
        self::assertSame([94.0, 59.0], array_column($result['chunks'], 'completeness'));
        $marker->apply($source, [], preview: true, minimum: 80);
        Http::assertSentCount(3);
    }

    public function test_harakat_minimum_preserves_the_first_copy_on_backup_failure(): void
    {
        Http::fake([
            'https://api.openai.com/*' => fn () => $this->openAi($this->coverageSample(41)),
            'https://generativelanguage.googleapis.com/*' => Http::response([], 503),
        ]);
        $marker = app(\App\Services\Pashto\Harakat::class);
        $result = $marker->apply($this->coverageSample(0), [], minimum: 75);
        self::assertSame($this->coverageSample(41), $result['text']);
        self::assertContains('Harakat below 75% after retry (41%)', $result['issues']);
        Http::assertSentCount(2);
    }

    public function test_harakat_minimum_recovers_after_both_initial_providers_time_out(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            if (++$calls <= 2) {
                throw new \Illuminate\Http\Client\ConnectionException('timed out');
            }

            return $this->backupMarking($this->coverageSample(94));
        });
        $result = app(\App\Services\Pashto\Harakat::class)->apply($this->coverageSample(0), [], minimum: 80);
        self::assertSame(3, $calls);
        self::assertSame(['timeout', 'timeout', null], array_column($result['chunks'][0]['attempts'], 'code'));
        self::assertEquals(94, $result['completeness']);
        self::assertSame($this->coverageSample(94), $result['ai_harakat'][0]['output']);
    }

    public function test_harakat_minimum_keeps_the_better_result_for_both_languages(): void
    {
        Http::fake([
            'https://api.openai.com/*' => fn () => $this->openAi($this->coverageSample(41)),
            'https://generativelanguage.googleapis.com/*' => fn () => $this->backupMarking($this->coverageSample(94)),
        ]);
        foreach (['ps', 'fa_af'] as $language) {
            $result = app(\App\Services\Pashto\Harakat::class)->apply($this->coverageSample(0), [], language: $language, minimum: 80);
            self::assertEquals(94, $result['completeness']);
            self::assertSame($this->coverageSample(94), $result['text']);
            self::assertSame(['main', 'backup'], array_column($result['chunks'][0]['attempts'], 'role'));
            self::assertArrayNotHasKey('low_harakat', $result);
        }
        Http::assertSentCount(4);
    }

    public function test_harakat_minimum_still_low_sends_the_best_copy_and_counts_the_job(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'credit_balance' => 1000]));
        Queue::fake();
        Http::fake([
            'https://api.openai.com/*' => fn () => $this->openAi($this->coverageSample(41)),
            'https://generativelanguage.googleapis.com/*' => fn () => $this->backupMarking($this->coverageSample(30)),
        ]);
        $this->post(route('create.song'), ['visibility' => 'private', 'lyrics' => $this->coverageSample(0),
            'language' => 'ps', 'submission_token' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasNoErrors();
        app()->call([Queue::pushed(GenerateSongJob::class)->sole(), 'handle']);
        $meta = GenerationJob::where('job_class', GenerateSongJob::class)->sole()->request_metadata;
        self::assertContains('Harakat below 80% after retry (41%)', $meta['pronunciation']['issues']);
        self::assertStringContainsString($this->coverageSample(41), $meta['lyrics_sent_to_lyria']);
        self::assertSame(1, $meta['pronunciation']['low_harakat']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $this->get('/admin')->assertOk()->assertSee('Low harakat: 1');
    }

    public function test_harakat_minimum_is_validated_and_saved_per_language(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $settings = app(AdminSettingsService::class);
        $data = ['lengths' => [30 => true, 60 => true, 180 => true]];
        self::assertSame(80, $settings->pashtoControls()['harakat_minimum']);
        $this->postJson('/admin/dari-pronunciation/settings', $data + ['audience' => 'all', 'harakat_minimum' => 101])->assertUnprocessable();
        $this->postJson('/admin/dari-pronunciation/settings', $data + ['audience' => 'all', 'harakat_minimum' => 90])->assertOk();
        $this->postJson('/admin/pashto-pronunciation/settings', $data + ['letters' => 'eastern', 'harakat_minimum' => 65])->assertOk();
        self::assertSame(65, $settings->pashtoControls()['harakat_minimum']);
        self::assertSame(90, $settings->pashtoControls('fa_af')['harakat_minimum']);
        $this->get('/admin/songs-and-pronunciation?language=fa_af')->assertOk()->assertSee('name="harakat_minimum"', false);
    }

    private function openAi(string $marked): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $marked])]]]]]);
    }

    public function test_singer_dari_toggle_keeps_old_readings_and_all_advanced_settings(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin','is_active'=>true]));
        $settings = app(AdminSettingsService::class);
        $rows = \App\Services\Pashto\SingingLetters::rows($settings->pashtoControls('fa_af'), 'fa_af');
        $target = route('admin.dari-pronunciation.sounds');
        $index = array_search('ض', array_column($rows, 'letter'), true);
        $revision = $this->postJson($target, [
            'action'=>'toggle', 'index'=>$index, 'singer'=>'four', 'on'=>0, 'revision'=>hash('sha256',json_encode($rows)),
        ])->assertOk()->json('revision');
        $url = route('admin.dari-pronunciation.try-it');
        $input = ['sample'=>'رضا', 'path'=>'prepared', 'seconds'=>180, 'line'=>1];
        $this->postJson($url,$input)->assertOk()->assertJson(['text'=>'رزا','four'=>'رضا']);
        $saved = $settings->pashtoControls('fa_af')['sound_rows'];
        foreach ($saved as &$row) {
            $row['note'] ??= '';
        }
        unset($row);
        $saved[$index]['except'] = 'رضا';
        $this->postJson($target, ['revision'=>$revision,'rows'=>json_encode($saved)])->assertOk();
        $this->postJson($url,$input)->assertOk()->assertJson(['text'=>'رضا','four'=>'رضا']);
        $this->get(route('admin.dari-pronunciation.index'))->assertOk()->assertSee('New singer · On → Off');
        Http::assertNothingSent();
    }

    public function test_dari_local_and_prepared_try_it_use_saved_rows_without_ai(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $rows = \App\Services\Pashto\SingingLetters::rows([], 'fa_af');
        $revision = hash('sha256', json_encode($rows));
        foreach ($rows as &$row) {
            $row['note'] = '';
            if ($row['letter'] === 'ض') {
                $row['enabled'] = false;
            }
        }
        unset($row);
        $this->postJson('/admin/dari-pronunciation/sounds', ['revision' => $revision, 'rows' => json_encode($rows)])->assertOk();
        foreach (['local', 'prepared'] as $path) {
            $response = $this->postJson('/admin/dari-pronunciation/try-it', ['sample' => 'رضا حاتم', 'seconds' => 180, 'path' => $path])->assertOk();
            self::assertStringContainsString('رضا هاتم', $response->json('text'));
            self::assertNotEmpty($response->json('changes'));
        }
        Http::assertNothingSent();
    }
}
