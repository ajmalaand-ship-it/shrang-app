<?php

namespace App\Services;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MediaExceptionRepairService
{
    public function __construct(private readonly MediaStorageService $storage) {}

    public function separateSharedKey(MediaAsset $asset, string $targetKey, bool $apply): string
    {
        $asset->loadMissing('clip:id,visibility,moderation_status');
        if (! $asset->clip || $asset->is_temp || $asset->lifecycle_status !== 'ready') {
            throw new RuntimeException('ambiguous_asset_state');
        }
        $targetDisk = $this->storage->expectedDiskForAsset($asset);
        if ($asset->storage_disk === $targetDisk && $asset->storage_key === $targetKey) {
            return 'already_repaired';
        }
        if ($targetKey === $asset->storage_key || ! $this->isManagedKey($targetKey)) {
            throw new RuntimeException('invalid_target_key');
        }
        $sharedCount = MediaAsset::query()->where('storage_disk', $asset->storage_disk)
            ->where('storage_key', $asset->storage_key)->count();
        if ($sharedCount < 2) {
            throw new RuntimeException('source_is_not_shared');
        }
        if (MediaAsset::query()->where('storage_disk', $targetDisk)->where('storage_key', $targetKey)->exists()) {
            throw new RuntimeException('target_key_is_referenced');
        }
        $source = Storage::disk($asset->storage_disk);
        if (! $source->exists($asset->storage_key)) {
            throw new RuntimeException('source_missing');
        }
        if (! $apply) {
            return 'safe_separate_shared_key';
        }

        $sourceSize = $source->size($asset->storage_key);
        $sourceChecksum = hash_file('sha256', $source->path($asset->storage_key));
        $target = Storage::disk($targetDisk);
        $created = false;
        if ($target->exists($targetKey)) {
            if ($target->size($targetKey) !== $sourceSize || hash_file('sha256', $target->path($targetKey)) !== $sourceChecksum) {
                throw new RuntimeException('destination_conflict');
            }
        } else {
            $read = $source->readStream($asset->storage_key);
            if (! is_resource($read) || ! $target->writeStream($targetKey, $read)) {
                if (is_resource($read)) fclose($read);
                throw new RuntimeException('destination_write_failed');
            }
            fclose($read);
            $created = true;
        }
        try {
            $verified = $this->storage->verifiedAttributes($targetDisk, $targetKey);
            if ($verified['file_size_bytes'] !== $sourceSize || $verified['checksum_sha256'] !== $sourceChecksum) {
                throw new RuntimeException('destination_verification_failed');
            }
            $asset->update(array_merge($verified, [
                'storage_disk' => $targetDisk,
                'storage_key' => $targetKey,
                'cdn_url' => $asset->cdn_url === null && $targetDisk === $this->storage->writeDisk() ? null : '/storage/'.$targetKey,
                'deletion_error' => null,
            ]));
        } catch (\Throwable $e) {
            if ($created) $target->delete($targetKey);
            throw $e;
        }

        return 'separated_shared_key';
    }

    public function refreshMetadata(MediaAsset $asset, bool $apply): string
    {
        $asset->loadMissing('clip:id,visibility,moderation_status');
        if (! $asset->clip || $asset->is_temp || $asset->lifecycle_status !== 'ready'
            || $asset->storage_disk !== $this->storage->expectedDiskForAsset($asset)) {
            throw new RuntimeException('ambiguous_asset_state');
        }
        $verified = $this->storage->verifiedAttributes($asset->storage_disk, $asset->storage_key);
        if ($asset->checksum_sha256 && $asset->checksum_sha256 !== $verified['checksum_sha256']) {
            throw new RuntimeException('content_mismatch_refused');
        }
        if ((int) $asset->file_size_bytes === (int) $verified['file_size_bytes']
            && $asset->checksum_sha256 === $verified['checksum_sha256']) {
            return 'already_correct';
        }
        if ($apply) $asset->update($verified);

        return $apply ? 'metadata_refreshed' : 'safe_metadata_refresh';
    }

