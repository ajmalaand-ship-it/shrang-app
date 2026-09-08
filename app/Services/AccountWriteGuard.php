<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class AccountWriteGuard
{
    public static function lock(string $id): User
    {
        $user = User::query()->whereKey($id)->lockForUpdate()->first();
        if (! $user || $user->deletion_started_at !== null) {
            throw ValidationException::withMessages(['account' => 'This account is unavailable.']);
        }

        return $user;
    }
}
