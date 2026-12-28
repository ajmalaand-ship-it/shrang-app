<?php

namespace Tests\Feature\Pashto;

use App\Services\Pashto\Clean;
use App\Services\Pashto\Completeness;
use App\Services\Pashto\Marks;
use App\Services\Pashto\PronunciationRules;
use App\Services\PromptService;
use App\Services\Pashto\Harakat;
use App\Services\Pashto\Prompt;
use App\Services\Pashto\SingingLetters;
use App\Services\Pashto\SongShape;
use App\Services\Pashto\SwapRecovery;
use App\Services\Pashto\Transplant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Support\BuildsProviderExposureSchema;
use App\Services\AI\LyriaProvider;

final class SingingPipelineTest extends TestCase
{
    use BuildsProviderExposureSchema;

    public function test_tappa_heading_and_orphans_never_move_pairs(): void
    {
        $short = trim(str_repeat('دل ', 9));
        $long = trim(str_repeat('ګل ', 13));
        $source = "ټپې\n$short 1\n$long 1\n$long 2\n$short 3\n$short 4\n$long 4\n$short 5";
        $fit = SongShape::tappaInput($source, 'tappa', 180, \App\Services\AdminSettingsService::TAPPA_DEFAULTS);
        self::assertSame("$short 1\n$long 1\n$short 4\n$long 4", $fit['captions']);
        self::assertSame("$short\n$long", SongShape::withoutHeading("My short title\n\n$short\n$long"));
        $body = "The moon is rising in the east\nThe stars are falling in the west";
        self::assertSame($body, SongShape::withoutHeading("Night sky\n".$body));
        self::assertSame("My love\nMy heart", SongShape::withoutHeading("My love\nMy heart"));
    }

    public function test_pashto_automatic_selection_and_authored_structure(): void
    {
        foreach (['modern_ghazal'=>"a x\nb x\nc\nd x", 'modern_tappa'=>str_repeat("دل ", 9)."\n".str_repeat("ګل ", 13), 'modern_chaharpareh'=>"a\nb\nc\nd",
            'modern_emotional'=>"a\nb\nc", 'sad_migration'=>'بېلتون', 'romantic'=>'مینه', 'patriotic'=>'وطن'] as $key=>$text) {
            self::assertSame($key, SongShape::pashtoStyle('', $text, 180));
        }
        $text = "[Verse]\na\nb\n[Chorus]\nc\nd";
        foreach ([30,60,180] as $seconds) {
            foreach (array_keys(app(PromptService::class)->pashtoOptions()) as $key) {
                if (isset(SongShape::CHORUS[SongShape::pashtoStyle($key, $text, $seconds)])) {
                    self::assertStringStartsWith("[Chorus]\na\nb\n\n[Verse]\nc\nd", SongShape::pashto($text, $text, $key, $seconds, 80)['lyrics']);
                    continue;
                }
                if ($seconds === 180 && in_array($key, ['slow_ghazal', 'fast_ghazal'], true)) {
                    self::assertSame(SongShape::ghazal($text, style: $key), SongShape::pashto($text, $text, $key, $seconds, 80)['lyrics']);
                    continue;
                }
                if (SongShape::isChaharpareh($key)) {
                    $verse = "a\nb\nc\nd";
                    $closing = $seconds === 180 ? "\n\n[Closing]\n".$verse : '';
                    self::assertSame("[Intro]\n\n[Verse 1]\n".$verse.$closing."\n\n[Outro]",
                        SongShape::pashto($verse, $verse, $key, $seconds, 80)['lyrics']);
                    continue;
                }
                if (SongShape::isTappa($key)) {
                    $pair = trim(str_repeat("دل ", 9))."\n".trim(str_repeat("ګل ", 13));
                    self::assertStringContainsString("[Tappa 1]\n".$pair, SongShape::pashto($pair, $pair, $key, $seconds, 80)['lyrics']);
                    continue;
                }
                self::assertSame($text, SongShape::pashto($text, $text, $key, $seconds, 80)['lyrics']);
            }
        }
        self::assertStringNotContainsString('[Tappa 2]', SongShape::pashto($pair, $pair, 'tappa', 30, 2)['lyrics']);
    }

