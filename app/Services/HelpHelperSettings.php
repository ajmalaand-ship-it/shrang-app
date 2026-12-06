<?php

namespace App\Services;

use App\Models\AdminSetting;

final class HelpHelperSettings
{
    public const KEY = 'help_helper';

    public const DEFAULTS = [
        'enabled' => true, 'model' => 'gemini-3.5-flash-lite',
        'member_limit' => 30, 'visitor_limit' => 10, 'global_limit' => 2000,
    ];

    // USD per million standard text tokens. Output includes thinking tokens.
    public const MODELS = [
        'gemini-3.5-flash-lite' => [0.30, 2.50],
        'gemini-2.5-flash-lite' => [0.10, 0.40],
    ];

    public function options(bool $lock = false): array
    {
        $query = AdminSetting::where('key', self::KEY);
        $stored = ($lock ? $query->lockForUpdate() : $query)->value('value');

        return $stored === null
            ? [...self::DEFAULTS, 'enabled' => false]
            : array_replace(self::DEFAULTS, json_decode($stored, true, flags: JSON_THROW_ON_ERROR));
    }
}
