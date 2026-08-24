<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;

class MediaService
{
    public function __construct(private readonly MediaStorageService $storage) {}

    public function storeTemp(Clip $clip, string $path, string $mimeType, int $fileSize, string $type = 'uploaded_audio'): MediaAsset
    {
        return MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $clip->user_id,
            'storage_disk' => config('media.temp_disk'),
            'storage_key' => $path,
            'mime_type' => $mimeType,
            'file_size_bytes' => $fileSize,
            'is_temp' => true,
            'is_primary' => false,
            'type' => $type,
            'lifecycle_status' => 'processing',
        ]);
    }

    public function signedDownloadUrl(MediaAsset $asset, int $minutesTtl = 60): string
    {
        return $this->storage->deliveryUrl($asset, true);
    }

    public function publicUrl(MediaAsset $asset): string
    {
        return $this->storage->deliveryUrl($asset);
    }

    public function primaryAssetForClip(string $clipId, string $type): ?MediaAsset
    {
        return MediaAsset::where('clip_id', $clipId)
            ->where('type', $type)
            ->where('is_primary', true)
            ->where('is_temp', false)
            ->where('lifecycle_status', 'ready')
            ->first();
    }
}
