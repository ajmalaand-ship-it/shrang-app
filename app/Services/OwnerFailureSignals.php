<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\GenerationJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OwnerFailureSignals
{
    public function collect(array $system): array
    {
        $issues = [];
        if (! isset($system['checked_at']) || ! is_int($system['checked_at']) || abs(time() - $system['checked_at']) > 600) {
            $issues['runtime'] = 'Monitoring could not confirm the current server status.';
        } else {
            if (($system['worker'] ?? null) !== true || ($system['redis'] ?? null) !== true) {
                $issues['queue'] = 'The generation worker or its queue service is unavailable.';
            }
            if (($system['backup'] ?? null) !== 'ok') {
                $issues['backup'] = ($system['backup'] ?? null) === 'failed'
                    ? 'The latest backup attempt failed. Check the backup log.'
                    : 'The backup checks could not confirm a recent successful backup.';
            }
            if (($system['site'] ?? null) !== true) {
                $issues['runtime'] = 'The website did not respond successfully to the server check.';
            }
        }
        try {
            DB::connection()->getPdo();
            if (GenerationJob::where('status', 'pending')->where('created_at', '<=', now()->subMinutes((int) config('generation.monitor.pending_minutes', 30)))->exists()) {
                $issues['queue'] = 'Generation is waiting longer than the existing attention threshold.';
            }
            // Existing attention thresholds only; observing these records never changes them.
            $running = GenerationJob::where('status', 'running')->select(['job_class', 'status', 'started_at', 'created_at'])->orderBy('created_at')->limit(100)->get();
            foreach ($running as $job) {
                if (app(GenerationAttentionState::class)->forJob($job) !== null) {
                    $issues['queue'] = 'Generation is taking longer than the existing attention threshold.';
                    break;
                }
            }
            // Bounded recent evidence, fixed provider names and safe categories; no raw error text is read.
            $usage = AiUsageLog::where('created_at', '>=', now()->subMinutes(15))
                ->select(['provider', 'status', 'error_code', 'created_at'])->orderByDesc('created_at')->limit(500)->get();
            foreach (['lyria', 'gemini', 'stability', 'elevenlabs'] as $provider) {
                $recent = $usage->where('provider', $provider);
                $failures = $recent->filter(fn ($row) => in_array($row->status, ['error', 'timeout'], true)
                    && ($row->status === 'timeout' || in_array($row->error_code, ['timeout', 'provider_unavailable', 'provider_rate_limited'], true)))->count();
                if ($failures >= 3 && $failures * 2 >= $recent->count()) {
                    $issues['provider'] = 'An AI provider has repeatedly timed out or reported unavailability or capacity limits in the last 15 minutes.';
                }
            }
        } catch (\Throwable) {
            $issues['runtime'] = 'The application could not read its database or generation health information.';
        }
        try {
            if (app(OwnerProviderLogSignal::class)->repeatedFailure()) {
                $issues['provider'] = 'An AI provider repeatedly reported service, capacity or connection failures in the last 15 minutes.';
            }
        } catch (\Throwable) {
            $issues['runtime'] = 'The application could not inspect its provider health log.';
        }
        try {
            Cache::put('owner-alerts:health', 'ok', 60);
            if (Cache::get('owner-alerts:health') !== 'ok') {
                throw new \RuntimeException;
            }
        } catch (\Throwable) {
            $issues['runtime'] = 'The application cache is unavailable.';
        }
        foreach (['public', 'media_private', 'media_temp'] as $disk) {
            $root = config('filesystems.disks.'.$disk.'.root');
            if (! is_string($root) || ! is_dir($root) || ! is_readable($root) || ! is_writable($root)) {
                $issues['storage'] = 'An application media directory is unavailable or cannot be written.';
            }
        }
        foreach ([storage_path(), sys_get_temp_dir()] as $root) {
            $total = @disk_total_space($root);
            $free = @disk_free_space($root);
            if ($total !== false && $free !== false && $total > 0 && $free / $total <= 0.10) {
                $issues['storage'] = 'A filesystem used by the application is at least 90% full.';
            }
        }

        return $issues;
    }
}