    public function test_chaharpareh_preserves_boundaries_and_drops_partial_stanzas(): void
    {
        $limits = \App\Services\AdminSettingsService::CHAHARPAREH_LIMITS;
        $body = SongShape::withoutHeading("Title\n\na\nb\nc\nd\n\npartial\nfragment\n\ne\nf\ng\nh\n\nlast");
        $selection = SongShape::chaharparehInput($body, 180, $limits);
        self::assertSame(['lyrics' => "a\nb\nc\nd\n\ne\nf\ng\nh", 'lines' => 8], $selection);
        self::assertSame($selection, SongShape::chaharparehInput("a\nb\nc\nd\ne\nf\ng\nh\ni\nj", 60, $limits));
        self::assertSame(4, SongShape::chaharparehInput($body, 30, $limits)['lines']);
    }

    public function test_ghazal_detection_uses_whole_radif_words_and_respects_an_explicit_other_style(): void
    {
        $source = "[Chorus]\nالف دل کې!\nب دل کِې،\n\n[Verse 1]\nدرې\nڅلور دل کې\nپنځه\nشپږ کې";
        foreach (['ps' => 'modern_ghazal', 'fa_af' => 'dari_ghazal', 'fa_ir' => 'persian_ghazal', 'ur' => 'ghazal'] as $language => $style) {
            foreach ([30, 60, 180] as $seconds) {
                self::assertSame($style, SongShape::ghazalStyle($language, '', $seconds, $source));
                self::assertSame($style, SongShape::ghazalStyle($language, $style, $seconds, "one\ntwo\nthree\nfour"));
                self::assertNull(SongShape::ghazalStyle($language, 'romantic', $seconds, $source));
                self::assertNull(SongShape::ghazalStyle($language, '', $seconds, "a red\nb red\nc\nd infrared"));
                self::assertNull(SongShape::ghazalStyle($language, '', $seconds, "a blue\nb red\nc\nd red"));
                self::assertNull(SongShape::ghazalStyle($language, '', $seconds, "a red\nb red\nc\nd red\ne"));
            }
        }
        self::assertNull(SongShape::ghazalStyle('en', '', 180, $source));
    }

    public function test_short_songs_spend_the_guide_on_the_poem_before_one_optional_repeat(): void
    {
        $poem = "one two three four\nfive six seven eight\n\n[Chorus]\nnine ten eleven twelve\nthirteen fourteen fifteen sixteen";
        foreach ([30, 60] as $seconds) {
            foreach ([true, false] as $ghazal) {
                $shape = fn ($guide) => SongShape::social($poem, $poem, 'en', $seconds, $guide, $ghazal);
                self::assertSame(['[Verse] 1, 2'], $shape(15)['sections']);
                self::assertSame(['[Verse] 1, 2, 3, 4'], $shape(23)['sections']);
                self::assertSame(['[Verse] 1, 2, 3, 4', '[Chorus] 1, 2'], $shape(24)['sections']);
                self::assertSame("[Verse]\none two three four\nfive six seven eight\nnine ten eleven twelve\nthirteen fourteen fifteen sixteen\n\n[Chorus]\none two three four\nfive six seven eight", $shape(30)['lyrics']);
            }
            $long = "a b\nc d\n\ne f\ng h\n\ni j\nk l\n\nm n\no p";
            self::assertSame(['[Verse] 1, 2, 3, 4, 5, 6'], SongShape::social($long, $long, 'en', $seconds, 14, false)['sections']);
            $free = "one two\nthree four\nfive six seven eight nine\nten";
            self::assertSame(['[Verse] 1, 2'], SongShape::social($free, $free, 'en', $seconds, 7, false)['sections']);
        }
    }

    public function test_matla_closes_long_ghazals_and_never_interrupts_short_ones(): void
    {
        self::assertSame(SongShape::ghazal("A B\nC"), SongShape::ghazal("A  B\nC"));
        $source = "[Verse 1]\r\nA\r\nB\r\nC\r\nD\r\nE\r\nF";
        $break = '[Instrumental - harmonium and tabla solo, about 8 seconds]';
        $expected = '[Intro - short vocal alaap "aaa", about 3 seconds]'."\n\n[Verse 1]\nA\nB\n\n".$break;
        foreach (["C\nD", "E\nF"] as $index => $pair) {
            $expected .= "\n\n[Verse ".($index + 2)."]\n".$pair."\n\n[Refrain]\nB";
        }
        self::assertSame($expected."\n\n".$break."\n\n[Closing]\nA\nB\n\n[Outro - gentle fade, at most 5 seconds]", SongShape::ghazal($source));
        foreach (['ps', 'fa_af', 'fa_ir', 'ur'] as $lang) {
            foreach ([30, 60] as $seconds) {
                $text = "A\nB\nC C C\nD D D\nE\nF";
                self::assertSame(['[Verse] 1, 2', '[Chorus] 1, 2'], SongShape::social($text, $text, $lang, $seconds, 5, true)['sections']);
            }
        }
        self::assertStringNotContainsString("\nC\n", SongShape::ghazal("A\nB\nC"));
    }

