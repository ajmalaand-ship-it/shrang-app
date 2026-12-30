<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Services\AI\LyriaModeResolver;
use Illuminate\Support\Facades\DB;

final class PricingService
{
    public const DEFAULTS = ['credit_cost_song_30' => 6, 'credit_cost_song_60' => 8, 'credit_cost_song_180' => 10, 'credit_cost_song_240' => 12, 'credit_cost_song_300' => 15, 'credit_cost_bed' => 6, 'credit_cost_cover_new' => 3, 'credit_cost_reel' => 0, 'reel_daily_limit' => 10, 'free_tier_bonus' => 10];

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function context(bool $includeFiveMinutes = false): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (in_array($key, ['credit_cost_song_240','credit_cost_song_300'], true) && ! $includeFiveMinutes) {
                continue;
            }
            $values[$key] = (int) $this->settings->get($key, $default);
        }

        return $values;
    }

    public function legacySongPrices(): array
    {
        $prices = [];
        foreach (LanguageService::SUPPORTED as $language) {
            $seconds = LyriaModeResolver::song($this->settings->get('lyria_song_mode'), $language, null)['duration_seconds'];
            $prices[$language] = $this->settings->songCreditCost($seconds);
        }

        return $prices;
    }

    public function packageSongs(int $credits): ?int
    {
        $cost = $this->settings->songCreditCost(180);

        return $cost > 0 ? intdiv($credits, $cost) : null;
    }

    public function save(string $key, int $value, ?string $actorId = null, string $actorType = 'admin'): void
    {
        if (! array_key_exists($key, self::DEFAULTS) || $value < 0 || $value > 1000000) {
            throw new \InvalidArgumentException('Invalid pricing value');
        }
        DB::transaction(function () use ($key, $value, $actorId, $actorType) {
            // Serialize financial edits with the same settings row; missing keys are seeded before publication.
            $row = AdminSetting::firstOrCreate(['key' => $key], ['value' => (string) self::DEFAULTS[$key], 'cast' => 'int', 'group' => 'pricing', 'label' => $key === 'credit_cost_song_240' ? __('changes.four') : __('ui.pricing_labels.'.$key), 'is_public' => false]);
            $row = AdminSetting::whereKey($row->id)->lockForUpdate()->firstOrFail();
            $before = [$key => (int) $row->value];
            $this->settings->set($key, $value, $actorId);
            $row->update(['group' => 'pricing', 'cast' => 'int', 'label' => $key === 'credit_cost_song_240' ? __('changes.four') : __('ui.pricing_labels.'.$key), 'updated_by' => $actorId, 'updated_at' => now()]);
            AuditLog::create(['actor_id' => $actorId, 'actor_type' => $actorType, 'action' => 'pricing.setting.updated', 'target_type' => 'pricing', 'before' => $before, 'after' => [$key => $value], 'created_at' => now()]);
            DB::afterCommit(fn () => $this->settings->flush($key));
        });
    }
}
