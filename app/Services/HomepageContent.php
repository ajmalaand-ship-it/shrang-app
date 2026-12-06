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
        private readonly LegalSettings $legal,
    ) {}

    public function selection(string $scope): array
    {
        $selection = $this->settings->get($this->key($scope), []);

        return ['hero' => $selection['hero'] ?? null, 'songs' => $selection['songs'] ?? []];
    }

    public function eligible(string $scope): Builder
    {
        return Clip::query()->publiclyAvailable()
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

    public function save(string $scope, ?string $hero, array $songs, string $actor): void
    {
        $key = $this->key($scope);
        DB::transaction(function () use ($key, $scope, $hero, $songs, $actor): void {
            AdminSetting::firstOrCreate(['key' => $key], [
                'value' => '{}', 'cast' => 'json', 'group' => 'discover', 'label' => 'Homepage featured content',
            ]);
            $row = AdminSetting::where('key', $key)->lockForUpdate()->firstOrFail();
            $before = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $after = ['hero' => $hero, 'songs' => $songs];
            if ($before === $after) {
                return;
            }
            $newClips = array_diff($songs, $before['songs'] ?? []);
            if ($hero !== null && $hero !== ($before['hero'] ?? null)) {
                $newClips[] = $hero;
            }
            $newClips = array_values(array_unique($newClips));
            $clips = Clip::whereKey($newClips)->publiclyAvailable()->orderBy('id')->lockForUpdate()->get();
            if ($clips->count() !== count($newClips)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['songs' => 'Only public ready clips can be featured.']);
            }
            if ($this->legal->enabled() && $clips->contains(fn (Clip $clip) => ! $this->legal->canFeature($clip))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['songs' => __('legal.no_permission')]);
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
        }, 3);
    }

    public function forPage(string $scope): array
    {
        $selection = $this->selection($scope);
        $eligible = $this->eligible($scope)->with(['mediaAssets' => fn ($asset) => $asset
            ->whereIn('type', ['cover_image', 'reel_video', 'song_audio', 'bed_audio'])
            ->where('is_primary', true)->where('lifecycle_status', 'ready')])->with('stat');
        $curated = (clone $eligible)->join('clip_features', 'clips.id', '=', 'clip_features.clip_id')
            ->select('clips.*')->orderByDesc('clip_features.is_pinned')->orderByDesc('clip_features.featured_at');
        $hero = $selection['hero'] === null ? null : $this->withReel(clone $eligible)->find($selection['hero']);
        $hero ??= (clone $curated)->first();

        if ($selection['hero'] === null && $selection['songs'] === []) {
            return ['heroClip' => $hero, 'featured' => $curated->limit(self::EXAMPLE_LIMIT)->get()];
        }

        $choices = $this->songs(clone $eligible)->whereKey($selection['songs'])->get()->keyBy('id');
        $examples = new Collection;
        foreach ($selection['songs'] as $id) {
            if ($choices->has($id)) {
                $examples->push($choices[$id]);
            }
        }

        if ($examples->count() < self::EXAMPLE_LIMIT) {
            $remaining = (clone $curated)->whereNotIn('clips.id', $examples->modelKeys());
            // Try another language first when filling open World slots from existing Discover reels.
            $reels = $this->withReel(clone $remaining)->limit(48)->get();
            if ($scope === self::WORLD) {
                $distinct = $examples->concat($reels)->unique(fn (Clip $clip) => $clip->language === 'fa' ? 'fa_af' : $clip->language);
                $reels = $distinct->concat($reels)->unique('id')->whereNotIn('id', $examples->modelKeys());
            }
            $examples = $examples->concat($reels)->take(self::EXAMPLE_LIMIT);
            if ($examples->count() < self::EXAMPLE_LIMIT) {
                $examples = $examples->concat($remaining->whereNotIn('clips.id', $examples->modelKeys())
                    ->limit(self::EXAMPLE_LIMIT - $examples->count())->get());
            }
        }

        return ['heroClip' => $hero, 'featured' => $examples];
    }

    private function key(string $scope): string
    {
        return 'homepage_featured_'.$scope;
    }
}