    public function test_ghazal_fit_keeps_endpoints_and_whole_marked_pairs(): void
    {
        foreach ([2, 3, 5, 8] as $n) {
            $text = implode("\n", array_map(fn ($i) => "a$i\nb$i", range(1, $n)));
            foreach (['slow_ghazal' => 3, 'fast_ghazal' => 4] as $style => $max) {
                $lyrics = SongShape::ghazal($text, style: $style);
                $kept = [...range(1, min($max, $n) - 1), $n];
                preg_match_all('/\[Verse \d+\]\na(\d+)\nb(\d+)/', $lyrics, $matches);
                self::assertSame($kept, array_map('intval', $matches[1]));
                self::assertSame($matches[1], $matches[2]);
                self::assertSame(count($kept) - 1, substr_count($lyrics, "[Refrain]\nb1\n"));
                self::assertSame(2, substr_count($lyrics, 'about '.($max === 3 ? 8 : 4).' seconds]'));
                self::assertStringNotContainsString('[Chorus]', $lyrics);
            }
        }
        self::assertSame(4, SongShape::ghazalLimit(str_repeat('دل ', 16), 4));
        self::assertSame(3, SongShape::ghazalLimit(str_repeat('دل ', 17), 4));
        self::assertSame(2, SongShape::ghazalLimit(str_repeat('دل ', 17), 2));
        self::assertSame(2, substr_count(SongShape::ghazal($text, limits: ['slow' => 2]), '[Verse '));
    }

    public function test_redundant_zabar_and_exact_zhor_do_not_change_other_onsets(): void
    {
        $input = 'نَاَسْتْ رَڼَاَ بَاَزْ بَاَبَاَ اَتَڼ ژُوَر ژور ژُوَرې';
        self::assertSame('نَاسْتْ رَڼَا بَازْ بَابَا اَتَڼ ژَوَر ژَوَر ژُوَرې', SingingLetters::spoken($input, [], []));
        self::assertSame('ژُوَنْد ژُوَنْدُون ژَوَر', SingingLetters::spoken(
            'ژُوَنْد ژُوَنْدُون ژُوَر', array_fill_keys(['ژوند','ژوندون','ژور'], ['source' => 'admin']), []
        ));
    }

    public function test_vowel_endings_and_real_clusters(): void
    {
        foreach (['ې','ی','ي','ه','و','ا'] as $vowel) {
            self::assertSame('د'.$vowel, SingingLetters::spoken('دْ'.$vowel, [], []));
        }
        self::assertSame('رَڼَا دې سْپِین', SingingLetters::spoken('رَڼَاَ دْې سپین', [], []));
    }

    public function test_only_vocalic_final_heh_drops_at_every_position(): void
    {
        $text = "مَیْکَدَه، سِیپَارَه شَپَه\nهَغَه شاه الله آه! هِله هَم هَغَه\nتۀ زْړۀ پۀ نۀ بۀ څۀ نه\u{0654} شپهَ";
        self::assertSame("مَیْکَدَ، سِیپَارَ شَپَ\nهَغَ شا اللا آه! هِله هَم هَغَ\nتۀ زْړۀ پۀ نۀ بۀ څۀ نۀ شپَ",
            SingingLetters::spoken($text, [], PronunciationRules::PRONOUNCED_HEH));
        self::assertSame('آ شاه مَیْکَدَه', SingingLetters::spoken('آه شاه مَیْکَدَه', [], ['شاه', 'میکده']));
    }

    public function test_common_clusters_survive_incorrect_marking_without_changing_unrelated_words(): void
    {
        self::assertSame('زْمَکَ خْیَال خْیَالُونَ سْتُونَ سْتَرْګې سْپِین زْړۀ دْرُوند سْپَوږمۍ زَمَانَ',
            SingingLetters::spoken('زَمْکَه خَیَال خَیَالُونَه ستونه سترګې سپین زړه دروند سپوږمۍ زَمَانَه', [], []));
        self::assertSame('زَمْکَ', SingingLetters::spoken('زَمْکَه', ['زمکه' => ['source' => 'admin']], []));
        self::assertSame('زْمَکَ', SingingLetters::spoken('زَمْکَه', ['زمکه' => ['source' => 'learned']], []));
    }

