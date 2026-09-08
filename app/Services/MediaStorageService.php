<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MediaStorageService
{
    public function diskForVisibility(?string $visibility): string
    {
        return $visibility === 'public'
            ? (string) config('media.public_disk', 'public')
            : (string) config('media.private_disk', 'media_private');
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
        $disk = $this->diskForVisibility($clip->visibility);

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
            return $this->transitionVisibilityWhileAvailable($clip, $visibility);
        });
    }

    private function transitionVisibilityWhileAvailable(Clip $clip, string $visibility): void
    {
        if ($clip->visibility === $visibility) {
            return;
        }

        $targetDisk = $this->diskForVisibility($visibility);
        $plans = [];
        $created = [];

        try {
            foreach ($clip->mediaAssets()->where('is_temp', false)->get() as $asset) {
                if ($asset->storage_disk === $targetDisk) {
                    continue;
                }
                $plan = $this->copyVerified($asset, $targetDisk);
                $plans[] = $plan;
                if ($plan['created']) {
                    $created[] = [$targetDisk, $asset->storage_key];
                }
            }

            DB::transaction(function () use ($clip, $visibility, $targetDisk, $plans): void {
                foreach ($plans as $plan) {
                    $plan['asset']->update([
                        'storage_disk' => $targetDisk,
                        'cdn_url' => '/storage/'.$plan['asset']->storage_key,
                        'file_size_bytes' => $plan['size'],
                        'checksum_sha256' => $plan['checksum'],
                        'lifecycle_status' => 'ready',
                        'deletion_error' => null,
                    ]);
                }
                $clip->update(['visibility' => $visibility]);
            });
        } catch (\Throwable $e) {
            foreach ($created as [$disk, $key]) {
                Storage::disk($disk)->delete($key);
            }
            throw $e;
        }

        foreach ($plans as $plan) {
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

    public function reconcile(MediaAsset $asset, bool $apply): string
    {
        if (! $asset->clip) {
            return 'manual_review';
        }
        $expectedDisk = $this->diskForVisibility($asset->clip->visibility);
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
        $category = $asset->clip->visibility === 'private'
            ? 'needs_public_to_private_move'
            : 'needs_private_to_public_move';
        if (! $apply) {
            return $category;
        }
        $plan = $this->copyVerified($asset, $expectedDisk);
        $asset->update([
            'storage_disk' => $expectedDisk,
            'cdn_url' => '/storage/'.$asset->storage_key,
            'file_size_bytes' => $plan['size'],
            'checksum_sha256' => $plan['checksum'],
            'lifecycle_status' => 'ready',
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
            'size' => $sourceSize,
            'checksum' => $sourceChecksum,
            'created' => $created,
        ];
    }
}
