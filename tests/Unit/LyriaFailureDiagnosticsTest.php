<?php

namespace Tests\Unit;

use App\Services\AdminSettingsService;
use App\Services\AI\LyriaProvider;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Tests\Support\BuildsProviderExposureSchema;
use Tests\TestCase;

class LyriaFailureDiagnosticsTest extends TestCase
{
    use BuildsProviderExposureSchema;

    private TestHandler $logs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildProviderExposureSchema();
        Http::preventStrayRequests();
        $this->logs = new TestHandler;
        Log::swap(new \Illuminate\Log\Logger(new Logger('isolated', [$this->logs])));
        config(['ai.gemini.api_key' => 'synthetic-secret-token']);
        $this->mock(AdminSettingsService::class)->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');
    }

    public function test_interactions_preserves_safe_rejection_code_without_echoing_text(): void
    {
        $this->fake(['*' => Http::response(['error' => ['code' => 'content_blocked', 'message' => 'Private sample']], 400)]);
        app(AdminSettingsService::class)->shouldReceive('pashtoPronunciation')->with('ps')->andReturn(['lengths' => [60 => false]]);
        $result = app(LyriaProvider::class)->generateMusic([
            'pronunciation' => new \App\Services\Pashto\SongPronunciation('شپه', 'ps', 60, false, []),
            'language' => 'ps', 'pashto_singing' => true, 'generation_mode' => 'dev_pro_60',
            'generation_job_id' => (string) Str::uuid(),
        ]);
        self::assertSame('provider_rejected', $result['error_category']);
        self::assertSame('content_blocked', $result['diagnostic_fields']['provider_code']);
        self::assertStringNotContainsString('Private sample', json_encode($result['diagnostic_fields']));
        Http::assertSentCount(1);
    }

    public function test_keeps_finish_reasons_separate_from_prompt_blocks_and_correlates_response(): void
    {
        foreach (['SAFETY' => 'safety', 'RECITATION' => 'copyright', 'OTHER' => 'other'] as $reason => $category) {
            $id = (string) Str::uuid();
            $this->fake(['*' => Http::response([
                'responseId' => 'response-123', 'modelVersion' => 'lyria-3-pro-preview',
                'candidates' => [['finishReason' => $reason, 'finishMessage' => 'Unknown reason.',
                    'safetyRatings' => [['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'probability' => 'LOW', 'blocked' => true]],
                ]],
            ])]);
            $result = $this->generate($id);
            $summary = $this->summary();
            self::assertSame($category, $result['error_category']);
            self::assertSame('Unknown reason.', $result['diagnostic_fields']['provider_message']);
            self::assertTrue($result['diagnostic_fields']['candidate_ratings'][0]['blocked']);
            self::assertFalse($result['retryable']);
            self::assertSame($reason, $summary['candidates'][0]['finish_reason']);
            self::assertNull($summary['prompt_block_reason']);
            self::assertSame('Unknown reason.', $summary['candidates'][0]['finish_message']);
            self::assertSame('HARM_CATEGORY_DANGEROUS_CONTENT', $summary['candidates'][0]['safety_ratings'][0]['category']);
            self::assertTrue($summary['candidates'][0]['safety_ratings'][0]['blocked']);
            self::assertSame($id, $summary['generation_job_id']);
            self::assertSame('response-123', $summary['response_id']);
            self::assertSame('lyria-3-pro-preview', $summary['model_version']);
            self::assertSame(200, $summary['http_status']);
            self::assertGreaterThanOrEqual(0, $summary['elapsed_ms']);
            self::assertSame(1, $summary['candidate_count']);
            self::assertSame(0, $summary['candidates'][0]['part_count']);
            self::assertFalse($summary['candidates'][0]['audio_part_present']);
            Http::assertSentCount(1);
        }
    }

    public function test_prompt_block_is_retained_with_and_without_candidates(): void
    {
        foreach ([[], [['finishReason' => 'OTHER']]] as $candidates) {
            $this->fake(['*' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY'], 'candidates' => $candidates])]);
            self::assertSame('safety', $this->generate()['error_category']);
            self::assertSame('SAFETY', $this->summary()['prompt_block_reason']);
            self::assertCount(count($candidates), $this->summary()['candidates']);
            if ($candidates !== []) {
                self::assertSame('OTHER', $this->summary()['candidates'][0]['finish_reason']);
            }
        }
    }

    public function test_free_text_and_hostile_metadata_never_reach_logs(): void
    {
        $private = 'PRIVATE-LYRICS-فارسی user@example.test https://private.invalid Bearer synthetic-secret-token';
        $this->fake(['*' => Http::response([
            'responseId' => $private, 'modelVersion' => $private, 'raw_private_body' => $private,
            'promptFeedback' => ['blockReason' => $private, 'blockReasonMessage' => $private],
            'candidates' => [['finishReason' => $private, 'finishMessage' => $private,
                'safetyRatings' => [['category' => $private, 'probability' => $private, 'blocked' => $private, 'extra' => $private]],
                'content' => ['parts' => [['text' => $private], ['fileData' => ['mimeType' => 'audio/mpeg', 'fileUri' => $private]], [$private => $private]]],
            ]],
        ])]);
        $this->generate();
        $summary = $this->summary();
        self::assertSame('[redacted]', $summary['candidates'][0]['finish_message']);
        self::assertTrue($summary['candidates'][0]['finish_message_redacted']);
        self::assertNull($summary['response_id']);
        self::assertNull($summary['model_version']);
        self::assertSame('UNRECOGNIZED', $summary['prompt_block_reason']);
        self::assertSame(['text', 'fileData', 'unknown'], $summary['candidates'][0]['part_types']);
        self::assertTrue($summary['candidates'][0]['audio_part_present']);
        self::assertFalse($summary['candidates'][0]['inline_data_present']);
        $serialized = json_encode($this->logs->getRecords());
        foreach ([$private, 'PRIVATE-LYRICS', 'user@example.test', 'private.invalid', 'synthetic-secret-token', 'PRIVATE-PROMPT', 'raw_private_body', 'fileUri'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $serialized);
        }
    }

    public function test_safe_message_whitespace_is_normalized_and_unrecognized_messages_are_redacted(): void
    {
        foreach (["  The response was blocked\n due to safety reasons.  " => 'The response was blocked due to safety reasons.',
            str_repeat('private', 1000) => '[redacted]',
            'Unknown reason. secret appended' => '[redacted]',
        ] as $message => $expected) {
            $this->fake(['*' => Http::response(['candidates' => [['finishReason' => 'OTHER', 'finishMessage' => $message]]])]);
            $this->generate();
            self::assertSame($expected, $this->summary()['candidates'][0]['finish_message']);
        }
    }

    public function test_invalid_audio_and_http_failures_are_diagnosed_without_changing_results(): void
    {
        $this->fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['inline_data' => ['mime_type' => 'audio/mpeg', 'data' => 'invalid-private-bytes%']]]]]]])]);
        self::assertSame('invalid_audio_encoding', $this->generate()['error_category']);
        self::assertTrue($this->summary()['candidates'][0]['audio_part_present']);
        self::assertTrue($this->summary()['candidates'][0]['inline_data_present']);
        self::assertStringNotContainsString('invalid-private-bytes', json_encode($this->logs->getRecords()));
        $this->fake(['*' => Http::response(['error' => ['message' => 'PRIVATE-PROMPT']], 429)]);
        $result = $this->generate();
        self::assertSame('provider_rate_limited', $result['error_category']);
        self::assertFalse($result['retryable']);
        self::assertSame(429, $this->summary()['http_status']);
        self::assertSame(0, $this->summary()['candidate_count']);
        Http::assertSentCount(1);
    }

    public function test_summaries_are_bounded(): void
    {
        $this->fake(['*' => Http::response(['candidates' => array_fill(0, 20, [
            'finishReason' => 'OTHER', 'content' => ['parts' => array_fill(0, 100, ['text' => 'PRIVATE-PROMPT'])],
            'safetyRatings' => array_fill(0, 100, ['category' => 'HARM_CATEGORY_HARASSMENT']),
        ])])]);
        $this->generate();
        $summary = $this->summary();
        self::assertSame(20, $summary['candidate_count']);
        self::assertTrue($summary['candidates_truncated']);
        self::assertCount(4, $summary['candidates']);
        self::assertSame(100, $summary['candidates'][0]['part_count']);
        self::assertTrue($summary['candidates'][0]['parts_truncated']);
        self::assertCount(16, $summary['candidates'][0]['safety_ratings']);
        self::assertLessThan(15000, strlen(json_encode($summary)));
    }

    public function test_success_is_unchanged_and_does_not_log_response_diagnostics(): void
    {
        foreach (['inlineData', 'inline_data'] as $key) {
            $audio = base64_encode('synthetic audio');
            $this->fake(['*' => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [[$key => ['data' => $audio]], ['text' => 'synthetic generated text']]]]]])]);
            $result = $this->generate();
            self::assertSame('done', $result['status']);
            self::assertSame($audio, $result['audio_data']);
            self::assertSame('synthetic generated text', $result['lyrics']);
            self::assertSame(60, $result['duration_seconds']);
            self::assertCount(0, $this->logs->getRecords());
            Http::assertSentCount(1);
        }
    }

    public function test_diagnostic_logger_failure_cannot_change_provider_outcome(): void
    {
        Log::shouldReceive('warning')->with('LyriaProvider developer: no audio', ['category' => 'other'])->once();
        Log::shouldReceive('warning')->with('LyriaProvider developer failure diagnostics', \Mockery::type('array'))->once()->andThrow(new \RuntimeException('synthetic logger failure'));
        $this->fake(['*' => Http::response(['candidates' => [['finishReason' => 'OTHER']]])]);
        $result = $this->generate();
        self::assertSame('other', $result['error_category']);
        self::assertFalse($result['retryable']);
        Http::assertSentCount(1);
    }

    private function fake(array $responses): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    private function generate(?string $id = null): array
    {
        return app(LyriaProvider::class)->generateMusic(['prompt' => 'PRIVATE-PROMPT', 'generation_job_id' => $id ?? (string) Str::uuid()]);
    }

    private function summary(): array
    {
        $records = array_values(array_filter($this->logs->getRecords(), fn ($record) => $record->message === 'LyriaProvider developer failure diagnostics'));
        self::assertNotEmpty($records);

        return $records[array_key_last($records)]->context;
    }
}
