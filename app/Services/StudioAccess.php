<?php

namespace App\Services;

use App\Models\User;

final class StudioAccess
{
    public const KEY = 'new_studio_everyone';

    public const ALL = 'open_everything_new';

    public static function open(): bool
    {
        return filter_var(app(AdminSettingsService::class)->get(self::ALL, false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function enabled(?User $user): bool
    {
        return $user && ($user->isAdmin() || self::open() || filter_var(app(AdminSettingsService::class)->get(self::KEY, false), FILTER_VALIDATE_BOOLEAN));
    }
}
