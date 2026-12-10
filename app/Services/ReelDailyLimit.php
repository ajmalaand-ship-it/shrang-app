<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReelDailyLimit
{
    public function forUser(User $user): ?int
    {
        if ($user->isAdmin()) {
            return null;
        }

        return max(0, (int) app(AdminSettingsService::class)->get('reel_daily_limit', PricingService::DEFAULTS['reel_daily_limit']));
    }

    public function used(string $userId): int
    {
        return (int) DB::table('reel_daily_usage')->where('user_id', $userId)->where('utc_day', now('UTC')->toDateString())->value('used');
    }

    /** Called only inside the submission transaction while holding the user's row lock. */
    public function consume(User $user): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Quota requires submission transaction');
        }
        $limit = $this->forUser($user);
        if ($limit === null) {
            return;
        }

        $userId = (string) $user->getKey();
        $day = now('UTC')->toDateString();
        $row = DB::table('reel_daily_usage')->where('user_id', $userId)->where('utc_day', $day)->lockForUpdate()->first();
        if ((int) ($row->used ?? 0) >= $limit) {
            throw ValidationException::withMessages(['reel' => \App\Services\ArabicCount::label('ui.pricing_live.reel_limit', ['limit' => $limit])]);
        }
        if ($row) {
            DB::table('reel_daily_usage')->where('user_id', $userId)->where('utc_day', $day)->increment('used');
        } else {
            DB::table('reel_daily_usage')->insert(['user_id' => $userId, 'utc_day' => $day, 'used' => 1]);
        }
    }
}
