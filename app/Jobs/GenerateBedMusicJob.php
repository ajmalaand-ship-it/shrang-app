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
use App\Services\GenerationTerminalService;
use App\Services\MediaStorageService;
use App\Services\PromptService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GenerateBedMusicJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use \App\Jobs\Concerns\UsesGenerationTemporaryStorage;

    public int $timeout = 600;

    public int $tries = 3;

    public bool $failOnTimeout = true;

    public function __construct(
        private readonly string $generationJobId,
        private readonly array $params
    ) {}

    public function handle(AIService $aiService, PromptService $promptService, CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing = null, ?MediaStorageService $mediaStorage = null): void
    {
        $this->withTemporaryStorage($this->generationJobId, fn () => $this->generateWithTemporaryStorage($aiService, $promptService, $creditService, $audioValidation, $billing, $mediaStorage));
    }

    private function generateWithTemporaryStorage(AIService $aiService, PromptService $promptService, CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing = null, ?MediaStorageService $mediaStorage = null): void
    {
        $job = AccountWriteGuard::startGeneration($this->generationJobId);
        if (! $job) {
            return;
        }
        $effectiveMode = app(AdminSettingsService::class)->get('lyria_bed_mode') ?: 'dev_pro_180';
        $mode = LyriaModeResolver::resolve($effectiveMode, 'dev_pro_180');
        $metadata = $job->request_metadata ?? [];
        $job->update(['request_metadata' => [...$metadata,
            'language' => (string) ($this->params['language'] ?? 'en'),
            'style' => (string) ($this->params['mood'] ?? ''),
            'voice' => (string) ($this->params['voice'] ?? 'no_preference'),
            'creative_direction' => mb_substr((string) ($this->params['purpose'] ?? ''), 0, 200),
            'effective_model' => $mode['model'], 'mode' => $effectiveMode,
            'requested_duration' => $mode['duration_seconds'], 'attempt' => (int) $job->attempts,
        ]]);
        try {
            $prompt = $promptService->buildBedPrompt($this->params);
            $result = $aiService->generateBed(array_merge($this->params, ['prompt' => $prompt]));
            if ($result['status'] === 'done') {
                $audioData = $result['audio_data'] ?? null;
                $audioBytes = $audioValidation->decode((string) $audioData);
                if ($audioBytes === null) {
                    $this->handleFailure($job, 'missing_or_invalid_audio', $creditService);

                    return;
                }
                AccountWriteGuard::progress($job->id, 'saving');
                AccountWriteGuard::generationOutput($job->id, function () use ($job, $audioBytes, $mediaStorage, $billing, $audioValidation, $creditService) {
                    $filename = 'audio/'.$this->generationJobId.'.mp3';
                    $clip = Clip::findOrFail($job->clip_id);
                    $mediaStorage ??= app(MediaStorageService::class);
                    $storageDisk = $mediaStorage->diskForClip($clip);
                    if (! Storage::disk($storageDisk)->put($filename, $audioBytes)) {
                        $this->handleFailure($job, 'storage_write_failed', $creditService);

                        return;
                    }
                    $path = Storage::disk($storageDisk)->path($filename);
                    $probe = $audioValidation->probeMp3($path);
                    if ($probe === null) {
                        Storage::disk($storageDisk)->delete($filename);
                        $this->handleFailure($job, 'invalid_durable_audio', $creditService);

                        return;
                    }
                    $fileSize = filesize($path);
                    $mediaStorage->retireClipAssets((string) $job->clip_id, ['song_audio', 'bed_audio', 'uploaded_audio'], $filename);
                    MediaAsset::updateOrCreate([
                        'generation_job_id' => $this->generationJobId,
                        'type' => 'bed_audio',
                    ], [
                        'clip_id' => $job->clip_id, 'user_id' => $this->params['user_id'],
                        ...$mediaStorage->canonicalAssetAttributes($clip, $filename),
                        'mime_type' => 'audio/mpeg',
                        'file_size_bytes' => $fileSize, 'duration_seconds' => (int) round($probe['duration_seconds']), 'is_primary' => true, 'is_temp' => false,
                    ]);
                    $clipUpdate = ['status' => 'ready'];
                    if (($this->params['is_regeneration'] ?? false) === true && isset($this->params['lyrics'])) {
                        $clipUpdate['lyrics_input'] = $this->params['lyrics'];
                    }
                    ($billing ?? app(GenerationBillingService::class))->completeAfterDurableOutput($this->generationJobId, 'bed_audio', $clipUpdate);
                });
            } else {
                if (($result['retryable'] ?? false) === true) {
                    throw new \RuntimeException('Retryable bed music provider failure.');
                }
                $this->handleFailure($job, $result['error'] ?? 'Unknown error', $creditService, $result);
            }
        } catch (\Exception $e) {
            if (! AccountWriteGuard::generationOutput($job->id, static function () {})) {
                return;
            }
            Log::warning('GenerateBedMusicJob attempt failed', ['generation_job_id' => $this->generationJobId, 'exception' => class_basename($e)]);
            AccountWriteGuard::progress($job->id, 'queued');
            throw $e;
        }
    }

    private function handleFailure(GenerationJob $job, string $error, CreditService $creditService, array $result = []): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult($result, $error, (int) $job->attempts);
        app(GenerationTerminalService::class)->failOrDefer($this->generationJobId, 'terminal_provider_or_output_failure', $creditService, (int) $job->attempts, $diagnostics);
        Log::error('GenerateBedMusicJob failed', ['generation_job_id' => $this->generationJobId, 'reason_code' => 'terminal_provider_or_output_failure']);
    }

    public function failed(?\Throwable $exception): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult([], 'Queue execution failed before durable output.', $this->attempts(), $exception);
        app(GenerationTerminalService::class)->failOrDefer($this->generationJobId, 'queue_attempts_exhausted', null, null, $diagnostics);
    }
}
