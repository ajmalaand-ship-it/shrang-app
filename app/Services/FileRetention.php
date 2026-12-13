<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\Clip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class FileRetention
{
    public const SETTINGS = 'file_expiry';

    public const STATE = 'file_expiry_run_state';

    public const MINIMUM_SHOWCASE_GRACE_DAYS = 30;

    private const DEFAULTS = ['enabled' => false, 'keep_days' => 90, 'reminder_days' => 7, 'activated_at' => null];

    public function options(bool $lock = false): array
    {
        $query = AdminSetting::where('key', self::SETTINGS);
        $row = $lock ? $query->lockForUpdate()->first() : $query->first();

        return array_replace(self::DEFAULTS, json_decode($row?->value ?? '{}', true, flags: JSON_THROW_ON_ERROR));
    }

    public function save(array $options, string $actor): void
    {
        DB::transaction(function () use ($options, $actor): void {
            $row = AdminSetting::firstOrCreate(['key' => self::SETTINGS], [
                'value' => json_encode(self::DEFAULTS), 'cast' => 'json', 'group' => 'media',
                'label' => 'File expiry active', 'is_public' => false,
            ]);
            $row = AdminSetting::whereKey($row->id)->lockForUpdate()->firstOrFail();
            $existing = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $options['enabled'] = (bool) $options['enabled'];
            $options['activated_at'] = $existing['activated_at'] ?? ($options['enabled'] ? now()->toDateTimeString() : null);
            $row->update(['value' => json_encode($options, JSON_THROW_ON_ERROR), 'updated_by' => $actor]);
            if ($options['enabled'] && empty($existing['activated_at'])) {
                $this->syncExemptions($options);
            }
        });
    }

    public function featuredIds(): Collection
    {
        $selections = AdminSetting::whereIn('key', HomepageContent::settingKeys())->pluck('value')
            ->map(fn (string $value) => json_decode($value, true) ?: []);
        $heroIds = $selections->pluck('hero')->filter()->values();
        $songIds = $selections->flatMap(fn (array $selection) => $selection['songs'] ?? []);
        $hasAsset = fn ($assets, $type) => $assets->where('type', $type)->where('is_primary', true)->where('lifecycle_status', 'ready');

        return Clip::query()->publiclyAvailable()->withFeaturePermission()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true))
            ->where(fn ($query) => $query->whereHas('feature')
                ->orWhereIn('clips.id', app(AdminSongPublication::class)->published()->select('clips.id'))
                ->orWhere(fn ($hero) => $hero->whereIn('id', $heroIds)
                    ->whereHas('mediaAssets', fn ($assets) => $hasAsset($assets, 'reel_video')))
                ->orWhere(fn ($song) => $song->whereIn('id', $songIds)
                    ->whereHas('mediaAssets', fn ($assets) => $hasAsset($assets, 'song_audio'))))
            ->pluck('id');
    }

    public function syncExemptions(?array $options = null): Collection
    {
        return DB::transaction(function () use ($options): Collection {
            $options ??= $this->options(lock: true);
            if (! $options['activated_at']) {
                return collect();
            }

            $ids = $this->featuredIds();
            Clip::where('file_retention_exempt', true)->whereNotIn('id', $ids)->toBase()->update([
                'file_retention_exempt' => false, 'file_expiry_reminded_at' => null, 'file_retention_reset_at' => now(),
            ]);
            Clip::where('file_retention_exempt', false)->whereIn('id', $ids)->toBase()->update(['file_retention_exempt' => true]);

            return $ids;
        }, 3);
    }

    public function availableUntil(Clip $clip, array $options, Collection $featured): ?Carbon
    {
        if ($clip->filesUnavailable() || $featured->contains($clip->id)) {
            return null;
        }
        $created = $clip->created_at;
        $activation = $options['activated_at'] ? Carbon::parse($options['activated_at']) : now();
        $reset = $clip->file_retention_reset_at;
        // A recently removed feature receives a full grace period even before reconciliation.
        if ($clip->file_retention_exempt) {
            $reset = now();
        }
        $keepDays = (int) $options['keep_days'];
        $normalDate = $created->max($activation)->copy()->addDays($keepDays);

        if ($clip->file_expiry_reminded_at) {
            $normalDate = $normalDate->max($clip->file_expiry_reminded_at->copy()->addDays((int) $options['reminder_days']));
        }

        return $reset
            ? $normalDate->max($reset->copy()->addDays(max($keepDays, self::MINIMUM_SHOWCASE_GRACE_DAYS)))
            : $normalDate;
    }

    public function view(): array
    {
        $options = $this->options();

        return [$options, $options['enabled'] ? $this->featuredIds() : collect()];
    }

    public function state(): array
    {
        return json_decode(AdminSetting::where('key', self::STATE)->value('value') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }

    public function saveState(array $state): void
    {
        AdminSetting::updateOrCreate(['key' => self::STATE], [
            'value' => json_encode($state, JSON_THROW_ON_ERROR), 'cast' => 'json', 'group' => 'media',
            'label' => 'File expiry last run', 'is_public' => false,
        ]);
    }
}
