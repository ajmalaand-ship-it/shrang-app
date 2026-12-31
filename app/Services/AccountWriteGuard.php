<?php

namespace App\Services;

use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountWriteGuard
{
    public static function lock(string $id): User
    {
        $user = User::query()->whereKey($id)->lockForUpdate()->first();
        if (! $user || $user->deletion_started_at !== null) {
            throw ValidationException::withMessages(['account' => __('This account is unavailable.')]);
        }

        return $user;
    }

    public static function startGeneration(string $id, bool $prepareWords = false): ?GenerationJob
    {
        return DB::transaction(function () use ($id, $prepareWords) {
            $job = GenerationJob::find($id);
            if (! $job) {
                return null;
            }
            $user = User::whereKey($job->user_id)->lockForUpdate()->first();
            if (! $user || $user->deletion_started_at !== null) {
                return null;
            }
            $job = GenerationJob::whereKey($id)->lockForUpdate()->first();
            if (! $job || ! in_array($job->status, ['pending', 'running'], true)) {
                return null;
            }
            if ($job->status==='running' && !empty($job->request_metadata['studio_preview'])) return null;
            // A redelivery may resume only a deliberately queued retry.
            // Uncertain running work stays with stale-generation recovery.
            if ($job->status === 'running' && $job->progress_stage !== 'queued'
                && ($job->job_class === \App\Jobs\GenerateSongJob::class
                    || ($job->request_metadata['cover_mode'] ?? null) === 'automatic')) {
                return null;
            }
            $job->update(['status' => 'running', 'progress_stage' => $prepareWords ? 'preparing' : 'generating', 'started_at' => now(), 'attempts' => $job->attempts + 1]);

            return $job;
        });
    }

    public static function progress(string $id, string $stage): void
    {
        if (! in_array($stage, ['generating', 'saving', 'queued'], true)) {
            throw new \InvalidArgumentException('Unsupported worker progress stage.');
        }
        self::generationOutput($id, function () use ($id, $stage) {
            $job = GenerationJob::find($id);
            if (! $job) {
                return;
            }
            $values = ['progress_stage' => $stage];
            if ($stage === 'queued' && in_array($job->progress_stage, ['preparing', 'generating', 'saving'], true)) {
                $values['request_metadata'] = [...($job->request_metadata ?? []), 'last_work_stage' => $job->progress_stage];
            }
            $job->update($values);
        });
    }

    public static function generationOutput(string $id, \Closure $write): bool
    {
        return DB::transaction(function () use ($id, $write) {
            $job = GenerationJob::find($id);
            if (! $job) {
                return false;
            }
            $user = User::whereKey($job->user_id)->lockForUpdate()->first();
            if (! $user || $user->deletion_started_at !== null) {
                return false;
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
