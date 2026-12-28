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

    public const WORLD = 'english_languages';

    public const ORDER = ['ps', 'en', 'es', 'ar', 'pt', 'fa_ir', 'fa_af', 'ur', 'hi', 'fr', 'de', 'ja', 'ko'];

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
        return $this->allLanguages()->whereIn('language', $scope === 'fa_af' ? ['fa_af', 'fa'] : [$scope]);
    }

    public function allLanguages(): Builder
    {
        return Clip::query()->publiclyAvailable()->internalOwner()
            ->whereDoesntHave('feature', fn (Builder $query) => $query->where('is_blocked', true));
    }

    // The internal catalog includes team songs and explicitly placed test-account songs.
    public function approvedForAutomaticLists(Builder $clips): Builder
    {
        $ids = AdminSetting::whereIn('key', self::settingKeys())->pluck('value')
            ->flatMap(function (string $value) {
                $selection = json_decode($value, true) ?: [];

                return array_filter([$selection['hero'] ?? null, ...($selection['songs'] ?? [])]);
            });

        return $this->approved($clips, $ids->all());
    }

    private function approved(Builder $clips, array $ids): Builder
    {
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

    private function worldCatalog(?array $ids = null): Collection
    {
        $query = $this->approvedForAutomaticLists($this->songs($this->allLanguages()));
        if ($ids !== null) {
            $query->whereKey($ids);
        }

        return $this->withPageDetails($query)->latest()->orderBy('id')->get()
            ->filter(function (Clip $clip) {
                $title = trim($clip->public_display_title);
                $audio = $clip->mediaAssets->firstWhere('type', 'song_audio');

                return $clip->mediaAssets->firstWhere('type', 'cover_image')
                    && $audio?->duration_seconds >= 60
                    && ($clip->title || ($clip->lyrics_public && mb_strlen($title) < 50))
                    && preg_match('/[\pL\pN]/u', $title)
                    && ! preg_match('/^\[|…|\.\.\.|[-–—,،:]$/u', $title);
            });
    }

    private function songCode(Clip $clip): string
    {
        return $clip->language === 'fa' ? 'fa_af' : $clip->language;
    }

    public function worldEditor(): array
    {
        $saved = $this->settings->get($this->key(self::WORLD));
        $groups = $this->worldCatalog()->groupBy($this->songCode(...));
        $rows = [];
        foreach (self::ORDER as $code) {
            $choices = $groups->get($code, collect())->keyBy('id');
            $pick = $saved === null
                ? ($choices->first(fn ($song) => filled($song->title) && mb_strlen($song->title) <= 35) ?? $choices->first())
                : $choices->get($saved['songs'][$code] ?? '');
            $rows[$code] = compact('choices', 'pick');
        }

        return $rows;
    }

    private function worldSongs(array $songs): Collection
    {
        $choices = $this->worldCatalog(array_values(array_filter($songs)))->keyBy('id');
        $selected = new Collection;
        foreach (self::ORDER as $code) {
            $clip = $choices->get($songs[$code] ?? '');
            if ($clip && $this->songCode($clip) === $code) {
                $selected->push($clip);
            }
        }

        return $selected;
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
            $clips = $scope === self::WORLD
                ? $this->worldSongs($songs)
                : $this->songs($this->eligible($scope))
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
            });
        });
    }

    public function removePicks(Clip $clip, User $actor): void
    {
        $keys = array_merge([$this->key(self::WORLD)], self::settingKeys(), array_map(fn ($code) => 'homepage_start_'.$code, LanguageService::GENERATION));
        foreach (AdminSetting::whereIn('key', $keys)->orderBy('key')->lockForUpdate()->get() as $row) {
            $selection = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $changed = false;
            if (($selection['hero'] ?? null) === $clip->id) {
                $selection['hero'] = null;
                $changed = true;
            }
            foreach ($selection['songs'] ?? [] as $slot => $id) {
                if ($id === $clip->id) {
                    $selection['songs'][$slot] = null;
                    $changed = true;
                }
            }
            if ($changed) {
                $row->update(['value' => json_encode($selection, JSON_THROW_ON_ERROR), 'updated_by' => $actor->id]);
                DB::afterCommit(fn () => $this->settings->flush($row->key));
            }
        }
    }

    public function homepage(string $scope): array
    {
        if ($scope === self::ENGLISH && ($world = $this->settings->get($this->key(self::WORLD))) !== null) {
            $names = array_column(config('interface.locales'), 'name', 'song_default');

            return ['heroClip' => null, 'featured' => $this->worldSongs($world['songs']),
                'multilingual' => true, 'languageNames' => $names + ['fa' => $names['fa_af']]];
        }

        return $this->forPage($scope);
    }

    // Language-specific Showcase also determines duplicate canonicals and reel refreshes.
    public function forPage(string $scope): array
    {
        $selection = $this->selection($scope);
        $eligible = $this->songs($this->eligible($scope));
        $saved = array_filter([...$selection['songs'], $selection['hero']]);
        // A placement on a different homepage cannot grant automatic approval here.
        $catalog = new HomepageSongs($this->approved(clone $eligible, $saved));
        $picks = $catalog->resolve($selection['songs']);
        $ordered = array_values(array_unique([...$picks, ...$catalog->ids()]));
        $ids = array_slice($ordered, 0, self::EXAMPLE_LIMIT);
        $details = $this->withPageDetails($eligible);
        $choices = (clone $details)->whereKey($ids)->get()->keyBy('id');
        $featured = new Collection(array_values(array_filter(array_map($choices->get(...), $ids))));

        // Never repeat a card in the hero. Use the existing text hero for small catalogs.
        $remaining = array_slice($ordered, self::EXAMPLE_LIMIT);
        $hero = null;
        if ($remaining) {
            $savedHero = $catalog->resolve([$selection['hero']])[0] ?? null;
            $extras = $details->whereKey($remaining)->latest('created_at')->orderBy('id');
            if (in_array($savedHero, $remaining, true)) {
                $hero = (clone $extras)->find($savedHero);
            }
            $hero ??= $this->withReel(clone $extras)->first();
            if (! $hero && $scope !== self::ENGLISH) {
                $hero = $extras->first();
            }
        }

        return ['heroClip' => $hero, 'featured' => $featured];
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
        $world = $this->settings->get($this->key(self::WORLD));
        if (($world['songs'][$this->songCode($clip)] ?? null) === $clip->id && $this->worldCatalog([$clip->id])->isNotEmpty()) {
            return true;
        }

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