    public function test_initial_s_clusters_keep_jazm_and_respect_existing_vowels(): void
    {
        self::assertSame('سْتُونَ، سْتَرْګې، سْپِین سْکون سکال سِند سُور اسْت',
            SingingLetters::spoken('سْتُونَ، سْتَرْګې، سْپِین سْکون سکال سِند سُور اسْت', [], []));
        self::assertSame('سْپِین', SingingLetters::spoken('سْپِین', ['سپین' => ['source' => 'admin']], []));
    }

    public function test_ayn_keeps_initial_vowels_and_changes_by_position(): void
    {
        self::assertSame('اِشق اُمر اِلم، اَدل ساءت جمَ ق ث ص ض ط ظ ذ', SingingLetters::spoken('عشق عمر عِلم، عَدل ساعت جمع ق ث ص ض ط ظ ذ', [], []));
    }

    public function test_ayn_in_unprotected_singing_words(): void
    {
        foreach ([
            'شعر، قلعه' => 'شِءر، قَلْءَه',
            'وداع شروع نیع' => 'ودا شرو نی',
            'شمع شَمْعْ شَمِع' => 'شَمَ شَمَ شَمَ',
            'شُعْر قَلْعَه' => 'شُءْر قَلْءَه',
            'ع عاع عُمر' => 'ا آ اُمر',
            'عَاشِق عآلم ااا' => 'آشِق آلم آ',
            'مُرَبَّع' => 'مُرَبَّ',
        ] as $source => $expected) {
            self::assertSame($expected, SingingLetters::spoken($source, [], []));
        }
    }

    public function test_clean_and_letters_preserve_lines_repetition_and_existing_marks(): void
    {
        self::assertSame("کور، ګډا ګډا\r\nی ګَه خِ زُ سْ",
            SingingLetters::apply(Clean::apply(" كور،ګډا  ګډا ~~\r\nى ږَه ښِ ځُ څْ ")));
        self::assertSame('دَ کور کِتابونه، دَ دې خَلکو',
            Transplant::recover('د کور کِتابونه، د دې خلکو', 'دَ کور کَتاتونه، دَ دې خَلکو'));
    }

    public function test_zwarakai_preserves_authored_spelling_and_only_allows_final_heh_changes(): void
    {
        self::assertSame('نۀ نۀ مینه', Clean::apply("نۀ نــه\u{0654} مینه"));
        self::assertSame('نۀ', Clean::withoutTatweel('نــۀ'));
        self::assertSame('سۀ نۀ', SingingLetters::apply("څه\u{0654} نۀ"));
        $custom = [['letter' => 'ۀ', 'eastern' => 'ه', 'enabled' => true]];
        self::assertSame('نۀ', SingingLetters::apply('نۀ', 'eastern', $custom));

        self::assertSame('نۀ', Transplant::recover('نه', "نه\u{0654}"));
        self::assertSame('نۀ کُور کتابونه', Transplant::recover('نه کور کتابونه', 'نۀ، کُور کتاتونه'));
        self::assertNull(Marks::additions('مینه', 'مینا'));
        self::assertNull(Marks::additions('وهل', 'وۀل'));
        self::assertSame(100.0, Completeness::measure('نه', 'نۀ')['completeness']);
        self::assertSame(100.0, Completeness::measure('نۀ', 'نۀ')['completeness']);
        self::assertSame(50.0, Completeness::measure('مڼه', 'مڼۀ')['completeness']);
        self::assertSame('نۀ', Harakat::withoutDisallowedMarks('نۀْ'));
        self::assertSame('نَۀ', Harakat::withoutDisallowedMarks('نَۀ'));
    }

