<?php

namespace Tests\Feature\Pashto;

use App\Services\Pashto\Clean;
use App\Services\Pashto\Harakat;
use App\Services\Pashto\Prompt;
use App\Services\Pashto\SingingLetters;
use App\Services\Pashto\SongShape;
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

    public function test_clean_and_letters_preserve_lines_repetition_and_existing_marks(): void
    {
        self::assertSame("کور، ګډا ګډا\r\nی ګَه خِ زُ سْ",
            SingingLetters::apply(Clean::apply(" كور،ګډا  ګډا ~~\r\nى ږَه ښِ ځُ څْ ")));
        self::assertSame('دَ کور کِتابونه، دَ دې خَلکو',
            Transplant::recover('د کور کِتابونه، د دې خلکو', 'دَ کور کَتاتونه، دَ دې خَلکو'));
    }

    public function test_shape_and_prompt_contain_only_authored_lyrics(): void
    {
        $verse = "وریځ\nغره\nشپه";
        self::assertSame("[Verse]\nوریځ\n[Chorus]\nغره\nشپه", SongShape::apply($verse, 60));
        $short = SongShape::apply($verse, 180);
        self::assertStringStartsWith('[Intro]', $short);
        self::assertStringEndsWith('[Outro]', $short);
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
        $result = app(LyriaProvider::class)->generateMusic([
            'language' => 'ps', 'generation_mode' => 'dev_pro_60', 'pashto_singing' => true,
            'generation_job_id' => 'synthetic-test-job', 'prompt' => $prompt,
        ]);
        self::assertSame('done', $result['status']);
        self::assertSame('Synthetic returned lyrics', $result['lyrics']);
        self::assertSame('lyria-3.5', $result['generation_trace']['requested_model_id']);
        Http::assertSent(fn ($request) => $request['model'] === 'lyria-3.5' && $request['input'] === $prompt);
        Http::assertSentCount(1);
    }

    #[DataProvider('markingProviders')]
    public function test_disallowed_marks_are_removed_after_either_provider(string $provider): void
    {
        config(['ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        $original = "پَه نَه پَـه ښَې پَي پَی پَۍ شَو پَا، کُهْل تَب شَهَّ چې وَایې دې تَّې بِتَې";
        $returned = "پَهْ نَهْ پَـهْ ښَېْ پَيْ پَیْ پَۍْ شَوْ پَاْ، کُهْل تَبْ شَهَّْ چِې وَایِې دِې تِّې بِتَې";
        $expected = "پَه نَه پَـه ښَې پَي پَی پَۍ شَو پَا، کُهْل تَبْ شَهَّ چې وَایې دې تَّې بِتَې";
        $requests = [];
        Http::fake(function ($request) use ($provider, $returned, &$requests) {
            $openAI = str_contains($request->url(), 'api.openai.com');
            $requests[] = $openAI ? 'openai' : 'gemini';
            $instruction = $openAI ? $request['instructions'] : data_get($request->data(), 'systemInstruction.parts.0.text');
            self::assertStringContainsString('Never add jazm (sukun) to a word-final ه/ـه, ې, ي, ی, ۍ, و or ا.', $instruction);
            self::assertStringContainsString('Never add zer (kasra) to the letter directly before ې.', $instruction);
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

    public function test_openai_tops_up_only_unmarked_words_before_the_next_chunk(): void
    {
        config(['ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        $seen = [];
        Http::fake(function ($request) use (&$seen) {
            self::assertStringContainsString('api.openai.com', $request->url());
            self::assertSame(Harakat::OPENAI_MODEL, $request['model']);
            $seen[] = $request['input'];
            $marked = match ($request['input']) {
                "غر\nشپه\nغر" => "غَر\nشپه\nغَر", 'شپه' => 'شَپَه', "شپه\nغر" => "شَپَه\nغَر",
            };

            return Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $marked])]]]]]);
        });
        $marked = app(Harakat::class)->apply("غر\nشپه\nغر\n\nشپه\nغر", []);
        self::assertSame(["غر\nشپه\nغر", 'شپه', "شپه\nغر"], $seen);
        self::assertSame("غَر\nشَپَه\nغَر\n\nشَپَه\nغَر", $marked['text']);
        self::assertSame(100.0, $marked['completeness']);
        self::assertSame(['openai', 'openai'], array_column($marked['chunks'], 'provider'));
    }

    public function test_only_both_failed_providers_leave_a_chunk_plain(): void
    {
        config(['ai.pashto.openai_key' => 'fake', 'ai.gemini.api_key' => 'fake']);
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
}
