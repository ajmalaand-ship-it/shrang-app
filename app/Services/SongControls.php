<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\AuditLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class SongControls
{
    public const KEY = 'song_controls';

    public const LENGTHS = [30, 60, 180, 300];

    public const PARTS = ['marks', 'dictionary', 'letters', 'endings'];

    public const PRESETS = [
        'plain' => [false, false, false, false],
        'marked' => [true, true, false, false],
        'all' => [true, true, true, true],
    ];

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function values(): array
    {
        return $this->settings->get(self::KEY, []) ?? [];
    }

    public static function parts(string $language): array
    {
        return match ($language) {
            'ps', 'fa_af' => self::PARTS,
            'fa_ir' => ['marks'],
            default => [],
        };
    }

    public function profile(string $language, bool $four): ?array
    {
        return $this->values()['mix'][$language][$four ? 'four' : 'old'] ?? null;
    }

    public function defaults(string $language, bool $four): array
    {
        return array_fill_keys(self::parts($language), $language !== 'fa_ir' || $four);
    }

    public function intro(int $seconds): ?int
    {
        return $this->values()['intro'][$seconds] ?? null;
    }

    public function feature(string $key): bool
    {
        return $this->values()[$key] ?? ($this->settings->get(OwnerSongs::CREATE, 'admins') === 'admins');
    }

    public function fiveLanguages(): array
    {
        return array_values(array_filter(LanguageService::GENERATION, fn ($language) => $this->allowed($language, true, 300)));
    }

    public function audience(string $language): string
    {
        return $this->values()['audience'][$language] ?? match ($language) {
            'ps' => $this->settings->pashtoFourAudience() === 'off' && ($this->feature('five') || $this->feature('button')) ? 'admins' : $this->settings->pashtoFourAudience(),
            'fa_af', 'fa_ir' => $this->settings->get(OwnerSongs::CREATE, 'admins'),
            default => $this->feature('five') ? 'admins' : 'off',
        };
    }

    public function allowed(string $language, bool $four, int $seconds): bool
    {
        if ($seconds === 300) {
            return $four && $this->feature('five') && $this->audience($language) !== 'off'
                && ($this->values()['length'][$language]['four'][300] ?? true);
        }

        return $this->values()['length'][$language][$four ? 'four' : 'old'][$seconds] ?? (! $four || ($seconds !== 30 && in_array($language, ['ps', 'fa_af', 'fa_ir'], true)));
    }

    public function available(string $language, int $seconds, bool $admin): bool
    {
        return $this->allowed($language, false, $seconds) || $this->useFour($language, $seconds, $admin, false);
    }

    public function oldAudience(string $language): string
    {
        foreach ([30, 60, 180] as $length) {
            if ($length === 180 && ! $this->settings->threeMinuteAllowed($language)) {
                continue;
            }
            if ($this->allowed($language, false, $length) && ! $this->useFour($language, $length, false, false)) {
                return 'everyone';
            }
        }

        return 'off';
    }

    public function useFour(string $language, int $seconds, bool $admin, bool $legacy): bool
    {
        if ($seconds === 300) {
            return $admin && $this->allowed($language, true, 300);
        }
        $values = $this->values();
        if (! isset($values['audience'][$language]) && ! isset($values['length'][$language])) {
            return $legacy;
        }
        $audience = $this->audience($language);

        return $this->allowed($language, true, $seconds)
            && ($audience === 'everyone' || ($admin && $audience === 'admins'));
    }

    public function save(string $path, mixed $value, mixed $default, string $actor): void
    {
        DB::transaction(function () use ($path, $value, $default, $actor) {
            $row = AdminSetting::firstOrCreate(['key' => self::KEY], [
                'value' => '{}', 'cast' => 'json', 'group' => 'ai', 'label' => 'Songs and pronunciation', 'is_public' => false,
            ]);
            $row = AdminSetting::whereKey($row->id)->lockForUpdate()->firstOrFail();
            $values = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $before = Arr::get($values, $path, $default);
            if ($value instanceof \Closure) {
                $value = $value($before);
            }
            if ($before === $value) {
                return;
            }
            Arr::set($values, $path, $value);
            $row->update(['value' => json_encode($values, JSON_THROW_ON_ERROR), 'updated_by' => $actor, 'updated_at' => now()]);
            AuditLog::create(['actor_id' => $actor, 'actor_type' => 'admin', 'action' => 'ai.settings.updated',
                'target_type' => 'ai_settings', 'before' => [self::KEY => [$path => $before]],
                'after' => [self::KEY => [$path => $value]], 'created_at' => now()]);
        }, 3);
        $this->settings->flush(self::KEY);
    }
}