    #[DataProvider('markingProviders')]
    public function test_rule_three_is_sent_when_enabled_and_removes_zabar(string $provider): void
    {
        config(['ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        $rules = PronunciationRules::DEFAULTS;
        self::assertFalse($rules[PronunciationRules::ZWARAKAI]['enabled']);
        $rules[PronunciationRules::ZWARAKAI]['enabled'] = true;
        Http::fake(function ($request) use ($provider) {
            $openAI = str_contains($request->url(), 'api.openai.com');
            $instruction = $openAI ? $request['instructions'] : data_get($request->data(), 'systemInstruction.parts.0.text');
            self::assertStringContainsString(PronunciationRules::ZWARAKAI_TEXT, $instruction);
            self::assertStringContainsString('final ه → ۀ', $instruction);

            if ($openAI && $provider === 'gemini') {
                return Http::response([], 503);
            }
            $content = ['text' => json_encode(['marked_lyrics' => "نَۀْ بَه\u{0654} مِینَه"])];
            return Http::response($openAI
                ? ['output' => [['content' => [$content]]]]
                : ['candidates' => [['content' => ['parts' => [$content]]]]]);
        });
        $result = app(Harakat::class)->apply('نه به مینه', [], rules: $rules);
        self::assertSame('نۀ بۀ مِینَه', $result['text']);
        self::assertSame(100.0, $result['completeness']);
        self::assertSame($provider, $result['chunks'][0]['provider']);
        Http::assertSentCount($provider === 'openai' ? 1 : 2);
    }

    public function test_harakat_accepts_a_response_with_only_the_final_heh_change(): void
    {
        config(['ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'output' => [['content' => [['text' => json_encode(['marked_lyrics' => 'نۀ'])]]]],
        ])]);
        $result = app(Harakat::class)->apply('نه', []);
        self::assertSame('نۀ', $result['text']);
        self::assertSame(100.0, $result['completeness']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => ! str_contains($request['instructions'], PronunciationRules::ZWARAKAI_TEXT));
        self::assertSame('نۀ', app(Harakat::class)->apply('نۀ', [])['text']);
        Http::assertSentCount(1);
    }

    public function test_historical_swap_recovery_uses_original_letters_and_sent_marks(): void
    {
        self::assertSame([
            'text' => 'څَه ږَه ټَال ګُل نۀ',
            'lines_used' => 1,
            'lines_skipped' => 2,
        ], SwapRecovery::recover(
            "څــه ږه ټال ګل نه\nغر کور\nغر",
            "[Verse]\nسَه گَه ٹَال گُل نه\u{0654}\n[Chorus]\nغَر\nغَل",
        ));
    }

    public function test_historical_long_song_recovery_skips_ambiguous_chorus_lines(): void
    {
        self::assertSame([
            'text' => "نۀ\nنۀ", 'lines_used' => 2, 'lines_skipped' => 2,
        ], SwapRecovery::recover(
            "څه\nسه\nنه", "[Chorus]\nنۀ\n[Verse 1]\nسَه\n[Chorus]\nنۀ\n[Verse 2]\nسَه", true,
        ));
    }

    public function test_short_song_stanza_tagging_preserves_whitespace_and_uses_authored_breaks(): void
    {
        $lyrics = "\r\n  One \r\n \t\r\nTwo\r\nThree\r\nFour\r\n\r\nFive\r\n";
        self::assertSame("\r\n[Verse]\r\n  One \r\n \t\r\n[Chorus]\r\nTwo\r\nThree\r\nFour\r\n\r\n[Verse]\r\nFive\r\n",
            SongShape::tagStanzas($lyrics));
        self::assertSame(" \n\n", SongShape::tagStanzas(" \n\n"));
        self::assertSame("[Verse]\nOne", SongShape::tagStanzas('One'));

        // Pashto keeps its existing placement even when authored stanzas are present.
        self::assertSame("[Verse]\nOne\nTwo\n\nThree\nFour\n\n[Chorus]\nFive\nSix",
            SongShape::apply("One\nTwo\n\nThree\nFour\n\nFive\nSix", 60));
    }

