<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\Reels\ClipLyricTiming;
use App\Services\Reels\LyricTiming;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class SongTakes
{
    public static function primary(Clip $clip): MediaAsset
    {
        return self::songs($clip)->where('is_primary', true)->firstOrFail();
    }

    private static function songs(Clip $clip)
    {
        return $clip->mediaAssets()->where('user_id', $clip->user_id)->where('type', 'song_audio')
            ->where('lifecycle_status', 'ready')->where('is_temp', false);
    }

    public static function snapshot(Clip $clip, MediaAsset $audio, GenerationJob $job): array
    {
        if (isset($audio->metadata['take'])) {
            return Crypt::decrypt($audio->metadata['take']);
        }

        return [
            'edit' => $job->request_metadata['lyria_edit'] ?? null,
            'date' => ($job->completed_at ?? $job->created_at)->timestamp,
            'poem' => (string) $clip->lyrics_input,
            'words' => ClipLyricTiming::lyrics($clip),
        ];
    }

    public static function interaction(array $snapshot): ?string
    {
        if (empty($snapshot['edit']) || $snapshot['date'] <= now()->subDays(55)->timestamp) {
            return null;
        }
        try {
            return Crypt::decrypt($snapshot['edit'])['id'] ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function panel(Clip $clip, MediaAsset $audio): ?array
    {
        if ($audio->type !== 'song_audio' || $clip->status !== 'ready' || $clip->moderation_status !== 'active'
            || $clip->user_id !== auth()->id() || $clip->filesUnavailable()) {
            return null;
        }
        $job = $clip->generationJobs()->where('user_id', $clip->user_id)->where('status', 'done')->find($audio->generation_job_id);
        if (!$job || empty($job->request_metadata['lyria_edit'])) {
            return null;
        }
        $snapshot = self::snapshot($clip, $audio, $job);
        $lines = self::interaction($snapshot) ? LyricTiming::lines($snapshot['words']) : [];
        $state = $job->request_metadata['line_fix'] ?? [];
        $new = isset($state['candidate']) ? self::songs($clip)->find($state['candidate']) : null;
        $history = self::songs($clip)->where('generation_job_id', $job->id)->where('is_primary', false)
            ->latest()->get()->filter(fn ($asset) => isset($asset->metadata['take']));

        return compact('lines','state','new','history');
    }

    // Keep submission claims, decisions and version swaps serialized with account deletion.
    public static function write(string $user, string $clipId, string $audioId, \Closure $change): void
    {
        DB::transaction(function () use ($user, $clipId, $audioId, $change) {
            $owner = AccountWriteGuard::lock($user);
            abort_unless(OwnerSongs::enabled($owner, OwnerSongs::FIX), 403);
            $clip = Clip::where('user_id', $user)->where('status', 'ready')->where('moderation_status','active')
                ->lockForUpdate()->findOrFail($clipId);
            abort_if($clip->filesUnavailable(), 404);
            $audio = self::primary($clip);
            abort_unless($audio->id === $audioId, 409);
            $job = $clip->generationJobs()->where('user_id',$user)->where('status','done')
                ->lockForUpdate()->findOrFail($audio->generation_job_id);
            $metadata = $job->request_metadata;
            $metadata['line_fix'] = $change($clip,$audio,$job,$metadata['line_fix'] ?? []);
            $job->update(['request_metadata'=>$metadata]);
        });
    }

    public static function activate(Clip $clip, MediaAsset $audio, GenerationJob $job, string $id, bool $history): void
    {
        $next = self::songs($clip)->where('is_primary', false)->findOrFail($id);
        abort_unless(isset($next->metadata['take']) && ($history ? $next->generation_job_id === $job->id : !$next->generation_job_id),404);
        $snapshot = Crypt::decrypt($next->metadata['take']);
        abort_unless(is_file(app(MediaStorageService::class)->path($next)),404);
        $previous = self::snapshot($clip, $audio, $job);
        $audio->update(['is_primary'=>false, 'metadata'=>array_replace($audio->metadata ?? [], ['take'=>Crypt::encrypt($previous)])]);
        $next->update(['is_primary'=>true,'generation_job_id'=>$job->id]);
        $meta = $clip->ai_metadata ?? [];
        unset($meta['reel_lyric_timing_v1']);
        $meta['kept_words'] = $snapshot['words'];
        $meta['shortened_song'] = ['lyrics'=>$snapshot['words']];
        $clip->update(['lyrics_input'=>$snapshot['poem'], 'ai_metadata'=>$meta]);
    }
}
