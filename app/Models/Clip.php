<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Clip extends Model
{
    use \App\Models\Concerns\GuardsAccountCreation;

    use HasUuids;

    protected $hidden = ['share_token'];

    protected $fillable = [
        'user_id', 'title', 'lyrics_input', 'language',
        'script_direction', 'status', 'visibility',
        'ai_metadata', 'cover_image_key',
        'slug',
        'allow_download',
        'lyrics_public',
        'moderation_status', 'moderation_report_id', 'moderated_by_admin_id',
        'moderation_reason', 'moderated_at',
    ];

    protected $casts = [
        'ai_metadata' => 'array',
        'allow_download' => 'boolean',
        'moderated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function generationJobs(): HasMany
    {
        return $this->hasMany(GenerationJob::class);
    }

    public function latestGenerationJob(): HasOne
    {
        return $this->hasOne(GenerationJob::class)->latestOfMany('created_at');
    }

    public function mediaAssets(): HasMany
    {
        return $this->hasMany(MediaAsset::class);
    }

    public function getDisplayTitleAttribute(): string
    {
        return $this->resolveDisplayTitle();
    }

    public function getPublicDisplayTitleAttribute(): string
    {
        // Owner-approved: lyrics_public hides lyric bodies/excerpts, never the title fallback.
        return $this->display_title;
    }

    private function resolveDisplayTitle(): string
    {
        if (! empty($this->title)) {
            return $this->title;
        }
        if (! empty($this->lyrics_input)) {
            $firstLine = trim(strtok($this->lyrics_input, "\n"));
            if ($firstLine !== '') {
                return mb_substr($firstLine, 0, 50);
            }
        }

        return 'Untitled Clip';
    }

    public function feature()
    {
        return $this->hasOne(ClipFeature::class);
    }

    public function likes()
    {
        return $this->hasMany(ClipLike::class);
    }

    public function stat()
    {
        return $this->hasOne(ClipStat::class);
    }

    public function reels(): HasMany
    {
        return $this->hasMany(MediaAsset::class)->where('type', 'reel_video');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ClipReport::class, 'reported_clip_id');
    }

    public function scopePubliclyAvailable($query)
    {
        return $query->where('visibility', 'public')->where('status', 'ready')->where('moderation_status', 'active');
    }
}
