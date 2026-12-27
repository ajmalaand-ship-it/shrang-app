<?php

namespace App\Services;

use App\Models\User;

final class StudioAccess
{
    public const KEY = 'new_studio_everyone';

    public static function enabled(?User $user): bool
    {
        return $user && ($user->isAdmin() || filter_var(app(AdminSettingsService::class)->get(self::KEY, false), FILTER_VALIDATE_BOOLEAN));
    }
}
