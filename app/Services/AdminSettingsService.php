<?php
namespace App\Services;
use App\Models\AdminSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
class AdminSettingsService
{
    private const CACHE_TTL = 300;
    public const SONG_LENGTH_COSTS = [30 => 6, 60 => 8, 180 => 10];

    public function songCreditCost(int $seconds): int
    {
        if (! array_key_exists($seconds, self::SONG_LENGTH_COSTS)) {
            throw new \InvalidArgumentException('Unsupported song length.');
        }

        return (int) $this->get('credit_cost_song_'.$seconds, self::SONG_LENGTH_COSTS[$seconds]);
    }

    public const PASHTO_PREPARATION_KEY = 'pashto_preparation_enabled';
    public const CREATE_V2_KEY = 'create_v2_enabled';
    public const LYRIC_WAVE_KEY = 'reel_lyric_wave_enabled';

    public function lyricWaveEnabled(): bool
    {
        return $this->reelTemplateEnabled('lyric_wave');
    }

    public function reelTemplateEnabled(string $template): bool
    {
        return isset(Reels\ReelTemplates::LYRICS[$template])
            && filter_var($this->get(Reels\ReelTemplates::setting($template), false), FILTER_VALIDATE_BOOLEAN);
    }

    public function pashtoPreparationEnabled(): bool
    {
        return filter_var($this->get(self::PASHTO_PREPARATION_KEY, false), FILTER_VALIDATE_BOOLEAN);
    }

    public function createV2Enabled(): bool
    {
        return filter_var($this->get(self::CREATE_V2_KEY, false), FILTER_VALIDATE_BOOLEAN);
    }

    public const THREE_MINUTE_LANGUAGES = 'three_minute_song_languages';

    public function threeMinuteLanguages(): array
    {
        $allowed = $this->get(self::THREE_MINUTE_LANGUAGES, LanguageService::SUPPORTED);

        return is_array($allowed) ? array_values(array_intersect(LanguageService::SUPPORTED, $allowed)) : LanguageService::SUPPORTED;
    }

    public function threeMinuteAllowed(string $language): bool
    {
        return in_array($language, $this->threeMinuteLanguages(), true);
    }

    public const NEW_VOICE_CHOICES = 'new_voice_choices';

    public function newVoiceChoices(): string
    {
        return (string) $this->get(self::NEW_VOICE_CHOICES, 'off');
    }

    public function newVoicesEnabled(?User $user): bool
    {
        $mode = $this->newVoiceChoices();

        return $user !== null && ($mode === 'on' || ($mode === 'preview' && $user->isAdmin()));
    }

    public function autoCoverEnabled(): bool
    {
        return filter_var($this->get('auto_cover_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function newCoverCost(): int
    {
        return max(0, (int) $this->get('credit_cost_cover_new', 3));
    }

    public function coverModel(): string
    {
        return (string) $this->get('cover_model', config('ai.cover.gemini_model', 'gemini-3.1-flash-image'));
    }

    public function lyricsEnabled(): bool
    {
        return filter_var($this->get('lyrics_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    public const LYRICS_TIMEOUTS = [30 => 30, 60 => 45, 180 => 90];
    public const LYRICS_TIMEOUT_MARGIN = 20;

    public function lyricsTimeout(int $seconds): int
    {
        if (! isset(self::LYRICS_TIMEOUTS[$seconds])) throw new \InvalidArgumentException('Unsupported lyrics length.');
        return max(5, min(180, (int) $this->get('lyrics_timeout_'.$seconds, self::LYRICS_TIMEOUTS[$seconds])));
    }

    public function lyricsTimeouts(): array
    {
        return array_combine(array_keys(self::LYRICS_TIMEOUTS), array_map(fn ($seconds) => $this->lyricsTimeout($seconds), array_keys(self::LYRICS_TIMEOUTS)));
    }

    public function lyricsRateLimit(): int
    {
        return max(1, min(1000, (int) $this->get('lyrics_rate_limit_per_hour', 10)));
    }

    public function lyricsProvider(string $language): string
    {
        $overrides = $this->get('lyrics_provider_overrides', []);
        return (string) ((is_array($overrides) ? $overrides[$language] ?? null : null) ?? $this->get('lyrics_provider', 'gemini'));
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
    public function setPricing(string $key,int $value,?string $actorId=null,string $actorType='admin'): void
    {
        app(PricingService::class)->save($key,$value,$actorId,$actorType);
    }

    public function creditCost(string $type): int
    {
        return (int) $this->get("credit_cost_{$type}", PricingService::DEFAULTS['credit_cost_'.$type] ?? config("credits.costs.{$type}", 10));
    }
    public function lyricsTopicMaxChars(): int
    {
        return (int) $this->get('lyrics_topic_max_chars', 1000);
    }

    public function lyricsDiacriticsLanguages(): array
    {
        $languages = $this->get('lyrics_diacritics_languages', ['ps', 'ur', 'fa_af', 'fa_ir', 'ar']);
        return is_array($languages) ? $languages : [];
    }

    public function lyricsMaxChars(): int
    {
        return (int) $this->get("lyrics_max_chars", 3000);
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
