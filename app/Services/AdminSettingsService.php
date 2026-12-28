<?php
namespace App\Services;
use App\Models\AdminSetting;
use App\Models\User;
use App\Services\Pashto\PronunciationRules;
use App\Services\Pashto\SingingLetters;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
class AdminSettingsService
{
    private const CACHE_TTL = 300;
    public const SONG_LENGTH_COSTS = [30 => 6, 60 => 8, 180 => 10];

    public function songCreditCost(int $seconds): int
    {
        $key = 'credit_cost_song_'.$seconds;
        if (! array_key_exists($key, PricingService::DEFAULTS)) {
            throw new \InvalidArgumentException('Unsupported song length.');
        }

        return (int) $this->get($key, PricingService::DEFAULTS[$key]);
    }

    public const CREATE_STEPS = 'create_steps_everyone';
    public const CREATE_V2_KEY = 'create_v2_enabled';
    public const INDEX_NOW = 'indexnow_enabled';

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

    public function createV2Enabled(): bool
    {
        return filter_var($this->get(self::CREATE_V2_KEY, false), FILTER_VALIDATE_BOOLEAN);
    }

    public const LYRIC_WORD_LIMITS = 'lyric_word_limits';
    public const DEFAULT_LYRIC_WORD_LIMITS = [30 => 30, 60 => 50, 180 => 150];

    public const GHAZAL_LIMITS = ['slow' => 3, 'fast' => 4];

    public function ghazalLimits(): array
    {
        $saved = $this->get(self::LYRIC_WORD_LIMITS, []);

        return array_replace(self::GHAZAL_LIMITS, array_intersect_key($saved ?? [], self::GHAZAL_LIMITS));
    }

    public const CHAHARPAREH_LIMITS = ['chaharpareh_180' => 5, 'chaharpareh_60' => 2, 'chaharpareh_30' => 1];

    public function chaharparehLimits(): array
    {
        $saved = $this->get(self::LYRIC_WORD_LIMITS, []);

        return array_replace(self::CHAHARPAREH_LIMITS, array_intersect_key($saved ?? [], self::CHAHARPAREH_LIMITS));
    }

    public const TAPPA_DEFAULTS = ['tappa' => 6, 'modern_tappa' => 8, 'tappa_60' => 3, 'tappa_30' => 1, 'tappa_call' => 1];

    public function tappaSettings(): array
    {
        $saved = $this->get(self::LYRIC_WORD_LIMITS, []);

        return array_replace(self::TAPPA_DEFAULTS, array_intersect_key($saved ?? [], self::TAPPA_DEFAULTS));
    }

    public function lyricWordLimits(): array
    {
        $saved = $this->get(self::LYRIC_WORD_LIMITS, []);

        return array_replace(self::DEFAULT_LYRIC_WORD_LIMITS, array_intersect_key($saved ?? [], self::DEFAULT_LYRIC_WORD_LIMITS));
    }

    public function saveLyricWordLimits(array $limits, string $actor): void
    {
        AdminSetting::updateOrCreate(['key' => self::LYRIC_WORD_LIMITS], [
            'value' => json_encode($limits + $this->ghazalLimits() + $this->tappaSettings() + $this->chaharparehLimits(), JSON_THROW_ON_ERROR),
            'cast' => 'json', 'group' => 'language', 'label' => 'Words that fit',
            'is_public' => false, 'updated_by' => $actor,
        ]);

        $this->flush(self::LYRIC_WORD_LIMITS);
    }

    public const SONG_LANGUAGE_SUPPORT = 'song_language_support';
    private const DEFAULT_SUPPORTED_SONG_LANGUAGES = ['en', 'de', 'es', 'fr', 'hi', 'ja', 'ko', 'pt'];

    public function songLanguageSupport(): array
    {
        $saved = $this->get(self::SONG_LANGUAGE_SUPPORT, []);
        $levels = [];
        foreach (LanguageService::GENERATION as $language) {
            $level = $saved[$language] ?? null;
            $levels[$language] = in_array($level, ['supported', 'experimental'], true)
                ? $level
                : (in_array($language, self::DEFAULT_SUPPORTED_SONG_LANGUAGES, true) ? 'supported' : 'experimental');
        }

        return $levels;
    }

