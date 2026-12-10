<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\ClipFeature;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class HomepageContent
{
    public const ENGLISH = 'en';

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
            ->when($scope !== self::ENGLISH, function (Builder $query) use ($scope): void {
                $query->whereIn('language', $scope === 'fa_af' ? ['fa_af', 'fa'] : [$scope]);
            });
    }

    public function songs(Builder $clips): Builder
    {
        return $clips->whereHas('mediaAssets', fn (Builder $asset) => $asset->where('type', 'song_audio')
            ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready'));
    }

    public function withReel(Builder $clips): Builder
    {
        return $clips->whereHas('mediaAssets', fn (Builder $asset) => $asset->where('type', 'reel_video')
            ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready'));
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
            if ($hero !== null && $hero !== ($before['hero'] ?? null) && ! $this->withReel(Clip::whereKey($hero))->exists()) {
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
        $eligible = $this->withPageDetails($this->songs($this->eligible($scope)));
        $choices = (clone $eligible)->whereKey(array_values(array_filter($selection['songs'])))->get()->keyBy('id');
        $slots = array_map(fn ($id) => $choices->get($id), $selection['songs']);
        $local = $this->inLanguage($this->publicSongs(clone $eligible), $scope);
        $needed = self::EXAMPLE_LIMIT - $choices->count();
        $suggestions = (clone $local)->whereNotIn('clips.id', $choices->modelKeys())->limit($needed)->get();

        $english = null;
        if ($suggestions->count() < $needed) {
            $used = [...$choices->modelKeys(), ...$suggestions->modelKeys()];
            if ($scope === self::ENGLISH) {
                $extra = $this->publicSongs(clone $eligible)->whereNotIn('clips.id', $used)
                    ->limit($needed - $suggestions->count())->get();
            } else {
                $english = $this->forPage(self::ENGLISH);
                $extra = $english['featured']->whereNotIn('id', $used)->take($needed - $suggestions->count());
            }
            $suggestions = new Collection([...$suggestions, ...$extra]);
        }

        $featured = new Collection;
        for ($position = 0; $position < self::EXAMPLE_LIMIT; $position++) {
            if ($clip = $slots[$position] ?? $suggestions->shift()) {
                $featured->push($clip);
            }
        }

        if ($selection['hero'] !== null) {
            $hero = (clone $eligible)->find($selection['hero']);
        } else {
            $hero = $featured->first($this->hasReel(...)) ?? $this->withReel(clone $local)->first();
            if (! $hero && $scope === self::ENGLISH) {
                $hero = $this->withReel($this->publicSongs(clone $eligible))->first();
            } elseif (! $hero) {
                $english ??= $this->forPage(self::ENGLISH);
                $hero = $english['featured']->first($this->hasReel(...));
                if (! $hero && $english['heroClip'] && $this->hasReel($english['heroClip'])) {
                    $hero = $english['heroClip'];
                }
            }
        }

        return ['heroClip' => $hero, 'featured' => $featured];
    }

    private function hasReel(Clip $clip): bool
    {
        return $clip->mediaAssets->contains('type', 'reel_video');
    }

    private function withPageDetails(Builder $clips): Builder
    {
        return $clips->with(['mediaAssets' => fn ($asset) => $asset
            ->whereIn('type', ['cover_image', 'reel_video', 'song_audio', 'bed_audio'])
            ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready'), 'stat']);
    }

    private function inLanguage(Builder $clips, string $scope): Builder
    {
        return $clips->whereIn('clips.language', $scope === 'fa_af' ? ['fa_af', 'fa'] : [$scope]);
    }

    private function publicSongs(Builder $clips): Builder
    {
        $published = app(AdminSongPublication::class)->published()->select('clips.id');

        return ClipFeature::orderForDiscover($clips->leftJoin('clip_features', 'clips.id', '=', 'clip_features.clip_id')
            ->select('clips.*')->where(fn (Builder $query) => $query->whereNotNull('clip_features.id')->orWhereIn('clips.id', $published))
            ->orderByRaw('CASE WHEN clip_features.id IS NULL THEN 1 ELSE 0 END'))
            ->latest('clips.created_at')->orderBy('clips.id');
    }

    public static function settingKeys(): array
    {
        return array_map(fn (string $scope) => 'homepage_featured_'.$scope, LanguageService::GENERATION);
    }

    public function hasPlacement(Clip $clip): bool
    {
        foreach (array_unique([self::ENGLISH, $clip->language === 'fa' ? 'fa_af' : $clip->language]) as $scope) {
            $selection = $this->selection($scope);
            $eligible = $this->eligible($scope)->whereKey($clip->id);
            if (($selection['hero'] === $clip->id && $this->withReel(clone $eligible)->exists())
                || (in_array($clip->id, $selection['songs'], true) && $this->songs($eligible)->exists())) {
                return true;
            }
        }

        return false;
    }

    public function addPlacementConditions(Builder $placements): void
    {
        $prefix = 'homepage_featured_';
        $settings = AdminSetting::query()->whereIn('key', self::settingKeys())->pluck('key');
        foreach ($settings as $key) {
            $scope = substr($key, strlen($prefix));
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
