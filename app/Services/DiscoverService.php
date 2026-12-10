<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\ClipFeature;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class DiscoverService
{
    public function getFeatured(array $filters = [], ?string $languagePriority = null): LengthAwarePaginator
    {
        $sort = ($filters['sort'] ?? null) ?: 'featured';
        $featuredOnly = $sort === 'featured' && empty($filters['search'])
            && empty($filters['language']) && empty($filters['type']);
        $placed = $this->showcasePlacements()->reorder()->select('clip_features.clip_id');
        $query = Clip::query()
            ->leftJoin('clip_features', 'clips.id', '=', 'clip_features.clip_id')
            ->leftJoin('clip_stats', 'clips.id', '=', 'clip_stats.clip_id')
            ->where('clips.visibility', 'public')->where('clips.status', 'ready')
            ->whereNull('clips.file_expiry_started_at')->whereNull('clips.files_expired_at')
            ->where('clips.moderation_status', 'active')->withFeaturePermission()
            ->where(fn (Builder $query) => $query->whereNull('clip_features.id')->orWhere('clip_features.is_blocked', false))
            ->where(function (Builder $query) use ($placed, $featuredOnly): void {
                $query->whereIn('clips.id', $placed);
                if (! $featuredOnly) {
                    $query->orWhereIn('clips.id', app(AdminSongPublication::class)->published()->select('clips.id'));
                    app(HomepageContent::class)->addPlacementConditions($query);
                }
            })
            ->select(
                'clips.*',
                'clip_features.is_pinned',
                'clip_features.sort_order',
                'clip_features.featured_at',
                'clip_stats.play_count',
                'clip_stats.download_count',
                'clip_stats.like_count'
            );
        if (! empty($filters['search'])) {
            app(ShowcaseSearch::class)->match($query->getQuery(), $filters['search'], [
                'clips.title', '(CASE WHEN clips.lyrics_public = true THEN clips.lyrics_input END)',
            ]);
        }
        if ($featuredOnly && $languagePriority !== null) {
            $languageCodes = $languagePriority === 'fa_af' ? ['fa_af', 'fa'] : [$languagePriority];
            $placeholders = implode(', ', array_fill(0, count($languageCodes), '?'));
            $query->orderByRaw("CASE WHEN clips.language IN ($placeholders) THEN 0 ELSE 1 END", $languageCodes);
        }
        if (! empty($filters['language'])) {
            if ($filters['language'] === 'fa_af') {
                $query->whereIn('clips.language', ['fa_af', 'fa']);
            } else {
                $query->where('clips.language', $filters['language']);
            }
        }
        if (! empty($filters['type'])) {
            if ($filters['type'] === 'song') {
                $query->whereHas('mediaAssets', fn ($q) => $q->where('type', 'song_audio')->where('is_primary', true)->where('lifecycle_status', 'ready'));
            } elseif ($filters['type'] === 'bed') {
                $query->whereHas('mediaAssets', fn ($q) => $q->where('type', 'bed_audio')->where('is_primary', true)->where('lifecycle_status', 'ready'));
            }
        }
        match ($sort) {
            'liked' => $query->orderByDesc('clip_stats.like_count'),
            'played' => $query->orderByDesc('clip_stats.play_count'),
            'downloaded' => $query->orderByDesc('clip_stats.download_count'),
            'latest' => $query->latest('clips.created_at'),
            default => ClipFeature::orderForDiscover($query),
        };

        return $query->orderBy('clips.id')->paginate(24);
    }

    public function isInShowcase(Clip $clip): bool
    {
        $eligible = Clip::query()->whereKey($clip->id)->publiclyAvailable()->withFeaturePermission()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true));
        if ((clone $eligible)->whereHas('feature')->exists()) {
            return true;
        }
        if (! $eligible->exists()) {
            return false;
        }

        return app(AdminSongPublication::class)->published()->whereKey($clip->id)->exists()
            || app(HomepageContent::class)->hasPlacement($clip);
    }

    public function showcasePlacements(): \Illuminate\Database\Eloquent\Builder
    {
        return ClipFeature::orderForDiscover(ClipFeature::query()->where('is_blocked', false)
            ->whereHas('clip', fn ($clip) => $clip->showcaseSongs()->where('clips.visibility', 'public')));
    }
}
