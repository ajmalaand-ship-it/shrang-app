<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MediaStorageService
{
    /**
     * The one rule for where a clip's files live: the public disk only when the clip
     * is public AND not hidden by moderation. Apache may serve that disk directly, so
     * anything else must be on the private disk, which only Laravel can serve.
     */
    public function diskFor(?string $visibility, ?string $moderationStatus): string
    {
        return $visibility === 'public' && $moderationStatus === 'active'
            ? (string) config('media.public_disk', 'public')
            : (string) config('media.private_disk', 'media_private');
    }

    public function diskForClip(Clip $clip): string
    {
        return $this->diskFor($clip->visibility, $this->moderationOf($clip));
    }

    /** The clip's moderation status, read from the database when the model was loaded without it. */
    private function moderationOf(Clip $clip): ?string
    {
        return $clip->moderation_status ?? Clip::query()->whereKey($clip->getKey())->value('moderation_status');
    }

    /** Where an existing asset belongs: retired versions are never public. */
    public function expectedDiskForAsset(MediaAsset $asset): string
    {
        return $asset->lifecycle_status === 'retired'
            ? (string) config('media.private_disk', 'media_private')
            : $this->diskForClip($asset->clip);
    }

    public function deliveryUrl(MediaAsset $asset, bool $download = false): string
    {
        $parameters = ['path' => $asset->storage_key];
        if ($download) {
            $parameters['download'] = 1;
        }
        if ($asset->checksum_sha256) {
            $parameters['v'] = substr($asset->checksum_sha256, 0, 16);
        }

        return route('media.delivery', $parameters);
    }

    public function path(MediaAsset $asset): string
    {
        return Storage::disk($asset->storage_disk)->path($asset->storage_key);
    }

    public function verifiedAttributes(string $disk, string $key): array
    {
        $storage = Storage::disk($disk);
        if (! $storage->exists($key)) {
            throw new RuntimeException('Media destination is missing after storage write.');
        }
        $size = $storage->size($key);
        if ($size <= 0) {
            throw new RuntimeException('Media destination is empty after storage write.');
        }
        $checksum = hash_file('sha256', $storage->path($key));
        if (! is_string($checksum)) {
            throw new RuntimeException('Media destination checksum could not be calculated.');
        }

        return ['file_size_bytes' => $size, 'checksum_sha256' => $checksum];
    }

    public function canonicalAssetAttributes(Clip $clip, string $key): array
    {
        $disk = $this->diskForClip($clip);

        return array_merge([
            'storage_disk' => $disk,
            'storage_key' => $key,
            'cdn_url' => '/storage/'.$key,
            'lifecycle_status' => 'ready',
            'deletion_error' => null,
        ], $this->verifiedAttributes($disk, $key));
    }

    public function transitionVisibility(Clip $clip, string $visibility): void
    {
        DB::transaction(function () use ($clip, $visibility) {
            AccountWriteGuard::lock((string) $clip->user_id);
            if ($clip->visibility === $visibility) {
                return;
            }
            $this->applyClipStorage($clip, ['visibility' => $visibility]);
        });
    }

    /**
     * Move every non-temporary asset to the disk the clip's new state requires, apply the
     * clip changes with the asset rows in one transaction, then remove the source files.
     */
    public function applyClipStorage(Clip $clip, array $clipChanges = []): void
    {
        $move = $this->prepareClipMove($clip, $clipChanges);
        try {
            $this->commitPreparedMove($move, $clip, $clipChanges);
        } catch (\Throwable $e) {
            $this->discardPreparedMove($move);
            throw $e;
        }
        $this->finishPreparedMove($move);
    }

    /**
     * Phase 1: copy and verify every file that must change disk. Nothing is changed in the
     * database and no source is removed; on failure the copies made so far are removed.
     *
     * With $skipMissingSource, an asset whose file does not exist is left alone instead of failing.
     *
     * @return array{target: string, plans: list<array>, created: list<array{0: string, 1: string}>}
     */
    public function prepareClipMove(Clip $clip, array $clipChanges = [], bool $skipMissingSource = false): array
    {
        $targetDisk = $this->diskFor(
            $clipChanges['visibility'] ?? $clip->visibility,
            $clipChanges['moderation_status'] ?? $this->moderationOf($clip),
        );
        $plans = [];
        $created = [];

        try {
            foreach ($clip->mediaAssets()->where('is_temp', false)->get() as $asset) {
                // Retired versions always stay private, whatever the clip's state.
                $assetTarget = $asset->lifecycle_status === 'retired' ? (string) config('media.private_disk', 'media_private') : $targetDisk;
                if ($asset->storage_disk === $assetTarget) {
                    continue;
                }
                // Moderation must still be able to hide a clip whose file is already gone: nothing to serve.
                if ($skipMissingSource && ! Storage::disk($asset->storage_disk)->exists($asset->storage_key)) {
                    continue;
                }
                $plan = $this->copyVerified($asset, $assetTarget);
                $plans[] = $plan;
                if ($plan['created']) {
                    $created[] = [$assetTarget, $asset->storage_key];
                }
            }
        } catch (\Throwable $e) {
            $this->discardPreparedMove(['created' => $created]);
            throw $e;
        }

        return ['target' => $targetDisk, 'plans' => $plans, 'created' => $created];
    }

    /** Phase 2: point the asset rows (and optionally the clip) at the new disk, atomically. */
    public function commitPreparedMove(array $move, ?Clip $clip = null, array $clipChanges = []): void
    {
        DB::transaction(function () use ($move, $clip, $clipChanges): void {
            foreach ($move['plans'] as $plan) {
                $plan['asset']->update([
                    'storage_disk' => $plan['target'],
                    'cdn_url' => '/storage/'.$plan['asset']->storage_key,
                    'file_size_bytes' => $plan['size'],
                    'checksum_sha256' => $plan['checksum'],
                    'lifecycle_status' => $plan['asset']->lifecycle_status === 'retired' ? 'retired' : 'ready',
                    'deletion_error' => null,
                ]);
            }
            if ($clip !== null && $clipChanges !== []) {
                $clip->update($clipChanges);
            }
        });
    }

    /** Remove the copies made by prepareClipMove when the database change did not happen. */
    public function discardPreparedMove(?array $move): void
    {
        foreach ($move['created'] ?? [] as [$disk, $key]) {
            Storage::disk($disk)->delete($key);
        }
    }

    /** Phase 3 (after the database change is final): remove the source files. */
    public function finishPreparedMove(array $move): void
    {
        foreach ($move['plans'] as $plan) {
            $sharedReference = MediaAsset::query()
                ->where('storage_disk', $plan['source_disk'])
                ->where('storage_key', $plan['asset']->storage_key)
                ->where('id', '!=', $plan['asset']->id)
                ->exists();
            if ($sharedReference) {
                continue;
            }
            if (! Storage::disk($plan['source_disk'])->delete($plan['asset']->storage_key)
                && Storage::disk($plan['source_disk'])->exists($plan['asset']->storage_key)) {
                $plan['asset']->update(['deletion_error' => 'source_cleanup_pending']);
                throw new RuntimeException('Media moved, but source cleanup requires manual review.');
            }
        }
    }

    /**
     * Retire a clip's assets of these types (same bulk update the jobs always made) and,
     * once the surrounding transaction commits, take the retired files off the public disk.
     * $keepKey is the key of the file just written by the caller, which must stay put.
     */
    public function retireClipAssets(string $clipId, array $types, ?string $keepKey = null): void
    {
        $query = MediaAsset::query()->where('clip_id', $clipId)->whereIn('type', $types);
        $ids = (clone $query)->pluck('id')->all();
        $query->update(['is_primary' => false, 'lifecycle_status' => 'retired']);
        DB::afterCommit(function () use ($ids, $keepKey, $clipId): void {
            foreach (MediaAsset::query()->whereIn('id', $ids)->get() as $asset) {
                try {
                    $this->moveRetiredOffPublicDisk($asset, $keepKey);
                } catch (\Throwable) {
                    // The generation already succeeded; the file stays flagged by the media exposure audit.
                    Log::error('Retired media could not be moved off the public disk', ['clip_id' => $clipId, 'failure_code' => 'retired_move_failed']);
                }
            }
        });
    }

    /**
     * Move one retired file from the public disk to the private disk (never deleted).
     * Returns moved | already_private | kept_shared_with_live_file | not_applicable.
     */
    public function moveRetiredOffPublicDisk(MediaAsset $asset, ?string $keepKey = null, bool $apply = true): string
    {
        $asset->refresh();
        $public = (string) config('media.public_disk', 'public');
        $private = (string) config('media.private_disk', 'media_private');
        if ($asset->lifecycle_status !== 'retired' || $asset->is_temp) {
            return 'not_applicable';
        }
        if ($asset->storage_disk !== $public) {
            return 'already_private';
        }
        // A regenerated cover keeps the same key, so a retired row can share its file with the live one.
        $liveShare = MediaAsset::query()->where('storage_disk', $public)->where('storage_key', $asset->storage_key)
            ->where('id', '!=', $asset->id)->where('lifecycle_status', '!=', 'retired')->exists();
        if ($liveShare || ($keepKey !== null && $asset->storage_key === $keepKey)) {
            return 'kept_shared_with_live_file';
        }
        if (! $apply) {
            return 'would_move';
        }
        $plan = $this->copyVerified($asset, $private);
        try {
            DB::transaction(function () use ($asset, $public, $private, $plan): void {
                MediaAsset::query()->where('storage_disk', $public)->where('storage_key', $asset->storage_key)
                    ->where('lifecycle_status', 'retired')->update(['storage_disk' => $private]);
                $asset->update(['file_size_bytes' => $plan['size'], 'checksum_sha256' => $plan['checksum']]);
            });
        } catch (\Throwable $e) {
            if ($plan['created']) {
                Storage::disk($private)->delete($asset->storage_key);
            }
            throw $e;
        }
        if (! Storage::disk($public)->delete($asset->storage_key) && Storage::disk($public)->exists($asset->storage_key)) {
            $asset->update(['deletion_error' => 'source_cleanup_pending']);
            throw new RuntimeException('Media moved, but source cleanup requires manual review.');
        }

        return 'moved';
    }

    public function reconcile(MediaAsset $asset, bool $apply): string
    {
        if (! $asset->clip) {
            return 'manual_review';
        }
        $expectedDisk = $this->expectedDiskForAsset($asset);
        $source = Storage::disk($asset->storage_disk);
        if (! $source->exists($asset->storage_key)) {
            return 'missing_file';
        }
        if ($asset->storage_disk === $expectedDisk) {
            $verified = $this->verifiedAttributes($expectedDisk, $asset->storage_key);
            if ((int) $asset->file_size_bytes !== (int) $verified['file_size_bytes']
                || ($asset->checksum_sha256 && $asset->checksum_sha256 !== $verified['checksum_sha256'])) {
                if ($apply) {
                    $asset->update($verified);
                }

                return 'db_file_mismatch';
            }

            return 'already_correct';
        }
        $category = $expectedDisk === config('media.private_disk', 'media_private')
            ? 'needs_public_to_private_move'
            : 'needs_private_to_public_move';
        if ($asset->lifecycle_status === 'retired' && MediaAsset::query()->where('storage_disk', $asset->storage_disk)
            ->where('storage_key', $asset->storage_key)->where('id', '!=', $asset->id)->where('lifecycle_status', '!=', 'retired')->exists()) {
            return 'manual_review';
        }
        if (! $apply) {
            return $category;
        }
        $plan = $this->copyVerified($asset, $expectedDisk);
        $asset->update([
            'storage_disk' => $expectedDisk,
            'cdn_url' => '/storage/'.$asset->storage_key,
            'file_size_bytes' => $plan['size'],
            'checksum_sha256' => $plan['checksum'],
            'lifecycle_status' => $asset->lifecycle_status === 'retired' ? 'retired' : 'ready',
            'deletion_error' => null,
        ]);
        $sharedReference = MediaAsset::query()
            ->where('storage_disk', $plan['source_disk'])
            ->where('storage_key', $asset->storage_key)
            ->where('id', '!=', $asset->id)
            ->exists();
        if (! $sharedReference && ! $source->delete($asset->storage_key) && $source->exists($asset->storage_key)) {
            $asset->update(['deletion_error' => 'source_cleanup_pending']);

            return 'manual_review';
        }

        return $category;
    }

    public function deleteAsset(MediaAsset $asset): bool
    {
        return DB::transaction(function () use ($asset) {
            AccountWriteGuard::lock((string) $asset->user_id);
            return $this->deleteAssetWhileAvailable($asset);
        });
    }

    private function deleteAssetWhileAvailable(MediaAsset $asset): bool
    {
        $storage = Storage::disk($asset->storage_disk);
        $sharedReference = MediaAsset::query()
            ->where('storage_disk', $asset->storage_disk)
            ->where('storage_key', $asset->storage_key)
            ->where('id', '!=', $asset->id)
            ->exists();
        if (! $sharedReference && $storage->exists($asset->storage_key) && ! $storage->delete($asset->storage_key)) {
            $asset->update([
                'is_primary' => false,
                'lifecycle_status' => 'delete_failed',
                'deletion_error' => 'storage_delete_failed',
            ]);

            return false;
        }
        $asset->delete();

        return true;
    }

    public function deleteClipAssets(Clip $clip): bool
    {
        $ok = true;
        foreach ($clip->mediaAssets()->get() as $asset) {
            $ok = $this->deleteAsset($asset) && $ok;
        }

        return $ok;
    }

    private function copyVerified(MediaAsset $asset, string $targetDisk): array
    {
        $source = Storage::disk($asset->storage_disk);
        $target = Storage::disk($targetDisk);
        if (! $source->exists($asset->storage_key)) {
            throw new RuntimeException('Media source is missing; no storage metadata was changed.');
        }
        $sourceSize = $source->size($asset->storage_key);
        $sourceChecksum = hash_file('sha256', $source->path($asset->storage_key));
        if (! is_string($sourceChecksum)) {
            throw new RuntimeException('Media source checksum could not be calculated.');
        }
        $created = false;
        if ($target->exists($asset->storage_key)) {
            $targetChecksum = hash_file('sha256', $target->path($asset->storage_key));
            if ($target->size($asset->storage_key) !== $sourceSize || $targetChecksum !== $sourceChecksum) {
                throw new RuntimeException('Media destination conflict requires manual review.');
            }
        } else {
            $read = $source->readStream($asset->storage_key);
            if (! is_resource($read) || ! $target->writeStream($asset->storage_key, $read)) {
                if (is_resource($read)) {
                    fclose($read);
                }
                throw new RuntimeException('Media destination write failed.');
            }
            fclose($read);
            $created = true;
        }
        $verified = $this->verifiedAttributes($targetDisk, $asset->storage_key);
        if ($verified['file_size_bytes'] !== $sourceSize || $verified['checksum_sha256'] !== $sourceChecksum) {
            if ($created) {
                $target->delete($asset->storage_key);
            }
            throw new RuntimeException('Media destination verification failed.');
        }

        return [
            'asset' => $asset,
            'source_disk' => $asset->storage_disk,
            'target' => $targetDisk,
            'size' => $sourceSize,
            'checksum' => $sourceChecksum,
            'created' => $created,
        ];
    }
}
