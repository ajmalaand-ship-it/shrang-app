<?php

namespace Tests\Feature\Pashto;

use App\Jobs\GenerateSongJob;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\Pashto\Completeness;
use App\Services\Pashto\PronunciationRules;
use App\Services\Pashto\SingingLetters;
use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\WordDictionary;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class WordDictionaryTest extends TestCase
{
    private WordDictionary $dictionary;

    private ?string $mockMarking = null;

    public function test_singer_lab_pair_and_five_minute_card_use_the_selected_interface(): void
    {
        $admin = $this->admin();
        $lab = app(\App\Services\AI\LabText::class);
        $source = 'ګُلُونَه';
        $pair = $lab->prepare(['poem'=>$source,'voice'=>'male','language'=>'ps','seconds'=>60,
            'style'=>'modern_emotional','marks'=>false,'system'=>true],$admin->id);
        self::assertStringNotContainsString($source,$pair['words']);
        self::assertStringContainsString($source,$pair['fourWords']);
        $this->mockMarking = $source;
        self::assertSame($source,\App\Services\OwnerSongs::readings($source,'ps',true,$admin->id,300));
        foreach (array_keys(config('interface.locales')) as $locale) {
            self::assertTrue(app('translator')->hasForLocale('music_lab.five',$locale));
        }
        self::assertSame(['line'=>'ګلونه'],\App\Services\Reels\LyricWaveRenderer::displayText(['line'=>$source]));
    }

    public function test_singer_controls_are_independent_audited_and_restore_the_original_rules(): void
    {
        $this->actingAs($this->admin());
        $settings = app(AdminSettingsService::class);
        $target = route('admin.pashto-pronunciation.sounds');
        $index = route('admin.pashto-pronunciation.index');
        $rows = SingingLetters::rows($settings->pashtoControls(), 'ps');
        $this->get($index)->assertOk()->assertSee('New singer (Lyria 4)')->assertSee('Word endings')
            ->assertSee('او at the start is sung as o, not oo')->assertSee('Back to the safe settings');
        $input = ['sample'=>'ګُلُونَه کُورَه اُوْس اُوبۀ اُورْ اَوْ اُوږد اُوږده اُوږدې اُوښ', 'seconds'=>180, 'path'=>'prepared'];
        $url = route('admin.pashto-pronunciation.try-it');
        $initial = $this->postJson($url,$input)->assertOk()->json();
        self::assertStringContainsString('ګُلُونَ کُورَ', $initial['text']);
        self::assertStringContainsString('ګُلُونَه کُورَه اُوْس', $initial['four']);
        $toggle = ['revision'=>hash('sha256', json_encode($rows)), 'action'=>'toggle',
            'index'=>count($rows), 'singer'=>'four', 'on'=>1];
        $revision = $this->postJson($target,$toggle)->assertOk()->json('revision');
        $this->postJson($target,$toggle)->assertUnprocessable();
        $changed = $this->postJson($url,$input)->assertOk()->json();
        self::assertSame($initial['text'],$changed['text']);
        self::assertSame(str_replace(['اُوْس','اُوبۀ','اُورْ'], ['اوسْ','اوبۀ','اورْ'], $initial['four']), $changed['four']);
        $rule = last($settings->pashtoControls()['sound_rows']);
        $rule['enabled'] = true;
        foreach (['اَوْ','اُوږد','اُوږده','اُوږدې','اُوښ'] as $word) {
            $count = 0;
            self::assertSame($word,SingingLetters::transform($word,WordDictionary::key($word),[$rule],null,$count,'eastern'));
        }
        $this->get($index)->assertOk()->assertSee('New singer · Off → On');
        $this->postJson($target,['revision'=>$revision,'action'=>'reset','rows'=>'[]'])->assertOk();
        self::assertSame($initial,$this->postJson($url,$input)->assertOk()->json());
        Http::assertNothingSent();
    }

    public function test_singer_letter_changes_work_after_protected_readings_for_all_lengths(): void
    {
        $this->dictionary->save('کوره', 'کُورَه', singAs: 'کُورَه');
        foreach ([30,60,180] as $seconds) {
            $prepared = app(SingingPipeline::class)->prepare('کوره ګُلُونَه', $seconds, '', null, ['lab'=>true],
                socialGuide: 30, mark: false, four: true, compare: true);
            self::assertSame('کُورَه ګُلُونَه', $prepared['sung_lines']);
            self::assertSame('کُورَه ګُلُونَ', $prepared['alternate_lines']);
        }
        Http::assertNothingSent();
    }


    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/v1/responses' => fn () => Http::response([
            'output' => [['content' => [['text' => json_encode(['marked_lyrics' => $this->mockMarking ?? "غَر شپه، شپه\nشپه!"])]]]],
        ])]);
        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id')->nullable();
            $table->string('job_class')->nullable();
            $table->json('request_metadata')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_05_24_133852_create_admin_settings_table.php'))->up();
        (require database_path('migrations/2026_05_24_133957_create_audit_logs_table.php'))->up();
        (require database_path('migrations/2026_12_04_100000_create_pashto_word_dictionary.php'))->up();
        (require database_path('migrations/2026_12_05_120000_add_poem_fingerprint_to_pashto_word_songs.php'))->up();
        (require database_path('migrations/2026_12_06_230000_add_typed_word_and_sing_as_to_pashto_words.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_dictionary_base_forms.php'))->up();
        $this->dictionary = app(WordDictionary::class);
    }

    public function test_owner_can_replace_and_clear_the_spoken_heh_list_without_affecting_clips(): void
    {
        $url = route('admin.pashto-pronunciation.rules.spoken-heh');
        $this->actingAs($this->admin())->get(route('admin.pashto-pronunciation.index'))
            ->assertOk()->assertSee('spoken_heh')->assertSee('آه')->assertSee('زْمَکَ')->assertSee('عِشق')->assertDontSee('Rule D');
        $this->postJson($url, ['spoken_heh' => 'invalid'])->assertUnprocessable();
        $this->postJson($url, ['spoken_heh' => "شاه، شاه\nآه"])->assertOk();
        $settings = app(AdminSettingsService::class);
        self::assertSame(['شاه', 'آه'], $settings->pashtoControls()['spoken_heh']);
        $pipeline = app(SingingPipeline::class);
        $this->dictionary->save('شاه', 'شَاه');
        $this->dictionary->save('زمکه', 'زَمْکَه');
        $this->dictionary->save('عمر', 'عُمر', singAs: 'عُمر');
        $source = 'شَاه زَمْکَه عُمر';
        foreach ([60, 180] as $seconds) {
            $song = $pipeline->prepare($source, $seconds, '', null, []);
            self::assertSame($source, $song['original']);
            self::assertSame($source, $song['after_dictionary']);
            self::assertStringContainsString('شَاه زَمْکَ عُمر', $song['lyrics']);
            self::assertArrayHasKey('spoken-ending', $song['marking']['local_rules']);
        }
        $this->postJson($url, ['spoken_heh' => ''])->assertOk();
        self::assertSame([], $settings->pashtoControls()['spoken_heh']);
        self::assertStringContainsString('شَا زَمْکَ عُمر', $pipeline->prepare($source, 60, '', null, [])['lyrics']);
        $clip = $pipeline->prepare($source, 30, '', null, []);
        self::assertSame($source, $clip['lyrics']);
        self::assertArrayNotHasKey('local_rules', $clip['marking']);
        Http::assertNothingSent();
    }

    public function test_pashto_initial_ayn_alif_keeps_length_in_both_final_singer_outputs(): void
    {
        $this->dictionary->save('عادلانه', 'عَادِلانه', singAs: 'عَادِلانه');
        $source = 'عاشق عَالِم عاجز عادت ساعت شعار دعا عادلانه';
        foreach ([false, true] as $four) {
            foreach ([30, 60, 180] as $seconds) {
                $song = app(SingingPipeline::class)->prepare($source, $seconds, '', null, [],
                    socialGuide: $seconds === 30 ? 30 : null, mark: false, four: $four);
                self::assertSame($source, $song['original']);
                self::assertStringContainsString('آشق آلِم آجز آدت ساءت شءار دءا عَادِلانه', $song['lyrics']);
                self::assertDoesNotMatchRegularExpression('/ا\p{M}*[اآ]/u', $song['lyrics']);
            }
        }
        Http::assertNothingSent();
    }

    public function test_only_explicit_admin_readings_can_bypass_final_pashto_rules(): void
    {
        $this->actingAs($this->admin());
        app(AdminSettingsService::class)->updatePashtoPronunciation($this->app['auth']->id(), fn (array $saved) => [
            ...$saved, 'sounds' => [
                ['letter' => 'ح', 'note' => null, 'eastern' => 'ه', 'kandahari' => null, 'enabled' => true],
            ],
        ]);
        $this->dictionary->save('عمر', 'عُمر', singAs: 'عُمر');
        $this->dictionary->save('روح', 'رُوح', singAs: 'رُوح');
        $this->dictionary->save('مڼه', 'مَڼَه', singAs: 'مَڼَه');
        $pipeline = app(SingingPipeline::class);
        $source = 'عمر روح مڼه';
        foreach (['admin', 'learned'] as $kind) {
            DB::table('pashto_words')->update(['source' => $kind]);
            foreach ([30, 60, 180] as $seconds) {
                $song = $pipeline->prepare($source, $seconds, '', null, [], socialGuide: $seconds === 180 ? null : 30);
                self::assertSame($source, $song['original']);
                self::assertStringContainsString($kind === 'admin' ? 'عُمر رُوح مَڼَه' : 'اُمر روه مڼه', $song['lyrics']);
                self::assertStringEndsWith($song['lyrics'], $song['prompt']);
            }
        }
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.openai.com'));
        self::assertSame([], $song['dictionary_words']);
    }

    public function test_admin_reading_keeps_vowels_but_applies_final_heh(): void
    {
        $this->dictionary->save('ستونه', 'سَتُونَه');
        foreach ([60, 180] as $seconds) {
            $song = app(SingingPipeline::class)->prepare('ستونه', $seconds, '', null, [],
                socialGuide: $seconds === 60 ? 50 : null);
            self::assertSame('ستونه', $song['original']);
            self::assertSame('سَتُونَه', $song['after_dictionary']);
            self::assertSame([], $song['ai_harakat']);
            self::assertStringNotContainsString('سَتُونَه', $song['lyrics']);
            self::assertStringNotContainsString('سْتُونَ', $song['lyrics']);
            self::assertStringContainsString('سَتُونَ', $song['lyrics']);
            self::assertStringEndsWith($song['lyrics'], $song['prompt']);
        }
    }

    public function test_spoken_rules_are_sent_and_recorded_only_for_pashto_longer_songs(): void
    {
        foreach ([30, 60, 180] as $length) {
            $result = app(SingingPipeline::class)->prepare("غر شپه، شپه\nشپه!", $length, '', null, []);
            self::assertArrayNotHasKey('spoken-s', $result['marking']['rules_sent']);
            foreach (['spoken-ending', 'spoken-cluster', 'spoken-initial'] as $key) {
                self::assertSame($length !== 30, isset($result['marking']['rules_sent'][$key]));
            }
        }
        $requests = Http::recorded()->pluck(0);
        self::assertCount(3, $requests);
        foreach ($requests as $i => $request) {
            self::assertSame($i !== 0, str_contains($request['instructions'], 'زْمَکَه'));
            self::assertStringNotContainsString('singing copy', $request['instructions']);
        }
    }

    public function test_replaces_whole_words_and_exempts_dictionary_words_from_top_up(): void
    {
        $this->dictionary->save('شپه', 'شُپه');
        $line = "غر شپه، شپه\nشپه!";
        $prepared = app(SingingPipeline::class)->prepare($line, 30, '', null, []);
        self::assertSame("غَر شپه، شپه\nشپه!", $prepared['after_harakat']);
        self::assertSame("غَر شُپه، شُپه\nشُپه!", $prepared['lyrics']);
        self::assertSame(100.0, $prepared['marking']['completeness']);
        self::assertSame([['word' => 'شپه', 'marked' => 'شُپه', 'source' => 'admin']], $prepared['dictionary_words']);
        self::assertSame('شپې، شُپه', $this->dictionary->apply('شپې، شپه', $this->dictionary->lookup('شپې، شپه')));
        Http::assertSentCount(1);
    }

    public function test_learning_needs_three_distinct_poems_and_counts_repeats_once(): void
    {
        $originals = [
            'one' => "  شپهـ   کور\r\n\r\n غر  ",
            'two' => "شپه کور\nغر",
            'repeat' => "شپه\tکور\nغر",
            'three' => 'شپه دوه',
            'partial' => 'شپه بېل',
            'four' => 'شپه درې',
        ];
        foreach ($originals as $job => $original) {
            DB::table('generation_jobs')->insert(['id' => $job]);
            $this->dictionary->recordSong($job, $original.' ټ', $job === 'partial' ? 'شپه' : 'شَپَه شَپَه');

            if ($job === 'repeat') {
                self::assertSame([], $this->dictionary->lookup('شپه'));
                $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'شپه', 'song_count' => 1]);
                self::assertSame(1, DB::table('pashto_word_songs')->distinct()->count('poem_fingerprint'));
            }
            if ($job === 'three') {
                self::assertSame([], $this->dictionary->lookup('شپه'));
                $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'شپه', 'song_count' => 2]);
            }
        }

        self::assertSame([], $this->dictionary->lookup('شپه'));
        $this->assertDatabaseHas('pashto_words', ['word' => 'شپه', 'marked' => 'شَپَه', 'source' => 'learned']);
        $this->assertDatabaseHas('pashto_words', ['word' => 'شپه', 'seen_count' => 3]);
        Http::assertNothingSent();
    }

    public function test_learning_requires_pashto_markers_without_an_urdu_majority(): void
    {
        $poems = [
            'urdu' => 'نام پانچ چار چاند کوئی گا گلی پیار',
            'urdu-majority' => 'ټ ٹ ڈ ڑ ے ں ھ',
            'pashto' => 'زه ټوله شپه ویښ یم',
        ];
        foreach ($poems as $id => $poem) {
            DB::table('generation_jobs')->insert([
                'id' => $id, 'job_class' => GenerateSongJob::class,
                'request_metadata' => json_encode(['pashto_singing' => ['original' => $poem]]),
            ]);
        }

        self::assertSame(0, $this->dictionary->recordSong('urdu', $poems['urdu'], 'نَام'));
        self::assertSame(0, $this->dictionary->recordSong('urdu-majority', $poems['urdu-majority'], 'نَام'));
        $this->assertDatabaseCount('pashto_word_songs', 0);
        self::assertSame(1, $this->dictionary->recordSong('pashto', 'شپه', 'شَپَه', fullPoem: $poems['pashto']));
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'شپه', 'song_count' => 1]);
        $this->actingAs($this->admin())->get(route('admin.pashto-pronunciation.index'))
            ->assertOk()->assertSeeText('Skipped 2 poems that did not look like Pashto.');
        Http::assertNothingSent();
    }

    public function test_cleanup_only_removes_waiting_words_with_exclusively_rejected_sources(): void
    {
        (require database_path('migrations/2026_12_16_020000_unify_pronunciation_votes.php'))->up();
        foreach (['bad' => 'نام پانچ چار', 'good' => 'زه ټوله شپه ویښ یم', 'unknown' => null] as $job => $poem) {
            DB::table('generation_jobs')->insert([
                'id' => $job, 'job_class' => GenerateSongJob::class,
                'request_metadata' => json_encode(['pashto_singing' => ['original' => $poem]]),
            ]);
        }
        $readings = [
            'نام' => ['bad'],
            'چار' => ['bad', 'good'],
            'پیار' => ['bad', 'unknown'],
            'ګل' => ['bad'],
            'غر' => ['bad'],
            'کور' => ['bad'],
        ];
        foreach ($readings as $word => $jobs) {
            DB::table('pashto_word_candidates')->insert(['word' => $word, 'marked' => $word, 'song_count' => count($jobs)]);
            foreach ($jobs as $job) {
                DB::table('pashto_word_songs')->insert([
                    'generation_job_id' => $job, 'word' => $word, 'marked' => $word, 'used' => false,
                ]);
            }
        }
        $this->dictionary->save('ګل', 'ګُل', 'ګل', singAs: 'ګول');
        $this->dictionary->removeGuidance('غر');
        DB::table('pashto_words')->insert(['word' => 'کور', 'marked' => 'کُور', 'source' => 'learned']);
        $protected = DB::table('pashto_words')->orderBy('word')->get()->toArray();
        self::assertSame(0, Artisan::call('pashto:clean-waiting-words'));
        $preview = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $preview['rejected_poems_with_learning_observations']);
        self::assertSame(['نام'], $preview['sample']);
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'نام']);

        self::assertSame(0, Artisan::call('pashto:clean-waiting-words', ['--apply' => true]));
        self::assertSame(1, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['waiting_words']);
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'نام', 'song_count' => 0]);
        $this->assertDatabaseHas('pashto_word_songs', ['word' => 'نام', 'vote_excluded' => true]);
        foreach (['چار', 'پیار', 'ګل', 'غر', 'کور'] as $word) {
            $this->assertDatabaseHas('pashto_word_candidates', ['word' => $word]);
        }
        self::assertEquals($protected, DB::table('pashto_words')->orderBy('word')->get()->toArray());
        self::assertSame(0, Artisan::call('pashto:clean-waiting-words', ['--apply' => true]));
        self::assertSame(0, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['waiting_words']);
        Http::assertNothingSent();
    }

    public function test_recheck_preserves_observations_and_admin_words(): void
    {
        foreach (['one', 'two', 'three'] as $index => $job) {
            DB::table('generation_jobs')->insert([
                'id' => $job,
                'request_metadata' => json_encode(['pashto_singing' => [
                    'original' => 'غر شپه کور',
                ]]),
            ]);
            DB::table('pashto_word_songs')->insert([
                ['generation_job_id' => $job, 'word' => 'غر', 'marked' => 'غَر', 'used' => true, 'poem_fingerprint' => null],
                ['generation_job_id' => $job, 'word' => 'شپه', 'marked' => 'شَپَه', 'used' => false, 'poem_fingerprint' => null],
            ]);
            DB::table('generation_jobs')->insert([
                'id' => "different-$job",
                'request_metadata' => json_encode(['pashto_singing' => ['original' => "کور $index"]]),
            ]);
            DB::table('pashto_word_songs')->insert([
                'generation_job_id' => "different-$job", 'word' => 'کور', 'marked' => 'کُور', 'used' => false,
            ]);
        }
        foreach (['غر' => 'غَر', 'شپه' => 'شَپَه', 'کور' => 'کُور'] as $word => $marked) {
            DB::table('pashto_word_candidates')->insert(['word' => $word, 'marked' => $marked, 'song_count' => 3]);
            DB::table('pashto_words')->insert(['word' => $word, 'marked' => $marked, 'source' => 'learned', 'seen_count' => 3]);
        }
        $this->dictionary->save('شپه', 'شُپَه', 'شپه');

        self::assertSame(0, Artisan::call('pashto:recheck-word-learning'));
        self::assertSame([
            'learned_before' => 2, 'learned_after' => 1, 'moved_to_waiting' => 1, 'observations_without_original' => 0,
        ], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertDatabaseCount('pashto_word_songs', 9);
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'غر', 'song_count' => 1]);
        $this->assertDatabaseHas('pashto_words', ['word' => 'کور', 'source' => 'learned', 'seen_count' => 3]);
        $this->assertDatabaseHas('pashto_words', ['word' => 'شپه', 'marked' => 'شُپَه', 'source' => 'admin']);
        $this->assertDatabaseMissing('pashto_words', ['word' => 'شپه', 'source' => 'learned']);
        $this->actingAs($this->admin())->get(route('admin.pashto-pronunciation.index', ['source' => 'waiting']))
            ->assertOk()->assertSee('1 poem')->assertSee('Needs 3 poems — has 1');
        self::assertSame(0, Artisan::call('pashto:recheck-word-learning'));
        self::assertSame(0, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['moved_to_waiting']);
        Http::assertNothingSent();
    }

    public function test_a_song_at_88_percent_only_teaches_its_fully_marked_words(): void
    {
        $text = str_repeat('غَر ', 21).'دِل کور کور کور';
        self::assertSame(88.0, Completeness::measure(implode(' ', array_map(WordDictionary::plain(...), WordDictionary::words($text))), $text)['completeness']);
        DB::table('generation_jobs')->insert(['id' => 'partial']);
        self::assertSame(2, $this->dictionary->recordSong('partial', implode(' ', array_map(WordDictionary::plain(...), WordDictionary::words($text))).' ټ', $text));
        self::assertSame(0, $this->dictionary->recordSong('partial', implode(' ', array_map(WordDictionary::plain(...), WordDictionary::words($text))).' ټ', $text));
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'غر', 'marked' => 'غَر', 'song_count' => 1]);
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'دل', 'marked' => 'دِل', 'song_count' => 1]);
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'کور']);
    }

    public function test_competing_readings_wait_and_can_be_approved_without_overwriting(): void
    {
        foreach (['غَر', 'غَر', 'غَر', 'غُر', 'غُر', 'غُر'] as $i => $marked) {
            $job = 'reading-'.$i;
            DB::table('generation_jobs')->insert(['id' => $job, 'created_at' => now()]);
            $this->dictionary->recordSong($job, "غر ټ $job", $marked);
        }
        $this->assertDatabaseMissing('pashto_words', ['word' => 'غر', 'source' => 'learned']);
        $page = route('admin.pashto-pronunciation.index', ['source' => 'waiting']);
        $this->actingAs($this->admin())->get($page)->assertOk()
            ->assertSee('Waiting to learn (1)')->assertSee('Tie with another reading')->assertSee('غَر')->assertSee('غُر')->assertSee('Approve');
        $this->get(route('admin.pashto-pronunciation.index', ['source' => 'waiting', 'correct' => 'غر']))
            ->assertOk()->assertSee('value="غَر"', false);

        $approve = route('admin.pashto-pronunciation.words.approve');
        $this->post($approve, ['word' => 'غر', 'marked' => 'غَر'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pashto_words', ['word' => 'غر', 'marked' => 'غَر', 'source' => 'admin']);
        $this->post($approve, ['word' => 'غر', 'marked' => 'غُر'])->assertSessionHasErrors('word');
        $this->get($page)->assertOk()->assertSee('Waiting to learn (0)');

        DB::table('generation_jobs')->insert(['id' => 'new-vote']);
        $this->dictionary->recordSong('new-vote', 'غر نوې', 'غُر');
        $this->assertDatabaseMissing('pashto_words', ['word' => 'غر', 'source' => 'learned']);
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'غر', 'marked' => 'غُر', 'song_count' => 3]);
        self::assertSame('غَر', $this->dictionary->lookup('غر')['غر']['marked']);
    }

    public function test_history_backfill_only_uses_ai_outputs_and_is_idempotent(): void
    {
        Schema::table('generation_jobs', fn (Blueprint $table) => $table->string('status')->nullable());
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('language');
        });
        $jobs = [
            'one' => ['pashto_singing' => ['original' => 'غر کور ټ', 'after_dictionary' => 'غَر کور', 'letters_swapped' => 1], 'lyrics_sent_to_lyria' => 'سَر'],
            'two' => ['pashto_singing' => ['original' => 'غر شپه ټ', 'after_harakat' => 'غَر', 'letters_swapped' => 3]],
            'three' => ['pashto_singing' => ['original' => 'غر دل ټ', 'lyrics' => 'غَر', 'letters_swapped' => 0]],
            'swapped' => ['pashto_singing' => ['original' => 'څه', 'lyrics' => 'سَه', 'letters_swapped' => 1]],
            'unknown' => ['pashto_singing' => ['original' => 'غر کور ټ', 'lyrics' => 'غَر']],
            'missing' => [],
            'experiment' => ['source' => 'admin_experiment', 'lyrics_sent_to_lyria' => 'دِل'],
        ];
        foreach (['one', 'two', 'three'] as $id) {
            $jobs[$id]['pashto_singing']['ai_harakat'] = [['input' => 'غر', 'output' => 'غَر']];
        }
        foreach ($jobs as $id => $metadata) {
            DB::table('generation_jobs')->insert([
                'id' => $id, 'job_class' => GenerateSongJob::class, 'status' => 'done',
                'request_metadata' => json_encode(['language' => 'ps', ...$metadata]),
            ]);
        }
        // Older jobs could record dictionary usage without a marking.
        DB::table('pashto_word_songs')->insert(['generation_job_id' => 'one', 'word' => 'غر', 'used' => true]);

        for ($run = 0; $run < 2; $run++) {
            self::assertSame(0, Artisan::call('pashto:backfill-word-learning', ['--apply' => true]));
            $stats = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(3, $stats['used']);
            self::assertSame(0, $stats['only_swapped']);
            self::assertSame(0, $stats['swap_count_unknown']);
            self::assertSame(3, $stats['missing_text']);
            self::assertSame($run === 0 ? 3 : 0, $stats['new_observations']);
            self::assertSame(1, $stats['learned_after']);
        }
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'غر', 'marked' => 'غَر', 'song_count' => 3]);
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'سر']);
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'دل']);
        for ($run = 0; $run < 2; $run++) {
            self::assertSame(0, Artisan::call('pashto:backfill-word-learning', ['--apply' => true, '--recover-swaps' => true]));
            $stats = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(1, $stats['jobs_recovered']);
            self::assertSame(1, $stats['jobs_skipped']);
            self::assertSame(1, $stats['lines_used']);
            self::assertSame(1, $stats['lines_skipped']);
            self::assertSame(0, $stats['new_observations']);
        }
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'څه', 'marked' => 'څَه', 'song_count' => 1]);
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'سه']);
        Http::assertNothingSent();
    }

    public function test_zwarakai_is_a_distinct_key_but_admin_can_specify_its_sound(): void
    {
        $this->actingAs($this->admin())->post(route('admin.pashto-pronunciation.words.save'), [
            'word' => 'نه', 'marked' => 'نۀ',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pashto_words', ['word' => 'نه', 'marked' => 'نۀ', 'source' => 'admin']);
        $this->dictionary->save('نه', "نه\u{0654}", 'نه');
        $this->assertDatabaseHas('pashto_words', ['word' => 'نه', 'marked' => 'نۀ', 'source' => 'admin']);

        foreach (['بۀ', "به\u{0654}", 'بۀ'] as $index => $marked) {
            $job = 'synthetic-zwarakai-'.$index;
            DB::table('generation_jobs')->insert(['id' => $job]);
            $this->dictionary->recordSong($job, "غر ټ $job", $marked);
        }
        $this->assertDatabaseHas('pashto_words', ['word' => 'بۀ', 'marked' => 'بۀ', 'source' => 'learned', 'seen_count' => 3]);
        $this->assertSame('نۀ بۀ', $this->dictionary->apply('نه بۀ', $this->dictionary->lookup("نه بۀ")));
        $this->dictionary->save('نه', "نهــ\u{0654}", 'نه');
        $prepared = app(SingingPipeline::class)->prepare('نه بۀ', 60, '', null, []);
        self::assertSame("[Verse]\nنۀ بۀ", $prepared['lyrics']);
        Http::assertNothingSent();
    }

    public function test_admin_wins_and_learning_preserves_the_override(): void
    {
        $this->dictionary->save('شپه', 'شُپَه');
        foreach (['one', 'two', 'three'] as $job) {
            DB::table('generation_jobs')->insert(['id' => $job]);
            $this->dictionary->recordSong($job, "شپه ټ $job", 'شَپَه', array_values($this->dictionary->lookup('شپه')));
        }

        self::assertSame(['word' => 'شپه', 'marked' => 'شُپَه', 'source' => 'admin'], $this->dictionary->lookup('شپه')['شپه']);
        $this->assertDatabaseMissing('pashto_words', ['word' => 'شپه', 'source' => 'learned']);
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'شپه']);
        $this->dictionary->backToLearned('شپه', false);
        $this->dictionary->recountWord('شپه');
        self::assertSame([], $this->dictionary->lookup('شپه'));
        Http::assertNothingSent();
    }

    #[DataProvider('invalidReadings')]
    public function test_bad_marked_values_are_rejected(string $word, string $marked): void
    {
        $this->expectException(ValidationException::class);
        $this->dictionary->save($word, $marked);
    }

    public static function invalidReadings(): array
    {
        return [
            ['شپه', 'شَتَه'], ['چې', 'چِي'], ['شپه', 'شَپ'], ['شپه', 'شَپَهم'], ['!شپه', '!شَپَه'],
        ];
    }

    public function test_settings_default_to_all_lengths_and_eastern_letters(): void
    {
        self::assertSame(['lengths' => [30 => true, 60 => true, 180 => true], 'letters' => 'eastern'],
            app(AdminSettingsService::class)->pashtoPronunciation());
        self::assertTrue(SingingPipeline::applies('ps', 30));
        self::assertTrue(SingingPipeline::applies('ps', 60));
        self::assertTrue(SingingPipeline::applies('ps', 180));
        self::assertFalse(SingingPipeline::applies('en', 60));
        self::assertSame('ژَه شَه زَه سَه', SingingLetters::apply('ږَه ښَه ځَه څَه', 'kandahari'));
        self::assertSame('ږَه ښَه ځَه څَه', SingingLetters::apply('ږَه ښَه ځَه څَه', 'off'));

        $prepared = app(SingingPipeline::class)->prepare('ږَه ښَه ځَه څَه', 60, '', null, []);
        self::assertSame("[Verse]\nګَ خَ زَ سَ", $prepared['lyrics']);
        Http::assertNothingSent();
    }

    public function test_admin_can_save_settings_and_preview_once_without_learning(): void
    {
        $this->withoutExceptionHandling();
        $this->actingAs($this->admin());
        $this->get(route('admin.pashto-pronunciation.index'))->assertOk()->assertSee('Recent Pashto songs');
        $this->post(route('admin.pashto-pronunciation.settings'), [
            'lengths' => [30 => '1', 60 => '0', 180 => '1'], 'letters' => 'kandahari',
        ])->assertRedirect()->assertSessionHasNoErrors();
        self::assertTrue(SingingPipeline::applies('ps', 30));
        self::assertFalse(SingingPipeline::applies('ps', 60));
        self::assertSame('kandahari', app(AdminSettingsService::class)->pashtoPronunciation()['letters']);

        $this->post(route('admin.pashto-pronunciation.words.save'), ['word' => 'شپه', 'marked' => 'شُپه'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('admin.pashto-pronunciation.index', ['source' => 'admin', 'search' => 'شپه', 'correct' => 'شپه']))
            ->assertOk()->assertSee('Add or correct a word')->assertSee('Guided (1)')->assertSee('Delete word')->assertDontSee('Back to learned')->assertSee('value="شُپه"', false);

        $this->post(route('admin.pashto-pronunciation.preview'), [
            'text' => "غر شپه، شپه\nشپه!", 'seconds' => 30,
        ])->assertOk()->assertSee('After harakat')->assertSee('After dictionary')->assertSee('100%');
        $this->assertDatabaseCount('pashto_word_candidates', 0);
        $this->assertDatabaseCount('pashto_word_songs', 0);
        Http::assertSentCount(1);
    }

    public function test_preview_uses_one_gemini_fallback_for_four_lines_and_no_top_up(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([], 503),
            'https://generativelanguage.googleapis.com/v1beta/models/*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [
                    ['text' => json_encode(['marked_lyrics' => "غَر\nشپه\nغر\nشپه"])],
                ]]]],
            ]),
        ]);
        $this->actingAs($this->admin());
        $this->post(route('admin.pashto-pronunciation.preview'), [
            'text' => "غر\nشپه\nغر\nشپه", 'seconds' => 60,
        ])->assertOk()->assertSee('Full text for Lyria')->assertSee('16.7%');
        Http::assertSentCount(2);
        $this->assertDatabaseCount('pashto_word_candidates', 0);
    }

    public function test_recent_songs_shows_coverage_swap_and_dictionary_counts_and_job_link(): void
    {
        DB::table('generation_jobs')->insert([
            'id' => 'synthetic-job', 'job_class' => GenerateSongJob::class, 'created_at' => now(),
            'request_metadata' => json_encode([
                'language' => 'ps', 'requested_duration' => 180,
                'pashto_singing' => ['marking' => ['completeness' => 75.0, 'chunks' => [['provider' => 'openai']]], 'letters_swapped' => 17,
                    'dictionary_words' => [['word' => 'شپه', 'marked' => 'شُپه', 'source' => 'admin']]],
            ]),
        ]);
        $this->actingAs($this->admin())->get(route('admin.pashto-pronunciation.index'))
            ->assertOk()->assertSee('sh-badge--status-failed')->assertSee('75%')->assertSee('Letters swapped')->assertSee('<td>17</td>', false)
            ->assertSee('<td>1</td>', false)->assertSee('#job-synthetic-job');
        Http::assertNothingSent();
    }

    public function test_check_enforces_admin_access_40_lines_and_10_per_hour(): void
    {
        $preview = route('admin.pashto-pronunciation.preview');
        $this->get(route('admin.pashto-pronunciation.index'))->assertRedirect();
        $this->actingAs($this->admin('user'));
        $this->post($preview, ['text' => 'غَر', 'seconds' => 60])->assertForbidden();
        for ($i = 0; $i < 11; $i++) {
            $response = $this->post($preview, ['text' => 'غَر', 'seconds' => 60]);
            self::assertContains($response->getStatusCode(), [403, 429]);
            $response->assertDontSee('Word dictionary')->assertDontSee('Recent Pashto songs');
        }
        $this->actingAs($this->admin());
        $this->post($preview, ['text' => implode("\n", array_fill(0, 41, 'غَر')), 'seconds' => 60])
            ->assertSessionHasErrors('text');
        for ($i = 0; $i < 9; $i++) {
            $this->post($preview, ['text' => implode("\n", array_fill(0, 40, 'غَر'))])->assertOk();
        }
        $this->post($preview, ['text' => 'غَر', 'seconds' => 60])->assertTooManyRequests()->assertSee('You have used all 10 checks for this hour.');
        $this->travel(61)->minutes();
        $this->post($preview, ['text' => 'غَر', 'seconds' => 60])->assertOk();
        Http::assertNothingSent();
    }

    public function test_custom_letter_sounds_apply_to_check_and_both_song_lengths_and_can_be_disabled(): void
    {
        $this->actingAs($this->admin());
        $rows = SingingLetters::DEFAULTS;
        $rows[] = ['letter' => 'غ', 'note' => 'Test gh sound.', 'eastern' => 'ق', 'kandahari' => null, 'enabled' => true];
        $this->saveSounds($rows)->assertRedirect()->assertSessionHasNoErrors();
        $page = $this->post(route('admin.pashto-pronunciation.preview'), ['text' => 'غَر غَر']);
        $page->assertOk()->assertSee('Sent to Lyria')->assertSee('قَر قَر');
        $pipeline = app(SingingPipeline::class);
        foreach ([60, 180] as $length) {
            $prepared = $pipeline->prepare('غَر غَر', $length, '', null, []);
            self::assertStringContainsString('قَر قَر', $prepared['lyrics']);
            self::assertSame(2, $prepared['letters_swapped']);
            self::assertSame([], $prepared['marking']['letter_notes_sent']);
        }

        $rows[4]['enabled'] = false;
        $this->saveSounds($rows)->assertRedirect()->assertSessionHasNoErrors();
        $prepared = $pipeline->prepare('غَر', 60, '', null, []);
        self::assertSame("[Verse]\nغَر", $prepared['lyrics']);
        self::assertSame(0, $prepared['letters_swapped']);
        $this->post(route('admin.pashto-pronunciation.preview'), ['text' => 'غَر'])
            ->assertOk()->assertDontSee('قَر');

        $this->post(route('admin.pashto-pronunciation.sounds'), ['action' => 'reset'])->assertRedirect();
        self::assertSame(SingingLetters::DEFAULTS, app(AdminSettingsService::class)->pashtoControls()['sounds']);
        Http::assertNothingSent();
    }

    public function test_bad_sound_rows_and_duplicate_letters_are_rejected(): void
    {
        $this->actingAs($this->admin());
        $rows = SingingLetters::DEFAULTS;
        $rows[] = ['letter' => 'ږ', 'note' => str_repeat('x', 201), 'eastern' => 'ab', 'kandahari' => 'شَ', 'enabled' => true];
        $this->saveSounds($rows)->assertSessionHasErrors(['sounds.4.letter', 'sounds.4.note', 'sounds.4.eastern', 'sounds.4.kandahari']);
        self::assertSame(SingingLetters::DEFAULTS, app(AdminSettingsService::class)->pashtoControls()['sounds']);
        Http::assertNothingSent();
    }

    public function test_rule_toggle_disables_cleanup_and_both_providers_receive_only_enabled_rules_and_notes(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.pashto-pronunciation.rules.save', ['rule' => 'final-vowel-jazm']), ['enabled' => '0'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.pashto-pronunciation.rules.save'), ['text' => 'Keep the enabled example.', 'example' => 'پَه', 'enabled' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.pashto-pronunciation.rules.save'), ['text' => 'Do not send this disabled rule.', 'enabled' => '0'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $rows = SingingLetters::DEFAULTS;
        $rows[0]['note'] = 'Send this enabled note.';
        $rows[1]['note'] = 'Do not send this disabled note.';
        $rows[1]['enabled'] = false;
        $this->saveSounds($rows)->assertRedirect()->assertSessionHasNoErrors();

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $instructions = [];
        Http::fake(function ($request) use (&$instructions) {
            if (str_starts_with($request->url(), 'https://api.openai.com/')) {
                $instructions['openai'] = $request['instructions'];
                return Http::response([], 503);
            }
            if (str_contains($request->url(), 'gemini-3.1-pro-preview:generateContent')) {
                $instructions['gemini'] = data_get($request->data(), 'systemInstruction.parts.0.text');
                return Http::response(['candidates' => [['content' => ['parts' => [
                    ['text' => json_encode(['marked_lyrics' => 'سَهْ چِې'])],
                ]]]]]);
            }

            self::fail('Unexpected provider request.');
        });
        $result = app(SingingPipeline::class)->prepare('سه چې', 60, '', null, [], preview: true);
        self::assertSame('سَهْ چې', $result['after_harakat']);
        self::assertSame(['openai', 'gemini'], array_keys($instructions));
        self::assertSame($instructions['openai'], $instructions['gemini']);
        foreach (['Pronunciation rules', 'Keep the enabled example.', 'پَه', 'Send this enabled note.', 'No zer'] as $text) {
            self::assertStringContainsString($text, $instructions['gemini']);
        }
        foreach (['No jazm', 'Do not send this disabled rule.', 'Do not send this disabled note.'] as $text) {
            self::assertStringNotContainsString($text, $instructions['gemini']);
        }
        self::assertArrayNotHasKey('final-vowel-jazm', $result['marking']['rules_sent']);
        self::assertSame('Send this enabled note.', $result['marking']['letter_notes_sent']['ږ']);
        self::assertArrayNotHasKey('ښ', $result['marking']['letter_notes_sent']);
        Http::assertSentCount(2);
    }

    public function test_turning_off_the_zer_rule_preserves_zer_after_builtin_deletion(): void
    {
        $id = 'zer-before-e';
        $this->actingAs($this->admin());
        $this->post(route('admin.pashto-pronunciation.rules.save', ['rule' => $id]), ['enabled' => '0'])->assertRedirect();
        $this->delete(route('admin.pashto-pronunciation.rules.delete', ['rule' => $id]))->assertRedirect();
        $prepared = app(SingingPipeline::class)->prepare('چِې سَهْ', 60, '', null, []);
        self::assertSame('چِې سَه', $prepared['after_harakat']);
        Http::assertNothingSent();
    }

    public function test_rules_can_be_edited_and_removed_and_the_total_is_capped(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.pashto-pronunciation.rules.save'), ['text' => str_repeat('x', 301), 'enabled' => '1'])
            ->assertSessionHasErrors('text');
        $settings = app(AdminSettingsService::class);
        $rules = PronunciationRules::DEFAULTS;
        for ($i = 1; $i <= 28; $i++) {
            $rules['custom-'.$i] = ['text' => 'Rule '.$i, 'example' => null, 'enabled' => true];
        }
        $settings->updatePashtoPronunciation($this->admin()->id, fn ($saved) => array_replace($saved, ['rules' => $rules]));
        $this->post(route('admin.pashto-pronunciation.rules.save'), ['text' => 'Extra rule', 'enabled' => '1'])
            ->assertSessionHasErrors('text');
        $this->post(route('admin.pashto-pronunciation.rules.save', ['rule' => 'custom-1']), [
            'text' => 'Edited rule', 'example' => 'پَه',
        ])->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame(['text' => 'Edited rule', 'example' => 'پَه', 'enabled' => true], $settings->pashtoControls()['rules']['custom-1']);
        $this->delete(route('admin.pashto-pronunciation.rules.delete', ['rule' => 'custom-1']))->assertRedirect();
        self::assertArrayNotHasKey('custom-1', $settings->pashtoControls()['rules']);
        Http::assertNothingSent();
    }

    public function test_adding_words_returns_to_all_and_correcting_a_word_only_changes_that_word(): void
    {
        $this->actingAs($this->admin());
        $index = route('admin.pashto-pronunciation.index');
        $save = route('admin.pashto-pronunciation.words.save');
        $first = ['word' => 'شمر', 'marked' => 'شَمَرْ'];
        $second = ['word' => 'اوښکې', 'marked' => 'اُوښْکې'];

        $this->post($save, $first)->assertRedirect($index.'#dictionary');
        $this->post($save, $second)->assertRedirect($index.'#dictionary');
        $this->assertDatabaseHas('pashto_words', [...$first, 'source' => 'admin']);
        $this->assertDatabaseHas('pashto_words', [...$second, 'source' => 'admin']);
        $this->get($index)->assertOk()->assertSee($first['marked'])->assertSee($second['marked'])
            ->assertDontSee('Recently added')->assertSee('Guided (2)')->assertSee('Learned (0)');
        $this->get(route('admin.pashto-pronunciation.index', ['search' => $second['marked'], 'source' => 'admin']))
            ->assertOk()->assertSee($second['marked'])->assertDontSee($first['marked'])->assertSee('Guided (1)');

        $url = route('admin.pashto-pronunciation.words.correct', ['word' => $first['word']]);
        $this->get(route('admin.pashto-pronunciation.index', ['correct' => $first['word']]))
            ->assertOk()->assertSee($url, false)->assertSee($first['marked'])->assertSee($second['marked']);
        $this->put($url, ['word' => $second['word'], 'marked' => 'اَوښْکې'])->assertSessionHasErrors('word');
        $this->assertDatabaseHas('pashto_words', [...$second, 'source' => 'admin']);

        $corrected = ['word' => $first['word'], 'marked' => 'شُمَرْ'];
        $this->put($url, $corrected)->assertRedirect($index.'#dictionary')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pashto_words', [...$corrected, 'source' => 'admin']);
        $this->assertDatabaseHas('pashto_words', [...$second, 'source' => 'admin']);
        $this->assertDatabaseCount('pashto_words', 2);
        $this->get($index)->assertOk()->assertSee($corrected['marked'])->assertSee($second['marked'])->assertDontSee($first['marked']);
        Http::assertNothingSent();
    }

    public function test_adding_a_letter_from_a_stale_page_keeps_existing_rows_and_removal_is_explicit(): void
    {
        $this->actingAs($this->admin());
        $url = route('admin.pashto-pronunciation.sounds');
        $first = ['letter' => 'غ', 'note' => 'First note', 'eastern' => 'ق', 'kandahari' => null, 'enabled' => true];
        $second = ['letter' => 'ق', 'note' => 'Second note', 'eastern' => null, 'kandahari' => null, 'enabled' => true];
        $this->post($url, ['sounds' => [$first]])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, ['sounds' => [$second]])->assertRedirect()->assertSessionHasNoErrors();
        $settings = app(AdminSettingsService::class);
        self::assertSame([...SingingLetters::DEFAULTS, $first, $second], $settings->pashtoControls()['sounds']);

        $this->post($url, ['sounds' => [array_replace($first, ['note' => 'Duplicate'])]])->assertSessionHasErrors('sounds');
        self::assertSame([...SingingLetters::DEFAULTS, $first, $second], $settings->pashtoControls()['sounds']);
        $this->post($url, ['removed' => [$first['letter']]])->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame([...SingingLetters::DEFAULTS, $second], $settings->pashtoControls()['sounds']);
        Http::assertNothingSent();
    }

    public function test_adding_a_rule_preserves_existing_rules_and_letters(): void
    {
        $this->actingAs($this->admin());
        $url = route('admin.pashto-pronunciation.rules.save');
        $first = ['text' => 'First synthetic rule.', 'example' => null, 'enabled' => '1'];
        $second = ['text' => 'Second synthetic rule.', 'example' => null, 'enabled' => '0'];
        $this->post($url, $first)->assertRedirect()->assertSessionHasNoErrors();
        $settings = app(AdminSettingsService::class);
        $before = $settings->pashtoControls();
        $this->post($url, $second)->assertRedirect()->assertSessionHasNoErrors();

        $after = $settings->pashtoControls();
        self::assertSame($before['rules'], array_intersect_key($after['rules'], $before['rules']));
        self::assertSame([array_replace($second, ['enabled' => false])], array_values(array_diff_key($after['rules'], $before['rules'])));
        self::assertSame($before['sounds'], $after['sounds']);
        Http::assertNothingSent();
    }

    public function test_admin_rule_override_warns_keeps_the_exact_marks_and_is_highlighted_above_existing_words(): void
    {
        $this->actingAs($this->admin());
        $this->dictionary->save('اوبه', 'اُوبه');
        $save = route('admin.pashto-pronunciation.words.save');
        $index = route('admin.pashto-pronunciation.index');
        $this->post($save, ['word' => 'جوپې', 'marked' => 'جُوپِې'])->assertRedirect($index.'#dictionary');
        $this->assertDatabaseHas('pashto_words', ['word' => 'جوپې', 'marked' => 'جُوپِې', 'source' => 'admin']);
        $page = $this->get($index)->assertOk()
            ->assertSee('Saved. Note: this breaks rule 2 (zer before ې).')
            ->assertSee('sh-notice--warning')->assertSee('class="saved-word"', false);
        self::assertSame(['جوپې', 'اوبه'], $page->viewData('words')->pluck('word')->all());
        $prepared = app(SingingPipeline::class)->prepare('جوپې', 60, '', null, []);
        self::assertSame('جُوپِې', $prepared['after_dictionary']);
        self::assertSame("[Verse]\nجُوپِې", $prepared['lyrics']);

        DB::table('pashto_words')->insert(['word' => 'چې', 'marked' => 'چِې', 'source' => 'learned']);
        $prepared = app(SingingPipeline::class)->prepare('چې', 60, '', null, []);
        self::assertSame('چې', $prepared['after_dictionary']);
        $this->assertDatabaseCount('pashto_words', 3);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.openai.com'));
        self::assertSame([], $prepared['dictionary_words']);
    }

    public function test_word_fields_compare_the_same_normalised_letters_but_preserve_your_exact_version(): void
    {
        $this->actingAs($this->admin());
        $version = "  كُـو\u{200C}رى  ";
        $this->post(route('admin.pashto-pronunciation.words.save'), [
            'word' => "  كـو \u{200C}رى ", 'marked' => $version,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pashto_words', ['word' => 'کورى', 'typed_word' => "  كـو \u{200C}رى ", 'marked' => $version, 'source' => 'admin']);
        $this->post(route('admin.pashto-pronunciation.words.save'), [
            'word' => 'جوپې', 'marked' => 'جُوپِي',
        ])->assertRedirect(route('admin.pashto-pronunciation.index').'#dictionary')
            ->assertSessionHasErrors(['marked' => 'Word has ې, your version has ي.']);
        $this->get(route('admin.pashto-pronunciation.index'))->assertOk()
            ->assertSee('Word has ې, your version has ي.')->assertSee('value="جُوپِي"', false);
        $this->assertDatabaseMissing('pashto_words', ['word' => 'جوپې']);
        Http::assertNothingSent();
    }

    public function test_ajax_dictionary_filters_warnings_and_final_sing_as(): void
    {
        $this->actingAs($this->admin());
        $save = route('admin.pashto-pronunciation.words.save');
        $index = route('admin.pashto-pronunciation.index');
        $this->travelTo(now()->subMinute());
        $this->postJson($save, ['word' => 'اوبه'])->assertOk()->assertJsonPath('type', 'success');
        $this->postJson($save, ['word' => 'invalid!'])->assertUnprocessable()
            ->assertJsonValidationErrors('word');
        $this->travelBack();

        DB::table('pashto_word_candidates')->insert([
            ['word' => 'مڼه', 'marked' => 'مَڼه', 'song_count' => 2],
            ['word' => 'جوپې', 'marked' => 'جُوپِې', 'song_count' => 1],
        ]);
        $this->get($index.'?source=waiting')->assertSeeText('Waiting to learn (2)');
        $this->putJson(route('admin.pashto-pronunciation.words.correct', 'مڼه'), [
            'word' => 'مڼه', 'marked' => 'مَڼه', 'sing_as' => 'منړه',
        ])->assertOk()->assertJsonPath('word', 'مڼه');
        $this->get($index.'?source=waiting')->assertSeeText('Waiting to learn (1)')->assertDontSee('data-word-row="مڼه"', false);
        $this->get($index.'?'.http_build_query(['source' => 'admin', 'letter' => 'م']))
            ->assertSeeText('sings as')->assertSeeText('منړه')->assertDontSee('data-word-row="اوبه"', false);
        $this->get($index.'?source=recent')->assertSeeInOrder(['مڼه', 'اوبه']);

        $this->putJson(route('admin.pashto-pronunciation.words.correct', 'جوپې'), ['word' => 'جوپې', 'marked' => 'جُوپِې'])->assertOk()
            ->assertJsonPath('type', 'warning')->assertJsonPath('message', 'Saved. Note: this breaks rule 2 (zer before ې).');
        $this->assertDatabaseHas('pashto_words', ['word' => 'جوپې', 'marked' => 'جُوپِې']);
        $this->get($index.'?'.http_build_query(['search' => 'جُوپِي']))->assertDontSee('data-word-row="جوپې"', false);

        app(AdminSettingsService::class)->updatePashtoPronunciation($this->app['auth']->id(), fn (array $saved) => [
            ...$saved, 'sounds' => [
                ['letter' => 'م', 'note' => null, 'eastern' => 'ب', 'kandahari' => null, 'enabled' => true],
                ['letter' => 'ن', 'note' => null, 'eastern' => 'ل', 'kandahari' => null, 'enabled' => true],
            ],
        ]);
        $prepared = app(SingingPipeline::class)->prepare('مڼه', 60, '', null, []);
        self::assertSame(0, $prepared['letters_swapped']);
        self::assertSame('مَڼه', $prepared['after_dictionary']);
        self::assertSame("[Verse]
منړه", $prepared['lyrics']);
        self::assertStringEndsWith("Lyrics:
[Verse]
منړه", $prepared['prompt']);
        Http::assertNothingSent();
    }

    public function test_two_meanings_work_per_occurrence_in_both_languages(): void
    {
        (require database_path('migrations/2026_12_11_220000_create_dari_word_dictionary.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_dictionary_base_forms.php'))->up();
        (require database_path('migrations/2026_12_20_020000_group_dictionary_readings.php'))->up();
        $this->actingAs($this->admin());
        foreach (['ps' => 'pashto', 'fa_af' => 'dari'] as $language => $section) {
            $dictionary = new WordDictionary($language);
            $route = "admin.{$section}-pronunciation.";
            $save = route($route.'words.meanings');
            [$word, $first, $second, $a, $b, $line1, $line2] = $language === 'ps'
                ? ['خوله', 'خُوله', 'خَوله', 'mouth', 'sweat', 'زما خوله خلاصه ده', 'پر تندي مې خوله ده']
                : ['گل', 'گُل', 'گِل', 'flower', 'mud', 'گل سرخ', 'گل روی زمین'];
            $data = ['word' => $word, 'editing' => 0, 'readings' => [
                ['marked' => $first, 'hint' => $a], ['marked' => $second, 'hint' => $b],
            ]];
            $this->postJson($save, ['readings' => [$data['readings'][0]]] + $data)->assertUnprocessable();
            $this->postJson($save, ['readings' => array_fill(0, 2, $data['readings'][0])] + $data)->assertUnprocessable();
            $this->postJson($save, $data)->assertOk();
            $this->postJson($save, ['word' => $first] + $data)->assertUnprocessable();
            $data['editing'] = 1;
            $data['readings'][1]['hint'] .= ' meaning';
            $this->postJson($save, $data)->assertOk();
            $this->get(route($route.'index').'?source=meanings')->assertOk()->assertSeeText($b.' meaning');
            self::assertSame([], $dictionary->lookup($word));
            self::assertSame(0, $dictionary->recordSong('test', $word, $first));
            self::assertFalse($dictionary->waiting()->where('candidate.word', $word)->exists());

            $this->mockMarking = str_replace($word, $first, $line1)."\n".str_replace($word, $second, $line2)."\n".$word;
            $song = app(SingingPipeline::class)->prepare("$line1\n$line2\n$word", 60, '', null, [], language: $language);
            $log = $song['marking']['two_meanings'];
            self::assertSame([$first, $second, $first], array_column($log, 'marked'));
            self::assertStringContainsString($second, $song['after_harakat']);
            self::assertStringContainsString($second, $song['lyrics']);
            Http::assertSent(fn ($r) => str_contains($r['instructions'] ?? '', $b.' meaning'));
            $detail = view('pages.admin.partials.meaning-choice', ['choice' => $log[0]])->render();
            self::assertSame("Two meanings: $word → $first ($a)", trim(strip_tags($detail)));
            $this->deleteJson(route($route.'words.undo-guidance'), ['word' => $word])->assertOk();
            $this->assertDatabaseMissing($dictionary->table(), ['word' => $word, 'source' => 'blocked']);
        }
    }

    public function test_two_meanings_move_preserves_other_exclusions_and_final_yeh(): void
    {
        (require database_path('migrations/2026_12_20_020000_group_dictionary_readings.php'))->up();
        $this->dictionary->removeGuidance('خوله');
        $this->dictionary->removeGuidance('م');
        $this->dictionary->save('ملا', 'مُلا');
        $settings = DB::table('admin_settings')->where('key', 'pashto_pronunciation');
        $original = ['rules' => ['other' => ['enabled' => false, 'text' => 'Keep', 'example' => 'Keep']], 'sounds' => SingingLetters::DEFAULTS];
        $legacy = $original;
        $legacy['rules']['32fb2e52-0c2e-4a35-b723-a13cae3f01a3'] = ['example' => 'خوله'];
        DB::table('admin_settings')->insert([
            'key' => 'pashto_pronunciation', 'label' => 'Pronunciation', 'cast' => 'json', 'value' => json_encode($legacy),
        ]);
        (require database_path('migrations/2026_12_21_080000_move_two_meanings.php'))->up();
        self::assertSame($original, json_decode($settings->value('value'), true));
        $meanings = new \App\Services\Pashto\TwoMeanings($this->dictionary);
        $choices = $meanings->matching('خوله ملا م');
        self::assertSame(['خُوله', 'خَوله'], array_column($choices['خوله'], 'marked'));
        self::assertSame(['مُلا', 'مْلا'], array_column($choices['ملا'], 'marked'));
        self::assertArrayNotHasKey('م', $choices);
        self::assertSame([], $this->dictionary->lookup('خوله ملا'));
        $this->actingAs($this->admin());
        $page = route('admin.pashto-pronunciation.index');
        $this->get($page.'?source=blocked')->assertOk()->assertSeeText('Not guided (1)')
            ->assertSee('data-word-row="م"', false)->assertSeeText('Undo')->assertDontSeeText('mouth');
        $this->get($page.'?source=meanings')->assertOk()->assertSeeText('Two meanings (2)')
            ->assertSeeText('mouth')->assertSeeText('mullah')->assertDontSeeText('Needs readings')
            ->assertDontSee('<bdi>م</bdi>', false);
        foreach (['می', 'مي'] as $word) {
            $meanings->save($word, [
                ['marked' => 'مُ'.mb_substr($word, 1), 'hint' => 'one'],
                ['marked' => 'مَ'.mb_substr($word, 1), 'hint' => 'two'],
            ], false);
        }
        self::assertCount(2, $meanings->matching('می مي'));
    }

    public function test_not_guided_removes_normalized_readings_and_blocks_learning_until_undo(): void
    {
        $this->actingAs($this->admin());
        $page = route('admin.pashto-pronunciation.index');
        $remove = route('admin.pashto-pronunciation.words.not-guided');
        $undo = route('admin.pashto-pronunciation.words.undo-guidance');
        DB::table('generation_jobs')->insert(['id' => 'before-block']);
        DB::table('pashto_word_songs')->insert([
            'generation_job_id' => 'before-block', 'word' => 'شپه', 'marked' => 'شُپه', 'used' => false,
            'poem_fingerprint' => hash('sha256', 'before-block'),
        ]);
        $this->dictionary->save('شپه', 'شَپَه', singAs: 'منړه');
        DB::table('pashto_words')->insert(['word' => 'شپۀ', 'marked' => 'شَپَۀ', 'source' => 'learned']);
        DB::table('pashto_word_candidates')->insert([
            ['word' => 'شپه', 'marked' => 'شُپه', 'song_count' => 1],
            ['word' => 'کور', 'marked' => 'کُور', 'song_count' => 1],
        ]);
        foreach (['waiting', 'learned', 'admin', 'recent'] as $source) {
            $this->get($page.'?source='.$source)->assertOk()->assertSee('data-row-op="remove"', false)->assertSee('data-row-op="block"', false)->assertDontSee('Confirm removal');
        }
        $prepared = app(SingingPipeline::class)->prepare('شپه', 60, '', null, []);
        self::assertStringEndsWith("Lyrics:
[Verse]
منړه", $prepared['prompt']);

        $this->postJson($remove, ['word' => 'شپه'])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson($remove, ['word' => 'شپه', 'confirmed' => '1'])->assertOk()
            ->assertJsonPath('message', 'Saved. Shrang will stop guiding this word.');
        $this->assertDatabaseMissing('pashto_words', ['word' => 'شپه', 'source' => 'admin']);
        $this->assertDatabaseHas('pashto_words', ['word' => 'شپۀ', 'source' => 'learned']);
        $this->assertDatabaseHas('pashto_words', ['word' => 'شپه', 'source' => WordDictionary::NOT_GUIDED]);
        $this->get($page.'?source=waiting')->assertDontSee('data-word-row="شپه"', false);
        $this->get($page.'?source=blocked&'.http_build_query(['search' => 'شَپَه']))
            ->assertSeeText('Not guided (1)')->assertSeeText('Undo');
        $this->assertSame([], $this->dictionary->lookup('شپه'));
        $after = app(SingingPipeline::class)->prepare('شَپَه', 60, '', null, []);
        self::assertStringNotContainsString('منړه', $after['prompt']);
        self::assertStringEndsWith("Lyrics:
[Verse]
شَپَ", $after['prompt']);

        foreach (['blocked-a', 'blocked-b', 'blocked-c'] as $job) {
            DB::table('generation_jobs')->insert(['id' => $job]);
            $this->assertSame(0, $this->dictionary->recordSong($job, 'شپه ټ '.$job, 'شَپَه'));
        }
        $this->dictionary->recountWord('شپه');
        $this->assertDatabaseMissing('pashto_words', ['word' => 'شپه', 'source' => 'learned']);
        $this->postJson(route('admin.pashto-pronunciation.words.save'), ['word' => 'شپه', 'marked' => 'شَپَه'])
            ->assertUnprocessable()->assertJsonValidationErrors('word');

        $this->deleteJson($undo, ['word' => 'شپه'])->assertOk()
            ->assertJsonPath('message', 'Saved. Shrang can learn this word again.');
        $this->get($page.'?source=blocked')->assertSeeText('Not guided (0)');
        $this->get($page.'?source=waiting')->assertSee('data-word-row="شپه"', false);
        DB::table('generation_jobs')->insert(['id' => 'after-undo']);
        $this->assertSame(1, $this->dictionary->recordSong('after-undo', 'شپه نوې', 'شَپَه'));
    }

    public function test_word_removal_requires_confirmation_and_only_offers_back_to_learned_when_available(): void
    {
        $this->actingAs($this->admin());
        $index = route('admin.pashto-pronunciation.index');
        $edit = fn ($word) => route('admin.pashto-pronunciation.index', ['correct' => $word]);
        $restore = route('admin.pashto-pronunciation.words.learned');
        $delete = route('admin.pashto-pronunciation.words.delete');
        $this->dictionary->save('جوپې', 'جُوپِې');
        $this->dictionary->save('غر', 'غَر');
        DB::table('pashto_words')->insert(['word' => 'غر', 'marked' => 'غُر', 'source' => 'learned']);

        $this->get($edit('جوپې'))->assertSee('Delete word')->assertDontSee('Back to learned');
        $this->get($edit('غر'))->assertSee('Back to learned')->assertDontSee('Delete word');
        $this->delete($restore, ['word' => 'جوپې', 'confirmed' => '1'])->assertSessionHasErrors('word');
        $this->delete($delete, ['word' => 'غر', 'confirmed' => '1'])->assertSessionHasErrors('word');
        $this->delete($delete, ['word' => 'جوپې', 'confirmed' => '0'])->assertSessionHasErrors('confirmed');
        $this->assertDatabaseCount('pashto_words', 3);

        $this->delete($restore, ['word' => 'غر', 'confirmed' => '1'])->assertRedirect($index.'#dictionary');
        $this->get($index)->assertSee('Saved. The learned version is excluded from songs until approved.');
        $this->assertDatabaseHas('pashto_words', ['word' => 'غر', 'source' => 'learned']);
        $this->assertDatabaseMissing('pashto_words', ['word' => 'غر', 'source' => 'admin']);
        $this->delete($delete, ['word' => 'جوپې', 'confirmed' => '1'])->assertRedirect($index.'#dictionary');
        $this->get($index)->assertSee('Saved. Word deleted.');
        $this->assertDatabaseCount('pashto_words', 1);
        Http::assertNothingSent();
    }

    public function test_settings_letter_rule_and_check_messages_appear_on_their_cards_and_errors_keep_input(): void
    {
        $this->actingAs($this->admin());
        $page = route('admin.pashto-pronunciation.index');
        $settings = route('admin.pashto-pronunciation.settings');
        $sounds = route('admin.pashto-pronunciation.sounds');
        $rules = route('admin.pashto-pronunciation.rules.save');
        $check = route('admin.pashto-pronunciation.preview');

        $songs = route('admin.song-controls', ['language'=>'ps']);
        $this->post($settings, ['from_songs'=>'ps', 'lengths' => [30 => '0', 60 => '1', 180 => '1'], 'letters' => 'eastern'])->assertRedirect($songs);
        $this->get($songs)->assertOk()->assertSeeInOrder(['role="status"', __('songs.saved'), 'name="letters"'], false);
        self::assertSame('eastern', app(AdminSettingsService::class)->pashtoControls()['letters']);
        $this->post($sounds, ['action' => 'reset'])->assertRedirect($page.'#letter-sounds');
        $this->get($page)->assertSeeInOrder(['pashto-message-letter-sounds', 'Saved default letter sounds.']);
        $this->saveSounds(SingingLetters::DEFAULTS)->assertRedirect($page.'#letter-sounds');
        $this->get($page)->assertSeeInOrder(['pashto-message-letter-sounds', 'Saved letter sounds.']);
        $this->post($sounds, ['sounds' => [['letter' => 'ab', 'note' => 'Keep this note', 'enabled' => '1']]])->assertSessionHasErrors('sounds.0.letter');
        $this->get($page)->assertSeeInOrder(['pashto-message-letter-sounds', 'Enter exactly one Arabic-script letter', 'Keep this note']);

        $this->post($rules, ['text' => 'Added rule', 'example' => 'پَه', 'enabled' => '1'])->assertRedirect($page.'#harakat-rules');
        $this->get($page)->assertSeeInOrder(['pashto-message-harakat-rules', 'Saved new pronunciation rule.']);
        $custom = array_diff_key(app(AdminSettingsService::class)->pashtoControls()['rules'], PronunciationRules::DEFAULTS);
        $rule = array_key_first($custom);
        $edit = route('admin.pashto-pronunciation.rules.save', ['rule' => $rule]);
        $this->post($edit, ['text' => str_repeat('x', 301), 'example' => 'ژَبه'])->assertSessionHasErrors('text');
        $this->get($page)->assertSeeInOrder(['pashto-message-harakat-rules', 'The text field must not be greater', '<details  open', str_repeat('x', 301), 'ژَبه'], false);
        $this->post($edit, ['text' => 'Edited rule'])->assertRedirect($page.'#harakat-rules');
        $this->get($page)->assertSeeInOrder(['pashto-message-harakat-rules', 'Saved pronunciation rule.']);
        $this->delete(route('admin.pashto-pronunciation.rules.delete', ['rule' => $rule]))->assertRedirect($page.'#harakat-rules');
        $this->get($page)->assertSeeInOrder(['pashto-message-harakat-rules', 'Saved. Pronunciation rule deleted.']);

        $this->post($check, ['text' => 'غَر'])->assertOk()->assertSeeInOrder(['pashto-message-check', 'Check complete.']);
        $this->post($check, ['text' => implode("\n", array_fill(0, 41, 'غَر'))])->assertRedirect($page.'#check');
        $this->get($page)->assertSeeInOrder(['pashto-message-check', 'Enter up to 40 lines of Pashto text.', 'غَر']);
        Http::assertNothingSent();
    }

    public function test_audit_records_rule_and_dictionary_values_and_displays_recent_changes(): void
    {
        Schema::create('users', fn (Blueprint $table) => $table->uuid('id')->primary());
        $admin = $this->admin();
        $this->actingAs($admin);
        $page = route('admin.pashto-pronunciation.index');
        $audit = fn (string $action) => AuditLog::where('action', 'pashto_pronunciation.'.$action)->latest('id')->firstOrFail();

        $this->get($page)->assertOk()->assertSeeText('How this page works')
            ->assertSeeText('Leave the last vowel letter free of sukun')
            ->assertSeeText("Do not add zer immediately before ې.")
            ->assertSeeText("Mark a short ə ending with ۀ and no preceding zabar.");

        $rule = route('admin.pashto-pronunciation.rules.save', PronunciationRules::ZWARAKAI);
        $this->post($rule, ['enabled' => '1'])->assertSessionHasNoErrors();
        $toggle = $audit('rule.toggled');
        self::assertFalse($toggle->before['value']['enabled']);
        self::assertTrue($toggle->after['value']['enabled']);
        self::assertSame($admin->id, $toggle->actor_id);
        self::assertSame($admin->name, $toggle->after['admin_name']);
        self::assertNotNull($toggle->created_at);

        $this->post(route('admin.pashto-pronunciation.words.save'), ['word' => 'غر', 'marked' => 'غَر'])
            ->assertSessionHasNoErrors();
        $save = $audit('word.saved');
        self::assertNull($save->before['value']);
        self::assertSame('غَر', $save->after['value']['marked']);
        $this->put(route('admin.pashto-pronunciation.words.correct', 'غر'), ['word' => 'غر', 'marked' => 'غُر'])
            ->assertSessionHasNoErrors();
        self::assertSame('غَر', $audit('word.corrected')->before['value']['marked']);
        self::assertSame('غُر', $audit('word.corrected')->after['value']['marked']);

        $this->get($page)->assertOk()->assertSeeTextInOrder(['Recent changes', 'corrected غر', 'saved غر', 'turned Rule 3 on'])
            ->assertSeeText('Open full Audit Log');
        $this->get(route('admin.audit-log.index'))->assertOk()->assertSeeText($admin->name)
            ->assertSeeText('State: Off → On')->assertSeeText('With harakat: غَر → غُر');
        self::assertSame(3, AuditLog::where('target_type', 'pashto_pronunciation')->count());
        $this->post($rule, ['enabled' => 'bad'])->assertSessionHasErrors('enabled');
        self::assertSame(3, AuditLog::count());
        Http::assertNothingSent();
    }

    public function test_remaining_pronunciation_mutations_are_audited(): void
    {
        $this->actingAs($this->admin());
        $audit = fn (string $action) => AuditLog::where('action', 'pashto_pronunciation.'.$action)->latest('id')->firstOrFail();
        $this->post(route('admin.pashto-pronunciation.settings'), [
            'lengths' => [30 => '1', 60 => '1', 180 => '1'], 'letters' => 'kandahari',
        ])->assertSessionHasNoErrors();
        self::assertSame('eastern', $audit('settings.saved')->before['value']['letters']);
        self::assertSame('kandahari', $audit('settings.saved')->after['value']['letters']);

        $sounds = SingingLetters::DEFAULTS;
        $sounds[0]['note'] = 'Synthetic sound note';
        $this->saveSounds($sounds)->assertSessionHasNoErrors();
        self::assertSame(SingingLetters::DEFAULTS, $audit('letters.saved')->before['value']);
        self::assertSame('Synthetic sound note', $audit('letters.saved')->after['value'][0]['note']);
        $this->post(route('admin.pashto-pronunciation.sounds'), ['action' => 'reset'])->assertSessionHasNoErrors();
        self::assertSame('Synthetic sound note', $audit('letters.reset')->before['value'][0]['note']);
        self::assertSame(SingingLetters::DEFAULTS, $audit('letters.reset')->after['value']);

        $this->post(route('admin.pashto-pronunciation.rules.save'), ['text' => 'Synthetic rule', 'enabled' => '1'])
            ->assertSessionHasNoErrors();
        self::assertNull($audit('rule.added')->before['value']);
        $controls = app(AdminSettingsService::class)->pashtoControls();
        $rule = array_key_last($controls['rules']);
        $this->post(route('admin.pashto-pronunciation.rules.save', $rule), ['text' => 'Edited synthetic rule'])
            ->assertSessionHasNoErrors();
        self::assertSame('Synthetic rule', $audit('rule.edited')->before['value']['text']);
        self::assertSame('Edited synthetic rule', $audit('rule.edited')->after['value']['text']);
        $this->delete(route('admin.pashto-pronunciation.rules.delete', $rule))->assertSessionHasNoErrors();
        self::assertSame('Edited synthetic rule', $audit('rule.deleted')->before['value']['text']);
        self::assertNull($audit('rule.deleted')->after['value']);

        DB::table('generation_jobs')->insert(['id' => 'audit-job']);
        $this->dictionary->recordSong('audit-job', 'څه غر', 'غَر');
        $this->post(route('admin.pashto-pronunciation.words.approve'), ['word' => 'غر', 'marked' => 'غَر'])
            ->assertSessionHasNoErrors();
        self::assertSame('غَر', $audit('word.approved')->after['value']['marked']);
        $this->delete(route('admin.pashto-pronunciation.words.delete'), ['word' => 'غر', 'confirmed' => '1'])
            ->assertSessionHasNoErrors();
        self::assertSame('غَر', $audit('word.deleted')->before['value']['marked']);
        self::assertNull($audit('word.deleted')->after['value']);
        Http::assertNothingSent();
    }

    private function saveSounds(array $rows): \Illuminate\Testing\TestResponse
    {
        $stored = array_column(app(AdminSettingsService::class)->pashtoControls()['sounds'], 'letter');
        $submitted = array_map(fn ($row) => in_array($row['letter'], $stored, true)
            ? [...$row, 'original' => $row['letter']] : $row, $rows);

        return $this->post(route('admin.pashto-pronunciation.sounds'), ['sounds' => $submitted]);
    }

    public function test_dictionary_rejects_duplicate_add_edit_and_import_but_keeps_distinct_letters(): void
    {
        $this->actingAs($this->admin());
        $url = route('admin.pashto-pronunciation.words.save');
        $this->postJson($url, ['word' => 'ستونه', 'marked' => 'سَتُونَه', 'sing_as' => 'ستُونه'])->assertOk();
        foreach (['سَتُونَه', 'ستُونه', " سـت\u{200C} و\u{200D}نهًّْٰ"] as $variant) {
            $this->postJson($url, ['word' => $variant])->assertUnprocessable()
                ->assertJsonPath('errors.existing_word.0', 'ستونه')
                ->assertJsonPath('errors.word.0', 'This word is already in the dictionary');
        }
        $this->post($url, ['word' => 'ستُونه'])->assertSessionHasErrors('word');
        $this->get(route('admin.pashto-pronunciation.index'))->assertSee('Edit this entry');
        self::assertStringContainsString('already in the dictionary', $this->dictionary->importWord('ستُونه', 'ستُونه', 'ستونه'));
        foreach (['ړ', 'ر', 'ښ', 'ش', 'ۀ', 'ه', 'ی', 'ې', 'ۍ', 'ئ'] as $word) {
            $this->postJson($url, compact('word'))->assertOk();
            self::assertSame($word, $this->dictionary->lookup($word)[$word]['word']);
        }
        self::assertSame('ۀ', $this->dictionary->baseForm("ه\u{0654}"));
        self::assertSame('کى', $this->dictionary->baseForm('كى'));
        $this->putJson(route('admin.pashto-pronunciation.words.correct', 'ر'), ['word' => 'سَتونه'])
            ->assertUnprocessable()->assertJsonPath('errors.existing_word.0', 'ستونه');
        $this->assertDatabaseCount('pashto_words', 11);
        $this->assertDatabaseHas('pashto_words', ['word' => 'ستونه', 'sing_as' => 'ستُونه']);
    }

    public function test_migration_keeps_conflicts_and_review_requires_a_current_confirmed_choice(): void
    {
        $migration = require database_path('migrations/2026_12_16_010000_add_dictionary_base_forms.php');
        $migration->down();
        DB::table('pashto_words')->insert([
            ['word' => 'غر', 'marked' => 'غَر', 'source' => 'admin'],
            ['word' => 'غر', 'marked' => 'غُر', 'source' => 'learned'],
        ]);
        $migration->up();
        $this->assertDatabaseCount('pashto_words', 2);
        $this->dictionary->recountWord('غر');
        self::assertSame('غَر', $this->dictionary->lookup('غر')['غر']['marked']);
        $page = $this->actingAs($this->admin())->get('/admin/pronunciation/pashto?duplicates=1')
            ->assertOk()->assertSee('Duplicates to review (1)')->assertSee('غَر')->assertSee('غُر')->assertSee('Used now for غر');
        $snapshot = WordDictionary::snapshot($page->viewData('duplicates')->get('غر'));
        $url = route('admin.pashto-pronunciation.words.keep');
        $choice = ['word' => 'غر', 'source' => 'learned', 'snapshot' => $snapshot];
        $this->deleteJson($url, $choice)->assertUnprocessable();
        $this->deleteJson($url, ['confirmed' => 1, 'snapshot' => str_repeat('a', 64)] + $choice)->assertUnprocessable();
        $this->assertDatabaseCount('pashto_words', 2);
        $this->deleteJson($url, ['confirmed' => 1] + $choice)->assertOk();
        $this->assertDatabaseCount('pashto_words', 1);
        self::assertSame('غُر', $this->dictionary->lookup('غَر')['غر']['marked']);
        (require database_path('migrations/2026_12_16_020000_unify_pronunciation_votes.php'))->up();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('pashto_words')->insert(['base_form' => 'غر', 'word' => 'غَر', 'marked' => 'غَر', 'source' => 'admin']);
    }

    private function admin(string $role = 'admin'): User
    {
        return (new User)->forceFill(['id' => $role.'-test', 'name' => 'Test user', 'role' => $role, 'is_active' => true, 'email_verified_at' => now()]);
    }

    public function test_local_preview_and_ordered_table_are_isolated_and_never_call_marking(): void
    {
        $this->actingAs($this->admin());
        $url = route('admin.pashto-pronunciation.try-it');
        $data = ['sample' => 'وداع شمع شعر نَاَسْتْ دې', 'seconds' => 180, 'path' => 'prepared'];
        $out = $this->postJson($url, $data)->assertOk()->json();
        self::assertStringContainsString('ودا شَمَ شِءر نَاسْتْ دې', $out['text']);
        self::assertNotEmpty($out['changes']);
        $this->postJson(route('admin.pashto-pronunciation.safety'), ['key' => 'alif', 'enabled' => 0])->assertOk();
        self::assertStringContainsString('نَاَسْتْ', $this->postJson($url, $data)->json('text'));
        $this->postJson(route('admin.pashto-pronunciation.safety'), ['key' => 'unknown', 'enabled' => 0])->assertUnprocessable();
        $rows = SingingLetters::rows(app(AdminSettingsService::class)->pashtoControls(), 'ps');
        $hash = hash('sha256', json_encode($rows));
        $rows[1]['enabled'] = false;
        unset($rows[2]);
        $rows[] = ['letter' => 'م', 'eastern' => 'ن', 'position' => 'middle', 'after' => 'ش', 'except' => 'شمع', 'order' => 2, 'enabled' => true, 'action' => 'replace', 'example' => '', 'note' => ''];
        foreach ($rows as &$row) {
            $row['note'] ??= '';
        }
        unset($row);
        $payload = ['revision' => $hash, 'rows' => json_encode(array_values($rows))];
        $target = route('admin.pashto-pronunciation.sounds');
        $this->postJson($target, $payload)->assertOk();
        $this->postJson($target, $payload)->assertUnprocessable();
        $data['sample'] = 'شعر شمع شمس';
        self::assertStringContainsString('شعر شَمَ شنس', $this->postJson($url, $data)->json('text'));
        foreach (['spoken-ending', 'spoken-cluster', 'spoken-initial'] as $key) {
            $save = route('admin.pashto-pronunciation.rules.save', $key);
            $read = fn () => PronunciationRules::extra(app(AdminSettingsService::class)->pashtoControls(), 'ps');
            $this->postJson($save, ['text' => 'Mark vowels.', 'example' => 'شپه → شَپَه'])->assertOk();
            self::assertSame('Mark vowels.', $read()[$key]['text']);
            foreach ([0, 1] as $enabled) {
                $this->postJson($save, ['enabled' => $enabled])->assertOk();
                self::assertSame((bool) $enabled, $read()[$key]['enabled']);
            }
            $this->deleteJson(route('admin.pashto-pronunciation.rules.delete', $key))->assertOk();
            self::assertArrayNotHasKey($key, $read());
        }
        Http::assertNothingSent();
    }
}
