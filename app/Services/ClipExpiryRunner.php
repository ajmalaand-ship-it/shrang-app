<?php

namespace App\Services;

use App\Jobs\SendClipExpiryReminder;
use App\Models\AuditLog;
use App\Models\Clip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ClipExpiryRunner
{
    public const BATCH = 10;
    public const FAILURE_LIMIT = 3;

    public function __construct(private readonly FileRetention $retention, private readonly ClipExpiryFiles $files) {}

    public function run(): void
    {
        $options = $this->retention->options();
        $state = $this->retention->state();
        if (! $options['enabled'] || ($state['stopped'] ?? false)) {
            return;
        }
        $result = ['ran_at' => now()->toDateTimeString(), 'clips' => 0, 'bytes' => 0, 'errors' => 0, 'stopped' => false];
        $failures = (int) ($state['consecutive_errors'] ?? 0);
        try {
            $this->confirmWarnings();
            $featured = $this->retention->syncExemptions();
            $due = $this->due($options, $featured)->take(self::BATCH);
            if ($due->isNotEmpty()) {
                $disks = $this->files->disks();
                $index = $this->files->index($disks);
                foreach ($due as $clip) {
                    try {
                        if ($this->expire($clip, $disks, $index, $result['bytes'])) {
                            $result['clips']++;
                        }
                    } catch (\Throwable) {
                        $result['errors']++;
                        $failures++;
                        Log::warning('Clip file expiry failed.', ['clip_id' => $clip->id]);
                        if ($failures >= self::FAILURE_LIMIT) {
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            $result['errors']++;
            $failures++;
            Log::warning('Clip file expiry inventory failed.');
        }
        $failures = $result['errors'] === 0 ? 0 : $failures;
        $result['consecutive_errors'] = $failures;
        $result['stopped'] = $failures >= self::FAILURE_LIMIT;
        $this->retention->saveState($result);
    }

    // Persist signed webhook evidence before the rolling mail-reputation window expires.
    // A lost webhook, bounce, or suppression never authorizes a deletion.
    private function confirmWarnings(): void
    {
        $pending = AuditLog::where('action', 'clip.expiry_warning_accepted')->whereNull('after->sent')
            ->where('created_at', '>=', now()->subDays(7))->get();
        if ($pending->isEmpty()) {
            return;
        }
        $events = app(OwnerAlertState::class)->read('mail-reputation.json')['messages'] ?? [];
        foreach ($pending as $row) {
            $proof = $row->after;
            $eventsForMail = $events[$proof['receipt']] ?? [];
            $sent = $eventsForMail['email.sent'] ?? $eventsForMail['email.delivered'] ?? null;
            if ($sent && ! isset($eventsForMail['email.bounced'])) {
                $proof['sent'] = max($row->created_at->timestamp, $sent + 1);
                $row->update(['after' => $proof]);
            }
        }
    }

    public function due(array $options, Collection $featured): Collection
    {
        return Clip::whereNull('files_expired_at')->whereNotNull('file_expiry_reminded_at')
            ->whereDoesntHave('generationJobs', fn ($jobs) => $jobs->whereIn('status', ['pending', 'running']))
            ->orderByDesc('file_expiry_started_at')->orderBy('created_at')->get()
            ->filter(fn (Clip $clip) => ($clip->file_expiry_started_at
                || $this->retention->availableUntil($clip, $options, $featured)?->lte(now())) && $this->notice($clip, $options));
    }

    private function notice(Clip $clip, array $options): ?array
    {
        $proof = SendClipExpiryReminder::proof($clip);
        if (empty($proof['sent']) || now()->timestamp < $proof['sent'] + 86400 * max($proof['days'], $options['reminder_days'])) {
            return null;
        }

        return $proof;
    }

    private function expire(Clip $clip, array $disks, array $index, int &$freed): bool
    {
        $claimed = DB::transaction(function () use ($clip, $disks, $index): bool {
            $options = $this->retention->options(lock: true);
            if (! $options['enabled']) {
                return false;
            }
            $owner = AccountWriteGuard::lock((string) $clip->user_id);
            $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
            if ($clip->files_expired_at || $clip->generationJobs()->whereIn('status', ['pending', 'running'])->exists()) {
                return false;
            }
            $proof = $this->notice($clip, $options);
            if (! $proof || $owner->id !== $clip->user_id || SendClipExpiryReminder::blocked($owner)) {
                return false;
            }
            if (! $clip->file_expiry_started_at) {
                if (! $this->retention->availableUntil($clip, $options, $this->retention->featuredIds())?->lte(now())) {
                    return false;
                }
            }
            $manifest = $clip->file_expiry_manifest ?? $this->files->manifest($clip, $disks, $index);
            foreach ($manifest as &$file) {
                if ($file['state'] !== 'pending') {
                    continue;
                }
                $file['fingerprint'] ??= $this->files->fingerprint($file);
                if (! in_array($file['fingerprint'], $proof['files'], true)) {
                    // New or replaced media needs its own full notice period.
                    $clip->forceFill(['file_expiry_reminded_at' => null])->save();

                    return false;
                }
            }
            unset($file);
            $clip->forceFill([
                'file_expiry_started_at' => $clip->file_expiry_started_at ?? now(),
                'file_expiry_manifest' => $manifest,
            ])->save();

            return true;
        });
        if (! $claimed) {
            return false;
        }

        do {
            $status = DB::transaction(function () use ($clip): array {
                $options = $this->retention->options(lock: true);
                if (! $options['enabled']) {
                    return ['done' => true, 'complete' => false];
                }
                $owner = AccountWriteGuard::lock((string) $clip->user_id);
                $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
                $proof = $this->notice($clip, $options);
                if ($clip->files_expired_at || ! $proof || $owner->id !== $clip->user_id || SendClipExpiryReminder::blocked($owner)) {
                    return ['done' => true, 'complete' => false];
                }
                $manifest = $clip->file_expiry_manifest;
                foreach ($manifest as $index => $file) {
                    if ($file['state'] === 'pending') {
                        if (! in_array($file['fingerprint'] ?? null, $proof['files'], true)) {
                            return ['done' => true, 'complete' => false];
                        }
                        $manifest[$index]['state'] = $this->files->delete($clip, $file);
                        $clip->forceFill(['file_expiry_manifest' => $manifest])->save();

                        $deleted = $manifest[$index];
                        if (in_array($deleted['state'], ['deleted', 'absent'], true)) {
                            AuditLog::create([
                                'actor_type' => 'system', 'action' => 'clip.expiry_file_removed', 'target_type' => 'clip',
                                'target_id' => $clip->id, 'created_at' => now(), 'after' => $deleted,
                            ]);
                        }

                        return ['done' => false, 'bytes' => $deleted['state'] === 'deleted' ? $deleted['bytes'] : 0];
                    }
                }

                $clip->mediaAssets()->delete();
                $deleted = collect($manifest)->whereIn('state', ['deleted', 'absent'])->values()->all();
                $bytes = (int) array_sum(array_column($deleted, 'bytes'));
                AuditLog::create([
                    'actor_type' => 'system', 'action' => 'clip.files_expired', 'target_type' => 'clip',
                    'target_id' => $clip->id, 'created_at' => now(),
                    'after' => ['files' => $deleted, 'bytes' => $bytes],
                ]);
                $clip->forceFill(['files_expired_at' => now(), 'file_expiry_manifest' => null, 'cover_image_key' => null])->save();

                return ['done' => true, 'complete' => true];
            });
            $freed += (int) ($status['bytes'] ?? 0);
        } while (! $status['done']);

        return $status['complete'];
    }
}
