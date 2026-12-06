<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OwnerFailureSignals
{
    public function collect(array $system): array
    {
        $issues = [];
        $queue = [];
        $fresh = isset($system['checked_at']) && is_int($system['checked_at']) && abs(time() - $system['checked_at']) <= 600;
        if (! $fresh) {
            $issues['runtime'] = 'Monitoring could not confirm the current server status.';
        } else {
            $worker = ($system['worker'] ?? null) === true;
            $redis = ($system['redis'] ?? null) === true;
            if (! $worker || ! $redis) {
                $queue[] = match (true) {
                    ! $worker && ! $redis => 'The generation worker and the queue service (Redis) are not running.',
                    ! $worker => 'The generation worker is not running.',
                    default => 'The queue service (Redis) is not running.',
                };
                $issues['queue'] = $queue[0];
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
            if ($bonus = app(SignupBonusService::class)->alert()) {
                $issues['signup_bonus'] = $bonus;
            }
            $stuck = app(OwnerQueueSignal::class)->collect();
            if ($stuck['queue'] !== []) {
                $issues['queue'] = implode("\n", [...$queue, ...$stuck['queue']]);
            }
            if ($stuck['queue_unresolved'] !== []) {
                $issues['queue_unresolved'] = implode("\n", $stuck['queue_unresolved']);
            }
            $issues += app(OwnerGenerationFailureSignal::class)->collect();
            $retention = app(FileRetention::class);
            if ($retention->options()['enabled'] && ($retention->state()['stopped'] ?? false)) {
                $issues['file_expiry'] = 'File expiry stopped after repeated errors. Review the last run in Admin Settings.';
            }
        } catch (\Throwable) {
            $issues['runtime'] = 'The application could not read its database or generation health information.';
        }
        try {
            Cache::put('owner-alerts:health', 'ok', 60);
            if (Cache::get('owner-alerts:health') !== 'ok') {
                throw new \RuntimeException;
            }
        } catch (\Throwable) {
            $issues['runtime'] = 'The application cache is unavailable.';
        }
        try {
            $exposure = app(OwnerMediaExposureSignal::class)->collect();
            if ($exposure['media_exposure'] !== []) {
                $issues['media_exposure'] = implode("\n", $exposure['media_exposure']);
            }
        } catch (\Throwable) {
            Log::warning('Media exposure check could not run.');
            $issues['media_exposure'] = 'The public media exposure check could not run. Check the application log.';
        }
        // A stale observer snapshot is not trusted for disk levels either.
        $storage = app(OwnerStorageSignal::class)->collect($fresh ? ($system['disks'] ?? null) : null);
        foreach (['public', 'media_private', 'media_temp'] as $disk) {
            $root = config('filesystems.disks.'.$disk.'.root');
            if (! is_string($root) || ! is_dir($root) || ! is_readable($root) || ! is_writable($root)) {
                array_unshift($storage['storage'], 'An application media directory is unavailable or cannot be written.');
                break;
            }
        }
        foreach ($storage as $area => $lines) {
            if ($lines !== []) {
                $issues[$area] = implode("\n", $lines);
            }
        }

        return $issues;
    }
}