    public function saveSongLanguageSupport(array $levels, string $actor): void
    {
        AdminSetting::updateOrCreate(['key' => self::SONG_LANGUAGE_SUPPORT], [
            'value' => json_encode($levels, JSON_THROW_ON_ERROR),
            'cast' => 'json', 'group' => 'language', 'label' => 'Song language support',
            'is_public' => false, 'updated_by' => $actor,
        ]);

        $this->flush(self::SONG_LANGUAGE_SUPPORT);
    }

    public const FREE_PLAN_START = 'free_credit_plan_start';

    public function previousSignupBonus(User $user): ?int
    {
        $plan = $this->get(self::FREE_PLAN_START);
        if (! $plan || ! $user->created_at || $user->created_at->timestamp >= $plan['started_at']) {
            return null;
        }

        return $plan['previous_bonus'];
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

    public const RECITATION_PUBLIC = 'recitation_for_members';

    public function recitationPublic(): bool
    {
        return (bool) $this->get(self::RECITATION_PUBLIC, false);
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

    public const SHORT_SONG_INTRO = 'short_song_intro';
    private const SHORT_INTRO_DEFAULTS = [30 => true, 60 => true];
    private const SHORT_INTRO_SECONDS = 5;

    public function shortIntroLengths(): array
    {
        $saved = $this->get(self::SHORT_SONG_INTRO, []);

        return array_replace(self::SHORT_INTRO_DEFAULTS, array_intersect_key($saved ?? [], self::SHORT_INTRO_DEFAULTS));
    }

    public function shortIntroEnabled(int $seconds): bool
    {
        return isset(self::SHORT_INTRO_DEFAULTS[$seconds]) && $this->shortIntroLengths()[$seconds];
    }

    public function shortIntroSeconds(): int
    {
        $saved = $this->get(self::SHORT_SONG_INTRO, []);
        $seconds = $saved['intro_seconds'] ?? self::SHORT_INTRO_SECONDS;

        return in_array($seconds, [4, 5, 6], true) ? $seconds : self::SHORT_INTRO_SECONDS;
    }

    public function saveShortIntroLengths(array $lengths, string $actor, int $introSeconds = self::SHORT_INTRO_SECONDS): void
    {
        AdminSetting::updateOrCreate(['key' => self::SHORT_SONG_INTRO], [
            'value' => json_encode($lengths + ['intro_seconds' => $introSeconds], JSON_THROW_ON_ERROR),
            'cast' => 'json', 'group' => 'ai', 'label' => 'Intro before vocals',
            'is_public' => false, 'updated_by' => $actor,
        ]);

        $this->flush(self::SHORT_SONG_INTRO);
    }

    public const PASHTO_LENGTHS = [30 => true, 60 => true, 180 => true];
    public const HARAKAT_MINIMUM = 80;

    private const PASHTO_PRONUNCIATION = 'pashto_pronunciation';

    public function pashtoPronunciation(string $language = 'ps'): array
    {
        $saved = $this->get(self::pronunciationKey($language), []);
        if ($language === 'fa_af') {
            return [
                'lengths' => array_replace(array_fill_keys(array_keys(self::PASHTO_LENGTHS), true), array_intersect_key($saved['lengths'] ?? [], self::PASHTO_LENGTHS)),
                'audience' => $saved['audience'] ?? 'all',
            ];
        }

        return [
            'lengths' => array_replace(self::PASHTO_LENGTHS, array_intersect_key($saved['lengths'] ?? [], self::PASHTO_LENGTHS)),
            'letters' => $saved['letters'] ?? 'eastern',
        ];
    }

    public function pashtoControls(string $language = 'ps'): array
    {
        $saved = $this->get(self::pronunciationKey($language), []);
        $options = array_intersect_key($saved, array_flip(['sound_rows', 'singer_rules', 'safety', 'extra', 'deleted']));
        $options['harakat_minimum'] = $saved['harakat_minimum'] ?? self::HARAKAT_MINIMUM;
        if ($language === 'fa_af') {
            return $options + ['kabuli_small_words' => $saved['kabuli_small_words'] ?? 'admin', 'kabuli_vowels' => $saved['kabuli_vowels'] ?? 'plain', 'letters' => 'off', 'sounds' => [], 'rules' => $saved['rules'] ?? []];
        }

        return $options + [
            'letters' => $saved['letters'] ?? 'eastern',
            'sounds' => $saved['sounds'] ?? SingingLetters::DEFAULTS,
            'spoken_heh' => $saved['spoken_heh'] ?? PronunciationRules::PRONOUNCED_HEH,
            'rules' => array_diff_key(array_replace(PronunciationRules::DEFAULTS, $saved['rules'] ?? []), $saved['deleted'] ?? []),
        ];
    }

    public function harakatProviders(string $language, bool $includeUnavailable = false): array
    {
        $saved = $this->get(self::pronunciationKey($language), []);

        if ($includeUnavailable) {
            return \App\Services\Pashto\HarakatProviders::configured($saved['providers'] ?? []);
        }

        return \App\Services\Pashto\HarakatProviders::order($saved['providers'] ?? []);
    }

    public function savePashtoPronunciation(array $lengths, string $letters, string $actor): void
    {
        $this->updatePashtoPronunciation($actor, fn (array $saved) => array_replace($saved, ['lengths' => $lengths, 'letters' => $letters]));
    }

    private static function pronunciationKey(string $language): string
    {
        return $language === 'fa_af' ? 'dari_pronunciation' : self::PASHTO_PRONUNCIATION;
    }

    public function updatePashtoPronunciation(string $actor, \Closure $update, string $language = 'ps'): void
    {
        $key = self::pronunciationKey($language);
        DB::transaction(function () use ($actor, $update, $key, $language): void {
            $setting = AdminSetting::firstOrCreate(['key' => $key], [
                'value' => '{}', 'cast' => 'json', 'group' => 'language',
                'label' => $language === 'fa_af' ? 'Dari pronunciation' : 'Pashto pronunciation', 'is_public' => false,
            ]);
            $setting = AdminSetting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
            $saved = json_decode($setting->value, true) ?? [];
            $setting->update([
                'value' => json_encode($update($saved), JSON_THROW_ON_ERROR),
                'updated_by' => $actor, 'updated_at' => now(),
            ]);
        }, 3);
        $this->flush($key);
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

    public const LYRICS_TIMEOUTS = [30 => 30, 60 => 45, 180 => 56];
    public const LYRICS_MAX_TIMEOUT = 56;
    public const LYRICS_TIMEOUT_MARGIN = 20;

    public function lyricsTimeout(int $seconds): int
    {
        if (! isset(self::LYRICS_TIMEOUTS[$seconds])) throw new \InvalidArgumentException('Unsupported lyrics length.');
        return max(5, min(self::LYRICS_MAX_TIMEOUT, (int) $this->get('lyrics_timeout_'.$seconds, self::LYRICS_TIMEOUTS[$seconds])));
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
    public function pashtoFourAudience(): string
    {
        try {
            $value = $this->get(\App\Services\AI\LyriaModeResolver::PASHTO_FOUR, 'off');
        } catch (\Throwable) {
            // A rollout preference must never prevent ordinary song validation.
            return 'off';
        }

        return in_array($value, ['admins', 'everyone'], true) ? $value : 'off';
    }

    public function setPashtoFour(string $value, string $actor): void
    {
        if (!in_array($value, ['off', 'admins', 'everyone'], true)) {
            throw new \InvalidArgumentException('Unknown Pashto model audience.');
        }
        $key = \App\Services\AI\LyriaModeResolver::PASHTO_FOUR;
        AdminSetting::updateOrCreate(['key' => $key], [
            'value' => $value, 'cast' => 'string', 'group' => 'ai',
            'label' => __('pop.setting', [], 'en'), 'is_public' => false,
            'updated_by' => $actor, 'updated_at' => now(),
        ]);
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
        $languages = $this->get('lyrics_diacritics_languages', ['ur', 'fa_af', 'fa_ir', 'ar']);
        return is_array($languages) ? array_values(array_diff($languages, ['ps'])) : [];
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
