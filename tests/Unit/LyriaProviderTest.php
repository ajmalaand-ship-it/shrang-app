<?php

namespace Tests\Unit;

use App\Services\AdminSettingsService;
use App\Services\AI\LyriaProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LyriaProviderTest extends TestCase
{
    public function test_accepts_inline_data_variants(): void
    {
        foreach (['inlineData', 'inline_data'] as $key) {
            Http::fake(['*' => Http::response([
                'candidates' => [['content' => ['parts' => [[$key => ['data' => base64_encode('audio'), 'mimeType' => 'audio/mpeg']]]], 'finishReason' => 'STOP']],
            ])]);
            $result = $this->provider()->generateMusic(['prompt' => 'synthetic']);
            self::assertSame('done', $result['status']);
        }
    }

    public function test_classifies_top_level_prompt_blocks_without_candidates(): void
    {
        $cases = [
            'PROHIBITED_CONTENT' => 'prohibited_content',
            'SAFETY' => 'safety',
            'BLOCKLIST' => 'blocklist',
            'OTHER' => 'other',
        ];
        $sequence = Http::fakeSequence();
        foreach (array_keys($cases) as $reason) {
            $sequence->push(['promptFeedback' => ['blockReason' => $reason]]);
        }
        $provider = $this->provider();
        foreach ($cases as $reason => $category) {
            $result = $provider->generateMusic(['prompt' => 'synthetic']);
            self::assertSame('error', $result['status']);
            self::assertSame($category, $result['error_category']);
            self::assertSame($reason, $result['provider_block_reason']);
            self::assertFalse($result['retryable']);
        }
    }

    public function test_classifies_recitation_as_copyright_and_unexplained_empty_candidates_as_no_audio(): void
    {
        Http::fakeSequence()
            ->push(['candidates' => [['finishReason' => 'RECITATION']]])
            ->push(['candidates' => []]);

        self::assertSame('copyright', $this->provider()->generateMusic(['prompt' => 'synthetic'])['error_category']);
        self::assertSame('no_audio', $this->provider()->generateMusic(['prompt' => 'synthetic'])['error_category']);
    }

    public function test_rejects_empty_and_malformed_base64_at_provider_boundary(): void
    {
        foreach (['', '%%%not-base64%%%'] as $audio) {
            Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => $audio]]]]]]])]);
            $result = $this->provider()->generateMusic(['prompt' => 'synthetic']);
            self::assertSame('error', $result['status']);
            self::assertSame('invalid_audio_encoding', $result['error_category']);
        }
    }

    private function provider(): LyriaProvider
    {
        config(['ai.gemini.api_key' => 'synthetic-test-key']);
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->andReturn('dev_pro_60');

        return new LyriaProvider($settings);
    }
}
