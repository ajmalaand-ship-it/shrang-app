<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CreditTransaction;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;

final class FullSongNotice
{
    public function handle(Login $login): void
    {
        if ($login->guard !== 'web' || ! request()->hasSession() || $login->user->role === 'admin') {
            return;
        }

        try {
            $id = $login->user->getAuthIdentifier();
            $claimed = DB::transaction(function () use ($id) {
                $gift = CreditTransaction::where('user_id', $id)->where('type', 'credit')
                    ->where('reason', 'first-full-song top-up')->where('amount', 6)->lockForUpdate()->first();
                if (! $gift || AuditLog::where('action', 'first_full_song.notice')
                    ->where('target_id', $gift->id)->exists()) {
                    return false;
                }

                AuditLog::create([
                    'actor_type' => 'system', 'action' => 'first_full_song.notice',
                    'target_type' => 'credit_transaction', 'target_id' => $gift->id, 'created_at' => now(),
                ]);

                return true;
            });
            if ($claimed) {
                request()->session()->put('full_song_notice', $id);
            }
        } catch (\Throwable) {
            // A display-only notice must never interrupt sign-in.
            logger()->warning('Could not load the first full song notice.');
        }
    }
}
