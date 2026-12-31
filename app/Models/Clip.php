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

    protected $hidden = ['share_token', 'file_expiry_manifest'];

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
        'file_retention_reset_at' => 'datetime',
        'file_expiry_started_at' => 'datetime',
        'files_expired_at' => 'datetime',
        'file_expiry_manifest' => 'array',
        'allow_download' => 'boolean',
        'moderated_at' => 'datetime',
    ];

    public function isNarration(): bool
    {
        return isset($this->ai_metadata['narration']);
    }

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
        // Older instrumental drafts had neither a title nor words. Resolve only in the owner's private view.
        if (!$this->title && !$this->lyrics_input && isset($this->ai_metadata['version_source'])
            && auth()->user()?->isAdmin() && auth()->id()===$this->user_id && request()->routeIs('studio.*','dashboard','interface.*.studio.*')) {
            $parent=self::whereUserId($this->user_id)->where('moderation_status','active')->find($this->ai_metadata['version_source']);
            if ($parent && !$parent->filesUnavailable()) return $parent->resolveDisplayTitle();
        }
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
            $firstLine = trim(preg_split('/\R/u', $this->lyrics_input, 2, PREG_SPLIT_NO_EMPTY)[0] ?? '');
            if ($firstLine !== '') {
                return mb_substr($firstLine, 0, 50);
            }
        }

        return __('ui.media_display.untitled_clip');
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

    protected static function booted(): void
    {
        // Legacy comparisons remain on their original private disk. Exclude them
        // from normal listings, route binding, media relationships and retention.
        static::addGlobalScope('outside_music_lab', static function ($query) {
            $query->whereNotIn($query->qualifyColumn('id'), MusicLabSong::query()
                ->select('legacy_clip_id')->whereNotNull('legacy_clip_id'));
        });
        static::updating(function (Clip $clip): void {
            if ($clip->isDirty('visibility') && $clip->visibility === 'private') {
                $clip->file_retention_reset_at = now();
            }
        });
        static::deleted(fn (Clip $clip) => \App\Services\CardCover::forgetClip($clip));
        static::updated(function (Clip $clip): void {
            if ($clip->wasChanged(['visibility', 'moderation_status', 'file_expiry_started_at', 'files_expired_at', 'status'])) {
                \App\Services\CardCover::forgetClip($clip);
            }
        });
    }

    public function reelPreventsAudioRemake(): bool
    {
        return $this->mediaAssets()->where('type', 'reel_video')->where('is_primary', true)
            ->where('lifecycle_status', 'ready')->where('is_temp', false)->exists()
            || $this->generationJobs()->where('job_class', \App\Jobs\GenerateReelJob::class)
                ->whereIn('status', ['pending', 'running'])->exists();
    }

    public function filesUnavailable(): bool
    {
        return $this->file_expiry_started_at !== null || $this->files_expired_at !== null;
    }

    public function scopeInternalOwner(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereIn('clips.user_id', \App\Services\ReportAccounts::internalIds())
            ->whereHas('user', fn ($owner) => $owner->where('is_active', true));
    }

    public function scopeShowcaseSongs(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->readyForShowcase()->internalOwner()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true))
            ->whereHas('mediaAssets', fn ($asset) => $asset->where('type', 'song_audio')
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready'));
    }

    public function publicPlayerLink(): ?string
    {
        if ($this->visibility !== 'public' || ! $this->slug
            || ! self::publiclyAvailable()->whereKey($this)->exists()
            || ! app(\App\Services\DiscoverService::class)->canPlay($this)) {
            return null;
        }

        return \App\Services\InterfaceLinks::route('player.show', $this->slug);
    }

    public function scopePubliclyAvailable($query)
    {
        return $query->where('visibility', 'public')->readyForShowcase()
            ->where(fn ($owners) => $owners->internalOwner()->orWhere(fn ($songs) => $songs
                ->where('ai_metadata->owner_public', true)->where('lyrics_public', true)
                ->whereHas('user', fn ($owner) => $owner->where('is_active', true))
                ->whereHas('generationJobs', fn ($job) => $job->where('job_class', \App\Jobs\GenerateSongJob::class)
                    ->whereColumn('generation_jobs.user_id', 'clips.user_id')->where('status', 'done'))));
    }

    public function scopeReadyForShowcase($query)
    {
        return $query->where('status', 'ready')->where('moderation_status', 'active')
            ->whereNull('file_expiry_started_at')->whereNull('files_expired_at');
    }
}
