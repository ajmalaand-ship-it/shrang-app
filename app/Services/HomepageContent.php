<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Models\Clip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class HomepageContent
{
    public const WORLD = 'world';

    public const EXAMPLE_LIMIT = 4;

    public function __construct(
        private readonly AdminSettingsService $settings,
        private readonly ShowcasePublication $publication,
    ) {}

    public function selection(string $scope): array
    {
        $selection = $this->settings->get($this->key($scope), []);

        return ['hero' => $selection['hero'] ?? null, 'songs' => $selection['songs'] ?? []];
    }

    public function eligible(string $scope, bool $includePrivate = false): Builder
    {
        return Clip::query()->readyForShowcase()->withFeaturePermission()
            ->when(! $includePrivate, fn (Builder $query) => $query->where('clips.visibility', 'public'))
            ->whereDoesntHave('feature', fn (Builder $query) => $query->where('is_blocked', true))
            ->when($scope !== self::WORLD, function (Builder $query) use ($scope): void {
                $query->whereIn('language', $scope === 'fa_af' ? ['fa_af', 'fa'] : [$scope]);
            });
    }

    public function songs(Builder $clips): Builder
    {
        return $clips->whereHas('mediaAssets', fn (Builder $asset) => $asset->where('type', 'song_audio')
            ->where('is_primary', true)->where('lifecycle_status', 'ready'));
    }

    public function withReel(Builder $clips): Builder
    {
        return $clips->whereHas('mediaAssets', fn (Builder $asset) => $asset->where('type', 'reel_video')
            ->where('is_primary', true)->where('lifecycle_status', 'ready'));
    }

    public function save(string $scope, ?string $hero, array $songs, string $actor, ?array $publishIds = null): void
    {
        $key = $this->key($scope);
        $ids = array_values(array_unique(array_filter([$hero, ...$songs])));
        $this->publication->place(function ($publish) use ($key, $scope, $hero, $songs, $actor, $ids, $publishIds): void {
            $owners = Clip::whereKey($ids)->distinct()->orderBy('user_id')->pluck('user_id');
            foreach ($owners as $owner) {
                AccountWriteGuard::lock($owner);
            }

            AdminSetting::firstOrCreate(['key' => $key], [
                'value' => '{}', 'cast' => 'json', 'group' => 'discover', 'label' => 'Homepage featured content',
            ]);
            $row = AdminSetting::where('key', $key)->lockForUpdate()->firstOrFail();
            $before = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $after = ['hero' => $hero, 'songs' => $songs];
            $clips = $this->songs($this->eligible($scope, includePrivate: true))
                ->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($clips->count() !== count($ids)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['songs' => __('showcase.unavailable')]);
            }
            if ($hero !== null && ! $this->withReel(Clip::whereKey($hero))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['hero' => __('ui.home.invalid_hero')]);
            }
            if ($publishIds !== null && $clips->contains(fn (Clip $clip) =>
                $clip->visibility === 'private' && ! in_array($clip->id, $publishIds, true))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['songs' => __('showcase.unavailable')]);
            }
            foreach ($clips as $clip) {
                $publish($clip);
            }

            if ($before === $after) {
                return;
            }

            $row->update(['value' => json_encode($after, JSON_THROW_ON_ERROR), 'updated_by' => $actor]);
            AuditLog::create([
                'actor_id' => $actor, 'actor_type' => 'admin', 'action' => 'homepage.featured.updated',
                'target_type' => 'homepage', 'before' => ['scope' => $scope, ...$before],
                'after' => ['scope' => $scope, ...$after], 'created_at' => now(),
            ]);
            DB::afterCommit(function () use ($key): void {
                $this->settings->flush($key);
                app(FileRetention::class)->syncExemptions();
            });
        });
    }

    public function forPage(string $scope): array
    {
        $selection = $this->selection($scope);
        $eligible = $this->eligible($scope)->with(['mediaAssets' => fn ($asset) => $asset
            ->whereIn('type', ['cover_image', 'reel_video', 'song_audio', 'bed_audio'])
            ->where('is_primary', true)->where('lifecycle_status', 'ready')])->with('stat');
        $curated = $this->songs(clone $eligible)->join('clip_features', 'clips.id', '=', 'clip_features.clip_id')
            ->select('clips.*')->orderByDesc('clip_features.is_pinned')->orderByDesc('clip_features.featured_at');
        $hero = $selection['hero'] === null ? null : $this->withReel(clone $eligible)->find($selection['hero']);
        $hero ??= (clone $curated)->first();

        if ($selection['hero'] === null && $selection['songs'] === []) {
            return ['heroClip' => $hero, 'featured' => $curated->limit(self::EXAMPLE_LIMIT)->get()];
        }

        $choices = $this->songs(clone $eligible)->whereKey(array_values(array_filter($selection['songs'])))->get()->keyBy('id');
        $examples = new Collection;
        foreach ($selection['songs'] as $position => $id) {
            if ($choices->has($id)) {
                $examples->put($position, $choices[$id]);
            }
        }

        $fallback = new Collection;
        if ($examples->count() < self::EXAMPLE_LIMIT) {
            $remaining = (clone $curated)->whereNotIn('clips.id', $examples->modelKeys());
            // Try another language first when filling open World slots from existing Discover reels.
            $reels = $this->withReel(clone $remaining)->limit(48)->get();
            if ($scope === self::WORLD) {
                $distinct = $examples->concat($reels)->unique(fn (Clip $clip) => $clip->language === 'fa' ? 'fa_af' : $clip->language);
                $reels = $distinct->concat($reels)->unique('id')->whereNotIn('id', $examples->modelKeys());
            }
            $gap = self::EXAMPLE_LIMIT - $examples->count();
            $fallback = $reels->take($gap)->values();
            if ($fallback->count() < $gap) {
                $fallback = $fallback->concat($remaining->whereNotIn('clips.id', $fallback->modelKeys())
                    ->limit($gap - $fallback->count())->get());
            }
        }

        $featured = new Collection;
        for ($position = 0; $position < self::EXAMPLE_LIMIT; $position++) {
            $clip = $examples->get($position) ?? $fallback->shift();
            if ($clip !== null) {
                $featured->push($clip);
            }
        }

        return ['heroClip' => $hero, 'featured' => $featured];
    }

    public function hasPlacement(Clip $clip): bool
    {
        foreach (array_unique([self::WORLD, $clip->language === 'fa' ? 'fa_af' : $clip->language]) as $scope) {
            $selection = $this->selection($scope);
            $eligible = $this->eligible($scope)->whereKey($clip->id);
            if (($selection['hero'] === $clip->id && $this->withReel(clone $eligible)->exists())
                || (in_array($clip->id, $selection['songs'], true) && $this->songs($eligible)->exists())) {
                return true;
            }
        }

        return false;
    }

    public function addSitemapPlacements(Builder $placements): void
    {
        $prefix = 'homepage_featured_';
        $settings = \App\Models\AdminSetting::query()->where('key', 'like', $prefix.'%')->pluck('key');
        foreach ($settings as $key) {
            $scope = substr($key, strlen($prefix));
            if (! in_array($scope, [self::WORLD, ...LanguageService::GENERATION], true)) {
                continue;
            }
            $selection = $this->selection($scope);
            $eligible = $this->eligible($scope)->select('clips.id');
            if ($selection['hero']) {
                $placements->orWhereIn('clips.id', $this->withReel(clone $eligible)->whereKey($selection['hero']));
            }
            if ($songs = array_values(array_filter($selection['songs']))) {
                $placements->orWhereIn('clips.id', $this->songs($eligible)->whereKey($songs));
            }
        }
    }

    private function key(string $scope): string
    {
        return 'homepage_featured_'.$scope;
    }
}
