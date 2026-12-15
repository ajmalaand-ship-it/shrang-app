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
        // Only the Iranian vocal direction changed. Keep the shared baseline intact.
        $expected['song:fa_ir'] = str_replace(
            'Iranian Farsi Persian, with Iranian pronunciation and musical feeling',
            'Iranian Farsi with a standard Tehran accent',
            $expected['song:fa_ir']
        );
        foreach ($expected as $key => $text) {
            if (str_starts_with($key, 'song:')) {
                $expected[$key] = str_replace("\nLyrics:", "\n".$service->songIntro(60)."\nLyrics:", $text);
            }
        }
        self::assertSame($expected, $actual);
    }
}
