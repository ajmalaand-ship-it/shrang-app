<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class DiscoverService
{
    public function getFeatured(array $filters = [], ?string $fixedLanguage = null): LengthAwarePaginator
    {
        $sort = ($filters['sort'] ?? null) ?: 'featured';
        $ids = $fixedLanguage === null && ($filters['type'] ?? '') === 'bed'
            ? $this->catalog(true)->pluck('clips.id')
            : app(PublicSongIndex::class)->sitemap()->modelKeys();
        $query = Clip::publiclyAvailable()->whereKey($ids)
            ->leftJoin('clip_features', 'clips.id', '=', 'clip_features.clip_id')
            ->leftJoin('clip_stats', 'clips.id', '=', 'clip_stats.clip_id')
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
        if ($fixedLanguage !== null) {
            $query->whereIn('clips.language', $fixedLanguage === 'fa_af' ? ['fa_af', 'fa'] : [$fixedLanguage]);
        }
        if ($fixedLanguage === null && ! empty($filters['language'])) {
            if ($filters['language'] === 'fa_af') {
                $query->whereIn('clips.language', ['fa_af', 'fa']);
            } else {
                $query->where('clips.language', $filters['language']);
            }
        }
        match ($sort) {
            'liked' => $query->orderByDesc('clip_stats.like_count'),
            'played' => $query->orderByDesc('clip_stats.play_count'),
            'downloaded' => $query->orderByDesc('clip_stats.download_count'),
            default => $query->latest('clips.created_at'),
        };

        return $query->with(['mediaAssets' => fn ($assets) => $assets
            ->whereIn('type', ['cover_image', 'song_audio', 'bed_audio', 'reel_video'])
            ->where('is_primary', true)->where('lifecycle_status', 'ready')])
            ->orderBy('clips.id')->paginate(24);
    }

    private function catalog(bool $background = false): Builder
    {
        $query = Clip::query()->publiclyAvailable()->internalOwner()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true));
        if ($background) {
            // The background music filter retains its original placement requirement.
            $query->whereHas('feature');
        }
        foreach (['cover_image', $background ? 'bed_audio' : 'song_audio'] as $type) {
            $query->whereHas('mediaAssets', fn (Builder $asset) => $asset->where('type', $type)
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready'));
        }

        return $query;
    }

    public function canPlay(Clip $clip): bool
    {
        return $this->isInShowcase($clip) || Clip::publiclyAvailable()->whereKey($clip->id)
            ->where('ai_metadata->owner_public', true)->exists();
    }

    public function isInShowcase(Clip $clip): bool
    {
        if ($this->hasExistingPlacement($clip)) {
            return true;
        }

        $team = Clip::query()->whereKey($clip->id)->where('visibility', 'public')->showcaseSongs()
            ->whereHas('user', fn ($owner) => $owner->whereIn('role', User::SHOWCASE_TEAM_ROLES));
        if (! $team->exists()) {
            return false;
        }
        if ($this->catalog()->whereKey($clip->id)->exists()) {
            return true;
        }

        // An automatic homepage can also display an audio example without a cover.
        $page = app(HomepageContent::class)->forPage($clip->language === 'fa' ? 'fa_af' : $clip->language);

        return $page['featured']->contains('id', $clip->id) || $page['heroClip']?->id === $clip->id;
    }

    // Studio's placement and retention notices are independent of automatic discovery.
    public function hasExistingPlacement(Clip $clip): bool
    {
        $eligible = Clip::query()->whereKey($clip->id)->publiclyAvailable()->internalOwner()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true));
        if ((clone $eligible)->whereHas('feature')->exists()) {
            return true;
        }
        if (! $eligible->exists()) {
            return false;
        }

        if (app(AdminSongPublication::class)->published()->whereKey($clip->id)->exists()
            || app(HomepageContent::class)->hasPlacement($clip)) {
            return true;
        }

        $language = $clip->language === 'fa' ? 'fa_af' : $clip->language;
        $locale = array_search($language, array_map(fn ($profile) => $profile['song_default'], config('interface.locales')), true);

        return $locale && $locale !== 'en' && app(LanguageService::class)->resolveInterface($locale) === $locale
            && $this->localSongs($eligible, $language)->exists();
    }

    private function localSongs(Builder $clips, string $language): Builder
    {
        return $clips->whereIn('clips.language', $language === 'fa_af' ? ['fa_af', 'fa'] : [$language])
            ->whereHas('mediaAssets', fn (Builder $asset) => $asset->where('type', 'song_audio')
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready'));
    }

    public function showcasePlacements(): \Illuminate\Database\Eloquent\Builder
    {
        return ClipFeature::orderForDiscover(ClipFeature::query()->where('is_blocked', false)
            ->whereHas('clip', fn ($clip) => $clip->showcaseSongs()->where('clips.visibility', 'public')));
    }
}