    public function test_shape_and_prompt_contain_only_authored_lyrics(): void
    {
        $verse = "وریځ\nغره\nشپه";
        self::assertSame("[Verse]\nوریځ\n[Chorus]\nغره\nشپه", SongShape::apply($verse, 60));
        $short = SongShape::apply($verse, 180);
        self::assertStringStartsWith('[Verse 1]', $short);
        self::assertStringNotContainsString('[Intro]', $short);
        self::assertStringNotContainsString('[Outro]', $short);
        self::assertSame([], array_diff(preg_split('/\R/u', preg_replace('/^\[.*\]$/m', '', $short), -1, PREG_SPLIT_NO_EMPTY), explode("\n", $verse)));
        $long = "لومړی\nدویم\n\nدرېیم\nڅلورم\nپنځم\n\nشپږم\nاووم";
        $shaped = SongShape::apply($long, 180);
        self::assertStringContainsString('[Instrumental break]', $shaped);
        self::assertSame(preg_split('/\R/u', $long, -1, PREG_SPLIT_NO_EMPTY),
            preg_split('/\R/u', preg_replace('/^\[.*\]$/m', '', $shaped), -1, PREG_SPLIT_NO_EMPTY));
        $prompt = Prompt::build($short, 180, '', 'duet');
        self::assertStringContainsString('traditional Pashto folk, rubab, tabla', $prompt);
        self::assertStringContainsString('native Pashto singing with clear Pashto diction', $prompt);
        self::assertStringContainsString('male-and-female duet', $prompt);
        self::assertStringContainsString('Sing the lyrics exactly as written, word for word, in the given order.', $prompt);
        self::assertStringEndsWith("Lyrics:\n".$short, $prompt);
    }

