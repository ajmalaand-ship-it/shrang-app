<?php

namespace App\Jobs;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AI\LyriaModeResolver;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\SongVoices;
use App\Services\GenerationTerminalService;
use App\Services\MediaStorageService;
use App\Services\PashtoLongSong;
use App\Services\PashtoSongText;
use App\Services\PashtoTextNormalizer;
use App\Services\PromptService;
use App\Services\PronunciationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GenerateSongJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use \App\Jobs\Concerns\UsesGenerationTemporaryStorage;

    public int $timeout = 600;

    public int $tries = 3;

    public bool $failOnTimeout = false;

    public function __construct(
        private readonly string $generationJobId,
        private readonly array $params
    ) {}

    public function handle(AIService $aiService, PromptService $promptService, PronunciationService $pronunciation, CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing = null, ?MediaStorageService $mediaStorage = null): void
    {
        $this->withTemporaryStorage($this->generationJobId, fn () => $this->generateWithTemporaryStorage($aiService, $promptService, $pronunciation, $creditService, $audioValidation, $billing, $mediaStorage));
    }

    private function generateWithTemporaryStorage(AIService $aiService, PromptService $promptService, PronunciationService $pronunciation, CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing = null, ?MediaStorageService $mediaStorage = null): void
    {
        $job = AccountWriteGuard::startGeneration($this->generationJobId);
        if (! $job) {
            return;
        }
        $settings = app(AdminSettingsService::class);
        $storedMode = $settings->get('lyria_song_mode');
        $effectiveMode = LyriaModeResolver::songMode($storedMode, (string) ($this->params['language'] ?? 'en'), $this->params['generation_mode'] ?? null);
        $mode = LyriaModeResolver::song($storedMode, (string) ($this->params['language'] ?? 'en'), $this->params['generation_mode'] ?? null);
        $longPashto = PashtoLongSong::applies($settings, $this->params, $mode);
        $this->recordRequestMetadata($job, $longPashto ? [...$mode, 'model' => 'lyria-3.5'] : $mode, $effectiveMode);
        try {
            $original = (string) ($this->params['lyrics'] ?? '');
            $language = (string) ($this->params['language'] ?? 'en');
            $originalOnly = $language === 'ps' && ($longPashto || ! $settings->pashtoPreparationEnabled());
            $prepared = $longPashto ? [
                'original_lyrics' => $original, 'provider_lyrics' => $original,
                'mode' => 'original', 'manual_override' => false,
                'processing_version' => 'pashto_long_song_v1', 'matched_rule_ids' => [],
            ] : $pronunciation->prepareForGeneration(
                $original, $language,
                $originalOnly ? 'original' : (string) ($this->params['pronunciation_mode'] ?? 'original'),
                isset($this->params['singing_version']) ? (string) $this->params['singing_version'] : null,
            );
            if ($originalOnly && ! $longPashto) {
                $prepared['provider_lyrics'] = app(PashtoTextNormalizer::class)->removeInvisibleCharacters($prepared['original_lyrics']);
            }
            $providerParams = array_merge($this->params, [
                'lyrics' => $prepared['provider_lyrics'],
                'original_lyrics' => $prepared['original_lyrics'],
                'pronunciation_notes' => $longPashto ? '' : $pronunciation->injectHints($prepared['provider_lyrics'], $language),
            ]);
            unset($providerParams['singing_version']);
            $job->update(['request_metadata' => [
                ...($job->request_metadata ?? []),
                ...(! empty($job->request_metadata['music_generation_attempts']) ? ['music_generation_attempts' => $job->request_metadata['music_generation_attempts']] : []),
                'language' => $this->params['language'] ?? 'en',
                'pronunciation_mode' => $prepared['mode'],
                'automatic_singing_version' => $prepared['mode'] === 'automatic',
                'manual_singing_version' => $prepared['manual_override'],
                'processing_version' => $prepared['processing_version'],
                'original_sha256' => hash('sha256', $prepared['original_lyrics']),
                'provider_sha256' => hash('sha256', $prepared['provider_lyrics']),
                'matched_rule_ids' => $prepared['matched_rule_ids'],
                ...(($this->params['language'] ?? '') === 'ps' ? ['singing_version' => $prepared['provider_lyrics'], 'original_lyrics' => $prepared['original_lyrics'], 'preparation_evidence' => $originalOnly ? ['source' => 'preparation_disabled_original'] : ($this->params['preparation_evidence'] ?? ['source' => $prepared['mode'] === 'original' ? 'original_bypass' : 'historical_selection'])] : []),
            ]]);
            if ($longPashto) {
                $pipeline = app(PashtoLongSong::class);
                $metadata = $job->request_metadata ?? [];
                $marking = $metadata['pashto_harakat'] ?? [];
                $hash = hash('sha256', $original);
                if (($marking['input_sha256'] ?? null) !== $hash || ($marking['version'] ?? null) !== 4) {
                    $result = $pipeline->prepareChunked($original, [
                        'user_id' => $job->user_id, 'generation_job_id' => $job->id,
                    ]);
                    $marking = [
                        'input_sha256' => $hash, 'version' => 4, 'text' => $result['marked'],
                        'status' => $result['status'], 'error' => $result['error'], 'estimated_cost_usd' => $result['cost'],
                        'marks_added' => $result['marks_added'], 'marked_chunks' => $result['marked_chunks'],
                        'total_chunks' => $result['total_chunks'], 'failed_chunks' => $result['failed_chunks'],
                        'chunks' => $result['chunks'], 'completeness' => $result['completeness'],
                        'vocalized_letters' => $result['vocalized_letters'], 'eligible_letters' => $result['eligible_letters'],
                    ];
                }
                $providerParams['lyrics'] = $marking['text'] ?? PashtoLongSong::normalize(PashtoSongText::clean($original));
                $providerParams['original_lyrics'] = $original;
                $providerParams['pashto_long_song'] = true;
                $job->update(['request_metadata' => [...$metadata,
                    'pashto_harakat' => $marking, 'original_lyrics' => $original,
                    'singing_version' => null, 'pronunciation_mode' => 'original',
                    'automatic_singing_version' => false, 'manual_singing_version' => false,
                    'provider_sha256' => hash('sha256', $providerParams['lyrics']),
                    'preparation_evidence' => ['source' => 'pashto_long_song_'.$marking['status']],
                ]]);
                $style = (string) ($this->params['style'] ?? '');
                $promptLyrics = $mode['duration_seconds'] === 180
                    ? PashtoSongText::structure($providerParams['lyrics'])
                    : $providerParams['lyrics'];
                $prompt = $pipeline->prompt($promptLyrics, $mode['duration_seconds'],
                    $promptService->getStylesForLanguage('ps')[$style] ?? $style, $this->params['voice'] ?? null);
            } else {
                $prompt = $promptService->buildSongPrompt($providerParams);
            }
            $result = $aiService->generateMusic(array_merge($providerParams, ['prompt' => $prompt, 'provider_retry_number' => $job->request_metadata['provider_retry_number'] ?? 1]));
            $this->recordMusicTrace($job, $result['generation_trace'] ?? null);
            if (is_string($result['lyrics'] ?? null) && $result['lyrics'] !== '') {
                $metadata = $job->request_metadata ?? [];
                $metadata['provider_lyrics_text'][] = mb_substr($result['lyrics'], 0, 40000);
                $job->update(['request_metadata' => $metadata]);
            }
            if ($result['status'] !== 'done') {
                $this->handleFailure($job, $result['error'] ?? 'AI provider returned non-done status', $creditService, $result);

                return;
            }
            // Require audio_data — do not accept temporary external URLs
            $audioData = $result['audio_data'] ?? null;
            if (empty($audioData)) {
                $this->handleFailure($job, 'Audio data missing from provider response. Cannot save clip.', $creditService);

                return;
            }
            // Decode audio bytes
            $audioBytes = $audioValidation->decode((string) $audioData);
            if ($audioBytes === null) {
                $this->handleFailure($job, 'Audio data decode failed or file too small.', $creditService);

                return;
            }
            AccountWriteGuard::progress($job->id, 'saving');
            AccountWriteGuard::generationOutput($job->id, function () use ($job, $audioBytes, $prepared, $result, $mediaStorage, $billing, $audioValidation, $creditService) {
                $clip = Clip::findOrFail($job->clip_id);
                $mediaStorage ??= app(MediaStorageService::class);
                $storageDisk = $mediaStorage->diskForClip($clip);
                $filename = 'audio/'.$this->generationJobId.'.mp3';
                $written = Storage::disk($storageDisk)->put($filename, $audioBytes);
                if ($written === false) {
                    throw new \RuntimeException('storage_error');
                }
                // Verify file exists on disk
                $fullPath = Storage::disk($storageDisk)->path($filename);
                if (! file_exists($fullPath)) {
                    throw new \RuntimeException('storage_error');
                }
                // Verify file size
                $fileSize = filesize($fullPath);
                if ($fileSize < 1000) {
                    Storage::disk($storageDisk)->delete($filename);
                    $this->handleFailure($job, "Audio file too small after write ({$fileSize} bytes): {$filename}", $creditService);

                    return;
                }
                $probe = $audioValidation->probeMp3($fullPath);
                if ($probe === null) {
                    Storage::disk($storageDisk)->delete($filename);
                    $this->handleFailure($job, 'Generated output is not a valid playable MP3.', $creditService);

                    return;
                }
                $this->recordMeasuredDuration($job, (float) $probe['duration_seconds']);
                // File is confirmed saved — now update DB
                // Make this regenerated audio the active primary audio
                $mediaStorage->retireClipAssets((string) $job->clip_id, ['song_audio', 'bed_audio', 'uploaded_audio'], $filename);

                // Create media asset
                MediaAsset::updateOrCreate([
                    'generation_job_id' => $this->generationJobId,
                    'type' => 'song_audio',
                ], [
                    'clip_id' => $job->clip_id,
                    'user_id' => $this->params['user_id'],
                    ...$mediaStorage->canonicalAssetAttributes($clip, $filename),
                    'mime_type' => 'audio/mpeg',
                    'file_size_bytes' => $fileSize,
                    'duration_seconds' => (int) round($probe['duration_seconds']),
                    'is_primary' => true,
                    'is_temp' => false,
                ]);
                $job->update(['provider_response' => [
                    'status' => $result['status'] ?? 'unknown',
                    'provider' => $result['provider'] ?? 'lyria',
                    'duration_seconds' => $result['duration_seconds'] ?? null,
                ]]);
                $clipUpdate = ['status' => 'ready'];
                if (($this->params['is_regeneration'] ?? false) === true && isset($this->params['lyrics'])) {
                    $clipUpdate['lyrics_input'] = $prepared['original_lyrics'];
                }
                ($billing ?? app(GenerationBillingService::class))->completeAfterDurableOutput($this->generationJobId, 'song_audio', $clipUpdate);
                \Illuminate\Support\Facades\DB::afterCommit(function () use ($job) {
                    try { app(\App\Services\SongCoverService::class)->audioCompleted($job->fresh()); }
                    catch (\Throwable $e) { Log::warning('Automatic cover selection deferred', ['failure_code'=>'cover_selection_deferred','exception'=>$e::class]); }
                });
                // Diagnostic success log
                Log::info('Audio file saved', [
                    'generation_job_id' => $this->generationJobId,
                    'clip_id' => $job->clip_id,
                    'storage_key' => $filename,
                    'file_exists' => true,
                    'file_size_bytes' => $fileSize,
                ]);
            });
        } catch (\Exception $e) {
            if (! AccountWriteGuard::generationOutput($job->id, static function () {})) {
                return;
            }
            Log::warning('GenerateSongJob attempt failed', [
                'generation_job_id' => $this->generationJobId,
                'exception' => class_basename($e),
            ]);
            AccountWriteGuard::progress($job->id, 'queued');
            throw $e;
        }
    }

    /** Store bounded, credential-free transport evidence in the existing private job JSON. */
    private function recordMusicTrace(GenerationJob $job, mixed $trace): void
    {
        if (! is_array($trace)) {
            return;
        }
        $safe = [];
        foreach (['requested_model_id', 'reported_model_identity', 'api_route', 'final_prompt_sha256'] as $key) {
            $value = $trace[$key] ?? null;
            $safe[$key] = is_string($value) && strlen($value) <= 80 && preg_match('/\A[a-zA-Z0-9._:-]+\z/', $value) ? $value : null;
        }
        $duration = $trace['duration_requested_seconds'] ?? null;
        $safe['duration_requested_seconds'] = is_int($duration) && $duration > 0 ? $duration : null;
        $safe['duration_measured_seconds'] = null;
        $metadata = $job->request_metadata ?? [];
        $metadata['music_generation_attempts'][] = $safe;
        $job->update(['request_metadata' => $metadata]);
    }

    private function recordMeasuredDuration(GenerationJob $job, float $seconds): void
    {
        $metadata = $job->request_metadata ?? [];
        if (empty($metadata['music_generation_attempts'])) {
            return;
        }
        $last = array_key_last($metadata['music_generation_attempts']);
        $metadata['music_generation_attempts'][$last]['duration_measured_seconds'] = $seconds;
        $job->update(['request_metadata' => $metadata]);
    }

    private function handleFailure(GenerationJob $job, string $error, CreditService $creditService, array $result = []): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult($result, $error, (int) $job->attempts);
        $this->retryOrFailGeneration($this->generationJobId, $diagnostics, (int) $job->attempts);
        Log::error('GenerateSongJob failed', [
            'generation_job_id' => $this->generationJobId,
            'clip_id' => $job->clip_id,
            'reason_code' => 'terminal_provider_or_output_failure',
        ]);
    }

    public function failed(?\Throwable $exception): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult([], 'Queue execution failed before durable output.', $this->attempts(), $exception);
        app(GenerationTerminalService::class)->failOrDefer($this->generationJobId, 'queue_attempts_exhausted', null, null, $diagnostics);
    }

    private function recordRequestMetadata(GenerationJob $job, array $mode, string $effectiveMode): void
    {
        $metadata = $job->request_metadata ?? [];
        $job->update(['request_metadata' => [...$metadata,
            'language' => (string) ($this->params['language'] ?? 'en'),
            'style' => (string) ($this->params['style'] ?? ''),
            'voice' => SongVoices::normalize($this->params['voice'] ?? null),
            'creative_direction' => mb_substr((string) ($this->params['creative_direction'] ?? ''), 0, 200),
            'effective_model' => $mode['model'], 'mode' => $effectiveMode,
            'requested_duration' => $mode['duration_seconds'], 'attempt' => (int) $job->attempts,
        ]]);
    }
}
