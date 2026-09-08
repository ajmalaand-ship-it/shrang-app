<?php

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DeletionAwareSession extends StartSession
{
    protected function saveSession($request)
    {
        $id = null;
        foreach ($request->session()->all() as $key => $value) {
            if (str_starts_with($key, 'login_web_') && is_string($value)) {
                $id = $value;
                break;
            }
        }
        $confirmation = $request->session()->get('google_confirmation');
        if ($id === null && is_string($confirmation) && preg_match('/^[a-f0-9]{64}$/D', $confirmation)) {
            try {
                $id = Cache::get('google-confirm:'.$confirmation)['user_id'] ?? null;
            } catch (\Throwable) {
                $request->session()->forget('google_confirmation');

                return parent::saveSession($request);
            }
        }
        if (! is_string($id) || ! Schema::hasColumn('users', 'deletion_started_at')) {
            return parent::saveSession($request);
        }

        return DB::transaction(function () use ($request, $id, $confirmation) {
            // Serialize session persistence with deletion intent; stale requests cannot rewrite personal session data.
            $user = User::whereKey($id)->lockForUpdate()->first();
            if (! $user || $user->deletion_started_at !== null) {
                if (is_string($confirmation) && preg_match('/^[a-f0-9]{64}$/D', $confirmation)) {
                    Cache::forget('google-confirm:'.$confirmation);
                }
                $request->session()->flush();
                $request->session()->regenerateToken();
            }

            return parent::saveSession($request);
        });
    }
}