    public function test_long_singing_uses_lyria_35_interactions_and_returns_lyrics(): void
    {
        $this->buildProviderExposureSchema();
        config(['ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
            'model' => 'lyria-3.5', 'steps' => [['content' => [
                ['type' => 'audio', 'data' => 'synthetic'], ['type' => 'text', 'text' => 'Synthetic returned lyrics'],
            ]]],
        ])]);
        $prompt = "Directions\n\nLyrics:\n[Verse]\nشَپَه";
        // Exercise the original pre-marked transport bytes under explicit Admin rollback.
        \Illuminate\Support\Facades\Cache::put('admin_setting:pashto_pronunciation', ['lengths' => [60 => false]]);
        $result = app(LyriaProvider::class)->generateMusic([
            'pronunciation' => new \App\Services\Pashto\SongPronunciation($prompt, 'ps', 60, false, []),
            'language' => 'ps', 'generation_mode' => 'dev_pro_60', 'pashto_singing' => true,
            'generation_job_id' => 'synthetic-test-job', 'prompt' => $prompt,
        ]);
        self::assertSame('done', $result['status']);
        self::assertSame('Synthetic returned lyrics', $result['lyrics']);
        self::assertSame('lyria-3.5', $result['generation_trace']['requested_model_id']);
        Http::assertSent(fn ($request) => $request['model'] === 'lyria-3.5' && $request['input'] === $prompt);
        Http::assertSentCount(1);
    }

    public function test_urdu_lyria_http_payload_removes_only_tatweel(): void
    {
        $this->buildProviderExposureSchema();
        config(['ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/models/*' => Http::response([], 503)]);
        $params = [
            'language' => 'ur', 'generation_mode' => 'dev_pro_60',
            'generation_job_id' => 'synthetic-urdu-job',
            'lyrics' => "  دِــل\u{200C}دار،\r\n  خــوش!  ",
        ];
        $params['pronunciation'] = new \App\Services\Pashto\SongPronunciation($params['lyrics'], 'ur', 60, false, []);
        app(LyriaProvider::class)->generateMusic([...$params, 'prompt' => app(PromptService::class)->buildSongPrompt($params)]);
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $task = data_get($request->data(), 'contents.0.parts.0.text');

            return is_string($task) && str_contains($task, "Lyrics:\n  دِل\u{200C}دار،\r\n  خوش!  \n") && ! str_contains($task, 'ـ');
        });
    }

    #[DataProvider('markingProviders')]
    public function test_disallowed_marks_are_removed_after_either_provider(string $provider): void
    {
        config(['ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        $original = "پَه نَه پَـه ښَې پَي پَی پَۍ شَو پَا، کُهْل تَب شَهَّ چې وَایې دې تَّې بِتَې";
        $returned = "پَهْ نَهْ پَـهْ ښَېْ پَيْ پَیْ پَۍْ شَوْ پَاْ، کُهْل تَبْ شَهَّْ چِې وَایِې دِې تِّې بِتَې";
        $expected = "پَه نَه پَـه ښَې پَي پَی پَۍ شَو پَا، کُهْل تَبْ شَهَّ چې وَایې دې تَّې بِتَې";
        $requests = [];
        Http::fake(function ($request) use ($provider, $returned, &$requests) {
            $openAI = str_contains($request->url(), 'api.openai.com');
            $requests[] = $openAI ? 'openai' : 'gemini';
            $instruction = $openAI ? $request['instructions'] : data_get($request->data(), 'systemInstruction.parts.0.text');
            self::assertStringContainsString('No jazm on a word that ends with a vowel letter: ـه ې ي ی ۍ و ا.', $instruction);
            self::assertStringContainsString('No zer on the letter before ې.', $instruction);
            if ($openAI && $provider === 'gemini') {
                return Http::response([], 503);
            }
            $content = ['text' => json_encode(['marked_lyrics' => $returned])];

            return Http::response($openAI
                ? ['output' => [['content' => [$content]]]]
                : ['candidates' => [['content' => ['parts' => [$content]]]]]);
        });
        $result = app(Harakat::class)->apply($original, []);
        self::assertSame($expected, $result['text']);
        self::assertSame($provider, $result['chunks'][0]['provider']);
        self::assertSame($provider === 'gemini' ? ['openai', 'gemini'] : ['openai'], $requests);
        self::assertStringContainsString('خَې', SingingLetters::apply($result['text']));
    }

    public static function markingProviders(): array
    {
        return [['openai'], ['gemini']];
    }

    public function test_a_valid_partial_response_does_not_trigger_a_top_up(): void
    {
        config(['ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        $seen = [];
        Http::fake(function ($request) use (&$seen) {
            self::assertStringContainsString('api.openai.com', $request->url());
            self::assertSame(Harakat::OPENAI_MODEL, $request['model']);
            $seen[] = $request['input'];
            $marked = match ($request['input']) {
                "غر\nشپه\nغر" => "غَر\nشپه\nغَر", "شپه\nغر" => "شَپَه\nغَر",
            };

            return Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $marked])]]]]]);
        });
        $marked = app(Harakat::class)->apply("غر\nشپه\nغر\n\nشپه\nغر", []);
        self::assertSame(["غر\nشپه\nغر", "شپه\nغر"], $seen);
        self::assertSame("غَر\nشپه\nغَر\n\nشَپَه\nغَر", $marked['text']);
        self::assertLessThan(100.0, $marked['completeness']);
        self::assertSame(['openai', 'openai'], array_column($marked['chunks'], 'provider'));
    }

    public function test_only_both_failed_providers_leave_a_chunk_plain(): void
    {
        config(['ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.openai.com/*' => fn () => throw new ConnectionException('cURL error 28'),
            'https://generativelanguage.googleapis.com/*' => function ($request) {
                $input = data_get($request->data(), 'contents.0.parts.0.text');
                if ($input === "شپه\nشپه") {
                    return Http::response([], 503);
                }

                return Http::response(['candidates' => [['content' => ['parts' => [
                    ['text' => json_encode(['marked_lyrics' => "غَر\nغَر"])],
                ]]]]]);
            },
        ]);
        $result = app(Harakat::class)->apply("غر\nغر\n\nشپه\nشپه", []);
        self::assertSame("غَر\nغَر\n\nشپه\nشپه", $result['text']);
        self::assertSame(['gemini', null], array_column($result['chunks'], 'provider'));
        foreach ($result['chunks'] as $chunk) {
            self::assertSame(['openai', 'gemini'], array_column($chunk['attempts'], 'provider'));
            self::assertSame('timeout', $chunk['attempts'][0]['code']);
        }
    }

    public function test_repeated_chorus_captions_and_final_marks(): void
    {
        $source = "a\nb\nc\nd\ne\nf";
        foreach (array_keys(SongShape::CHORUS) as $style) {
            $plan = SongShape::pashto($source, $source, $style, 60, 50);
            self::assertSame(['[Chorus] 1, 2','[Verse] 3, 4','[Verse] 5, 6'], $plan['sections']);
            $plan = SongShape::pashto($source, $source, $style, 180, 150);
            $lines = \App\Services\Reels\LyricTiming::lines(SongShape::captions($source, $plan['sections']));
            self::assertSame(['a','b','c','d','e','f','a','b'], array_column($lines,'text'));
        }
        $controls = ['sound_rows'=>[['letter'=>'ه','position'=>'end','action'=>'silent','enabled'=>true,
            'after'=>'','except'=>'','order'=>1]]];
        self::assertSame('دَنَنَ شَرْ', \App\Services\Pashto\SingingLetters::spoken('دَنَنَّه شَرّْ', [], [], $controls));
    }
}
