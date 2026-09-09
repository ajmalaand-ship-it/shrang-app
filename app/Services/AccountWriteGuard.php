<?php

namespace App\Services;

use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public static function startGeneration(string $id): ?GenerationJob
    {
        return DB::transaction(function () use ($id) {
            $job = GenerationJob::find($id);
            if (! $job) {
                return null;
            }
            if (Schema::hasColumn('users', 'deletion_started_at')) {
                $user = User::whereKey($job->user_id)->lockForUpdate()->first();
                if (! $user || $user->deletion_started_at !== null) {
                    return null;
                }
            }
            $job = GenerationJob::whereKey($id)->lockForUpdate()->first();
            if (! $job || ! in_array($job->status, ['pending', 'running'], true)) {
                return null;
            }
            $job->update(['status' => 'running', 'started_at' => now(), 'attempts' => $job->attempts + 1]);

            return $job;
        });
    }

    public static function generationOutput(string $id, \Closure $write): bool
    {
        return DB::transaction(function () use ($id, $write) {
            $job = GenerationJob::find($id);
            if (! $job) {
                return false;
            }
            if (Schema::hasColumn('users', 'deletion_started_at')) {
                $user = User::whereKey($job->user_id)->lockForUpdate()->first();
                if (! $user || $user->deletion_started_at !== null) {
                    return false;
                }
            }
            $job = GenerationJob::whereKey($id)->lockForUpdate()->first();
            if (! $job || ! in_array($job->status, ['pending', 'running'], true)) {
                return false;
            }
            $write();

            return true;
        });
    }
}
