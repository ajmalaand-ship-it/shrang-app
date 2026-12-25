<?php

namespace App\Services\AI;

use App\Jobs\MakePoemRecording;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\AudioValidationService;
use App\Services\GenerationOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class MusicLab
{
    public function __construct(
        private ElevenLabsProvider $provider,
        private ElevenLabsHelper $helper,
        private AudioValidationService $audio,
        private AIUsageTracker $usage,
    ) {}

    /** Link original assets in one transaction. Never rename, copy or delete audio. */
    public function importTrials(User $owner): int
    {
        abort_unless(app()->runningInConsole() && $owner->isAdmin(), 403);

        return DB::transaction(function () use ($owner) {
            $disk = Storage::disk(config('media.private_disk'));
            $jobs = GenerationJob::where('user_id', $owner->id)->where('ai_provider', 'elevenlabs')
                ->where('request_metadata->source', GenerationOutcome::EXPERIMENT)
                ->where('status', 'done')->lockForUpdate()->get();
            if ($jobs->count() !== 11) {
                throw new RuntimeException('Expected eleven original trials.');
            }
            $seen = [];
            foreach ($jobs as $job) {
                $clip = Clip::withoutGlobalScope('outside_music_lab')->where('user_id', $owner->id)
                    ->where('visibility', 'private')->where('status', 'ready')->findOrFail($job->clip_id);
                $asset = $clip->mediaAssets()->where('generation_job_id', $job->id)
                    ->where('storage_disk', config('media.private_disk'))->where('type', 'song_audio')
                    ->where('is_primary', true)->where('lifecycle_status', 'ready')->sole();
                if ($clip->filesUnavailable() || !preg_match('/^ElevenLabs (0[1-9]|10|11) /', $clip->title, $m)
                    || isset($seen[$m[1]]) || !$disk->exists($asset->storage_key)
                    || !hash_equals($asset->checksum_sha256, hash_file('sha256', $disk->path($asset->storage_key)))) {
                    throw new RuntimeException('Cannot verify private comparison.');
                }
                $seen[$m[1]] = true;
                $slot = (int) $m[1] === 11 ? ElevenLabsProvider::HELPER_TRIAL : (int) $m[1] - 1;
                MusicLabSong::firstOrCreate(['legacy_clip_id' => $clip->id], [
                    'admin_id' => $owner->id, 'title' => $clip->title, 'language' => $clip->language,
                    'source' => $clip->lyrics_input, 'seconds' => $asset->duration_seconds,
                    'measured_seconds' => $asset->duration_seconds, 'storage_key' => $asset->storage_key,
                    'checksum' => $asset->checksum_sha256, 'created_at' => $clip->created_at,
                    'status' => 'ready', 'exposure_key' => hash('sha256', 'elevenlabs:step6:'.$slot),
                ]);
            }

            return count($seen);
        });
    }

    public function estimate(int $seconds): string
    {
        $quote = app(LyriaPricing::class)->quote('elevenlabs', ElevenLabsProvider::MODEL, $seconds);

        return '$'.number_format($quote['micro_usd'] / 1000000, $seconds === 30 ? 3 : 2);
    }

    public function reviewCost(array $input): string
    {
        if ($input['provider'] !== 'gemini_tts') {
            return $this->estimate($input['seconds']);
        }
        $voice = isset($input['voice_source']) ? 0 : PoemVoice::quote(PoemVoice::units($input))['micro_usd'];
        $music = ($input['music'] ?? 'none') === 'new' ? PoemMusic::quote() : 0;

        return '$'.number_format(($voice + $music) / 1_000_000, 6);
    }

    public function make(User $admin, array $input): MusicLabSong
    {
        abort_unless($admin->isAdmin() && $admin->is_active && auth()->id() === $admin->id, 403);
        $voice = $input['provider'] === 'gemini_tts';
        if ($voice) {
            abort_unless(isset(PoemVoice::LANGUAGES[$input['language']]) && in_array($input['voice'], \App\Services\Narration::VOICES, true)
                && in_array($input['text_mode'], $input['language'] === 'fa_ir' ? ['written'] : ['written', 'marked'], true), 403);
        } else {
            abort_unless(isset(ElevenLabsHelper::LAB_LANGUAGES[$input['language']]) && $input['provider'] === 'elevenlabs', 403);
            $plan = $this->helper->plan($input, $input['seconds'], $input['helpers']);
        }
        $identity = hash('sha256', 'music-lab:'.$admin->id.':'.$input['submission']);
        $song = MusicLabSong::firstOrCreate(['exposure_key' => $identity], [
            'admin_id' => $admin->id, 'title' => $input['title'], 'language' => $input['language'],
            'seconds' => $input['seconds'], 'source' => $input['lyrics'], 'status' => 'pending',
        ]);
        if (!$song->wasRecentlyCreated) {
            return $song;
        }

        if ($voice) {
            try {
                dispatch(new MakePoemRecording($song->id, $input))->onQueue('default');
            } catch (Throwable) {
                $song->update(['status' => 'failed']);
            }

            return $song;
        }

        if ($input['language'] === 'ps' && in_array('harakat', $input['helpers'], true)) {
            try {
                // The 30-second shape preserves every line without Lyria section tags.
                // ElevenLabs supplies its own sections at the actual requested length.
                $prepared = app(\App\Services\Pashto\SingingPipeline::class)->prepare(
                    $song->source, 30, 'pashto_folk', 'male', ['user_id' => $admin->id],
                );
                $plan = $this->helper->plan($input, $input['seconds'], $input['helpers'], $prepared['lyrics']);
                $vocals = in_array('sections', $input['helpers'], true)
                    ? array_slice($plan['chunks'], 1, -1)
                    : $plan['chunks'];
                foreach ($vocals as $chunk) {
                    if (!preg_match('/[\x{064B}-\x{0652}]/u', $chunk['text'])) {
                        throw new RuntimeException('Missing Pashto marks.');
                    }
                }
            } catch (Throwable) {
                MusicLabFailure::record($song, ['reason' => 'marking', 'fields' => []]);
                $song->update(['status' => 'failed']);

                return $song;
            }
        }

        $result = $this->provider->lab($song, $plan);
        if (empty($result['provider_request_blocked'])) {
            $this->usage->track([
                'user_id' => $admin->id, 'provider' => 'elevenlabs', 'model' => ElevenLabsProvider::MODEL,
                'capability' => 'song', 'provider_exposure_key' => $identity,
                'duration_seconds' => $song->seconds, 'latency_ms' => $result['latency_ms'],
                'status' => $result['status'] === 'done' ? 'success' : 'error',
                'error_code' => $result['error'] ?? null,
            ]);
        }
        if ($result['status'] !== 'done') {
            MusicLabFailure::record($song, $result['diagnostic'] ?? ['reason' => 'blocked', 'fields' => []]);
            $song->update(['status' => ($result['error'] ?? '') === 'refused' ? 'refused' : 'failed']);

            return $song;
        }
        return $this->storeRecording($song, $result);
    }

    public function storeRecording(MusicLabSong $song, array $result): MusicLabSong
    {
        $disk = Storage::disk(config('media.private_disk'));
        $path = 'admin/music-lab/'.$song->id.'.mp3';
        try {
            $bytes = $this->audio->decode($result['audio_data']);
            if (!$bytes || !$disk->put($path, $bytes, 'private') || !$probe = $this->audio->probeMp3($disk->path($path))) {
                throw new RuntimeException('Invalid output.');
            }
            $song->update([
                'storage_key' => $path, 'checksum' => hash('sha256', $bytes),
                'measured_seconds' => (int) round($probe['duration_seconds']), 'status' => 'ready',
            ]);
        } catch (Throwable) {
            if ($song->refresh()->status !== 'ready') {
                MusicLabFailure::record($song, ['reason' => 'audio', 'fields' => ['HTTP' => $result['http_status'] ?? 200]]);
                $disk->delete($path);
                $song->update(['status' => 'failed']);
            }
        }

        return $song;
    }
}
