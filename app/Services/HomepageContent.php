<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class HomepageContent
{
    public const ENGLISH = 'en';

    public const EXAMPLE_LIMIT = 8;

    public function __construct(
        private readonly AdminSettingsService $settings,
        private readonly ShowcasePublication $publication,
    ) {}

    public function selection(string $scope): array
    {
        $selection = $this->settings->get($this->key($scope), []);

        // The one-time snapshot includes the formerly automatic slots. A later Save takes precedence.
        if (! isset($selection['ordered'])) {
            $selection = $this->settings->get('homepage_start_'.$scope) ?? $selection;
        }

        return ['hero' => $selection['hero'] ?? null, 'songs' => $selection['songs'] ?? []];
    }

    public function eligible(string $scope): Builder
    {
        return Clip::query()->publiclyAvailable()->withFeaturePermission()
            ->whereDoesntHave('feature', fn (Builder $query) => $query->where('is_blocked', true))
            ->when($scope !== self::ENGLISH, function (Builder $query) use ($scope): void {
                $query->whereIn('language', $scope === 'fa_af' ? ['fa_af', 'fa'] : [$scope]);
            });
    }

    // Creator consent is checked separately. Only Admin placements count as approval.
    public function approvedForAutomaticLists(Builder $clips): Builder
    {
        $ids = AdminSetting::whereIn('key', self::settingKeys())->pluck('value')
            ->flatMap(function (string $value) {
                $selection = json_decode($value, true) ?: [];

                return array_filter([$selection['hero'] ?? null, ...($selection['songs'] ?? [])]);
            });

        return $clips->where(fn (Builder $query) => $query
            ->whereHas('user', fn ($owner) => $owner->whereIn('role', User::SHOWCASE_TEAM_ROLES))
            ->orWhereHas('feature')->orWhereIn('clips.id', $ids));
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

    public function save(string $scope, ?string $hero, array $songs, string $actor): void
    {
        $key = $this->key($scope);
        $ids = array_values(array_unique(array_filter([$hero, ...$songs])));
        $this->publication->place(function () use ($key, $scope, $hero, $songs, $actor, $ids): void {
            $owners = Clip::whereKey($ids)->distinct()->orderBy('user_id')->pluck('user_id');
            foreach ($owners as $owner) {
                AccountWriteGuard::lock($owner);
            }

            AdminSetting::firstOrCreate(['key' => $key], [
                'value' => '{}', 'cast' => 'json', 'group' => 'discover', 'label' => 'Homepage featured content',
            ]);
            $row = AdminSetting::where('key', $key)->lockForUpdate()->firstOrFail();
            $before = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $after = ['ordered' => true, 'hero' => $hero, 'songs' => $songs];
            $clips = $this->songs($this->eligible($scope))
                ->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($clips->count() !== count($ids)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['songs' => __('showcase.unavailable')]);
            }
            if ($hero !== null && $hero !== ($before['hero'] ?? null) && ! $this->withReel(Clip::whereKey($hero))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['hero' => __('ui.home.invalid_hero')]);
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
        $ids = array_values(array_filter($selection['songs']));
        $choices = (clone $eligible)->whereKey($ids)->get()->keyBy('id');
        $featured = new Collection(array_values(array_filter(array_map($choices->get(...), $ids))));
        $latest = fn () => $this->approvedForAutomaticLists(clone $eligible)->latest('clips.created_at')->orderBy('clips.id');
        if ($featured->isEmpty()) {
            $featured = $latest()->limit(self::EXAMPLE_LIMIT)->get();
        }

        $hero = $selection['hero'] ? (clone $eligible)->find($selection['hero']) : null;
        if (! $hero && ($scope !== self::ENGLISH || $selection['hero'] === null)) {
            $hero = $featured->first($this->hasReel(...)) ?? $this->withReel($latest())->first();
            $hero ??= $scope === self::ENGLISH ? null : $featured->first();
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

    private function key(string $scope): string
    {
        return 'homepage_featured_'.$scope;
    }
}
