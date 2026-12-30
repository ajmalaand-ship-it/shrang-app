<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\AuditLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class SongControls
{
    public const KEY = 'song_controls';

    public const LENGTHS = [30, 60, 180, 240, 300];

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

    public function scope(string $tool): string
    {
        return $this->values()['tools'][$tool] ?? match ($tool) {
            'short' => 'everyone',
            'fix' => $this->settings->get(OwnerSongs::FIX, 'admins'),
            default => 'admins',
        };
    }

    public function permits(string $tool, bool $admin): bool
    {
        if ($tool === 'sing' && !$admin) return false;
        if ($tool !== 'short' && StudioAccess::open()) return true;
        if ($tool === 'short' && $admin && !empty($this->values()['hide_short'])) return false;
        return in_array($this->scope($tool), $admin ? ['everyone','admins'] : ['everyone'], true);
    }

    public function fiveLanguages(int $seconds = 300, bool $admin = true): array
    {
        return array_values(array_filter(LanguageService::GENERATION, fn ($language) => $this->useFour($language, $seconds, $admin, false)));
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
        if ($seconds >= 240) {
            return $four && ($seconds === 240 || $this->feature('five')) && $this->audience($language) !== 'off'
                && ($this->values()['length'][$language]['four'][$seconds] ?? true);
        }

        return $this->values()['length'][$language][$four ? 'four' : 'old'][$seconds] ?? (! $four || $seconds !== 30);
    }

    public static function protectedLength(string $language, ?string $style, int $seconds): bool
    {
        return $seconds === 240 && $language === 'ps' && in_array($style,['modern_ghazal','modern_emotional'],true);
    }

    public function available(string $language, int $seconds, bool $admin): bool
    {
        if ($seconds === 30 && !$this->permits('short', $admin)) return false;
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
        if ($seconds >= 60 && StudioAccess::open()) return true;
        if ($seconds >= 240) {
            return $this->permits($seconds === 240 ? 'four' : 'five', $admin) && $this->allowed($language, true, $seconds);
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
