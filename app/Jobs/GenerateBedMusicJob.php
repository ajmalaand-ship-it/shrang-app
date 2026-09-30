<?php

namespace App\Jobs;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\AI\AIService;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\GenerationBillingService;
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

    public int $timeout = 600;

    public int $tries = 3;

    public bool $failOnTimeout = true;

    public function __construct(
        private readonly string $generationJobId,
        private readonly array $params
    ) {}

    public function handle(AIService $aiService, PromptService $promptService, CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing = null, ?MediaStorageService $mediaStorage = null): void
    {
        $job = AccountWriteGuard::startGeneration($this->generationJobId);
        if (! $job) {
            return;
        }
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
                AccountWriteGuard::generationOutput($job->id, function () use ($job, $audioBytes, $mediaStorage, $billing, $audioValidation, $creditService) {
                    $filename = 'audio/'.$this->generationJobId.'.mp3';
                    $clip = Clip::findOrFail($job->clip_id);
                    $mediaStorage ??= app(MediaStorageService::class);
                    $storageDisk = $mediaStorage->diskForVisibility($clip->visibility);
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
                    MediaAsset::where('clip_id', $job->clip_id)->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])->update(['is_primary' => false, 'lifecycle_status' => 'retired']);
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
                $this->handleFailure($job, $result['error'] ?? 'Unknown error', $creditService);
            }
        } catch (\Exception $e) {
            if (! AccountWriteGuard::generationOutput($job->id, static function () {})) {
                return;
            }
            Log::warning('GenerateBedMusicJob attempt failed', ['generation_job_id' => $this->generationJobId, 'exception' => class_basename($e)]);
            throw $e;
        }
    }

    private function handleFailure(GenerationJob $job, string $error, CreditService $creditService): void
    {
        app(GenerationTerminalService::class)->failOrDefer($this->generationJobId, 'terminal_provider_or_output_failure', $creditService, (int) $job->attempts);
        Log::error('GenerateBedMusicJob failed', ['generation_job_id' => $this->generationJobId, 'reason_code' => 'terminal_provider_or_output_failure']);
    }

    public function failed(?\Throwable $exception): void
    {
        app(GenerationTerminalService::class)->failOrDefer($this->generationJobId, 'queue_attempts_exhausted');
    }
}