    public function restoreFromAsset(MediaAsset $missing, MediaAsset $sourceAsset, bool $apply): string
    {
        $missing->loadMissing('clip:id,visibility,moderation_status');
        if (! $missing->clip || $missing->is_temp || $missing->lifecycle_status !== 'ready') {
            throw new RuntimeException('ambiguous_asset_state');
        }
        $targetDisk = $this->storage->expectedDiskForAsset($missing);
        $target = Storage::disk($targetDisk);
        $source = Storage::disk($sourceAsset->storage_disk);
        if (! $source->exists($sourceAsset->storage_key)) throw new RuntimeException('alternate_copy_missing');
        $sourceChecksum = hash_file('sha256', $source->path($sourceAsset->storage_key));
        if (! $missing->checksum_sha256 || ! $sourceAsset->checksum_sha256
            || $missing->checksum_sha256 !== $sourceAsset->checksum_sha256
            || $sourceChecksum !== $missing->checksum_sha256) {
            throw new RuntimeException('alternate_identity_unproven');
        }
        if ($target->exists($missing->storage_key)) {
            $verified = $this->storage->verifiedAttributes($targetDisk, $missing->storage_key);
            if ($verified['checksum_sha256'] !== $sourceChecksum) throw new RuntimeException('destination_conflict');
            if ($missing->storage_disk === $targetDisk
                && (int) $missing->file_size_bytes === (int) $verified['file_size_bytes']
                && $missing->checksum_sha256 === $verified['checksum_sha256']) return 'already_restored';
            if ($apply) $missing->update(array_merge($verified, ['storage_disk' => $targetDisk, 'cdn_url' => $missing->cdn_url === null && $targetDisk === $this->storage->writeDisk() ? null : '/storage/'.$missing->storage_key, 'deletion_error' => null]));
            return $apply ? 'restored_from_existing_verified_copy' : 'safe_restore_from_existing_verified_copy';
        }
        if (! $apply) return 'safe_restore_from_asset';
        $read = $source->readStream($sourceAsset->storage_key);
        if (! is_resource($read) || ! $target->writeStream($missing->storage_key, $read)) {
            if (is_resource($read)) fclose($read);
            throw new RuntimeException('destination_write_failed');
        }
        fclose($read);
        try {
            $verified = $this->storage->verifiedAttributes($targetDisk, $missing->storage_key);
            if ($verified['checksum_sha256'] !== $sourceChecksum) throw new RuntimeException('destination_verification_failed');
            $missing->update(array_merge($verified, ['storage_disk' => $targetDisk, 'cdn_url' => $missing->cdn_url === null && $targetDisk === $this->storage->writeDisk() ? null : '/storage/'.$missing->storage_key, 'deletion_error' => null]));
        } catch (\Throwable $e) {
            $target->delete($missing->storage_key);
            throw $e;
        }

        return 'restored_from_asset';
    }

    public function classifyOrphan(string $diskName, string $key, int $olderThanHours = 48): string
    {
        $disk = Storage::disk($diskName);
        if (! $disk->exists($key)) throw new RuntimeException('file_missing');
        if (MediaAsset::query()->where('storage_disk', $diskName)->where('storage_key', $key)->exists()) return 'referenced';
        $checksum = hash_file('sha256', $disk->path($key));
        $matching = MediaAsset::query()->where('checksum_sha256', $checksum)->get();
        if ($matching->contains(fn ($asset) => ! Storage::disk($asset->storage_disk)->exists($asset->storage_key))) return 'recoverable_missing_asset';
        if ($matching->isNotEmpty()) return 'duplicate_content';
        if ($diskName === config('media.temp_disk') && $this->isTempKey($key)
            && $disk->lastModified($key) <= now()->subHours($olderThanHours)->timestamp) return 'temp_stale';

        return 'unknown_preserve';
    }

    private function isManagedKey(string $key): bool
    {
        if ($key === '' || str_contains($key, "\0") || str_contains($key, '\\') || str_starts_with($key, '/')
            || collect(explode('/', $key))->contains(fn ($segment) => $segment === '' || $segment === '.' || $segment === '..')) return false;

        return collect((array) config('media.managed_prefixes'))->contains(fn ($prefix) => str_starts_with($key, trim($prefix, '/').'/'));
    }

    private function isTempKey(string $key): bool
    {
        return collect((array) config('media.temp_prefixes'))->contains(fn ($prefix) => str_starts_with($key, trim($prefix, '/').'/'));
    }
}
