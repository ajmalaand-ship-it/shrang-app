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
            $take = Crypt::decrypt($audio->metadata['take']);
            // Older splices retained the base job but replaced its interaction.
            // A different parent without a native digest cannot prove a whole return.
            if (empty($take['joined']) && !isset($take['native_sha256']) && ($take['edit'] ?? null) !== ($job->request_metadata['lyria_edit'] ?? null)) {
                $take['local_mix'] = true;
            }
            return $take;
        }

        $words = ClipLyricTiming::lyrics($clip);
        $attempt = collect($job->request_metadata['song_outbound_attempts'] ?? [])->last();
        if (!isset($clip->ai_metadata['kept_words']) && !empty($attempt['social_sections'])) {
            $original = \App\Services\LyricsFormatting::forSinging((string)$clip->lyrics_input);
            if ($clip->language === 'ps') $original = \App\Services\Pashto\SongShape::withoutHeading($original);
            $ordered = \App\Services\Pashto\SongShape::captions($original,$attempt['social_sections']);
            if ($ordered && count(LyricTiming::lines($ordered)) === count(LyricTiming::lines($attempt['lyrics'] ?? ''))
                && count(LyricTiming::lines($words)) !== count(LyricTiming::lines($ordered))) {
                $words = $ordered;
            }
        }

        return [
            ...(!empty($audio->metadata['local_part']) ? ['local_mix'=>true,'local_sha256'=>$audio->metadata['local_sha256']] : []),
            ...(isset($audio->metadata['line_mix'])
                ? [...decrypt($audio->metadata['line_mix']),'joined'=>true,'joined_sha256'=>$audio->metadata['joined_sha256']]
                : ['native_sha256'=>$audio->metadata['native_sha256']??null]),
            ...(isset($job->request_metadata['studio_timeline'])?['timeline'=>$job->request_metadata['studio_timeline']]:[]),
            ...(isset($job->request_metadata['studio_audit'])?['operations'=>[$job->request_metadata['studio_audit']]]:[]),
            'edit' => $job->request_metadata['lyria_edit'] ?? null,
            'date' => ($job->completed_at ?? $job->created_at)->timestamp,
            'poem' => (string) $clip->lyrics_input,
            'words' => $words,
        ];
    }

    public static function matchesAudio(array $take, MediaAsset $audio): bool
    {
        $path = app(MediaStorageService::class)->path($audio);
        if (!is_file($path) || !is_readable($path) || !filesize($path)) return false;
        if (isset($take['local_sha256'])) return hash_equals($take['local_sha256'],hash_file('sha256',$path));
        if (!empty($take['joined'])) return isset($take['joined_sha256'],$take['composition'])
            && hash_equals($take['joined_sha256'],hash_file('sha256',$path));
        // Legacy takes have no digest. Never infer one from the current file.
        return !isset($take['native_sha256']) || hash_equals($take['native_sha256'],hash_file('sha256',$path));
    }

    public static function interaction(array $snapshot): ?string
    {
        if (isset($snapshot['local_sha256']) || empty($snapshot['edit']) || $snapshot['date'] <= now()->subDays(55)->timestamp) {
            return null;
        }
        try {
            $id = Crypt::decrypt($snapshot['edit'])['id'] ?? null;
            return is_string($id) && trim($id) !== '' ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // The editor can align the written poem even when the singer supplied no order.
    // Keep this separate from the confirmed lyrics used by other features.
    public static function editWords(Clip $clip, array $take): string
    {
        if ($take['words'] !== '' || ($clip->ai_metadata['open_order_known'] ?? null) !== false) {
            return $take['words'];
        }
        return implode("\n", array_column(ClipLyricTiming::reelLines($clip), 'text'));
    }

    public static function panel(Clip $clip, MediaAsset $audio): ?array
    {
        if ($audio->type !== 'song_audio' || $clip->status !== 'ready' || $clip->moderation_status !== 'active'
            || $clip->user_id !== auth()->id() || $clip->filesUnavailable()) {
            return null;
        }
        $job = $clip->generationJobs()->where('user_id', $clip->user_id)->where('status', 'done')->find($audio->generation_job_id);
        if (!$job || ($job->request_metadata['effective_model'] ?? '') !== 'lyria-4' || empty($job->request_metadata['lyria_edit'])) {
            return null;
        }
        $snapshot = self::snapshot($clip, $audio, $job);
        if (auth()->user()->isAdmin() && !self::matchesAudio($snapshot,$audio)) return null;
        if (auth()->user()->isAdmin()) $snapshot['words'] = self::editWords($clip, $snapshot);
        $lines = self::interaction($snapshot) ? LyricTiming::lines($snapshot['words']) : [];
        if (!$lines) return null;
        $offset = 0;
        foreach (preg_split('/(?:\R\s*\R|\[[^\[\]\r\n]+\])/u', $snapshot['words']) as $group=>$stanza) {
            foreach (LyricTiming::lines($stanza) as $_) {
                $lines[$offset++]['group'] = $group;
            }
        }
        // Caption text flattens repeated choruses. Use the actual sung section boundaries when available.
        $attempt = collect($job->request_metadata['song_outbound_attempts'] ?? [])->last();
        $groups = [];
        foreach ($attempt['social_sections'] ?? [] as $group=>$section) {
            if (preg_match('/^\[[^]]+\] ([0-9, ]+)$/', $section, $matched)) {
                foreach (explode(',', $matched[1]) as $_) $groups[] = $group;
            }
        }
        if (count($groups) === count($lines)) {
            foreach ($groups as $offset=>$group) $lines[$offset]['group'] = $group;
        }
        $state = $job->request_metadata['line_fix'] ?? [];
        $new = isset($state['candidate']) ? self::songs($clip)->find($state['candidate']) : null;
        $history = self::songs($clip)->where('generation_job_id', $job->id)->where('is_primary', false)
            ->latest()->get()->filter(fn ($asset) => isset($asset->metadata['take']));

        return compact('lines','state','new','history') + ['local'=>!empty($snapshot['local_mix']),'joined'=>!empty($snapshot['joined'])];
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
