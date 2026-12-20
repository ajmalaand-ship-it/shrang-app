<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class AdminSongPublication
{
    public function internalSongs(): Builder
    {
        return Clip::query()->whereIn('clips.user_id', ReportAccounts::internalIds())
            ->whereHas('generationJobs', fn (Builder $job) => $job->where('job_class', GenerateSongJob::class)
                ->whereColumn('generation_jobs.user_id', 'clips.user_id'));
    }

    public function enabled(): bool
    {
        return (bool) app(AdminSettingsService::class)->get('users_can_publish', true);
    }

    public function previousChoice(User $owner): ?string
    {
        return Clip::where('user_id', $owner->id)->whereNotNull('ai_metadata->creation_visibility')
            ->latest()->first(['ai_metadata'])?->ai_metadata['creation_visibility'] ?? null;
    }

    public function ownedSongs(User $owner): Builder
    {
        return Clip::where('clips.user_id', $owner->id)
            ->where(fn ($songs) => $songs->whereIn('id', $this->generated()->select('id'))
                ->orWhere(fn ($public) => $public->where('visibility', 'public')
                    ->whereHas('generationJobs', fn ($job) => $job->where('job_class', GenerateSongJob::class))))
            ->whereNotNull('lyrics_input')->where('lyrics_input', '!=', '');
    }

    public function manageable(): Builder
    {
        return $this->generated()->internalOwner();
    }

    private function generated(): Builder
    {
        return Clip::query()->readyForShowcase()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true))
            ->whereHas('mediaAssets', fn ($asset) => $asset->where('type', 'song_audio')
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready'))
            ->whereHas('generationJobs', fn ($job) => $job->where('job_class', GenerateSongJob::class)
                ->where('status', 'done')->whereColumn('generation_jobs.user_id', 'clips.user_id'));
    }

    public function eligible(): Builder
    {
        // The legacy publish command remains limited to the original admin catalog.
        return $this->manageable()->whereHas('user', fn ($user) => $user->where('role', 'admin')->where('is_active', true));
    }

    public function published(): Builder
    {
        return $this->eligible()->where('clips.visibility', 'public')->where('clips.lyrics_public', true);
    }

    public function newSongUpdates(Clip $clip, GenerationJob $job, bool $regenerating): array
    {
        if (! $regenerating && ($clip->ai_metadata['owner_public'] ?? false)) {
            $public = $this->enabled() && $clip->moderation_status === 'active'
                && ! $clip->filesUnavailable() && filled($clip->lyrics_input)
                && $clip->user_id === $job->user_id
                && $clip->user()->whereNotNull('email_verified_at')->where('is_active', true)->exists();

            return ['visibility' => $public ? 'public' : 'private', 'lyrics_public' => $public];
        }

        return ! $regenerating && $clip->status !== 'ready' && $clip->moderation_status === 'active'
            && ! $clip->filesUnavailable() && (string) $clip->user_id === (string) $job->user_id
            && User::whereKey($job->user_id)->whereIn('id', ReportAccounts::internalIds())->exists()
            ? ['visibility' => 'private', 'lyrics_public' => false]
            : [];
    }

    public function setVisibility(Clip $clip, string $visibility, User $actor): void
    {
        abort_unless($actor->isAdmin() || $actor->is($clip->user), 403);
        abort_unless(in_array($visibility, ['private', 'public'], true), 422);
        $storage = app(MediaStorageService::class);
        $move = DB::transaction(function () use ($clip, $visibility, $actor, $storage) {
            $owner = AccountWriteGuard::lock((string) $clip->user_id);
            $internal = ReportAccounts::internal($owner);
            abort_unless($internal || $actor->is($owner), 403);
            $public = $visibility === 'public';
            if ($public && $actor->is($owner)) {
                abort_unless($this->enabled() && $owner->email_verified_at && $owner->is_active, 403);
            }
            $songs = $actor->is($owner) ? $this->ownedSongs($owner)
                : ($public ? $this->manageable() : $this->internalSongs());
            $current = $songs
                ->where('user_id', $owner->id)->whereKey($clip->id)->lockForUpdate()->firstOrFail();
            if ($current->visibility === $visibility) {
                return null;
            }

            $metadata = $current->ai_metadata ?? [];
            $changes = ['visibility' => $visibility];
            $metadata['owner_public'] = $public && $owner->is($actor);
            if (! $public) {
                $changes['lyrics_public'] = false;
            }
            if ($public) {
                $audio = $current->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)
                    ->where('is_temp', false)->where('lifecycle_status', 'ready')->firstOrFail();
                abort_unless(Storage::disk($audio->storage_disk)->exists($audio->storage_key), 422);
                unset($metadata['admin_song_private']);
                $changes['lyrics_public'] = true;
                if ($internal && ! in_array($owner->role, User::SHOWCASE_TEAM_ROLES, true)) {
                    $current->feature()->firstOrCreate([], ['featured_by' => $actor->id, 'featured_at' => now()]);
                }
            } else {
                $metadata['admin_song_private'] = true;
                // Older internal accounts can have placements without a stored exemption.
                $current->forceFill(['file_retention_reset_at' => now()]);
                if ($internal) {
                    $this->unplace($current, $actor);
                }
            }
            $changes['ai_metadata'] = $metadata;
            $this->audit($current, $actor, $visibility);
            // Publication can serve private storage directly. On withdrawal, verify
            // legacy copies first and retire their public paths only after commit.
            if ($public) {
                $current->update($changes);

                return null;
            }
            $move = $storage->prepareClipMove($current, $changes, true);
            $storage->commitPreparedMove($move, $current, $changes);

            return $move;
        });

        if ($move) {
            $storage->finishPreparedMove($move);
        }
    }

    public function delete(Clip $clip, User $actor): void
    {
        abort_unless($actor->isAdmin(), 403);
        DB::transaction(function () use ($clip, $actor) {
            AccountWriteGuard::lock($clip->user_id);
            $current = $this->manageable()->whereKey($clip->id)->where('user_id', $clip->user_id)->lockForUpdate()->firstOrFail();
            abort_if($current->generationJobs()->whereIn('status', ['pending', 'running'])->exists(), 409);
            $this->unplace($current, $actor);
            $this->audit($current, $actor, 'delete');
            abort_unless(app(MediaStorageService::class)->deleteClipAssets($current), 409);
            $current->generationJobs()->delete();
            $current->delete();
        });
    }

    private function unplace(Clip $clip, User $actor): void
    {
        $clip->feature()->where('is_blocked', false)->delete();
        app(HomepageContent::class)->removePicks($clip, $actor);
    }

    private function audit(Clip $clip, User $actor, string $action): void
    {
        AuditLog::create([
            'actor_id' => $actor->id, 'actor_type' => $actor->isAdmin() ? 'admin' : 'system',
            'action' => (ReportAccounts::internal($clip->user) ? 'internal.song.' : 'owner.song.').$action, 'target_type' => 'clip', 'target_id' => $clip->id,
            'before' => ['visibility' => $clip->visibility],
            'after' => ['action' => $action, 'owner_action' => $actor->is($clip->user)], 'created_at' => now(),
        ]);
    }
}
