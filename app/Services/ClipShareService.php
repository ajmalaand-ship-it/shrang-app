<?php

namespace App\Services;

use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Models\Clip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ClipShareService
{
    public function resolve(string $token): Clip
    {
        abort_unless(preg_match('/\A[a-f0-9]{24}\z/', $token), 404);

        return Clip::where('share_token', $token)->whereNull('file_expiry_started_at')->whereNull('files_expired_at')->where('status', 'ready')->where('moderation_status', 'active')
            ->whereHas('user', fn ($q) => $q->where('is_active', true))->firstOrFail();
    }

    public function ownerUrl(Clip $clip): string
    {
        return DB::transaction(function () use ($clip): string {
            $owner = AccountWriteGuard::lock((string) $clip->user_id);
            abort_unless($owner->is_active, 404);
            $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
            abort_unless(! $clip->filesUnavailable() && $clip->status === 'ready' && $clip->moderation_status === 'active', 404);
            if ($clip->visibility === 'public') {
                return route('player.show', $clip->slug);
            }
            if (! $clip->share_token) {
                do {
                    $token = bin2hex(random_bytes(12));
                } while (Clip::where('share_token', $token)->exists()
                    || AuditLog::where('action', 'clip.sharing.stopped')
                        ->where('before->share_digest', hash('sha256', $token))->exists());
                $clip->forceFill(['share_token' => $token])->save();
            }

            return route('player.share', ['share_token' => $clip->share_token]);
        });
    }

    public function stop(Clip $clip, MediaStorageService $storage, AdminSettingsService $settings): void
    {
        $move = null;
        try {
            $updatedSettings = DB::transaction(function () use ($clip, $storage, &$move): array {
                AccountWriteGuard::lock((string) $clip->user_id);
                // Homepage editors acquire these settings before locking clips.
                $homepage = AdminSetting::where('key', 'like', 'homepage_featured_%')
                    ->orderBy('key')->lockForUpdate()->get();
                $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
                if (! $clip->share_token && $clip->visibility !== 'public') {
                    return [];
                }

                $before = [
                    'visibility' => $clip->visibility,
                    'shared_by_link' => (bool) $clip->share_token,
                    'share_digest' => $clip->share_token ? hash('sha256', $clip->share_token) : null,
                    'discover_featured' => $clip->feature()->exists(),
                ];
                if ($clip->visibility === 'public') {
                    $move = $storage->prepareClipMove($clip, ['visibility' => 'private'], skipMissingSource: true);
                    $storage->commitPreparedMove($move);
                }

                $clip->forceFill(['share_token' => null, 'visibility' => 'private']);
                if ($clip->file_retention_exempt) {
                    $clip->forceFill(['file_retention_exempt' => false, 'file_retention_reset_at' => now()]);
                }
                $clip->save();
                $clip->feature()->delete();
                $keys = [];
                foreach ($homepage as $row) {
                    $selection = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
                    $hero = $selection['hero'] ?? null;
                    $songs = $selection['songs'] ?? [];
                    if ($hero !== $clip->id && ! in_array($clip->id, $songs, true)) {
                        continue;
                    }
                    $selection['hero'] = $hero === $clip->id ? null : $hero;
                    $selection['songs'] = array_values(array_diff($songs, [$clip->id]));
                    $row->update(['value' => json_encode($selection, JSON_THROW_ON_ERROR), 'updated_by' => $clip->user_id]);
                    $keys[] = $row->key;
                }
                AuditLog::create([
                    'actor_id' => $clip->user_id, 'actor_type' => 'system',
                    'action' => 'clip.sharing.stopped', 'target_type' => 'clip', 'target_id' => $clip->id,
                    'before' => $before + ['homepage_removed_from' => $keys],
                    'after' => ['visibility' => 'private', 'shared_by_link' => false, 'discover_featured' => false],
                    'created_at' => now(),
                ]);

                return $keys;
            });
        } catch (\Throwable $error) {
            $storage->discardPreparedMove($move);
            throw $error;
        }

        foreach ($updatedSettings as $key) {
            $settings->flush($key);
        }
        if ($move !== null) {
            try {
                DB::transaction(function () use ($clip, $storage, $move): void {
                    $current = Clip::whereKey($clip->id)->lockForUpdate()->first();
                    if ($current?->visibility === 'private') {
                        $storage->finishPreparedMove($move);
                    }
                });
            } catch (\Throwable) {
                Log::warning('Sharing stopped. Public media cleanup requires review.', ['clip_id' => $clip->id]);
            }
        }
    }
}
