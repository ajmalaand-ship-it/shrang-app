<?php

namespace App\Services;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\Storage;

/**
 * Finds files on the public disk that Laravel would not serve to a stranger. Apache serves
 * that disk directly, so every file under these folders must belong to a public, ready,
 * active clip. Reads rows and file metadata only; no file is opened.
 */
final class PublicMediaExposureScanner
{
    /** Folders Apache serves directly (the vhost media include allows exactly these). */
    public const FOLDERS = ['audio', 'covers', 'reels', 'uploaded-videos'];

    /** A job writes its file shortly before it marks the asset ready; ignore brand-new files. */
    public const MIN_AGE_SECONDS = 1800;

    /** @return list<array{key: string, reason: string, bytes: int}> */
    public function scan(?int $now = null): array
    {
        $now ??= time();
        $disk = (string) config('media.public_disk', 'public');
        $storage = Storage::disk($disk);
        $rows = $this->rowsByKey($disk);
        $found = [];
        foreach (self::FOLDERS as $folder) {
            foreach ($storage->allFiles($folder) as $key) {
                if ($now - $storage->lastModified($key) < self::MIN_AGE_SECONDS) {
                    continue;
                }
                $reason = $this->reason($rows[$key] ?? []);
                if ($reason !== null) {
                    $found[] = ['key' => $key, 'reason' => $reason, 'bytes' => (int) $storage->size($key)];
                }
            }
        }
        usort($found, fn (array $a, array $b): int => [$a['reason'], $a['key']] <=> [$b['reason'], $b['key']]);

        return $found;
    }

    /** null = Laravel would serve this file to anyone (nothing to report). */
    private function reason(array $rows): ?string
    {
        if ($rows === []) {
            return 'orphan';
        }
        foreach ($rows as $row) {
            if (! $row->is_temp && $row->lifecycle_status === 'ready'
                && $row->visibility === 'public' && $row->clip_status === 'ready' && $row->moderation_status === 'active') {
                return null;
            }
        }
        $row = collect($rows)->first(fn ($r) => ! $r->is_temp && $r->lifecycle_status === 'ready') ?? $rows[0];

        return match (true) {
            (bool) $row->is_temp => 'temp',
            $row->lifecycle_status === 'retired' => 'retired',
            $row->lifecycle_status === 'delete_failed' => 'delete_failed',
            $row->lifecycle_status !== 'ready' => 'not_ready_asset',
            $row->visibility === null => 'no_clip',
            $row->moderation_status !== 'active' => 'hidden',
            $row->visibility !== 'public' => 'private_clip',
            default => 'clip_not_ready',
        };
    }

    /** @return array<string, list<object>> */
    private function rowsByKey(string $disk): array
    {
        $query = MediaAsset::query()->from('media_assets as m')
            ->leftJoin('clips as c', 'c.id', '=', 'm.clip_id')
            ->where('m.storage_disk', $disk)
            ->where(function ($q): void {
                foreach (self::FOLDERS as $folder) {
                    $q->orWhere('m.storage_key', 'like', $folder.'/%');
                }
            });
        $rows = [];
        foreach ($query->get(['m.storage_key', 'm.lifecycle_status', 'm.is_temp', 'c.visibility', 'c.status as clip_status', 'c.moderation_status']) as $row) {
            $rows[$row->storage_key][] = $row;
        }

        return $rows;
    }
}
