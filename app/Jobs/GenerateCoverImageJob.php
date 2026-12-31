<?php

namespace App\Jobs;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\AI\GeminiProvider;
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

class GenerateCoverImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use \App\Jobs\Concerns\UsesGenerationTemporaryStorage;

    public int $timeout = 420;

    public int $tries = 3;

    public bool $failOnTimeout = false;

    public function backoff(): array
    {
        return [30, 60];
    }

    public function __construct(
        private readonly string $clipId,
        private readonly array $params
    ) {}

    public function handle(PromptService $promptService, GeminiProvider $gemini, GenerationBillingService $billing, MediaStorageService $mediaStorage): void
    {
        $this->withTemporaryStorage((string) ($this->params['generation_job_id'] ?? ''), fn () => $this->generateWithTemporaryStorage($promptService, $gemini, $billing, $mediaStorage));
    }

    private function generateWithTemporaryStorage(PromptService $promptService, GeminiProvider $gemini, GenerationBillingService $billing, MediaStorageService $mediaStorage): void
    {
        $jobId = (string) ($this->params['generation_job_id'] ?? '');
        $cover = GenerationJob::find($jobId);
        $prior = null;
        if (($cover?->request_metadata['cover_mode'] ?? null) === 'automatic') {
            $parent = GenerationJob::whereUserId($cover->user_id)->whereClipId($cover->clip_id)->find($cover->parent_generation_job_id);
            if (!$parent || !in_array($parent->status, ['running','done'], true)) {
                app(GenerationTerminalService::class)->failOrDefer($jobId, 'cover_parent_not_completed');
                return;
            }
            $prior = app(\App\Services\SongCoverService::class)->previous($parent);
        }
        $genJob = AccountWriteGuard::startGeneration($jobId);
        if (! $genJob) {
            return;
        }
        $clip = Clip::findOrFail($this->clipId);
        $managed = in_array($genJob->request_metadata['cover_mode'] ?? '', ['automatic','paid_new'], true);
        $genJob->update(['request_metadata' => [...($genJob->request_metadata ?? []),
            'progress_mode' => config('ai.cover.engine', 'gemini31').':'.(config('ai.cover.engine', 'gemini31') === 'gemini31' ? app(\App\Services\AdminSettingsService::class)->coverModel() : 'imagen-4.0-generate-001')]]);
        try {
            if ($prior) {
                if ($prior->status !== 'done') throw new \RuntimeException('Prior cover still pending');
                $saved = MediaAsset::whereGenerationJobId($prior->id)->whereUserId($genJob->user_id)
                    ->whereClipId($prior->clip_id)->whereType('cover_image')->whereIn('lifecycle_status',['ready','retired'])->firstOrFail();
                $bytes = Storage::disk($saved->storage_disk)->get($saved->storage_key);
                if (!$bytes || !hash_equals((string)$saved->checksum_sha256,hash('sha256',$bytes))) {
                    throw new \RuntimeException('Cover copy verification failed');
                }
                $result = ['status'=>'done','image_data'=>base64_encode($bytes),'mime_type'=>$saved->mime_type,'provider'=>'reused'];
            } else {
                $coverParams = $this->params;
                try {
                    $theme = $gemini->describePoemTheme(
                        (string) ($this->params['lyrics'] ?? ''),
                        (string) ($this->params['language'] ?? 'en'),
                        $this->params
                    );
                    if ($theme !== '') {
                        $coverParams['visual_theme'] = $theme;
                    }
                } catch (\Throwable $themeErr) {
                    Log::warning('Cover theme extraction failed', ['clip_id' => $this->clipId, 'exception' => $themeErr::class]);
                }
                if (! AccountWriteGuard::generationOutput($genJob->id, static function () {})) {
                    return;
                }
                $prompt = $promptService->buildCoverPrompt($coverParams);
                $result = app(\App\Services\PictureCheck::class)->run(
                    $prompt,
                    fn (string $text) => $gemini->generateCover(array_merge($coverParams, ['prompt' => $text])),
                    static function (array $state) use ($genJob): void {
                        throw_unless(AccountWriteGuard::generationOutput($genJob->id, function () use ($genJob, $state) {
                            $genJob->refresh()->update(['request_metadata' => [...$genJob->request_metadata, 'picture_checks' => ['cover' => $state]]]);
                        }), \RuntimeException::class, 'inactive');
                    },
                    $genJob->request_metadata['picture_checks']['cover'] ?? []
                );
            }
            if ($result['status'] === 'done' && ! empty($result['image_data'])) {
                AccountWriteGuard::progress($genJob->id, 'saving');
                AccountWriteGuard::generationOutput($genJob->id, function () use ($genJob, $clip, $result, $mediaStorage, $billing, $managed) {
                    $clip->refresh();
                    $mimeType = strtolower((string) ($result['mime_type'] ?? 'image/png'));
                    $ext = match ($mimeType) {
                        'image/jpeg', 'image/jpg' => 'jpg',
                        'image/webp' => 'webp',
                        default => 'png',
                    };
                    $decodedImage = base64_decode($result['image_data'], true);
                    if ($decodedImage === false || getimagesizefromstring($decodedImage) === false) {
                        throw new \RuntimeException('Cover provider returned invalid image data');
                    }
                    $filename = $managed ? 'covers/'.$this->clipId.'/'.$genJob->id.'.'.$ext : 'covers/'.$this->clipId.'.'.$ext;
                    $storageDisk = $managed ? config('media.private_disk') : $mediaStorage->writeDisk();
                    if (! Storage::disk($storageDisk)->put($filename, $decodedImage)) {
                        throw new \RuntimeException('storage_error');
                    }
                    $storedPath = Storage::disk($storageDisk)->path($filename);
                    if (! is_file($storedPath) || filesize($storedPath) <= 0 || getimagesize($storedPath) === false) {
                        Storage::disk($storageDisk)->delete($filename);
                        throw new \RuntimeException('storage_error');
                    }

                    // Remove any uniform border/frame Imagen may add (Imagen 4 ignores "no border" prompts).
                    if (($result['provider'] ?? '') === 'imagen4') {
                        try {
                            $absPath = Storage::disk($storageDisk)->path($filename);
                            if (is_file($absPath)) {
                                $tmpOut = $absPath.'.crop';
                                $cmd = sprintf(
                                    'convert %s -fuzz 6%%%% -trim +repage -shave 6x6 -resize 1024x1024^^ -gravity center -extent 1024x1024 %s 2>/dev/null',
                                    escapeshellarg($absPath),
                                    escapeshellarg($tmpOut)
                                );
                                @exec($cmd, $cropOut, $cropCode);
                                if ($cropCode === 0 && is_file($tmpOut) && filesize($tmpOut) > 0) {
                                    @rename($tmpOut, $absPath);
                                } elseif (is_file($tmpOut)) {
                                    @unlink($tmpOut);
                                }
                            }
                        } catch (\Throwable $cropErr) {
                            Log::warning('Cover border crop failed', ['clip_id' => $this->clipId, 'exception' => $cropErr::class]);
                        } finally {
                            if (isset($tmpOut) && is_file($tmpOut)) {
                                @unlink($tmpOut);
                            }
                        }
                    }

                    $finalDimensions = getimagesize($storedPath);
                    if (! is_array($finalDimensions)) {
                        Storage::disk($storageDisk)->delete($filename);
                        throw new \RuntimeException('Generated cover image failed final dimension validation');
                    }
                    if ($managed && (int)$finalDimensions[0] !== (int)$finalDimensions[1]) {
                        Storage::disk($storageDisk)->delete($filename);
                        throw new \RuntimeException('Cover provider returned a non-square image');
                    }
                    if (!$managed) $mediaStorage->retireClipAssets((string) $clip->id, ['cover_image'], $filename);
                    $asset = MediaAsset::updateOrCreate([
                        'generation_job_id' => $genJob->id,
                        'type' => 'cover_image',
                    ], [
                        'clip_id' => $clip->id,
                        'user_id' => $this->params['user_id'],
                        ...($managed ? ['storage_disk'=>$storageDisk,'storage_key'=>$filename,'lifecycle_status'=>'retired',...$mediaStorage->verifiedAttributes($storageDisk,$filename)] : $mediaStorage->canonicalAssetAttributes($clip, $filename)),
                        'mime_type' => $mimeType,
                        'width' => (int) $finalDimensions[0],
                        'height' => (int) $finalDimensions[1],
                        'is_primary' => !$managed,
                        'is_temp' => false,
                        'metadata' => [
                            'source' => 'ai_generated',
                            'picture_check' => $result['picture_check'] ?? 'unchecked',
                            'cover_version' => $managed,
                            'cover_mode' => $genJob?->request_metadata['cover_mode'] ?? null,
                            'parent_audio_job' => $genJob?->parent_generation_job_id,
                            'engine' => $result['engine'] ?? null,
                            'provider' => $result['provider'] ?? null,
                            'model' => $result['model'] ?? null,
                        ],
                    ]);
                    $billing->completeAfterDurableOutput($genJob->id, 'cover_image', $managed ? [] : ['cover_image_key' => $filename]);
                    if (($genJob->request_metadata['cover_mode'] ?? null) === 'automatic' && !isset($genJob->request_metadata['studio_change'])) {
                        \Illuminate\Support\Facades\DB::afterCommit(function()use($genJob,$asset){
                            try { app(\App\Services\CoverSelectionService::class)->selectAutomatic($genJob,$asset); }
                            catch(\Throwable $e){Log::warning('Automatic cover selection deferred',['failure_code'=>'cover_selection_deferred','exception'=>$e::class]);}
                        });
                    }
                    Log::info('Cover image generated', ['clip_id' => $this->clipId, 'generation_job_id' => $genJob->id]);
                });
            } else {
                $detail = (string) ($result['error'] ?? 'Cover provider returned no image data.');
                $diagnostics = GenerationFailureDiagnostics::fromResult($result, $detail, (int) $genJob->attempts);
                $this->retryOrFailGeneration($genJob->id, $diagnostics, (int) $genJob->attempts);
                Log::error('GenerateCoverImageJob: no image data returned', ['clip_id' => $this->clipId, 'reason_code' => 'terminal_provider_or_output_failure']);
            }
        } catch (\Exception $e) {
            if (! AccountWriteGuard::generationOutput($genJob->id, static function () {})) {
                return;
            }
            Log::warning('GenerateCoverImageJob attempt failed', ['clip_id' => $this->clipId, 'exception' => class_basename($e)]);
            AccountWriteGuard::progress($genJob->id, 'queued');
            throw $e;
        }
    }

    public function failed(?\Throwable $exception): void
    {
        if (isset($this->params['generation_job_id'])) {
            $diagnostics = GenerationFailureDiagnostics::fromResult([], 'Queue execution failed before durable output.', $this->attempts(), $exception);
            app(GenerationTerminalService::class)->failOrDefer($this->params['generation_job_id'], 'queue_attempts_exhausted', null, null, $diagnostics);
        }
    }
}
