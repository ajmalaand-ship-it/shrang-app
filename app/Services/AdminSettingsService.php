<?php
namespace App\Services;
use App\Models\AdminSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
class AdminSettingsService
{
    private const CACHE_TTL = 300;
    public const SONG_LENGTH_COSTS = [30 => 17, 60 => 17, 180 => 34];

    public function songCreditCost(int $seconds): int
    {
        if (! array_key_exists($seconds, self::SONG_LENGTH_COSTS)) {
            throw new \InvalidArgumentException('Unsupported song length.');
        }

        return (int) $this->get('credit_cost_song_'.$seconds, self::SONG_LENGTH_COSTS[$seconds]);
    }

    public const PASHTO_PREPARATION_KEY = 'pashto_preparation_enabled';
    public const CREATE_V2_KEY = 'create_v2_enabled';

    public function pashtoPreparationEnabled(): bool
    {
        return filter_var($this->get(self::PASHTO_PREPARATION_KEY, false), FILTER_VALIDATE_BOOLEAN);
    }

    public function createV2Enabled(): bool
    {
        return filter_var($this->get(self::CREATE_V2_KEY, false), FILTER_VALIDATE_BOOLEAN);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Cache::remember("admin_setting:{$key}", self::CACHE_TTL, function () use ($key, $default) {
            $setting = AdminSetting::where("key", $key)->first();
            if (!$setting) return $default;
            return match ($setting->cast) {
                "int"  => (int) $setting->value,
                "bool" => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
                "json" => json_decode($setting->value, true),
                default => $setting->value,
            };
        });
    }
    public function set(string $key, mixed $value, string $updatedBy = null): void
    {
        AdminSetting::updateOrCreate(
            ["key" => $key],
            ["value" => is_array($value) ? json_encode($value) : (string) $value,
             "updated_by" => $updatedBy]
        );
        Cache::forget("admin_setting:{$key}");
    }
    public function creditCost(string $type): int
    {
        return (int) $this->get("credit_cost_{$type}", config("credits.costs.{$type}", 10));
    }
    public function lyricsMaxChars(): int
    {
        return (int) $this->get("lyrics_max_chars", config("credits.lyrics_max_chars", 5000));
    }
    public function freeTierDailyLimit(string $type): int
    {
        return (int) $this->get("free_tier_daily_{$type}", config("credits.free_tier.daily_{$type}_limit", 2));
    }

    public function flush(string $key): void
    {
        Cache::forget("admin_setting:{$key}");
    }
}
