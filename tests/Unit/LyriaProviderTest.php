<?php

namespace Tests\Unit;

use App\Services\AdminSettingsService;
use App\Services\AI\LyriaProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Support\BuildsProviderExposureSchema;
use Tests\TestCase;

class LyriaProviderTest extends TestCase
{
    use BuildsProviderExposureSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildProviderExposureSchema();
    }

    public function test_response_spill_failure_is_reported_as_storage_error(): void
    {
        Http::fake(fn () => throw new \ErrorException('fwrite(): Unable to create temporary file'));
        $result = $this->provider()->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()]);
        self::assertSame('error', $result['status']);
        self::assertSame('storage_error', $result['error']);
        self::assertFalse($result['provider_request_blocked']);
    }

    public function test_accepts_inline_data_variants(): void
    {
        foreach (['inlineData', 'inline_data'] as $key) {
            Http::fake(['*' => Http::response([
                'candidates' => [['content' => ['parts' => [[$key => ['data' => base64_encode('audio'), 'mimeType' => 'audio/mpeg']]]], 'finishReason' => 'STOP']],
            ])]);
            $result = $this->provider()->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()]);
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
            $result = $provider->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()]);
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

        self::assertSame('copyright', $this->provider()->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()])['error_category']);
        self::assertSame('no_audio', $this->provider()->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()])['error_category']);
    }

    public function test_rejects_empty_and_malformed_base64_at_provider_boundary(): void
    {
        foreach (['', '%%%not-base64%%%'] as $audio) {
            Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => $audio]]]]]]])]);
            $result = $this->provider()->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()]);
            self::assertSame('error', $result['status']);
            self::assertSame('invalid_audio_encoding', $result['error_category']);
        }
    }

    public function test_song_and_bed_modes_are_read_independently(): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode('audio')]]]]]],
        ])]);
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->once()->andReturn('dev_clip_30');
        $settings->shouldReceive('get')->with('lyria_bed_mode')->once()->andReturn('dev_pro_180');
        $provider = new LyriaProvider($settings);

        self::assertSame(30, $provider->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()])['duration_seconds']);
        self::assertSame(180, $provider->generateBed(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()])['duration_seconds']);
        Http::assertSentCount(2);
    }

    public function test_missing_song_and_bed_settings_preserve_current_defaults(): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode('audio')]]]]]],
        ])]);
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->once()->andReturn(null);
        $settings->shouldReceive('get')->with('lyria_bed_mode')->once()->andReturn(null);
        $provider = new LyriaProvider($settings);

        self::assertSame(60, $provider->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()])['duration_seconds']);
        self::assertSame(180, $provider->generateBed(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()])['duration_seconds']);
        Http::assertSentCount(2);
    }

    public function test_unsupported_song_mode_fails_before_provider_dispatch(): void
    {
        Http::fake();
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->once()->andReturn('unsupported_mode');

        try {
            (new LyriaProvider($settings))->generateMusic(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()]);
            self::fail('Unsupported mode did not fail closed.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Unsupported AI generation mode.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_unsupported_bed_mode_fails_before_provider_dispatch(): void
    {
        Http::fake();
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_bed_mode')->once()->andReturn('unsupported_mode');

        try {
            (new LyriaProvider($settings))->generateBed(['prompt' => 'synthetic', 'generation_job_id' => (string) Str::uuid()]);
            self::fail('Unsupported mode did not fail closed.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Unsupported AI generation mode.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    private function provider(): LyriaProvider
    {
        config(['ai.gemini.api_key' => 'synthetic-test-key']);
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');

        return new LyriaProvider($settings);
    }
}
