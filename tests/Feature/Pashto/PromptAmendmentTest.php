<?php

namespace Tests\Feature\Pashto;

use App\Services\AdminSettingsService;
use App\Services\AI\LyriaProvider;
use App\Services\PromptService;
use App\Services\PronunciationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\BuildsProviderExposureSchema;
use Tests\TestCase;

class PromptAmendmentTest extends TestCase
{
    use BuildsProviderExposureSchema;

    public function test_other_language_and_background_prompts_remain_byte_identical(): void
    {
        $dictionary = $this->mock(PronunciationService::class);
        $dictionary->shouldReceive('injectHints')->andReturn('');
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');
        $service = new PromptService($dictionary, $settings);
        $actual = [];
        foreach (['en', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi'] as $language) {
            $actual['song:'.$language] = $service->buildSongPrompt(['lyrics' => '[SELECTED LYRICS]', 'language' => $language, 'style' => 'romantic', 'voice' => 'female', 'title' => 'Verification', 'creative_direction' => 'Warm acoustic arrangement.']);
        }
        foreach (['ps', 'en', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi'] as $language) {
            $actual['bed:'.$language] = $service->buildBedPrompt(['lyrics' => 'Synthetic description', 'language' => $language, 'mood' => 'calm', 'purpose' => 'narration']);
        }
        $path = base_path('tests/Fixtures/pashto-prompt-protected.json');
        self::assertSame(json_decode(file_get_contents($path), true), $actual);
    }

    public function test_complete_owner_block_is_in_the_actual_lyria_http_payload_without_changing_music_settings(): void
    {
        $this->buildProviderExposureSchema();
        config(['ai.gemini.api_key' => 'synthetic-only']);
        $dictionary = $this->mock(PronunciationService::class);
        $dictionary->shouldReceive('injectHints')->once()->andReturn('');
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->twice()->andReturn('dev_pro_60');
        $block = <<<'BLOCK'
LANGUAGE AND VOCAL PRONUNCIATION:

Sing exclusively in authentic Afghan Pashto, with the natural pronunciation, accent, rhythm, and articulation of a native Pashto-speaking singer.

Do not sing in Persian, Dari, Urdu, Arabic, Hindi, English, or any other language.

Avoid Persian, Dari, Urdu, Arabic, Hindi, and English phonetic patterns, accents, vowel substitutions, and consonant substitutions.

Preserve distinctive Pashto consonants, vowels, syllable stress, and natural speech rhythm.

Pronounce borrowed words and proper names according to their established usage in Afghan Pashto, not according to their original foreign-language pronunciation.

Follow the supplied Pashto Singing Version faithfully. Do not translate, replace, or invent lyrics.

The singer must sound like a native Pashto speaker, not a foreign singer attempting to sing in Pashto.
BLOCK;
        self::assertSame($block, rtrim(file_get_contents(resource_path('prompts/pashto-music-pronunciation.txt')), "\r\n"));
        $consistency = <<<'CONSISTENCY'
PRONUNCIATION CONSISTENCY THROUGHOUT THE SONG:

Maintain the same authentic native Afghan Pashto accent, pronunciation, articulation, and phonetic accuracy from the first sung word to the final sung word.

Do not gradually shift toward Persian, Dari, Urdu, Arabic, Hindi, English, or other foreign accents as the song progresses.

Apply the same pronunciation standards to every line, verse, chorus, repeated phrase, and final passage.

Maintain consistent pronunciation even when the melody, tempo, vocal intensity, pitch, or musical arrangement changes.

Do not sacrifice correct Pashto pronunciation for melody, rhythm, rhyme, or musical expression.

Keep every sung word clear, natural, and intelligible throughout the entire recording, particularly during the second half and ending.

Follow the complete supplied Pashto Singing Version faithfully from beginning to end.
CONSISTENCY;
        self::assertSame($consistency, rtrim(file_get_contents(resource_path('prompts/pashto-music-consistency.txt')), "\r\n"));
        $lyrics = "مِينه\r\nزړه\r\nمُوسا"; // Synthetic first/middle/final tokens; no owner poem.
        $prompt = (new PromptService($dictionary, $settings))->buildSongPrompt([
            'lyrics' => $lyrics, 'language' => 'ps',
            'style' => 'modern_emotional', 'voice' => 'male',
        ]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode('synthetic audio'), 'mimeType' => 'audio/mpeg']]]]]]])]);
        $result = (new LyriaProvider($settings))->generateMusic(['language' => 'ps', 'prompt' => $prompt, 'generation_job_id' => (string) Str::uuid()]);
        self::assertSame('done', $result['status']);
        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($prompt, $block, $consistency, $lyrics) {
            $sent = $request['contents'][0]['parts'][0]['text'];
            self::assertSame($prompt, $sent);
            self::assertStringContainsString('/models/lyria-3-clip-preview:generateContent', $request->url());
            self::assertSame(1, substr_count($sent, $block));
            self::assertSame(1, substr_count($sent, $consistency));
            self::assertStringContainsString('Music style: Modern emotional', $sent);
            self::assertStringContainsString('male singer only', $sent);
            self::assertStringContainsString('Target duration: about 30 seconds.', $sent);
            self::assertStringContainsString('within approximately two seconds', $sent);
            self::assertStringContainsString('never undo the user\'s manual spelling', $sent);
            self::assertStringContainsString("Lyrics:\n{$lyrics}\n", $sent);
            self::assertStringNotContainsString('Use authentic native Afghan Pashto singing.', $sent);
            self::assertStringNotContainsString('Do not add English vocals, spoken explanations', $sent);
            self::assertStringNotContainsString('Sing the lyrics exactly as written. Do not translate or rewrite them.', $sent);
            self::assertSame(['AUDIO'], $request['generationConfig']['responseModalities']);
            if ($directory = getenv('SHRANG_BROWSER_EVIDENCE_DIR')) {
                if (! is_dir($directory.'/owner-prompt-amendment')) {
                    mkdir($directory.'/owner-prompt-amendment', 0700, true);
                }
                file_put_contents($directory.'/owner-prompt-amendment/Final-Assembled-Pashto-Prompt.txt', $sent."\n");
                file_put_contents($directory.'/owner-prompt-amendment/Mocked-Lyria-Payload.json', json_encode($request->data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
            }

            return true;
        });
    }

    public function test_missing_owner_instruction_resource_fails_before_a_provider_request(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $dictionary = $this->mock(PronunciationService::class);
        $dictionary->shouldReceive('injectHints')->once()->andReturn('');
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->once()->andReturn('dev_pro_60');
        $this->app->setBasePath(sys_get_temp_dir().'/shrang-missing-owner-instructions');
        try {
            (new PromptService($dictionary, $settings))->buildSongPrompt(['language' => 'ps', 'lyrics' => '[SELECTED TEXT]']);
            self::fail('Missing mandatory owner instructions must not be silently omitted.');
        } catch (\RuntimeException $error) {
            self::assertSame('Pashto vocal pronunciation instructions are unavailable.', $error->getMessage());
        }
        Http::assertNothingSent();
    }
}
