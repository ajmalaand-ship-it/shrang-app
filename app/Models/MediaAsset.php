<?php

namespace App\Models;

use App\Services\MediaStorageService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaAsset extends Model
{
    use \App\Models\Concerns\GuardsAccountCreation;

    use HasUuids;

    // Historical retired assets stay excluded. Only new publications set this marker.
    public function scopeFinishedReels($query)
    {
        return $query->where('type', 'reel_video')->where('lifecycle_status', 'ready')
            ->where('is_temp', false)
            ->where(fn ($q) => $q->where('is_primary', true)->orWhere('metadata->kept_reel', true));
    }

    protected $fillable = [
        'clip_id', 'user_id', 'generation_job_id',
        'type', 'storage_disk', 'storage_key',
        'cdn_url', 'mime_type', 'file_size_bytes',
        'checksum_sha256', 'lifecycle_status', 'deletion_error',
        'duration_seconds', 'width', 'height',
        'is_primary', 'is_temp', 'metadata',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'is_temp' => 'boolean',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $asset) {
            if ($asset->type === 'cover_image' && ($asset->wasRecentlyCreated || $asset->lifecycle_status === 'ready' &&
                $asset->wasChanged(['is_primary', 'lifecycle_status', 'storage_key', 'checksum_sha256', 'is_temp']))) {
                \Illuminate\Support\Facades\DB::afterCommit(function () use ($asset) {
                    try {
                        app(\App\Services\CardCover::class)->build($asset->id);
                    } catch (\Throwable $error) {
                        // The scheduled repair retries without failing a successful cover.
                        report($error);
                    }
                });
            }
        });
        static::deleted(fn (self $asset) => \App\Services\CardCover::forget($asset));
        static::updated(function (self $asset) {
            if ($asset->wasChanged(['is_primary', 'lifecycle_status', 'storage_key', 'checksum_sha256', 'is_temp'])) {
                \App\Services\CardCover::forget($asset);
            }
        });
    }

    public function clip(): BelongsTo
    {
        return $this->belongsTo(Clip::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getDeliveryUrlAttribute(): string
    {
        return app(MediaStorageService::class)->deliveryUrl($this);
    }

    public function getDownloadUrlAttribute(): string
    {
        return app(MediaStorageService::class)->deliveryUrl($this, true);
    }
}
