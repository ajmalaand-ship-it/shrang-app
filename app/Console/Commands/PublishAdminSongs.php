<?php

namespace App\Console\Commands;

use App\Models\Clip;
use App\Services\AccountWriteGuard;
use App\Services\AdminSongPublication;
use App\Services\FileRetention;
use App\Services\SongTestStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class PublishAdminSongs extends Command
{
    protected $signature = 'songs:publish-admin-library {--apply}';

    protected $description = 'Publish existing finished admin-generated songs with ready audio';

    public function handle(AdminSongPublication $publication, SongTestStore $tests): int
    {
        $excluded = collect($tests->groups($tests->read()))
            ->flatMap(fn (array $group) => array_column($group['songs'] ?? [], 'clip'))->unique()->all();
        $eligible = $publication->eligible()->whereNotIn('clips.id', $excluded)
            ->where(fn ($query) => $query->whereNull('clips.ai_metadata->admin_song_private')
                ->orWhere('clips.ai_metadata->admin_song_private', false))
            ->where(fn ($query) => $query->where('clips.visibility', 'private')
                ->orWhere(fn ($public) => $public->where('clips.visibility', 'public')->where('clips.lyrics_public', false)));

        $published = $lyrics = $missing = 0;
        foreach ((clone $eligible)->select(['clips.id', 'clips.user_id', 'clips.visibility'])->lazyById() as $clip) {
            $count = function (Clip $current) use (&$published, &$lyrics, &$missing): void {
                $audio = $current->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)
                    ->where('is_temp', false)->where('lifecycle_status', 'ready')->first();
                if (! $audio || ! Storage::disk($audio->storage_disk)->exists($audio->storage_key)) {
                    $missing++;
                    return;
                }
                $wasPrivate = $current->visibility === 'private';
                if ($this->option('apply')) {
                    // Catalog publication retains the managed file location and Laravel access checks.
                    Clip::query()->whereKey($current->id)->toBase()->update(['visibility' => 'public', 'lyrics_public' => true]);
                }
                $wasPrivate ? $published++ : $lyrics++;
            };
            if (! $this->option('apply')) {
                $count($clip);
                continue;
            }
            DB::transaction(function () use ($eligible, $clip, $count): void {
                AccountWriteGuard::lock((string) $clip->user_id);
                $current = (clone $eligible)->whereKey($clip->id)->lockForUpdate()->first();
                if ($current) {
                    $count($current);
                }
            });
        }
        if ($this->option('apply') && ($published || $lyrics)) {
            app(FileRetention::class)->syncExemptions();
        }

        $this->info(($this->option('apply') ? 'Published' : 'Would publish').": {$published}");
        $this->line("Already-public lyrics updated or eligible: {$lyrics}. Missing audio skipped: {$missing}.");

        return self::SUCCESS;
    }
}
