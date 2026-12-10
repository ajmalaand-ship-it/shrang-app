<?php

namespace App\Console\Commands;

use App\Jobs\GenerateReelJob;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\GenerationBillingService;
use App\Services\MediaStorageService;
use App\Services\Reels\ReelTemplates;
use App\Services\Reels\ShowcaseReelRefresh;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RemakeShowcaseReel extends Command
{
    protected $signature = 'reels:remake-showcase {asset : Primary reel ID} {--legacy-template= : Verified old template if the original job did not store it}';

    protected $description = 'Replace one authorized admin Showcase reel with a local, zero-credit render';

    public function handle(ShowcaseReelRefresh $showcase, MediaStorageService $storage, GenerationBillingService $billing): int
    {
        $assetId = $this->argument('asset');
        if (! is_string($assetId) || ! Str::isUuid($assetId)) {
            return self::INVALID;
        }

        $result = Cache::lock('showcase-reel-remake:'.$assetId, 350)->get(function () use ($showcase, $storage, $billing, $assetId): int {
            $old = MediaAsset::whereKey($assetId)->where('type', 'reel_video')->where('is_primary', true)
                ->where('is_temp', false)->where('lifecycle_status', 'ready')->first();
            $clip = $old ? $showcase->clips()->whereKey($old->clip_id)->first() : null;
            $original = $old?->generation_job_id ? GenerationJob::find($old->generation_job_id) : null;
            if (! $clip || $original?->job_class !== GenerateReelJob::class || $original->status !== 'done'
                || (string) $original->user_id !== (string) $clip->user_id) {
                $this->error('The original reel is no longer eligible.');
                return self::FAILURE;
            }

            $input = $original->retry_request['input'] ?? [];
            $storedTemplate = $old->metadata['template'] ?? $input['template'] ?? $original->request_metadata['progress_mode'] ?? null;
            $template = $storedTemplate ?? $this->option('legacy-template');
            if (! in_array($template, [...GenerateReelJob::LEGACY_TEMPLATES, ...array_keys(ReelTemplates::LYRICS), ...array_keys(ReelTemplates::PHOTO)], true)) {
                $this->error('The reel template could not be verified.');
                return self::FAILURE;
            }

            $assets = $clip->mediaAssets()->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready')->get()->keyBy('type');
            $audio = $assets['song_audio'] ?? $assets['bed_audio'] ?? $assets['uploaded_audio'] ?? null;
            $video = $template === 'uploaded_video_basic' ? ($assets['uploaded_video'] ?? null) : null;
            $cover = $clip->mediaAssets()->where('type', 'cover_image')->where('is_temp', false)
                ->whereIn('lifecycle_status', ['ready', 'retired'])->where('created_at', '<=', $old->created_at)->latest()->first();

            if (! $audio || $audio->created_at?->greaterThan($old->created_at)
                || ($template === 'uploaded_video_basic' && ! $video)
                || collect(array_filter([$audio, $cover, $video]))->contains(fn (MediaAsset $asset) => ! is_readable($storage->path($asset)))) {
                $this->error('The original reel sources are unavailable.');
                return self::FAILURE;
            }

            $job = DB::transaction(function () use ($clip, $input, $template, $old): ?GenerationJob {
                AccountWriteGuard::lock((string) $clip->user_id);
                $active = $clip->generationJobs()->whereIn('status', ['pending', 'running'])
                    ->where('job_class', GenerateReelJob::class)->lockForUpdate()->first();
                if ($active) {
                    return null;
                }

                return GenerationJob::create([
                    'user_id' => $clip->user_id, 'clip_id' => $clip->id,
                    'job_class' => GenerateReelJob::class, 'ai_provider' => 'ffmpeg', 'status' => 'pending',
                    'progress_pct' => 0, 'progress_stage' => 'queued', 'credits_reserved' => 0,
                    'retry_request' => ['input' => $input],
                    'request_metadata' => ['progress_mode' => $template, 'showcase_replacement_of' => $old->id],
                ]);
            });
            if (! $job) {
                $this->error('This song already has an active reel.');
                return self::FAILURE;
            }

            $render = new GenerateReelJob($clip->id, $job->id, [
                'user_id' => $clip->user_id, 'template' => $template, 'audio_path' => $storage->path($audio),
                'audio_asset_id' => $audio->id, 'cover_path' => $cover ? $storage->path($cover) : null,
                'video_path' => $video ? $storage->path($video) : null, 'showcase_replacement_of' => $old->id,
            ]);
            $render->handle($billing, $storage);
            if ($job->fresh()->status !== 'done') {
                app(\App\Services\GenerationTerminalService::class)->fail($job->id, 'reel_render_failure', null,
                    \App\Services\GenerationFailureDiagnostics::make('reel_render_failure', 'reel_render_failure', 0));
                $this->error('The replacement did not finish. The original remains available.');
                return self::FAILURE;
            }

            $this->info('Replaced: '.$clip->slug);
            return self::SUCCESS;
        });

        return is_int($result) ? $result : self::FAILURE;
    }
}
