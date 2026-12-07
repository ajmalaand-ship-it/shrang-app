<?php

namespace App\Services;

use App\Jobs\GenerateCoverImageJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class CoverSelectionService
{
    public function selectAutomatic(GenerationJob $job, MediaAsset $asset): void
    {
        DB::transaction(function () use ($job, $asset) {
            AccountWriteGuard::lock((string) $job->user_id);
            $clip = Clip::whereKey($job->clip_id)->lockForUpdate()->firstOrFail();
            $currentId = $clip->mediaAssets()->where('type', 'cover_image')->where('is_primary', true)->where('lifecycle_status', 'ready')->value('id');
            if ($currentId !== ($job->request_metadata['replaces_cover_id'] ?? null)) {
                return;
            }
            $audioId = $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)->where('lifecycle_status', 'ready')->value('generation_job_id');
            if ($audioId !== $job->parent_generation_job_id) {
                return;
            }
            $this->use($clip, $asset, false);
        });
    }

    public function use(Clip $clip, MediaAsset $asset, bool $analytics = true): void
    {
        DB::transaction(function () use ($clip, $asset, $analytics) {
            AccountWriteGuard::lock((string) $clip->user_id);
            $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
            $asset = MediaAsset::whereKey($asset->id)->where('clip_id', $clip->id)->where('type', 'cover_image')->whereIn('lifecycle_status', ['ready', 'retired'])->lockForUpdate()->firstOrFail();
            if ($asset->is_primary && $asset->lifecycle_status === 'ready') {
                return;
            }
            $storage = app(MediaStorageService::class);
            $disk = $storage->writeDisk();
            $originalDisk = $asset->storage_disk;
            $copied = false;
            try {
                $verified = $storage->verifiedAttributes($asset->storage_disk, $asset->storage_key);
                if ($disk !== $asset->storage_disk) {
                    $existed = Storage::disk($disk)->exists($asset->storage_key);
                    $copied = ! $existed;
                    $stream = Storage::disk($asset->storage_disk)->readStream($asset->storage_key);
                    if (! is_resource($stream)) {
                        throw new \RuntimeException('Cover source unavailable');
                    }
                    try {
                        if (! Storage::disk($disk)->put($asset->storage_key, $stream)) {
                            throw new \RuntimeException('Cover selection storage failed');
                        }
                    } finally {
                        fclose($stream);
                    }
                    $destination = $storage->verifiedAttributes($disk, $asset->storage_key);
                    if ($verified['checksum_sha256'] !== $destination['checksum_sha256']) {
                        throw new \RuntimeException('Cover selection verification failed');
                    }
                }
                $storage->retireClipAssets($clip->id, ['cover_image'], $asset->storage_key);
                $asset->update(['storage_disk' => $disk, 'cdn_url' => null, 'is_primary' => true, 'lifecycle_status' => 'ready', 'metadata' => [...($asset->metadata ?? []), 'decision' => 'used']]);
                $clip->update(['cover_image_key' => $asset->storage_key]);
            } catch (\Throwable $e) {
                if ($copied) {
                    Storage::disk($disk)->delete($asset->storage_key);
                }
                throw $e;
            }
            if ($originalDisk !== $disk) {
                DB::afterCommit(function () use ($asset, $originalDisk) {
                    if (! MediaAsset::where('storage_disk', $originalDisk)->where('storage_key', $asset->storage_key)->where('id', '!=', $asset->id)->exists()) {
                        Storage::disk($originalDisk)->delete($asset->storage_key);
                    }
                });
            }
            if ($analytics) {
                DB::afterCommit(fn () => app(ProductAnalytics::class)->capture('new_cover_used', $clip->user_id, 'cover-used:'.$asset->id.':'.$asset->updated_at->getTimestamp(), now()->toIso8601String(), ['generation_type' => 'cover']));
            }
        });
    }

    public function keep(Clip $clip, MediaAsset $asset): void
    {
        DB::transaction(function () use ($clip, $asset) {
            AccountWriteGuard::lock((string) $clip->user_id);
            $asset = MediaAsset::whereKey($asset->id)->where('clip_id', $clip->id)->where('type', 'cover_image')->where('is_primary', false)->where('lifecycle_status', 'retired')->lockForUpdate()->firstOrFail();
            if (($asset->metadata['decision'] ?? null) === 'kept') {
                return;
            }
            $asset->update(['metadata' => [...($asset->metadata ?? []), 'decision' => 'kept']]);
            DB::afterCommit(fn () => app(ProductAnalytics::class)->capture('new_cover_kept_old', $clip->user_id, 'cover-kept:'.$asset->id, now()->toIso8601String(), ['generation_type' => 'cover']));
        });
    }

    public function state(Clip $clip): array
    {
        $assets = $clip->mediaAssets()->where('type', 'cover_image')->whereIn('lifecycle_status', ['ready', 'retired'])->orderByDesc('created_at')->orderByDesc('id')->get()->unique('storage_key')->filter(fn ($asset) => Storage::disk($asset->storage_disk)->exists($asset->storage_key));
        $current = $assets->first(fn ($a) => $a->is_primary && $a->lifecycle_status === 'ready');

        $audioId = $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)->where('lifecycle_status', 'ready')->value('generation_job_id');
        $candidate = $assets->first(fn ($a) => ! $a->is_primary && ($a->metadata['cover_version'] ?? false) && ! isset($a->metadata['decision']) && (($a->metadata['cover_mode'] ?? null) !== 'automatic' || ($a->metadata['parent_audio_job'] ?? null) === $audioId));
        $audio = $audioId ? GenerationJob::find($audioId) : null;
        $auto = $audioId ? GenerationJob::where('parent_generation_job_id', $audioId)->orderByDesc('cover_sequence')->first() : null;
        $active = $clip->generationJobs()->where('job_class', GenerateCoverImageJob::class)->whereIn('status', ['pending', 'running'])->exists();

        // Studio can open between the song commit and the cover claim.
        $awaitingAutomatic = ! $auto && ($audio?->request_metadata['auto_cover_included'] ?? false)
            && $audio->completed_at?->gt(now()->subMinute()) && app(AdminSettingsService::class)->autoCoverEnabled();
        // Cover persistence commits just before the worker selects the new asset.
        $awaitingSelection = $auto?->status === 'done' && $auto->completed_at?->gt(now()->subSeconds(10))
            && ($auto->request_metadata['replaces_cover_id'] ?? null) === $current?->id;
        $automaticPending = $awaitingAutomatic || $awaitingSelection || in_array($auto?->status, ['pending', 'running'], true);
        $active = $active || $automaticPending;

        return ['current' => $current ? ['id' => $current->id, 'url' => $current->delivery_url, 'made_for_song' => (bool) ($current->metadata['cover_version'] ?? false)] : null,
            'candidate' => $candidate ? $this->version($clip, $candidate) : null,
            'versions' => $assets->map(fn ($a) => [...$this->version($clip, $a), 'selected' => (bool) $a->is_primary])->values()->all(),
            'automatic_pending' => $automaticPending,
            'automatic_failed' => $auto?->status === 'failed',
            'active' => $active, 'can_make_free' => ! $active && ! $current && (($auto?->status === 'failed') || (! $auto && ($audio?->request_metadata['auto_cover_included'] ?? false)))];
    }

    private function version(Clip $clip, MediaAsset $asset): array
    {
        return ['id' => $asset->id, 'preview_url' => route('studio.cover.preview',[$clip, $asset]), 'use_url' => route('studio.cover.use',[$clip, $asset]), 'keep_url' => route('studio.cover.keep',[$clip, $asset])];
    }
}
