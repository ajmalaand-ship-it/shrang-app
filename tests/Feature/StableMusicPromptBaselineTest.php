<?php

namespace Tests\Feature;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\AdminSetting;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\AI\LyricsProviderInterface;
use App\Actions\CreateClipAction;
use App\Services\Pashto\PronunciationRules;
use App\Services\Pashto\SingingLetters;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StableMusicPromptBaselineTest extends TestCase
{
    private const PREVIOUS_INTRO = 'Vocals begin within the first 2–3 seconds, with only a very short intro.';
    private const FIXTURE = 'Fixtures/stable-music-prompts.json';
    private const PASHTO = "هـــر و کـــي\nښار او ټال";
    private const WRITTEN = "ښه شپه\nږغ او ښار";

    // Approved pre-Way-B three-minute lyrics with only the generated outer labels removed.
    private const PREVIOUS_THREE_MINUTE_LYRICS = [
        'pashto_3min' => '59c267bf22b66fbdaf46d3abdb54f55cf9149967b444f1d16a0a466adf66ae31',
        'english_3min' => '4a8a8793cfe2c4294a48f1e108dd87a0649cbc4ec7139bb1a3e5d57f9e7b0778',
    ];

    // Only the owner-selected Dari pronunciation changes. Compare every other
    // character, including music, arrangements and lyrics, to the original locks.
    private static function dariSingerHeader(string $approved): string
    {
        [$header, $body] = explode("Lyrics:\n", $approved, 2);
        $header = str_replace(
            'Language: Dari Persian as spoken in Afghanistan, with Afghan/Dari pronunciation and musical feeling',
            'Language: Afghan Dari, as sung in Kabul. Keep ē and ō long and open.',
            $header
        );
        $header = preg_replace('/^(?:Use natural Afghan Kabuli Dari, NOT Iranian Persian|Use the distinct Afghan Kabuli q sound for ق|At word endings, pronounce ح as a clear h)[^\n]*\n/mu', '', $header);

        return $header."Lyrics:\n".$body;
    }

    #[DataProvider('introModes')]
    public function test_current_lyria_lyrics_and_prompts_match_the_approved_baseline(?int $disabled, int $introSeconds): void
    {
        $owner = $this->prepareFixtureOwner();
        // The saved production sound rows, pinned without free-form notes. Harakat replies below are fixed.
        $this->get(route('admin.ai.index'))->assertOk()->assertSeeText('Moved to Songs and pronunciation')->assertDontSee('intro_seconds');
        foreach (['ps'=>'pashto','fa_af'=>'dari'] as $language=>$slug) {
            $this->get(route('admin.song-controls', compact('language')))->assertOk()->assertSeeText('Music before the voice')
                ->assertSee(route('admin.'.$slug.'-pronunciation.index').'#marking');
        }
        $settings = app(AdminSettingsService::class);
        // Pin the original 30-second rollback path. Member tests cover the new enabled default.
        $settings->updatePashtoPronunciation($owner->id, fn () => ['lengths' => [30 => false]]);
        // This existing fixture includes the standard Dari path with pronunciation help off.
        $settings->updatePashtoPronunciation($owner->id, fn () => ['lengths' => [60 => false]], 'fa_af');
        self::assertSame([30 => true, 60 => true], $settings->shortIntroLengths());
        self::assertFalse($settings->pashtoControls()['rules'][PronunciationRules::ZWARAKAI]['enabled']);
        self::assertSame(5, $settings->shortIntroSeconds());
        if ($disabled !== null || $introSeconds !== 5) {
            // Historical stored preferences must never change the locked payload.
            $settings->saveShortIntroLengths([30=>$disabled !== 30,60=>$disabled !== 60],$owner->id,$introSeconds);
            self::assertSame($introSeconds, $settings->shortIntroSeconds());

            self::assertSame([30 => $disabled !== 30, 60 => $disabled !== 60], $settings->shortIntroLengths());
        }
        $sounds = SingingLetters::DEFAULTS;
        $sounds[1]['eastern'] = 'ښ';
        $sounds[] = ['letter' => 'ټ', 'eastern' => 'ٹ', 'kandahari' => 'ٹ', 'enabled' => true, 'note' => null];
        $sounds[] = ['letter' => 'ګ', 'eastern' => 'گ', 'kandahari' => 'گ', 'enabled' => true, 'note' => null];
        $settings->updatePashtoPronunciation($owner->id, fn ($saved) => [...$saved, 'sounds' => $sounds]);

        $harakat = [];
        $music = [];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/v1/responses' => function (Request $request) use (&$harakat) {
                self::assertStringNotContainsString(PronunciationRules::ZWARAKAI_TEXT, $request['instructions']);
                $input = $request['input'];
                $harakat[] = $input;
                $marked = match ($input) {
                    "هر و کي\nښار او ټال" => "هَر وَ کِي\nښَار اَو ټَال",
                    self::WRITTEN => "ښَه شَپَه\nږَغ اَو ښَار",
                    default => throw new \LogicException('Unexpected synthetic harakat input.'),
                };

                return Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $marked])]]]]]);
            },
            'https://generativelanguage.googleapis.com/v1beta/interactions' => function (Request $request) use (&$music) {
                $music[] = $request['input'];

                return Http::response(['steps' => []]);
            },
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => function (Request $request) use (&$music) {
                $music[] = data_get($request->data(), 'contents.0.parts.0.text');

                return Http::response(['candidates' => []]);
            },
        ]);

        $writerOutput = implode("\n", array_fill(0, 4, self::WRITTEN));
        $this->mock(LyricsProviderInterface::class)->shouldReceive('write')->once()
            ->andReturn(['status' => 'success', 'text' => $writerOutput]);
        $written = $this->postJson(route('create.lyrics'), ['topic' => 'Synthetic evening scene', 'language' => 'ps', 'song_length' => 60])
            ->assertOk()->json('lyrics');
        // The user can edit the returned draft before submitting the protected song.
        $written = implode("\n", array_slice(explode("\n", $written), 0, 2));
        $cases = [
            'pashto_30s' => ['ps', 30, self::PASHTO],
            'pashto_60s' => ['ps', 60, self::PASHTO],
            'pashto_3min' => ['ps', 180, self::PASHTO],
            'pashto_write_for_me_60s' => ['ps', 60, $written],
            'urdu_60s' => ['ur', 60, "پہلی سطر\nدوسری سطر\n\nتیسری سطر\nچوتھی سطر\n\nپانچویں سطر\nچھٹی سطر"],
            'dari_60s' => ['fa_af', 60, "خانه روشن است\nبهار می‌رسد\nدل آرام است"],
            'english_30s' => ['en', 30, "The morning is still\nThe river is bright\nWe follow the hill"],
            'english_3min' => ['en', 180, "The morning is still\nThe river is bright\n\nWe follow the hill\nAnd wait for the light"],
            'english_long_30s' => ['en', 30, "[Verse 1]\nThe quiet river carries the golden light across the field\n\n[Chorus]\nWe follow winding paths beneath the trees and see stars\n\nThe gentle evening promises the morning will return in time\nAnd the moon waits for the world to settle down"],
        ];

        $actual = [];
        foreach ($cases as $name => [$language, $seconds, $lyrics]) {
            $index = count($music);
            $job = $this->queueSong($language, $seconds, $lyrics, $index);
            app()->call([$job, 'handle']);
            self::assertCount($index + 1, $music, $name.' must make one fake music request.');
            $sent = GenerationJob::where('job_class', GenerateSongJob::class)->whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
            $lyricBlock = $sent->request_metadata['lyrics_sent_to_lyria'] ?? null;
            self::assertIsString($lyricBlock);
            self::assertIsString($music[$index]);
            self::assertTrue(str_contains($music[$index], "Lyrics:\n".$lyricBlock), $name.' snapshot must match its request.');
            if ($language === 'ps') {
                self::assertStringNotContainsString('Strong rhythm and energy', $music[$index]);
                self::assertStringStartsWith('[Chorus]', $lyricBlock);
                self::assertSame($seconds === 30 ? 1 : 2, substr_count($lyricBlock, '[Chorus]'));
                self::assertStringContainsString('Follow every supplied section in order.', $music[$index]);
            } elseif ($seconds === 180) {
                self::assertSame(self::PREVIOUS_THREE_MINUTE_LYRICS[$name], hash('sha256', $lyricBlock), $name);
                self::assertStringContainsString(
                    "The lead singer starts the first line within the first 5 seconds. Sing every line in order. Spread the lyrics over the whole song. After the last line, end within 5 seconds.\nLyrics:\n".$lyricBlock,
                    $music[$index],
                );
            }
            self::assertStringNotContainsString('Start with an instrumental intro', $music[$index]);
            if ($seconds !== 180 && $language !== 'ps') {
                self::assertStringContainsString("Use the full {$seconds} seconds.", $music[$index]);
                self::assertStringContainsString('Start singing the first line', $music[$index]);
                self::assertStringStartsWith($language === 'ps' ? '[Intro]' : '[Verse]', $lyricBlock);
                self::assertLessThanOrEqual(1, substr_count($lyricBlock, '[Chorus]'));
            }
            $actual[$name] = ['lyrics' => $lyricBlock, 'prompt' => $music[$index]];
        }

        $bed = app(CreateClipAction::class)->execute([
            'job_id' => (string) Str::uuid(), 'user_id' => $owner->id, 'title' => 'Synthetic instrumental',
            'language' => 'en', 'lyrics' => '', 'job_class' => GenerateBedMusicJob::class, 'ai_provider' => 'lyria',
            'credits_reserved' => 0,
        ])['job'];
        app()->call([new GenerateBedMusicJob($bed->id, [
            'generation_job_id' => $bed->id, 'user_id' => $owner->id, 'language' => 'en',
            'lyrics' => 'A quiet instrumental bed', 'mood' => 'calm', 'purpose' => 'Background for spoken narration',
        ]), 'handle']);
        $bedPrompt = $music[count($cases)];
        self::assertCount(count($cases) + 1, $music);
        self::assertIsString($bedPrompt);
        self::assertStringNotContainsString('Start with an instrumental intro of about ', $bedPrompt);
        $actual['bed_music'] = ['lyrics' => '', 'prompt' => $bedPrompt];
        self::assertCount(3, $harakat);
        foreach ($actual as $name => $result) {
            self::assertStringNotContainsString(self::PREVIOUS_INTRO, $result['prompt'], $name);
            self::assertStringNotContainsString('[00:', $result['prompt'], $name);
        }

        $fixture = base_path('tests/'.self::FIXTURE);
        if ($disabled === null && $introSeconds === 5 && getenv('SHRANG_UPDATE_MUSIC_PROMPT_BASELINE') === '1') {
            $json = json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            self::assertSame(strlen($json), file_put_contents($fixture, $json, LOCK_EX));

            return;
        }

        $approved = json_decode(file_get_contents($fixture), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(array_keys($approved), array_keys($actual));
        $approved['dari_60s']['prompt'] = self::dariSingerHeader($approved['dari_60s']['prompt']);
        foreach ($actual as $name => $result) {
            foreach ($result as $field => $text) {
                self::assertTrue($approved[$name][$field] === $text, "Music baseline changed for {$name} ({$field}).");
            }
        }
    }

    public function test_rule_three_on_pashto_60s_matches_the_approved_baseline(): void
    {
        $this->prepareFixtureOwner();
        self::assertFalse(app(AdminSettingsService::class)->pashtoControls()['rules'][PronunciationRules::ZWARAKAI]['enabled']);
        $this->get(route('admin.pashto-pronunciation.index'))->assertOk()->assertSeeText(PronunciationRules::ZWARAKAI_TEXT);
        $this->post(route('admin.pashto-pronunciation.rules.save', PronunciationRules::ZWARAKAI), [
            'enabled' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $original = "نه به\nمینه";
        $music = [];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/v1/responses' => function (Request $request) use ($original) {
                self::assertSame($original, $request['input']);
                self::assertStringContainsString(PronunciationRules::ZWARAKAI_TEXT, $request['instructions']);

                return Http::response(['output' => [['content' => [['text' => json_encode([
                    'marked_lyrics' => "نَه\u{0654} بَۀْ\nمِینَه",
                ])]]]]]);
            },
            'https://generativelanguage.googleapis.com/v1beta/interactions' => function (Request $request) use (&$music) {
                $music[] = $request['input'];

                return Http::response(['steps' => []]);
            },
        ]);
        $job = $this->queueSong('ps', 60, $original, 0);
        app()->call([$job, 'handle']);
        Http::assertSentCount(2);
        self::assertCount(1, $music);
        $sent = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        $lyrics = $sent->request_metadata['lyrics_sent_to_lyria'];
        self::assertSame("[Chorus]\nنۀ بۀ\nمِینَ\n\n[Chorus]\nنۀ بۀ\nمِینَ", $lyrics);
        self::assertStringNotContainsString('[00:', $music[0]);
        self::assertStringEndsWith("Lyrics:\n".$lyrics, $music[0]);

        $fixture = base_path('tests/Fixtures/stable-music-prompt-zwarakai-on.json');
        $actual = ['lyrics' => $lyrics, 'prompt' => $music[0]];
        if (getenv('SHRANG_UPDATE_MUSIC_PROMPT_BASELINE') === '1') {
            $json = json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            self::assertSame(strlen($json), file_put_contents($fixture, $json, LOCK_EX));

            return;
        }

        $approved = json_decode(file_get_contents($fixture), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($approved === $actual, 'Music baseline changed for the Pashto 60s sample with Rule 3 enabled.');
    }

    public function test_pashto_model_depends_only_on_length_with_or_without_preparation(): void
    {
        $owner = $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $index = 0;
        $source = "زَمْکَه شَپَه\nخَیَالُونَه شَپَه\nزْړۀ\nهَغَه شَپَه";
        foreach ([true, false] as $enabled) {
            app(AdminSettingsService::class)->savePashtoPronunciation(array_fill_keys([30, 60, 180], $enabled), 'eastern', $owner->id);
            foreach ([30, 60, 180] as $seconds) {
                $job = $this->queueSong('ps', $seconds, $source, ++$index);
                app()->call([$job, 'handle']);
                $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
                $meta = $record->request_metadata;
                $request = $meta['song_outbound_attempts'][0];
                $model = $seconds === 30 ? 'lyria-3-clip-preview' : 'lyria-3.5';
                self::assertSame($model, $meta['effective_model']);
                self::assertSame($model, $request['mode']['model']);
                self::assertSame($enabled, isset($meta['pashto_singing']));
                self::assertSame($source, $record->clip->lyrics_input);
                self::assertStringContainsString($enabled ? 'زْمَکَ شَپَ' : 'زَمْکَه شَپَه', $request['prompt']);
                Http::assertSent(fn (Request $r) => $seconds === 30
                    ? str_contains($r->url(), $model.':generateContent') && $r['contents'][0]['parts'][0]['text'] === $request['prompt']
                    : ($r['model'] ?? null) === $model && $r['input'] === $request['prompt']);
            }
        }
    }

    public static function ghazalTitleCases(): array
    {
        return ['untitled' => [''], 'titled' => ["غزل\n"]];
    }

    #[DataProvider('ghazalTitleCases')]
    public function test_owner_approved_ghazal_payload_lock(string $heading): void
    {
        $owner = $this->prepareFixtureOwner();
        $settings = app(AdminSettingsService::class);
        // Pin the approved dictionary and its original vowel mode together.
        $settings->updatePashtoPronunciation('test', fn ($saved) => ['kabuli_vowels' => 'distinct'] + $saved, 'fa_af');
        \Illuminate\Support\Facades\DB::table('dari_words')->where('source', 'suggest')->update(['source' => 'admin']);
        $settings->saveLyricWordLimits($settings->lyricWordLimits() + ['slow' => 3, 'fast' => 4], $owner->id);
        self::assertSame(['slow' => 3, 'fast' => 4], $settings->ghazalLimits());
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $poems = [
            'ps' => [
                'زما د کلي ماښام دی', 'د غرونو ښکلی ماښام دی',
                'وږمه د ګلو راغله', 'د سیند په غاړه ماښام دی',
                'مرغۍ کورونو ته ځي', 'د شنو ونو ماښام دی',
                'سپوږمۍ له غره راوخته', 'د سپینو وړانګو ماښام دی',
                'په لار د یار سترګې ږدم', 'د خوږو هیلو ماښام دی',
                'د چینې غږ اورم', 'د مستو څپو ماښام دی',
                'په بڼ کې ګل موسکی شو', 'د رنګ او بوی ماښام دی',
                'شاعر خپل ساز راواخله', 'د نوې نغمې ماښام دی',
            ],
            'fa_af' => [
                'در کوچهٔ ما بهار است', 'در خانهٔ دل بهار است',
                'از کوه نسیم آمد', 'در دشت ما بهار است',
                'آواز چشمه برخاست', 'در جوی ما بهار است',
                'یک شاخه گل شکفته', 'در باغ ما بهار است',
                'آمد صدای باران', 'در بام ما بهار است',
                'گنجشک قصه می‌گفت', 'در لانه هم بهار است',
                'از راه دوست آمد', 'در چشم او بهار است',
                'ای شاعر غزل خوان', 'در شعر تو بهار است',
            ],
        ];
        $index = 0;
        $payloads = [];
        foreach (['ps' => 'slow_ghazal', 'fa_af' => 'dari_ghazal'] as $lang => $slow) {
            foreach (['slow' => $slow, 'fast' => 'fast_ghazal'] as $pace => $style) {
                foreach ([3, 5, 8] as $count) {
                    $case = "$lang-$pace-$count";
                    $source = $heading.implode("\n", array_slice($poems[$lang], 0, 2 * $count));
                    $job = $this->queueSong($lang, 180, $source, ++$index, $style);
                    app()->call([$job, 'handle']);
                    $record = GenerationJob::where('job_class', GenerateSongJob::class)
                        ->whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
                    $out = $record->request_metadata['song_outbound_attempts'][0];
                    self::assertSame($source, $record->clip->lyrics_input);
                    self::assertSame(min($count, $pace === 'slow' ? 3 : 4), substr_count($out['lyrics'], '[Verse '), $case);
                    $payloads[$case] = ['prompt' => $out['prompt'], 'lyrics' => $out['lyrics']];
                }
            }
        }
        $path = base_path('tests/Fixtures/approved-ghazal-180.json');
        $approved = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(array_keys($approved), array_keys($payloads));
        foreach ($payloads as $case => $payload) {
            foreach ($payload as $field => $value) {
                if (str_starts_with($case, 'fa_af-') && $field === 'prompt') {
                    $approved[$case][$field] = self::dariSingerHeader($approved[$case][$field]);
                }
                // Keep exact text out of failure logs.
                self::assertSame(hash('sha256', $approved[$case][$field]), hash('sha256', $value), "$case $field changed");
            }
        }
    }

    public function test_pashto_ghazal_starts_and_ends_with_the_opening_couplet(): void
    {
        $owner = $this->prepareFixtureOwner();
        $settings = app(AdminSettingsService::class);
        $this->post(route('admin.ai.update'), ['key' => AdminSettingsService::NEW_VOICE_CHOICES, 'value' => 'on'])->assertSessionHasNoErrors();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $body = implode("\n", array_map(fn ($i) => 'زما ښکلی وطن '.$i, range(1, 12)));
        $source = "غزل\n\n".$body;
        $index = 0;
        foreach ([[30, 'male', 4], [60, 'duet', 4], [180, 'choir', 4], [180, 'female', 3]] as [$seconds, $voice, $limit]) {
            $settings->saveLyricWordLimits($settings->lyricWordLimits() + ['slow' => 3, 'fast' => $limit], $owner->id);
            $job = $this->queueSong('ps', $seconds, $source, ++$index, 'modern_ghazal', voice: $voice);
            app()->call([$job, 'handle']);
            $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
            $out = $record->request_metadata['song_outbound_attempts'][0];
            self::assertSame($source, $record->clip->lyrics_input);
            self::assertStringContainsString(\App\Services\Pashto\SongShape::CHORUS['modern_ghazal'], $out['prompt']);
            self::assertStringContainsString('Use native Pashto singing with clear Pashto diction.', $out['prompt']);
            self::assertStringContainsString(match ($voice) {
                'duet' => 'use both singers in a duet', 'choir' => 'use a choir throughout',
                default => "one {$voice} singer only",
            }, $out['prompt']);
            $blocks = explode("\n\n", $out['lyrics']);
            self::assertStringStartsWith("[Chorus]\n", $blocks[0]);
            if ($seconds === 180) {
                self::assertSame($blocks[0], end($blocks));
                self::assertCount(9, $blocks);
            }
            foreach ($blocks as $block) {
                self::assertMatchesRegularExpression('/^\[(?:Chorus|Verse)\]\n[^\n]+\n[^\n]+$/u', $block);
            }
        }
    }

    public function test_undo_preserves_saved_lyrics_and_filters_the_singing_copy(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []])]);
        $raw = "Morning on the lake 🍁\n[Chorus]\nBright skies @singer\n#بیتونه\n؟\nhttps://example.org/music\nSail away tonight";
        $job = $this->queueSong('en', 180, $raw, 1);
        app()->call([$job, 'handle']);
        $record = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        self::assertSame($raw, $record->clip->lyrics_input);
        $sent = $record->request_metadata['song_outbound_attempts'][0];
        foreach (['lyrics', 'prompt'] as $key) {
            self::assertStringContainsString('Morning on the lake', $sent[$key]);
            foreach (['🍁', '@singer', '#بیتونه', '؟', 'example.org'] as $token) {
                self::assertStringNotContainsString($token, $sent[$key]);
            }
        }
        $this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(),
            'language' => 'en', 'song_length' => 180, 'lyrics' => "[Chorus]\n🍁\n#tag\n@someone\n؟"])
            ->assertSessionHasErrors('lyrics');
        Queue::assertPushed(GenerateSongJob::class, 1);
        $words = "مِی\u{200c}رَوَم";
        self::assertSame("$words\n[وروستی کورس]\n$words", \App\Services\LyricsFormatting::forSinging(
            "$words\u{2028}[وروستی کورس]\u{0085}#بیتونه\v🍁\r\n$words 🇦🇫 👨‍👧 1️⃣ @user www.example.org"));
    }

    public function test_ghazal_fit_outbound_preserves_the_full_poem(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $index = 0;
        foreach (['ps' => 'slow_ghazal', 'fa_af' => 'dari_ghazal', 'fa' => 'dari_ghazal', 'ur' => 'ghazal'] as $lang => $slow) {
            foreach ([$slow => 3, 'fast_ghazal' => 4] as $style => $limit) {
                foreach ([2, 3, 5, 8] as $count) {
                    $source = implode("\n", array_map(fn ($i) => "زما غرونه $i\nزما کور $i", range(1, $count)));
                    $job = $this->queueSong($lang, 180, $source, ++$index, $style, forceLanguage: true);
                    app()->call([$job, 'handle']);
                    $record = GenerationJob::where('job_class', GenerateSongJob::class)
                        ->whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
                    self::assertSame($source, $record->clip->lyrics_input);
                    $out = $record->request_metadata['song_outbound_attempts'][0];
                    $kept = [...range(1, min($count, $limit) - 1), $count];
                    preg_match_all('/\[Verse \d+\]\n[^\n]+ (\d+)\n[^\n]+ (\d+)/u', $out['lyrics'], $pairs);
                    self::assertSame($kept, array_map('intval', $pairs[1]));
                    self::assertSame($pairs[1], $pairs[2]);
                    self::assertStringContainsString($out['lyrics'], $out['prompt']);
                    self::assertStringContainsString($limit === 3 ? 'slow, unhurried' : 'lighter tabla', $out['prompt']);
                    self::assertStringNotContainsString('[Chorus]', $out['prompt']);
                    self::assertSame(2, substr_count($out['lyrics'], 'about '.($limit === 3 ? 8 : 4).' seconds]'));
                }
            }
        }
    }

    public function test_iranian_styles_are_saved_and_sent_with_free_arrangement(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []])]);
        $sounds = [
            '' => 'Choose an Iranian sound that suits the words.',
            'iranian_pop' => 'Iranian pop with a clear vocal melody, bright synths and a warm bass line.',
            'persian_fusion' => 'Traditional Persian singing with tar or santur, piano, strings and soft modern beats.',
            'persian_classical' => 'Classical Persian avaz with expressive vocal ornaments and tar.',
            'persian_ghazal' => 'Persian ghazal with lyrical singing and delicate santur.',
            'six_eight' => 'Joyful Iranian 6/8 party and wedding music with keyboard and percussion.',
            'bandari' => 'Energetic southern Iranian dance music with distinctive Bandari rhythms and melodies.',
            'iranian_folk' => 'Warm, earthy Iranian folk with dotar and kamancheh.',
            'persian_rap' => 'Rhythmic Persian rap over a modern hip-hop beat with a catchy hook.',
            'romantic' => 'Tender Iranian love song with intimate vocals and soft piano.',
            'sad' => 'Quiet, wistful Iranian singing with gentle piano and strings.',
            'cinematic' => 'Cinematic Iranian vocals with sweeping orchestral strings.',
        ];
        $this->assertFreeArrangementStyles('fa_ir', $sounds);
    }

    public function test_arabic_styles_are_saved_and_sent_with_free_arrangement(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []])]);
        $this->assertFreeArrangementStyles('ar', [
            '' => 'Choose an Arabic sound that suits the words.',
            'pop' => 'Contemporary Arabic pop with bright synths and a catchy vocal melody.',
            'khaleeji' => 'Khaleeji singing with lilting Gulf rhythms, oud and hand drums.',
            'tarab' => 'Classic Egyptian and Levantine tarab with expressive vocal phrasing, oud, qanun and lush strings.',
            'egyptian_popular' => 'Lively Egyptian street pop with tabla, accordion and a catchy rhythm.',
            'arabic_classical' => 'Classical Arabic singing with ornate maqam melodies, oud and qanun.',
            'dabke' => 'Joyful Levantine wedding and party dabke with a mijwiz-style melody and strong drums.',
            'maghrebi' => 'Warm, danceable North African music with a touch of raï and Gnawa-style percussion.',
            'nasheed' => 'Spiritual Arabic nasheed with voices and light percussion only, no melodic instruments.',
            'arabic_rap' => 'Rhythmic Arabic rap over a modern hip-hop beat with a catchy hook.',
            'romantic' => 'Tender Arabic love song with intimate vocals and soft strings.',
            'sad' => 'Melancholy Arabic singing with plaintive oud and gentle strings.',
        ]);
    }

    public function test_spanish_styles_are_saved_and_sent_with_free_arrangement(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []])]);
        $this->assertFreeArrangementStyles('es', [
            '' => 'Choose a Spanish-language sound that suits the words.',
            'pop' => 'Contemporary pop with bright synths and a catchy vocal melody.',
            'reggaeton' => 'Modern reggaeton with a dembow rhythm and a catchy hook.',
            'ballad' => 'An intimate ballad with expressive vocals, piano and warm strings.',
            'salsa' => 'Lively salsa with bright brass, piano montuno and congas.',
            'cumbia' => 'Joyful cumbia with accordion, güira and a steady cumbia rhythm.',
            'merengue' => 'Fast, festive merengue with accordion and tambora.',
            'flamenco' => 'Spanish flamenco with flamenco guitar, palmas and passionate vocals.',
            'acoustic' => 'Warm acoustic guitar with natural, close vocals.',
            'rnb' => 'Smooth R&B with soulful vocals, mellow keys and a deep bass groove.',
            'rock' => 'Energetic rock with electric guitar riffs, live drums and powerful vocals.',
        ]);
    }

    public function test_portuguese_styles_are_saved_and_sent_with_free_arrangement(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []])]);
        $this->assertFreeArrangementStyles('pt', [
            '' => 'Choose a Portuguese-language sound that suits the words.',
            'pop' => 'Contemporary pop with bright synths and a catchy vocal melody.',
            'bossa_nova' => 'Soft Brazilian bossa nova with nylon-string guitar, gentle percussion and intimate vocals.',
            'ballad' => 'A tender ballad with expressive vocals, piano and warm strings.',
            'acoustic' => 'Warm acoustic guitar with natural, close vocals.',
            'rnb' => 'Smooth R&B with soulful vocals, mellow keys and a deep bass groove.',
            'rock' => 'Energetic rock with electric guitar riffs, live drums and powerful vocals.',
        ]);
    }

    public function test_hindi_bhangra_is_selectable_saved_and_freely_arranged_only_for_this_style(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => []])]);
        $options = \App\Services\StyleGuide::options('hi');
        self::assertSame(['', 'bollywood', 'bhangra', 'classical', 'folk', 'romantic', 'sad', 'devotional'], array_keys($options));
        foreach (array_keys($options) as $style) {
            self::assertSame($style === 'bhangra', \App\Services\PromptService::usesFreeArrangement('hi', $style));
        }
        foreach (array_keys(config('interface.locales')) as $locale) {
            self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('ui.music_style_labels.bhangra', $locale));
            self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('style_descriptions.bhangra', $locale));
        }

        $body = "आज खुशी का दिन है\nआओ मिलकर नाचें\nढोल की थाप सुनो\nआओ मिलकर गाएँ";
        foreach ([30, 60, 180] as $seconds) {
            $job = $this->queueSong('hi', $seconds, "उत्सव\n\n".$body, $seconds, 'bhangra', '', 'female');
            $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$seconds))->sole();
            self::assertSame('bhangra', $record->retry_request['input']['style']);
            app()->call([$job, 'handle']);
            $request = $record->refresh()->request_metadata['song_outbound_attempts'][0];
            self::assertStringContainsString("Music style: Energetic Punjabi bhangra with dhol, tumbi and festive vocals. Arrange the music freely.\n", $request['prompt']);
            self::assertStringContainsString("Use the full {$seconds} seconds.", $request['prompt']);
            self::assertStringContainsString('female', strtolower($request['prompt']));
            self::assertSame(['[Verse 1]', '[Verse 2]'], \App\Services\Pashto\SongShape::sections($request['lyrics']));
            self::assertSame($body, preg_replace('/^\\[Verse \\d+\\]\\n|^\\n/m', '', $request['lyrics']));
        }
    }

    private function assertFreeArrangementStyles(string $language, array $sounds): void
    {
        $options = \App\Services\StyleGuide::options($language);
        self::assertSame(array_keys($sounds), array_keys($options));
        foreach (array_keys(config('interface.locales')) as $locale) {
            foreach (app(\App\Services\PromptService::class)->getStylesForLanguage($language) as $style => $label) {
                $key = config('song-style-labels')[$label];
                self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale($key, $locale));
                $description = in_array($language, ['es', 'pt'], true) ? "style_descriptions.$language.$style"
                    : str_replace('ui.music_style_labels.', 'style_descriptions.', $key);
                self::assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale($description, $locale));
            }
        }

        $index = 0;
        $body = match ($language) {
            'ar' => "في الصباح نور\nتحت شجرة ورد\nفوقنا سحاب\nوغدا نعود",
            'pt' => "O sol nasceu\nA rua acordou\nO vento passou\nO dia chegou",
            'es' => "Sale el sol\nBrilla la ciudad\nCanta el río\nVuelve la paz",
            'fa_ir' => "خانه روشن است\nباران آرام است\nپنجره باز است\nصبح تازه شد",
        };
        $heading = match ($language) { 'es' => 'Amanecer', 'pt' => 'Amanhecer', default => 'غزل' };
        foreach ($sounds as $style => $sound) {
            $job = $this->queueSong($language, 60, "{$heading}\n\n".$body, ++$index, $style, '', 'female');
            $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
            self::assertSame($style, $record->retry_request['input']['style'] ?? '');
            app()->call([$job, 'handle']);
            $request = $record->refresh()->request_metadata['song_outbound_attempts'][0];
            self::assertStringContainsString("Music style: {$sound} Arrange the music freely.\n", $request['prompt']);
            self::assertStringContainsString('Use the full 60 seconds.', $request['prompt']);
            self::assertStringContainsString('female', strtolower($request['prompt']));
            self::assertSame(['[Verse 1]', '[Verse 2]'], \App\Services\Pashto\SongShape::sections($request['lyrics']));
            self::assertSame($body, preg_replace('/^\\[Verse \\d+\\]\\n|^\\n/m', '', $request['lyrics']));
        }
    }

    public function test_ghazal_outbound_uses_marked_lines_and_full_duration_for_all_four_styles(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $index = 0;
        foreach (['ps' => 'slow_ghazal', 'fa_af' => 'dari_ghazal', 'fa' => 'dari_ghazal', 'fa_ir' => 'persian_ghazal', 'ur' => 'ghazal'] as $lang => $style) {
            foreach ([60, 180] as $seconds) {
                $source = $lang === 'ps' ? "زَمْکَه شَپَه\nخَیَالُونَه شَپَه\nزْړۀ\nهَغَه شَپَه" : "خانه دل\nعشق دل\nشب\nعمر دل";
                $job = $this->queueSong($lang, $seconds, $source, ++$index, $seconds === 60 && $lang !== 'ps' ? '' : $style,
                    $lang === 'ps' ? "Warm rubab,\n  soft tabla" : '');
                app()->call([$job, 'handle']);
                $record = GenerationJob::where('job_class', GenerateSongJob::class)->whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
                $request = $record->request_metadata['song_outbound_attempts'][0];
                $lyrics = $request['lyrics'];
                self::assertSame($source, $record->clip->lyrics_input);
                if ($lang === 'fa_ir') {
                    self::assertSame(['[Verse 1]', '[Verse 2]'], \App\Services\Pashto\SongShape::sections($lyrics));
                    self::assertStringContainsString("Use the full {$seconds} seconds.", $request['prompt']);
                    self::assertStringContainsString('Arrange the music freely.', $request['prompt']);
                    self::assertStringContainsString("Lyrics:\n".$lyrics, $request['prompt']);
                    continue;
                }
                $newShape = $seconds === 180;
                $break = '[Instrumental - harmonium and tabla solo, about 8 seconds]';
                $expected = $newShape
                    ? ['[Intro - short vocal alaap "aaa", about 3 seconds]', '[Verse 1]', $break, '[Verse 2]', '[Refrain]', $break, '[Closing]', '[Outro - gentle fade, at most 5 seconds]']
                    : ['[Verse]', '[Chorus]'];
                self::assertSame($expected, \App\Services\Pashto\SongShape::sections($lyrics));
                self::assertStringContainsString("Use the full {$seconds} seconds.", $request['prompt']);
                self::assertStringContainsString($seconds === 60 ? 'Start singing the first line' : 'Sing in flowing phrases', $request['prompt']);
                self::assertStringNotContainsString('end within 5 seconds', $request['prompt']);
                self::assertStringNotContainsString('Up to ', $request['prompt']);
                self::assertStringContainsString("Lyrics:\n".$lyrics, $request['prompt']);
                $parts = explode("\n\n", $lyrics);
                if ($seconds === 60) {
                    self::assertSame(array_slice(explode("\n", $parts[0]), 1, 2), array_slice(explode("\n", $parts[1]), 1));
                } elseif ($newShape) {
                    self::assertSame("[Refrain]\n".explode("\n", $parts[1])[2], $parts[4]);
                    self::assertSame(str_replace('[Verse 1]', '[Closing]', $parts[1]), $parts[6]);
                    self::assertStringContainsString('[Refrain] is always the same single line; never mix lines between sections.', $request['prompt']);
                    self::assertStringNotContainsString('once more', $request['prompt']);
                }
                if ($lang === 'ps') {
                    $metadata = $record->request_metadata;
                    self::assertArrayNotHasKey('spoken-s', $metadata['pashto_singing']['marking']['rules_sent']);
                    $metadata['pashto_singing']['marking'][$seconds === 60 ? 'rules_sent' : 'local_rules']['spoken-s'] = [
                        'text' => 'Rule D', 'example' => '',
                    ];
                    $record->update(['request_metadata' => $metadata]);
                    self::assertStringContainsString('Slow Pashto ghazal', $request['prompt']);
                    self::assertStringContainsString("Creative direction: Warm rubab, soft tabla\nUse the full {$seconds} seconds.", $request['prompt']);
                    self::assertStringContainsString("زْمَکَ شَپَ\nخْیَالُونَ شَپَ", $lyrics);
                }
                if ($lang === 'fa_af') {
                    $marked = $record->request_metadata['dari_pronunciation']['lyrics'];
                    self::assertSame($marked, $seconds === 60
                        ? substr($parts[0], 8)
                        : implode("\n", [substr($parts[1], 10), substr($parts[3], 10)]));
                }
            }
        }
        $this->get(route('admin.jobs.index'))->assertOk()->assertSee('Song shape sent to Lyria')
            ->assertDontSee('Rule D')->assertSee('[Verse] 1, 2, 3, 4 → [Chorus] 1, 2')
            ->assertSee(implode(' → ', $expected));
    }

    private function prepareFixtureOwner(): User
    {
        $this->assertIsolatedTestDatabase();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'synthetic', 'ai.gemini.api_key' => 'synthetic',
        ]);
        // SQLite's original media enum already covers song and bed output for this fixture.
        $migrations = array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => ! str_ends_with($path, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values(array_map(
            fn ($path) => 'database/migrations/'.basename($path), $migrations
        ))]));
        Queue::fake();

        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'credit_balance' => 1000]);
        $this->actingAs($owner);

        return $owner;
    }

    public static function introModes(): array
    {
        return [
            'both on with five seconds by default' => [null, 5],
            '30 seconds off' => [30, 5],
            '60 seconds off' => [60, 5],
            'four-second intro' => [null, 4],
            'six-second intro' => [null, 6],
        ];
    }

    public function test_invalid_intro_seconds_are_rejected_and_existing_switches_are_retained(): void
    {
        $owner = $this->prepareFixtureOwner();
        AdminSetting::create([
            'key' => AdminSettingsService::SHORT_SONG_INTRO, 'value' => '{"30":false,"60":true}', 'cast' => 'json',
            'group' => 'ai', 'label' => 'Short intro', 'updated_by' => $owner->id,
        ]);
        $settings = app(AdminSettingsService::class);
        self::assertSame([30 => false, 60 => true], $settings->shortIntroLengths());
        self::assertSame(5, $settings->shortIntroSeconds());

        foreach ([-1,16,'2.5'] as $invalid) {
            $this->from(route('admin.song-controls'))->post(route('admin.song-controls.update'), [
                'language'=>'ps', 'key'=>'intro.30','value'=>(string)$invalid,
            ])->assertRedirect(route('admin.song-controls'))->assertSessionHasErrors('value');
            self::assertNull(app(\App\Services\SongControls::class)->intro(30));
            self::assertSame([30 => false, 60 => true], $settings->shortIntroLengths());
            self::assertSame(5, $settings->shortIntroSeconds());
        }
    }

    public function test_first_line_over_the_word_guide_is_kept_whole(): void
    {
        $first = "A long first line with more words";
        $source = "[Verse 1]\r\n".$first."\r\n\r\n[Chorus]\r\nShort next line";
        self::assertSame(
            ['lyrics' => "[Verse 1]\r\n".$first, 'lines' => 1],
            \App\Services\SongContentRetry::shorten($source, 5),
        );
    }

    public function test_whole_stanzas_take_priority_over_optional_lines(): void
    {
        $first = "[Verse 1]\r\nOne two\r\nThree four";
        $source = $first."\r\n \t\r\n[Chorus]\r\nFive six\r\nSeven eight nine";
        self::assertSame(['lyrics' => $first, 'lines' => 2], \App\Services\SongContentRetry::shorten($source, 6));
        self::assertSame(
            ['lyrics' => "[Verse 1]\r\nOne two", 'lines' => 1],
            \App\Services\SongContentRetry::shorten($source, 3),
        );
    }

    public static function contentRetryCases(): array
    {
        return [
            'shortened on first request' => [true, null, true, null],
            'shortened on first request then same retry' => [true, 'RECITATION', true, 25],
            'same then recovered' => [false, 'RECITATION', true, 25],
            'safety block' => [true, 'SAFETY', false, null],
            'prohibited content' => [true, 'PROHIBITED_CONTENT', false, null],
            'second refusal' => [true, 'RECITATION', false, 25],
        ];
    }

    #[DataProvider('contentRetryCases')]
    public function test_song_content_retry_lifecycle(bool $long, ?string $reason, bool $recover, ?int $delay): void
    {
        $owner = $this->prepareFixtureOwner();
        $lyrics = $long
            ? implode("\n\n", array_fill(0, 4, 'The quiet river carries the golden light across the field'))
            : "The silent river\nThe golden light";
        $music = [];
        $audio = '';
        if ($recover) {
            $process = new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi',
                '-i', 'sine=frequency=440:duration=3', '-f', 'mp3', 'pipe:1']);
            $process->mustRun();
            $audio = base64_encode($process->getOutput());
        }
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => function (Request $request) use (&$music, $reason, $recover, $audio) {
            $music[] = data_get($request->data(), 'contents.0.parts.0.text');
            if ($recover && ($reason === null || count($music) === 2)) {
                return Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['mimeType' => 'audio/mpeg', 'data' => $audio]]]]]]]);
            }

            return Http::response(['candidates' => [['finishReason' => $reason]]]);
        }]);
        $worker = $this->queueSong('en', 30, $lyrics, 20);
        Queue::assertNotPushed(\App\Jobs\GenerateCoverImageJob::class);
        $job = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        $transport = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $transport->shouldReceive('attempts')->andReturn(1);
        if ($delay === null) {
            $transport->shouldNotReceive('release');
        } else {
            $transport->shouldReceive('release')->once()->with($delay);
        }
        $worker->setJob($transport);
        app()->call([$worker, 'handle']);
        if ($delay !== null) {
            Queue::assertNotPushed(\App\Jobs\GenerateCoverImageJob::class);
            $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'held']);
            $transport = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
            $transport->shouldReceive('attempts')->andReturn(2);
            $transport->shouldNotReceive('release');
            $worker->setJob($transport);
            app()->call([$worker, 'handle']);
        }

        $job->refresh();
        self::assertCount($delay === null ? 1 : 2, $music);
        self::assertSame($music, array_column($job->request_metadata['song_outbound_attempts'], 'prompt'));
        self::assertSame($lyrics, $job->clip->lyrics_input);
        if ($recover) {
            self::assertSame('done', $job->status);
            Queue::assertPushed(\App\Jobs\GenerateCoverImageJob::class, 1);
            Queue::assertPushedOn('cover-generation', \App\Jobs\GenerateCoverImageJob::class);
            self::assertSame(1, GenerationJob::where('parent_generation_job_id', $job->id)->count());
            if ($delay !== null) {
                self::assertSame('recovered', $job->request_metadata['song_content_retry']['result']);
                self::assertSame('same', $job->request_metadata['song_content_retry']['type']);
                self::assertSame($music[0], $music[1]);
            } else {
                self::assertArrayNotHasKey('song_content_retry', $job->request_metadata);
            }
            self::assertFalse(\App\Services\GenerationOutcome::real()->whereKey($job->id)->exists());
            $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'committed']);
            if ($long) {
                self::assertSame(3, $job->request_metadata['song_first_lyrics']['lines']);
                $kept = $job->request_metadata['song_first_lyrics']['lyrics'];
                self::assertSame(3, count(\App\Services\Reels\LyricTiming::lines($kept)));
                self::assertSame($kept, \App\Services\Reels\ClipLyricTiming::lyrics($job->clip));
                self::assertStringContainsString($job->request_metadata['song_outbound_attempts'][0]['lyrics'], $music[0]);
            }
            $this->get(route('admin.ai-usage.index'))->assertOk()->assertSeeText('Exclude admin/test accounts')
                ->assertSeeText('Same prompt 0')->assertSeeText('Shortened lyrics 0');
            $testAccount = User::factory()->create();
            $this->post(route('admin.users.test-account', $testAccount), ['is_test' => true])->assertRedirect();
            self::assertTrue($testAccount->fresh()->is_test);
            $article = \App\Models\HelpArticle::where('slug', 'lyrics-not-accepted')->where('locale', 'en')->firstOrFail();
            self::assertStringContainsString('30-second songs work best with short lyrics. For longer lyrics, choose 60 seconds.', $article->body);
            $this->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0]))->assertOk()
                ->assertSeeText($delay === null ? 'Same prompt 0' : 'Same prompt 1')->assertSeeText('Shortened lyrics 0');
        } else {
            Queue::assertNotPushed(\App\Jobs\GenerateCoverImageJob::class);
            self::assertSame(0, GenerationJob::where('parent_generation_job_id', $job->id)->count());
            self::assertSame('failed', $job->status);
            $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'released']);
            if ($delay !== null) {
                self::assertSame('failed', $job->request_metadata['song_content_retry']['result']);
                $state = $this->get(route('progress.show', $job))->assertOk()->viewData('state');
                self::assertSame('known_work', $job->error_message);
                self::assertSame(0, (int) $job->credits_charged);
                self::assertTrue($state['failure_presentation']['known_work']);
                self::assertSame(__('known_work.message'), $state['failure_presentation']['message']);
                self::assertFalse($state['can_retry']);
                self::assertFalse(app(\App\Services\GenerationTerminalService::class)->fail($job->id, 'duplicate'));
                $this->assertDatabaseMissing('credit_transactions', ['reference_id' => $job->id]);
                self::assertNotEmpty($state['failure_presentation']['help_url']);
            }
        }
    }

    public function test_english_selection_routes_pashto_before_preparation_and_respects_one_override(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $request) => Http::response(['output'=>[['content'=>[
                ['text'=>json_encode(['marked_lyrics'=>$request['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/*' => Http::response(['candidates'=>[]]),
        ]);
        foreach (['ps','en','ps'] as $i=>$expected) {
            $queued = $this->queueSong('en', 60, "په شنو ونو کې باد ګرځي\nد سهار رڼا راځي", $i, 'acoustic', forceLanguage: $i === 1);
            app()->call([$queued,'handle']);
            $job = GenerationJob::where('job_class', GenerateSongJob::class)
                ->whereHas('clip', fn ($q) => $q->where('title','Synthetic sample '.$i))->sole();
            $meta = $job->request_metadata;
            self::assertSame($expected,$job->clip->language);
            self::assertSame($expected,$meta['singing_language']);
            self::assertSame($i === 1,$meta['poem_language']['override']);
            self::assertSame($i === 1 ? 'acoustic' : '',$meta['style']);
            $sent = $meta['song_outbound_attempts'][0]['prompt'];
            self::assertSame($i === 1,str_contains($sent,'Language: English'));
            if ($expected === 'ps') {
                self::assertArrayHasKey('pronunciation',$meta);
                self::assertFalse($meta['pashto_skipped_for_language']);
            }
        }
    }

    public function test_create_language_guard_and_writer_lineage(): void
    {
        $owner = $this->prepareFixtureOwner();
        \Illuminate\Support\Facades\DB::table('admin_settings')->updateOrInsert(['key'=>'create_v2_enabled'], ['value'=>'1', 'cast'=>'bool', 'label'=>'Create']);
        $this->actingAs(User::factory()->create(['is_active'=>true, 'email_verified_at'=>now(), 'credit_balance'=>1000]));
        $lyrics = "یہ لڑکا آج گھر میں ایک نیا گانا لکھے گا۔\nمیں یہ نغمہ سب کے لیے گاؤں گا۔";
        $detector = app(\App\Services\LyricsLanguageDetector::class);
        self::assertSame('ur', $detector->language($lyrics, 'ps'));
        self::assertSame('ps', $detector->language('د ښار څنګ ته ښکلی سهار راغی', 'ur'));
        self::assertSame('ps', $detector->language('د ښار څنګ ته یہ لڑکا آئے گا', 'ps'));
        $occasions = app(\App\Services\SongOccasions::class);
        self::assertSame('birthday', $occasions->detect('Create a super hit Pakistani Pashto birthday song'));
        self::assertStringContainsString('dholki', $occasions->direction('hi', 'wedding'));

        $writerOutput = implode("\n", array_fill(0, 2, self::WRITTEN));
        $this->mock(LyricsProviderInterface::class)->shouldReceive('write')->once()
            ->withArgs(fn ($prompt, $model) => str_contains($prompt, 'exactly 4 short lines') && $model === \App\Services\LyricsWriterSettings::MODEL)
            ->andReturn(['status' => 'success', 'text' => $writerOutput]);
        $response = $this->postJson(route('create.lyrics'), ['topic'=>'Synthetic birthday idea', 'language'=>'ps', 'song_length'=>30])->assertOk();
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates'=>[]])]);
        $this->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(), 'language' => 'ps', 'song_length' => 30,
            'lyrics' => $lyrics, 'writer_link' => $response->json('writer_link'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $job = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        self::assertSame('Synthetic birthday idea', $job->retry_request['input']['writer_source']['idea']);
        self::assertSame($writerOutput, $job->retry_request['input']['writer_source']['lyrics']);
        self::assertStringNotContainsString('Synthetic birthday idea', $job->getRawOriginal('retry_request'));
        app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
        $job->refresh();
        self::assertFalse($job->request_metadata['pashto_skipped_for_language']);
        self::assertSame('ur', $job->clip->language);
        self::assertSame('ur', $job->request_metadata['singing_language']);
        self::assertSame('ur', $job->request_metadata['detected_language']);
        self::assertArrayNotHasKey('pashto_singing', $job->request_metadata);
        Http::assertSent(fn (Request $request) => str_contains((string) data_get($request->data(), 'contents.0.parts.0.text'), 'Bright, happy, upbeat, celebratory'));
        $this->actingAs($owner)->get(route('admin.jobs.index', ['search' => $job->id]))->assertOk()->assertSeeText('Idea → AI lyrics → Song');
        // Existing Tappa records can have caption text without a stored line count.
        $selection = ['lyrics' => "First line\nSecond line"];
        $job->update(['request_metadata' => [...$job->request_metadata, 'song_first_lyrics' => $selection]]);
        $this->get(route('admin.jobs.index', ['search' => $job->id]))->assertOk()
            ->assertSeeText('Lyria requests')->assertDontSeeText('First request ·');
        $job->update(['request_metadata' => [...$job->request_metadata, 'song_first_lyrics' => $selection + ['lines' => 2]]]);
        $this->get(route('admin.jobs.index', ['search' => $job->id]))->assertOk()->assertSeeText('First request · 2 lines kept');
        $detail = route('admin.user-songs.show', $job);
        $this->get(route('admin.user-songs.index'))->assertOk()->assertSee($detail)->assertDontSeeText('Synthetic birthday idea');
        $this->get($detail)->assertOk()->assertViewHas('source', 'mixed')
            ->assertSeeText('Synthetic birthday idea')->assertSee($writerOutput)->assertSee($lyrics);
        $this->get(route('admin.lyrics-writer.index'))->assertOk()->assertSee('landay or charbeta');
        $this->post(route('admin.lyrics-writer.update'), [
            'language'=>'ps', 'notes'=>'Synthetic musical notes', 'examples'=>'',
            'music'=>['wedding'=>'Synthetic wedding rhythm'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        self::assertSame('Synthetic wedding rhythm', $occasions->direction('ps', 'wedding'));
        $writer = app(\App\Services\LyricsPromptService::class);
        $prompt = $writer->build(['language'=>'ps', 'song_length'=>30, 'topic'=>'Wedding']);
        self::assertStringContainsString('Synthetic musical notes', $prompt);
        self::assertStringContainsString('Synthetic wedding rhythm', $prompt);
        $styled = $writer->build(['language'=>'ps', 'song_length'=>30, 'topic'=>'Wedding', 'style'=>'slow_ghazal']);
        self::assertStringNotContainsString('Synthetic wedding rhythm', $styled);
    }

    public function test_recitation_is_admin_only_until_explicitly_opened(): void
    {
        $admin = $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        $key = AdminSettingsService::RECITATION_PUBLIC;
        $this->post(route('admin.ai.update'), ['key' => 'recitation_vowel_marks', 'value' => 1])->assertSessionHasErrors('key');
        $this->get('/admin/ai?section=voices')->assertOk()->assertSee('Offer Poem Reading to all members')
            ->assertDontSee('recitation_vowel_marks')->assertDontSee('Use vowel marks for Recitation');
        $this->get(route('create', ['lang' => 'ps', 'style' => 'recitation']))->assertOk()
            ->assertViewHas('prefilledStyle', null)->assertDontSee('Poem Reading');
        $request = [
            'visibility' => 'private', 'submission_token' => (string) Str::uuid(),
            'language' => 'ps', 'style' => 'recitation', 'voice' => 'male',
            'song_length' => 60, 'lyrics' => 'Synthetic test text',
        ];
        $this->post(route('create.song'), ['language' => 'en'] + $request)->assertSessionHasErrors('style');
        foreach (['duet', 'choir', 'no_preference'] as $voice) {
            $this->post(route('create.song'), compact('voice') + $request)->assertSessionHasErrors('voice');
        }
        $member = User::factory()->create(['is_active' => true, 'role' => 'user', 'credit_balance' => 100, 'song_language' => 'ps']);
        AdminSetting::create(['key' => AdminSettingsService::CREATE_V2_KEY, 'label' => 'Create', 'value' => '1', 'cast' => 'bool', 'group' => 'ai']);
        $this->actingAs($member)->post(route('admin.ai.update'), ['key' => $key, 'value' => 1])->assertForbidden();
        foreach (['ps', 'fa_af', 'fa_ir'] as $language) {
            $this->get(route('create', ['lang' => $language, 'style' => 'recitation']))
                ->assertOk()->assertViewHas('prefilledStyle', null)->assertDontSee('recitation')->assertDontSee('Poem Reading');
            $this->post(route('create.song'), compact('language') + $request)->assertSessionHasErrors('style');
        }
        Queue::assertNotPushed(GenerateSongJob::class);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->actingAs($admin)->post(route('admin.ai.update'), ['key' => $key, 'value' => 1])->assertSessionHasNoErrors();
        $this->actingAs($member)->get(route('create'))->assertOk()->assertDontSee('Poem Reading');
        $this->post(route('create.song'), $request)->assertSessionHasNoErrors();
        Queue::assertPushed(GenerateSongJob::class, 1);
        $this->actingAs($admin)->post(route('admin.ai.update'), ['key' => $key, 'value' => 0])->assertSessionHasNoErrors();
        $this->actingAs($member)->get(route('create'))->assertOk()->assertDontSee('Poem Reading');
        Http::assertNothingSent();
    }

    public function test_recitation_uses_normal_song_lengths_models_and_prepared_verses(): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        (new \App\Services\Pashto\WordDictionary('ps'))->save('کور', 'کُور', singAs: 'کُر');
        $audio = base64_encode((new \Symfony\Component\Process\Process([
            '/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=3', '-f', 'mp3', 'pipe:1',
        ]))->mustRun()->getOutput());
        $music = [];
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => str_replace(['شپه', 'شب'], ['شْپَه', 'شَب'], $r['input'])])],
            ]]]]),
            '*/v1beta/interactions' => function (Request $r) use (&$music, $audio) {
                $music[] = [$r['model'], $r['input']];

                return Http::response(['steps' => [['content' => [['type' => 'audio', 'data' => $audio]]]]]);
            },
            '*/v1beta/models/lyria-*' => function (Request $r) use (&$music, $audio) {
                $music[] = [str_contains($r->url(), 'clip-preview') ? 'lyria-3-clip-preview' : 'lyria-3-pro-preview', $r['contents'][0]['parts'][0]['text']];

                return Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => $audio]]]]]]]);
            },
        ]);
        foreach ([
            ['ps', 60], ['ps', 30], ['ps', 180], ['fa_af', 60], ['fa_ir', 30], ['fa_ir', 180],
        ] as $index => [$lang, $seconds]) {
            $line = $lang === 'ps' ? 'شپه زما ښکلی کور' : ($lang === 'fa_ir' ? 'شَبْ دِلِ خانۀ تُو' : 'شب در خانه روشن');
            $stanzas = $seconds === 60;
            $poem = implode("\n", array_map(fn ($i) => ($stanzas && $i === 3 ? "\n" : '')."$line $i", range(1, 4)));
            $voice = $index % 2 ? 'female' : 'male';
            $worker = $this->queueSong($lang, $seconds, $poem, $index, 'recitation', voice: $voice);
            $transport = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
            $transport->shouldReceive('attempts')->andReturn(1);
            $transport->shouldNotReceive('release');
            $worker->setJob($transport);
            app()->call([$worker, 'handle']);
            $job = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))
                ->where('job_class', GenerateSongJob::class)->sole();
            $meta = $job->request_metadata;
            self::assertSame('done', $job->status, "$lang $seconds");
            self::assertSame($seconds, $meta['requested_duration']);
            self::assertArrayNotHasKey('recitation_seconds', $meta);
            self::assertCount($index + 1, $music);
            [$model, $prompt] = $music[$index];
            self::assertSame($seconds === 30 ? 'lyria-3-clip-preview' : ($lang === 'ps' ? 'lyria-3.5' : 'lyria-3-pro-preview'), $model);
            self::assertSame($model, $meta['effective_model']);
            $out = $meta['song_outbound_attempts'][0];
            self::assertSame($seconds, $out['mode']['duration_seconds']);
            self::assertTrue($prompt === $out['prompt']);
            self::assertTrue(str_contains($prompt, "Duration: $seconds seconds."));
            $name = ['ps' => 'Pashto', 'fa_af' => 'Dari', 'fa_ir' => 'Farsi'][$lang];
            self::assertStringStartsWith("Poem narration in $name. One $voice voice simply narrates the poem in $name, with feeling, in a natural speaking voice. Not singing. Soft music in the background. The voice begins after 2–3 seconds; short music pause between parts.", $prompt);
            self::assertStringNotContainsString('[Spoken]', $prompt);
            self::assertStringNotContainsString('Spoken narration', $prompt);
            self::assertStringContainsString("Lyrics:\n[Verse 1]\n", $prompt);
            self::assertSame($stanzas, str_contains($prompt, "\n\n[Instrumental]\n\n[Verse 2]\n"));
            self::assertSame($out['lyrics'], $meta['lyrics_sent_to_lyria']);
            self::assertStringContainsString($out['lyrics'], $prompt);
            self::assertTrue($job->clip->lyrics_input === $poem);
            if ($lang === 'fa_ir') {
                self::assertStringContainsString('شَبْ دِلِ خانۀ تُو', $out['lyrics']);
            } else {
                $prepared = $meta[$lang === 'ps' ? 'pashto_singing' : 'dari_pronunciation']['lyrics'];
                if ($lang === 'ps') {
                    self::assertStringContainsString("\u{0652}", $prepared);
                    self::assertSame($prepared, $out['lyrics']);
                }
                self::assertTrue(str_contains($prompt, $lang === 'ps' ? 'کُر' : 'شَب'));
            }
        }
    }

    public function test_chaharpareh_fit_and_outbound_sections(): void
    {
        $this->prepareFixtureOwner();
        $settings = app(AdminSettingsService::class);
        $this->post(route('admin.ai.update'), ['key' => AdminSettingsService::NEW_VOICE_CHOICES, 'value' => 'on'])->assertSessionHasNoErrors();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $this->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(), 'language' => 'ps', 'style' => 'chaharpareh',
            'song_length' => 180, 'lyrics' => "نظم\n\nد غرونو ماښام\nد سیند په غاړه\n\nد ګلو وږمه",
        ])->assertSessionHasErrors('lyrics');
        Queue::assertNotPushed(GenerateSongJob::class);
        $index = 0;
        $shape = \App\Services\Pashto\SongShape::class;
        foreach (['ps', 'fa_af', 'fa', 'ur'] as $language) {
            $verses = [];
            foreach (range(1, 6) as $i) {
                $verses[] = $language === 'ps'
                    ? "د غرونو ماښام $i\nد سیند په غاړه $i\nد ګلو وږمه $i\nزما ښکلی کلی $i"
                    : "بهار دل $i\nگل سرخ $i\nصبح روشن $i\nآواز دل $i";
            }
            $source = "نظم\n\n".implode($language === 'ps' ? "\n\n" : "\n", $verses);
            foreach (['chaharpareh', 'modern_chaharpareh'] as $style) {
                foreach ([[180, 'male', 4], [180, 'duet', 4], [180, 'choir', 4], [60, 'choir', 2], [30, 'duet', 1]] as [$seconds, $voice, $count]) {
                    $job = $this->queueSong($language, $seconds, $source, ++$index, $style, voice: $voice);
                    app()->call([$job, 'handle']);
                    $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
                    $out = $record->request_metadata['song_outbound_attempts'][0];
                    self::assertSame($source, $record->clip->lyrics_input);
                    if ($language === 'ps' && $style === 'modern_chaharpareh') {
                        self::assertStringContainsString('Soft Pashto music. Harmonium or piano supports rubab, very soft tabla and light strings.', $out['prompt']);
                        self::assertStringStartsWith("[Verse]\n", $out['lyrics']);
                        continue;
                    }
                    self::assertSame(implode("\n\n", array_slice($verses, 0, $count)), $record->request_metadata['song_first_lyrics']['lyrics']);
                    $modernPashto = $language === 'ps' && $style === 'modern_chaharpareh';
                    $tags = ['[Intro]', '[Verse 1]'];
                    for ($i = 2; $i <= $count; $i++) {
                        if (! $modernPashto) {
                            $tags[] = '[Instrumental]';
                        }
                        $tags[] = "[Verse $i]";
                    }
                    if ($seconds === 180) {
                        $tags[] = '[Closing]';
                    }
                    $tags[] = '[Outro]';
                    $actual = $shape::sections($out['lyrics']);
                    self::assertSame($tags, $actual);
                    preg_match_all('/ (\d+)$/m', $out['lyrics'], $numbers);
                    $order = range(1, $count);
                    if ($seconds === 180) {
                        $order[] = 1;
                    }
                    self::assertSame(array_merge(...array_map(fn ($i) => array_fill(0, 4, $i), $order)), array_map('intval', $numbers[1]));
                    self::assertStringNotContainsString('نظم', $out['lyrics']);
                    self::assertStringContainsString($out['lyrics'], $out['prompt']);
                    if ($style === 'chaharpareh') {
                        self::assertStringContainsString('steady rhythmic beat from the start, '.match ($language) {
                            'ps' => 'rubab leads the melody, light dholak and tabla',
                            'fa_af', 'fa' => 'rubab and tar lead the melody, light dayereh',
                            'ur' => 'rubab and sitar lead the melody, light dholak',
                        }, $out['prompt']);
                        self::assertStringContainsString('no slow free-rhythm parts, no harmonium lead. Medium tempo.', $out['prompt']);
                    } elseif ($modernPashto) {
                        $this->assertModernPashto($out['prompt'], 'nazm', $seconds);
                    } else {
                        self::assertStringContainsString('Keyboard, soft beat, light strings and a short rubab touch.', $out['prompt']);
                        self::assertStringNotContainsString('nazm', $out['prompt']);
                    }
                    self::assertStringContainsString('Sing each line once, as one connected flowing phrase.', $out['prompt']);
                    if (in_array($voice, ['duet', 'choir'], true)) {
                        self::assertStringContainsString("Leave the labels unsung. {$voice}.", $out['prompt']);
                        self::assertDoesNotMatchRegularExpression('/alternate|split a stanza|one lead|choir joins|choir throughout|no choir|both singers/i', $out['prompt']);
                    }
                    if ($language === 'ps' && $seconds === 180 && $voice !== 'choir' && ($file = getenv('SHRANG_CHAHARPAREH_REPORT'))) {
                        file_put_contents($file, "$style · $voice\n".implode(' → ', $actual)."\n", FILE_APPEND);
                    }
                }
            }
        }
        $this->get(route('admin.jobs.index'))->assertOk()->assertSee('[Verse 1]');
        $limits = $settings->lyricWordLimits() + ['chaharpareh_180' => 3, 'chaharpareh_60' => 1, 'chaharpareh_30' => 2];
        $this->post(route('admin.ai.update'), ['key' => AdminSettingsService::LYRIC_WORD_LIMITS, 'word_limits' => $limits])->assertSessionHasNoErrors();
        $body = implode("\n", $verses)."\nextra";
        foreach ([180 => 8, 60 => 4, 30 => 8] as $seconds => $lines) {
            self::assertSame($lines, $shape::chaharparehInput($body, $seconds, $settings->chaharparehLimits())['lines']);
        }
        $limits['chaharpareh_180'] = 1;
        $this->post(route('admin.ai.update'), ['key' => AdminSettingsService::LYRIC_WORD_LIMITS, 'word_limits' => $limits])
            ->assertSessionHasErrors('word_limits.chaharpareh_180');
        self::assertSame(3, $settings->chaharparehLimits()['chaharpareh_180']);
    }

    private function assertModernPashto(string $prompt, string $form, int $seconds): void
    {
        self::assertStringContainsString("Modern Pashto {$form} — a contemporary, polished production that keeps the poetry at the centre. Emotional and melodic, with a calm groove, warm instruments (piano, acoustic guitar, soft strings, light percussion) and a gentle Pashto melodic touch. Not a dance or party song. Arrange the music freely.", $prompt);
        self::assertStringContainsString("Use the full {$seconds} seconds, with no long empty ending.", $prompt);
        self::assertStringContainsString('Sing only the supplied words exactly as marked in the given order. Never invent lyrics or add unrequested repeats.', $prompt);
        if ($form === 'ghazal') {
            self::assertSame(1, substr_count($prompt, 'Open with a short vocal alaap, no instrumental intro.'));
            self::assertSame(1, substr_count($prompt, "Lyrics:\n[Intro - short vocal alaap \"aaa\", about 3 seconds]\n\n[Verse 1]"));
        } else {
            self::assertStringNotContainsString('alaap', $prompt);
        }
        $call = $form === 'tappa' && $seconds === 180;
        self::assertSame((int) $call, substr_count($prompt, 'Sing the supplied middle [Call] once, just before the next tappa.'));
        self::assertSame($call ? 2 : 0, substr_count($prompt, '[Call]'));
        self::assertDoesNotMatchRegularExpression('/\[Instrumental|harmonium|rubab|tabla|surnai|aaay|classical|devotional|folk|\btempo\b|refrain/i', $prompt);
    }

    public function test_owner_approved_tappa_payload_lock(): void
    {
        $owner = $this->prepareFixtureOwner();
        $settings = app(AdminSettingsService::class);
        $limits = ['tappa' => 7, 'modern_tappa' => 8, 'tappa_60' => 3, 'tappa_30' => 1, 'tappa_call' => 1];
        $settings->saveLyricWordLimits($settings->lyricWordLimits() + $limits, $owner->id);
        self::assertSame($limits, $settings->tappaSettings());
        $this->post(route('admin.ai.update'), ['key' => AdminSettingsService::NEW_VOICE_CHOICES, 'value' => 'on'])->assertSessionHasNoErrors();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);

        $path = base_path('tests/Fixtures/approved-tappa-180.json');
        $fixture = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $source = $fixture['source'];
        $lines = array_values(array_filter(array_map('trim', explode("\n", $source))));
        self::assertCount(17, $lines);
        $index = 0;
        foreach (['tappa', 'modern_tappa'] as $style) {
            foreach (['male', 'duet', 'choir'] as $voice) {
                $job = $this->queueSong('ps', 180, $source, ++$index, $style, voice: $voice);
                app()->call([$job, 'handle']);
                $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
                $metadata = $record->request_metadata;
                $out = $metadata['song_outbound_attempts'][0];
                self::assertTrue($source === $record->clip->lyrics_input);
                $expected = implode("\n", array_slice($lines, 1, 2 * $limits[$style]));
                self::assertTrue(preg_replace('/\h+/u', ' ', $expected) === preg_replace('/\h+/u', ' ', $metadata['song_first_lyrics']['lyrics']));
                $actual = ['lyrics' => $out['lyrics'], 'prompt' => $out['prompt']];
                self::assertTrue($fixture[$style][$voice] === $actual, "Approved Tappa payload changed for {$style} {$voice}.");
            }
        }
    }

    public function test_tappa_outbound_rotation_fit_and_voice_ownership(): void
    {
        $owner = $this->prepareFixtureOwner();
        $settings = app(AdminSettingsService::class);
        $this->post(route('admin.ai.update'), ['key' => AdminSettingsService::NEW_VOICE_CHOICES, 'value' => 'on'])->assertSessionHasNoErrors();
        Http::preventStrayRequests();
        $inputs = [];
        Http::fake([
            'https://api.openai.com/*' => function (Request $r) use (&$inputs) {
                $inputs[] = $r['input'];

                return Http::response(['output' => [['content' => [
                    ['text' => json_encode(['marked_lyrics' => $r['input']])],
                ]]]]);
            },
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $index = 0;
        $shape = \App\Services\Pashto\SongShape::class;
        $this->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(), 'language' => 'ps', 'song_length' => 180,
            'lyrics' => 'یوازې یوه کرښه', 'style' => 'tappa',
        ])->assertSessionHasErrors('lyrics');
        Queue::assertNotPushed(GenerateSongJob::class);
        foreach (['tappa' => 6, 'modern_tappa' => 8] as $style => $limit) {
            foreach ([3, 8, 12] as $count) {
                foreach (['male', 'duet', 'choir'] as $voice) {
                    $source = "ټپې\n".implode("\n", array_map(fn ($n) => str_repeat("دل ", 9).$n."\n".str_repeat("ګل ", 13).$n, range(1, $count)))."\nوروستۍ کرښه";
                    $job = $this->queueSong('ps', 180, $source, ++$index, $style, voice: $voice);
                    app()->call([$job, 'handle']);
                    $record = GenerationJob::where('job_class', GenerateSongJob::class)
                        ->whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
                    $out = $record->request_metadata['song_outbound_attempts'][0];
                    self::assertSame($source, $record->clip->lyrics_input);
                    $n = min($count, $limit);
                    self::assertStringNotContainsString('ټپې', end($inputs));
                    self::assertDoesNotMatchRegularExpression('/\[(?!Intro\]|Outro\]|Instrumental\]|Call\]|Tappa \d+\])/', $out['lyrics']);
                    if ($voice === 'male') {
                        $this->actingAs($owner)->get(route('admin.jobs.index', ['search' => $record->id]))
                            ->assertOk()->assertSeeText('First request · '.(2 * $n).' lines kept')->assertSee('[Tappa 1]');
                    }
                    $call = $shape::TAPPA_CALLS[($index - 1) % 3];
                    self::assertSame($call, last(explode("\n", end($inputs))));
                    self::assertSame(($index - 1) % 3, $record->request_metadata['tappa_call_index']);
                    self::assertSame(2 * $n, count(explode("\n", $record->request_metadata['song_first_lyrics']['lyrics'])));
                    self::assertSame(1, substr_count($out['lyrics'], '[Call]'));
                    self::assertSame($style === 'tappa' ? $n - 1 : 0, substr_count($out['lyrics'], '[Instrumental'));
                    self::assertStringNotContainsString('وروستۍ', $out['lyrics']);
                    preg_match_all('/\[Tappa (\d+)\]\n[^\n]+ (\d+)\n[^\n]+ (\d+)/u', $out['lyrics'], $pairs);
                    foreach ([1, 2, 3] as $i) {
                        self::assertSame(range(1, $n), array_map('intval', $pairs[$i]));
                    }
                    $tags = $shape::sections($out['lyrics']);
                    self::assertSame('[Tappa '.(intdiv($n, 2) + 1).']', $tags[array_search('[Call]', $tags, true) + 1]);
                    if ($style === 'tappa') {
                        self::assertStringContainsString('rubab and mangay phrase', $out['prompt']);
                    } else {
                        $this->assertModernPashto($out['prompt'], 'tappa', 180);
                    }
                    self::assertStringContainsString(match (true) {
                        $voice === 'male' => 'one male singer only',
                        $style === 'tappa' => 'alternate whole tappas',
                        $voice === 'duet' => 'use both singers in a duet',
                        default => 'use a choir throughout',
                    }, $out['prompt']);
                    self::assertSame(1, substr_count($out['prompt'], 'Sing each line as one connected phrase, smooth and flowing, not word by word; let the melody carry the whole line.'));
                    if ($style === 'tappa') {
                        self::assertStringContainsString('Sing each line exactly once. Never repeat the first line or any line.', $out['prompt']);
                        self::assertStringContainsString('Brief vocal call, first tappa starts within the first 8 seconds.', $out['prompt']);
                        self::assertStringContainsString('Finish the last tappa completely before the outro; never stop mid-tappa.', $out['prompt']);
                        self::assertStringNotContainsString('village', $out['prompt']);
                        if ($voice !== 'male') {
                            self::assertDoesNotMatchRegularExpression('/one voice|solo|alone|singer only/i', $out['prompt']);
                        }
                    }
                    self::assertSame($style === 'modern_tappa' && $voice === 'choir', str_contains($out['prompt'], 'choir throughout'));
                    self::assertStringContainsString($out['lyrics'], $out['prompt']);
                    if ($voice !== 'choir' && ($file = getenv('SHRANG_TAPPA_SECTION_REPORT'))) {
                        file_put_contents($file, "$style · $count supplied · $n kept · $voice\n".implode(' → ', $tags)."\n\n", FILE_APPEND);
                    }
                }
            }
        }

        $settings->savePashtoPronunciation(array_fill_keys([30, 60, 180], false), 'eastern', $owner->id);
        $settings->saveLyricWordLimits($settings->lyricWordLimits() + ['tappa' => 2, 'tappa_call' => 0], $owner->id);
        $job = $this->queueSong('ps', 180, $source, ++$index, 'tappa', voice: 'choir');
        app()->call([$job, 'handle']);
        $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
        $lyrics = $record->request_metadata['song_outbound_attempts'][0]['lyrics'];
        self::assertStringNotContainsString('[Call]', $lyrics);
        self::assertSame(2, substr_count($lyrics, '[Tappa '));
        self::assertStringContainsString('alternate whole tappas', $record->request_metadata['song_outbound_attempts'][0]['prompt']);

        $job = $this->queueSong('ps', 180, $source, ++$index, 'modern_tappa', voice: 'choir');
        app()->call([$job, 'handle']);
        $record = GenerationJob::whereHas('clip', fn ($q) => $q->where('title', 'Synthetic sample '.$index))->sole();
        self::assertArrayNotHasKey('tappa_call_index', $record->request_metadata);
        $out = $record->request_metadata['song_outbound_attempts'][0];
        self::assertStringNotContainsString('[Call]', $out['prompt']);
        self::assertStringNotContainsString('[Call]', $out['lyrics']);
        self::assertStringContainsString('use a choir throughout', $out['prompt']);
    }

    public function test_sufi_kalam_keeps_choir_and_duration_without_prescribing_the_music(): void
    {
        foreach ([30, 60, 180] as $seconds) {
            foreach ([true, false] as $authored) {
                $lyrics = $authored ? "[Verse]\nA\nB" : "[Intro]\n\n[Verse]\nA\n\n[Verse]\nA\n\n[Outro]";
                $prompt = \App\Services\Pashto\Prompt::build($lyrics, $seconds, 'Sufi Kalam', 'choir',
                    styleKey: 'sufi_kalam', authored: $authored);
                self::assertStringContainsString('Music style: Sufi Kalam — spiritual, devotional Sufi music with a soulful, uplifting feel. Arrange the music freely.', $prompt);
                self::assertStringContainsString('Begin with a short, free vocal alaap: the lead voice sings a soft "aaa" for a few seconds, without words, before the first line.', $prompt);
                self::assertSame((int) ($seconds === 180 && ! $authored), substr_count($prompt, 'Each line is sung twice, as written.'));
                self::assertStringContainsString('use a choir throughout.', $prompt);
                self::assertStringContainsString("Use the full {$seconds} seconds.", $prompt);
                self::assertDoesNotMatchRegularExpression('/harmonium|slow|tempo|without extra repeats/i', $prompt);
            }
        }
    }

    public static function pashtoArrangements(): iterable
    {
        yield 'fast_ghazal-180' => ['fast_ghazal', 180];
        foreach (['', 'slow_ghazal', 'tappa', 'modern_tappa', 'charbeta', 'badala', 'attan_wedding', 'wedding_song', 'pashto_folk', 'rubab_tabla', 'modern_emotional', 'sufi_kalam', 'lullaby', 'sad_migration', 'romantic', 'patriotic'] as $style) {
            foreach ([30, 60, 180] as $seconds) {
                yield ($style ?: 'automatic').'-'.$seconds => [$style, $seconds];
            }
        }
    }

    #[DataProvider('pashtoArrangements')]
    public function test_pashto_style_outbound(string $style, int $seconds): void
    {
        $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => $r['input']])],
            ]]]]),
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['steps' => []]),
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => Http::response(['candidates' => []]),
        ]);
        $source = "زما وطن\nزما غرونه\nزما سیند\nزما کور\n\nزما باغ\nزما ګل\nزما سبا\nزما رڼا";
        if (\App\Services\Pashto\SongShape::isTappa($style)) {
            $source = implode("\n", array_map(fn ($n) => str_repeat("دل ", 9).$n."\n".str_repeat("ګل ", 13).$n, range(1, 4)));
        }
        $job = $this->queueSong('ps', $seconds, $source, 1, $style);
        app()->call([$job, 'handle']);
        $record = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        $request = $record->request_metadata['song_outbound_attempts'][0];
        $lyrics = $request['lyrics'];
        self::assertSame($source, $record->clip->lyrics_input);
        self::assertStringContainsString("Lyrics:\n".$lyrics, $request['prompt']);
        self::assertStringNotContainsString('Strong rhythm and energy', $request['prompt']);
        self::assertSame($style === 'sufi_kalam' && $seconds === 180, str_contains($request['prompt'], 'Each line is sung twice, as written.'));
        self::assertSame($style === 'sufi_kalam', str_contains($request['prompt'], 'the lead voice sings a soft "aaa"'));
        self::assertSame($style === 'attan_wedding', str_contains($request['prompt'],
            'Traditional Pashtun attan: dhol plays the attan rhythm, harmonium plays the melody, clapping; starts at a slow dance pace and speeds up in clear stages; circle-dance energy. No surnai, no shehnai, no wind instruments.'));
        $shape = \App\Services\Pashto\SongShape::class;
        $tags = $shape::sections($lyrics);
        if ($shape::isTappa($style)) {
            self::assertSame((int) ($seconds === 180), substr_count($lyrics, '[Call]'));
            if ($style === 'modern_tappa') {
                $this->assertModernPashto($request['prompt'], 'tappa', $seconds);
            } else {
                self::assertStringContainsString('Each tappa is a separate complete poem; never repeat or mix lines between tappas.', $request['prompt']);
            }
            self::assertStringNotContainsString('[Refrain]', $lyrics);
            $lyrics = preg_replace('/\[Call\]\n[^\n]+\n\n/u', '', $lyrics);
        }
        $sequence = [];
        $original = preg_split('/\R+/u', $source);
        $plain = static fn ($s) => strtr(preg_replace('/\p{M}/u', '', $s), ['گ'=>'ګ', 'ه'=>'']);
        $keys = array_map($plain, $original);
        foreach (preg_split('/\R+/u', $lyrics) as $line) {
            if (! in_array($line, $tags, true)) {
                $index = array_search($plain($line), $keys, true);
                self::assertNotFalse($index);
                $sequence[] = $index + 1;
            }
        }
        $order = implode('', $sequence);
        if (isset($shape::CHORUS[$shape::pashtoStyle($style, $source, $seconds)])) {
            self::assertSame([30=>'12345678', 60=>'123412', 180=>'123412567812'][$seconds], $order);
            self::assertSame('[Verse]', $tags[0]);
            self::assertStringContainsString($shape::CHORUS[$shape::pashtoStyle($style, $source, $seconds)], $request['prompt']);
        } elseif (in_array($style, ['slow_ghazal', 'fast_ghazal'], true)) {
            $expected = $seconds === 180 ? $shape::ghazal($source, style: $style) : $shape::social($source, $source, 'ps', $seconds, app(AdminSettingsService::class)->lyricWordLimits()[$seconds], true)['lyrics'];
            self::assertSame($plain($expected), $plain($lyrics));
        } elseif ($shape::isTappa($style)) {
            self::assertSame([30 => '12', 60 => '123456', 180 => '12345678'][$seconds], $order);
        } elseif ($seconds < 180) {
            $hook = match ($style) {
                'lullaby' => '1', 'charbeta', 'badala' => '1234', default => '12',
            };
            self::assertSame('12345678'.($seconds === 60 ? $hook : ''), $order);
            self::assertSame($seconds === 30 ? ['[Intro]', '[Verse]'] : ['[Intro]', '[Verse]', '[Refrain]', '[Outro]'], $tags);
        } else {
            self::assertSame(match ($style) {
                'charbeta' => '12345678412341234', 'badala' => '1234567841234',
                'attan_wedding' => '123412567812', 'wedding_song' => '123412567812',
                'sufi_kalam' => '1234123456785678', 'modern_emotional' => '12341256781212',
                'lullaby' => '1234156781', default => '123412567812',
            }, $order);
            $middle = match ($style) {
                'charbeta' => 'RIVRRR', 'badala' => 'RIVRR',
                'attan_wedding' => 'VRIVR', 'wedding_song' => 'VRVR',
                'sufi_kalam' => 'VVVV', 'modern_emotional' => 'VRVRIR',
                'pashto_folk', 'rubab_tabla' => 'VRIVR', default => 'VRVR',
            };
            $labels = ['V'=>'[Verse]', 'R'=>'[Refrain]', 'I'=>'[Instrumental]'];
            self::assertSame(['[Intro]', ...array_map(fn ($part) => $labels[$part], str_split($middle)), '[Outro]'], $tags);
        }
        $preview = $this->postJson(route('admin.pashto-pronunciation.try-it'), ['sample'=>$source, 'style'=>$style, 'seconds'=>$seconds, 'path'=>'prepared'])->assertOk();
        self::assertSame($tags, $shape::sections($preview->json('text')));
    }

    public function test_four_audience_length_and_actual_pashto_route(): void
    {
        $owner = $this->prepareFixtureOwner();
        $member = User::factory()->create(['role'=>'user', 'is_active'=>true, 'email_verified_at'=>now(), 'credit_balance'=>200]);
        Http::preventStrayRequests();
        Http::fake(['*/v1beta/interactions'=>Http::response(['steps'=>[]]),
            '*/v1beta/models/lyria-*'=>Http::response(['candidates'=>[['finishReason'=>'SAFETY']]])]);
        $service = app(AdminSettingsService::class);
        AdminSetting::create(['key'=>'create_v2_enabled','value'=>'1','cast'=>'bool','label'=>'Create v2']);
        $resolver = \App\Services\AI\LyriaModeResolver::class;
        foreach (['en','fa_af','fa_ir','ur','ar','hi','es','pt','de','fr','ja','ko'] as $language) {
            $mode = $resolver::song('dev_pro_180', $language);
            self::assertSame($mode, $resolver::songRoute($mode, $language, false, true));
        }
        $service->savePashtoPronunciation(array_fill_keys([30,60,180], false), 'eastern', $owner->id);
        $url = route('admin.ai.update');
        $payload = ['key'=>'pashto_lyria_four'];
        $this->actingAs($member)->post($url, $payload+['value'=>'everyone'])->assertForbidden();
        $this->actingAs($owner)->postJson($url, $payload+['value'=>'invalid'])->assertUnprocessable();
        $this->get(route('admin.song-controls'))->assertOk()->assertSee('New singer (Lyria 4)')->assertSee('key=audience');
        $source = "په انګړ کې ګلونه خاندي\nد ونو پاڼې راته خاندي\n\nزما د کلي لارې روښانه دي\nد پسرلي شپې څومره ښکلې دي";
        foreach ([
            ['off',$owner,180,'lyria-3.5'], ['admins',$member,60,'lyria-3.5'],
            ['admins',$owner,30,'lyria-3-clip-preview'], ['admins',$owner,60,'lyria-4'],
            ['everyone',$member,180,'lyria-4'], ['off',$member,180,'lyria-3.5'],
        ] as $index => [$audience,$user,$seconds,$expected]) {
            $this->actingAs($owner)->post($url, $payload+['value'=>$audience])->assertRedirect();
            $this->actingAs($user);
            $worker = $this->queueSong('ps', $seconds, $source, $index, 'modern_emotional', 'Soft guitar', 'male');
            app()->call([$worker,'handle']);
            $record = GenerationJob::whereHas('clip', fn($q)=>$q->where('title','Synthetic sample '.$index))->sole();
            $attempts = $record->request_metadata['song_outbound_attempts'];
            self::assertCount(1, $attempts);
            self::assertSame($expected,$record->request_metadata['effective_model']);
            self::assertSame($expected,$attempts[0]['mode']['model']);
            if ($user === $owner && $expected === 'lyria-4') {
                self::assertStringContainsString('Modern Pashto studio song, sung in Pashto.', $attempts[0]['prompt']);
                self::assertSame(1, substr_count($attempts[0]['prompt'], 'sung in Pashto.'));
            } else {
                self::assertStringContainsString($expected === 'lyria-4' ? 'New music,' : 'New Pashto music. Rubab leads', $attempts[0]['prompt']);
                if ($expected === 'lyria-4') self::assertSame(1, substr_count($attempts[0]['prompt'], 'Sung in Pashto.'));
            }
            self::assertStringContainsString('Soft guitar', $attempts[0]['prompt']);
        }
        self::assertSame(2, \App\Models\AiUsageLog::where('model','lyria-4')->where('provider_cost_usd',0.10)->count());
        self::assertSame(2, \Illuminate\Support\Facades\DB::table('provider_exposures')->where('model','lyria-4')->where('authorized_micro_usd',100000)->count());
    }

    public static function fourResponses(): array
    {
        return [[200],[503],[404],[408],[429],[0],[503,true],[503,false,true]];
    }

    #[DataProvider('fourResponses')]
    public function test_four_delivery_and_technical_fallback(int $status, bool $different = false, bool $custom = false): void
    {
        $owner = $this->prepareFixtureOwner();
        app(AdminSettingsService::class)->setPashtoFour('admins', $owner->id);
        $audio = base64_encode((new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi',
            '-i','anullsrc=r=48000:cl=stereo','-t','3','-f','mp3','pipe:1']))->mustRun()->getOutput());
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn (Request $r) => Http::response(['output'=>[['content'=>[
                ['text'=>json_encode(['marked_lyrics'=>$r['input']])],
            ]]]]),
            '*/v1beta/interactions' => function (Request $request) use ($status, $audio) {
                $output = ['steps' => [['type' => 'model_output', 'content' => [
                    ['type' => 'audio', 'data' => $audio],
                ]]]];
                if ($request['model'] === 'lyria-3.5') {
                    return Http::response($output);
                }
                if ($status === 0) {
                    return Http::failedConnection()($request);
                }
                $output['id'] = 'private-interaction-fixture';
                $output['steps'][0]['content'][] = ['type' => 'text', 'text' => 'private-plan-fixture'];
                return Http::response($status === 200 ? $output : ['error' => ['code' => $status]], $status);
            },
        ]);
        if ($custom) {
            $controls = app(\App\Services\SongControls::class);
            $controls->save('mix.ps.four', array_fill_keys($controls::PARTS, false), $controls->defaults('ps',true), $owner->id);
            $controls->save('mix.ps.old', ['marks'=>false,'dictionary'=>true,'letters'=>false,'endings'=>false], $controls->defaults('ps',false), $owner->id);
            $controls->save('intro.60', 0, null, $owner->id);
            app(\App\Services\Pashto\WordDictionary::class)->save('کتاب', 'کِتاب');
            $worker = $this->queueSong('ps',60,"کتاب\nکتاب",1,'modern_emotional','','female');
        } elseif ($different) {
            app(\App\Services\Pashto\WordDictionary::class)->save('ګلونه', 'ګُلُونَه');
            $worker = $this->queueSong('ps',60,str_repeat("ګلونه کوره ګلونه\n", 4),1,'modern_emotional','','female');
        } else {
            $worker = $this->queueSong('ps',60,"د شنو ونو سیوری ښکلی دی\nزما د کلي نوم خوږ دی\n\nد رڼا پر لاره ځو\nپر خپلو پښو مزل کوو",1,'modern_emotional','Quiet piano','female');
        }
        $job = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        $calls = $status===429 ? 3 : 1;
        for ($n=1; $n<=$calls; $n++) {
            $queue = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
            $queue->shouldReceive('attempts')->andReturn($n);
            if ($n<$calls) $queue->shouldReceive('release')->once()->with($n===1?15:45);
            $worker->setJob($queue);
            app()->call([$worker,'handle']);
        }
        $job->refresh();
        $meta = $job->request_metadata;
        self::assertSame('done',$job->status);
        self::assertSame($status===200?'lyria-4':'lyria-3.5',$meta['effective_model']);
        self::assertCount($calls+(int)($status!==200),$meta['music_generation_attempts']);
        $attempts = $meta['song_outbound_attempts'];
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1beta/interactions')
            && $r->hasHeader('x-goog-api-key') && $r->hasHeader('Api-Revision', '2026-05-20')
            && $r->data() === ['model' => 'lyria-4', 'input' => $attempts[0]['prompt'], 'store' => true]);
        if ($status === 200) {
            self::assertSame(['id' => 'private-interaction-fixture', 'plan' => 'private-plan-fixture'],
                \Illuminate\Support\Facades\Crypt::decrypt($meta['lyria_edit']));
            self::assertStringNotContainsString('private-plan-fixture', $job->toJson());
            self::assertStringNotContainsString('private-interaction-fixture', $job->toJson());
        } else {
            self::assertArrayNotHasKey('lyria_edit', $meta);
        }
        if ($custom) {
            self::assertSame("کتاب\nکتاب",$attempts[0]['lyrics']);
            self::assertStringContainsString('کِتاب',$attempts[1]['lyrics']);
            foreach ($attempts as $index => $attempt) {
                self::assertSame($index === 1, str_contains($attempt['prompt'], \App\Services\SongOpening::direction(0)));
                self::assertStringNotContainsString('[Intro]',$attempt['prompt']);
            }
            Http::assertNotSent(fn (Request $r) => !str_ends_with($r->url(), '/v1beta/interactions'));
        } else {
            self::assertStringContainsString('Modern Pashto studio song, sung in Pashto.',$attempts[0]['prompt']);
            self::assertSame(1, substr_count($attempts[0]['prompt'], 'sung in Pashto.'));
        }
        if ($different) {
            self::assertSame(['four','old'],array_column($attempts,'letter_singer'));
            self::assertStringContainsString('ګُلُونَه',$attempts[0]['lyrics']);
            self::assertStringContainsString('ګُلُونَ',$attempts[1]['lyrics']);
            self::assertStringNotContainsString('ګُلُونَه',$attempts[1]['prompt']);
            self::assertStringContainsString($attempts[1]['lyrics'],$attempts[1]['prompt']);
            $calls = Http::recorded()->map(fn ($call) => $call[0]->url());
            $firstMusic = $calls->search(fn ($url) => str_ends_with($url, '/v1beta/interactions'));
            self::assertGreaterThan(0, $firstMusic);
            self::assertFalse($calls->slice($firstMusic)->contains(fn ($url) => str_contains($url, 'api.openai.com')));
        } elseif (!$custom && $status!==200) {
            self::assertSame($meta['pashto_singing']['alternate_lyrics'],last($attempts)['lyrics']);
            $legacy = \App\Services\Pashto\Prompt::build(last($attempts)['lyrics'],60,'','female',null,'Quiet piano',false,'modern_emotional');
            self::assertSame($legacy,last($attempts)['prompt']);
            self::assertSame('female',$meta['performance']['lead']);
            self::assertStringContainsString('Quiet piano',$attempts[0]['prompt']);
            foreach (array_slice($attempts,0,-1) as $try) {
                self::assertSame($attempts[0]['prompt'],$try['prompt']);
            }
        }
        $this->assertDatabaseHas('credit_reservations',['generation_job_id'=>$job->id,'status'=>'committed']);
        self::assertSame(1000-$job->credits_charged,$owner->fresh()->credit_balance);
        Queue::assertPushed(\App\Jobs\GenerateCoverImageJob::class,1);
        $clip=$job->clip;
        $asset=$clip->mediaAssets()->where('type','song_audio')->sole();
        $this->get(route('studio.show',$clip))->assertOk()->assertSee('<audio', false);
        $this->get($asset->delivery_url)->assertOk();
        $this->get($asset->download_url)->assertOk()->assertDownload();
    }

    private function queueSong(string $language, int $seconds, string $lyrics, int $index, string $style = '', string $sound = '', ?string $voice = null, bool $forceLanguage = false): GenerateSongJob
    {
        $this->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(), 'title' => 'Synthetic sample '.$index,
            ...($forceLanguage ? ['language_choice'=>$language] : []),
            'language' => $language, 'song_length' => $seconds, 'lyrics' => $lyrics, 'style' => $style, 'creative_direction' => $sound,
            ...($voice ? ['voice' => $voice] : []),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Queue::pushed(GenerateSongJob::class)->last();
    }
}
