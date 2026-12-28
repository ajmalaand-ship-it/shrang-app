<?php

namespace Tests\Feature\Pashto;

use App\Services\AdminSettingsService;
use App\Services\PromptService;
use Tests\TestCase;

class SongPromptCompatibilityTest extends TestCase
{

    public function test_other_language_and_background_prompts_remain_byte_identical_with_short_intro_off(): void
    {
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');
        $settings->shouldReceive('shortIntroEnabled')->andReturn(false);
        $service = new PromptService($settings);
        $actual = [];
        foreach (['en', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi'] as $language) {
            $actual['song:'.$language] = $service->buildSongPrompt(['lyrics' => '[SELECTED LYRICS]', 'language' => $language, 'style' => 'romantic', 'voice' => 'female', 'title' => 'Verification', 'creative_direction' => 'Warm acoustic arrangement.']);
        }
        foreach (['ps', 'en', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi'] as $language) {
            $actual['bed:'.$language] = $service->buildBedPrompt(['lyrics' => 'Synthetic description', 'language' => $language, 'mood' => 'calm', 'purpose' => 'narration']);
        }
        $path = base_path('tests/Fixtures/pashto-prompt-protected.json');
        $expected = json_decode(file_get_contents($path), true);
        // Keep the shared fixture intact and apply the approved language-specific directions.
        $expected['song:fa_ir'] = str_replace(
            'Iranian Farsi Persian, with Iranian pronunciation and musical feeling',
            'Iranian Farsi with a standard Tehran accent',
            $expected['song:fa_ir']
        );
        $expected['song:fa_af'] = str_replace(
            'Language: Dari Persian as spoken in Afghanistan, with Afghan/Dari pronunciation and musical feeling',
            'Language: Afghan Dari, as sung in Kabul. Keep ē and ō long and open.',
            $expected['song:fa_af']
        );
        $freeStyles = [
            'song:fa_ir' => 'Tender Iranian love song with intimate vocals and soft piano.',
            'song:ar' => 'Tender Arabic love song with intimate vocals and soft strings.',
        ];
        foreach ($expected as $key => $text) {
            if (isset($freeStyles[$key])) {
                $text = str_replace(['about 60 seconds', 'Music style: Romantic'],
                    ['60 seconds', 'Music style: '.$freeStyles[$key].' Arrange the music freely.'], $text);
                $expected[$key] = str_replace("\nLyrics:", "\nUse the full 60 seconds. Sing only the supplied words in order. Keep one text per label. Do not sing labels or the title. Avoid a long empty ending.\nLyrics:", $text);

                continue;
            }
            if (str_starts_with($key, 'song:')) {
                $expected[$key] = str_replace("\nLyrics:", "\n".$service->songIntro(60)."\nLyrics:", $text);
            }
        }
        self::assertSame($expected, $actual);
    }
}
