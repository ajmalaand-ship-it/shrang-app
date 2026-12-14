<?php

namespace App\Services\AI;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AccountWriteGuard;
use App\Services\AudioValidationService;
use App\Services\GenerationOutcome;
use App\Services\LanguageService;
use App\Services\MediaStorageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Explicit console comparison only. No queue, cover, fallback, customer credits or public sharing. */
final class AdminMusicTrial
{
    public function __construct(
        private ElevenLabsProvider $provider,
        private MediaStorageService $media,
        private AudioValidationService $audio,
        private AIUsageTracker $usage,
    ) {}

    public function run(User $admin, int $slot, array $song): array
    {
        abort_unless(app()->runningInConsole() && $admin->isAdmin() && $admin->is_active, 403);
        $result = $this->provider->generateMusic(['user_id' => $admin->id, 'trial_slot' => $slot] + $song);
        $summary = array_diff_key($result, ['audio_data' => true, 'provider_exposure_key' => true]);
        if ($result['provider_request_blocked'] ?? false) {
            return $summary;
        }
        $jobId = null;
        try {
            if ($result['status'] === 'done') {
                [$summary['clip_id'], $jobId] = $this->store($admin, $song, $result);
            }
        } catch (Throwable) {
            $summary['status'] = 'failed';
            $summary['error'] = 'storage_error';
        }
        $this->usage->track([
            'user_id' => $admin->id, 'generation_job_id' => $jobId,
            'provider' => 'elevenlabs', 'model' => $result['model'], 'capability' => 'song',
            'duration_seconds' => $result['duration_seconds'], 'latency_ms' => $result['latency_ms'],
            'provider_exposure_key' => $result['provider_exposure_key'],
            'status' => $result['status'] === 'done' ? 'success' : 'error',
            'error_code' => $result['error'] ?? null,
        ]);

        return $summary;
    }

    private function store(User $admin, array $song, array $result): array
    {
        $disk = Storage::disk($this->media->writeDisk());
        $jobId = (string) Str::uuid();
        $key = "audio/$jobId.mp3";
        $bytes = $this->audio->decode($result['audio_data']);
        if (!$bytes || $disk->exists($key)) {
            throw new RuntimeException('Invalid trial audio.');
        }
        try {
            if (!$disk->put($key, $bytes) || !$probe = $this->audio->probeMp3($disk->path($key))) {
                throw new RuntimeException('Invalid trial output.');
            }
            return DB::transaction(function () use ($admin, $song, $result, $key, $jobId, $bytes, $probe) {
                $owner = AccountWriteGuard::lock($admin->id);
                abort_unless($owner->isAdmin() && $owner->is_active, 403);
                $clip = Clip::create([
                    'slug' => (string) Str::uuid(),
                    'user_id' => $owner->id, 'title' => $song['title'], 'language' => $song['language'],
                    'lyrics_input' => $song['original'], 'visibility' => 'private', 'lyrics_public' => false,
                    'script_direction' => app(LanguageService::class)->getDirection($song['language'])->value,
                    'status' => 'ready', 'moderation_status' => 'active',
                ]);
                $job = new GenerationJob([
                    'user_id' => $owner->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class,
                    'ai_provider' => 'elevenlabs', 'status' => 'done', 'attempts' => 1, 'progress_pct' => 100,
                    'started_at' => now()->subMilliseconds($result['latency_ms']), 'completed_at' => now(),
                    'audio_saved_at' => now(), 'credits_reserved' => 0, 'credits_charged' => 0,
                    'request_metadata' => [
                        'source' => GenerationOutcome::EXPERIMENT, 'language' => $song['language'],
                        'effective_model' => $result['model'], 'requested_duration' => $result['duration_seconds'],
                        'comparison_clip' => $song['comparison_clip'] ?? null,
                    ],
                    'provider_response' => ['status' => 'done', 'provider' => 'elevenlabs',
                        'duration_seconds' => $result['duration_seconds'], 'credits' => $result['credits']],
                ]);
                $job->id = $jobId;
                $job->saveOrFail();
                MediaAsset::create([
                    'generation_job_id' => $jobId, 'type' => 'song_audio', 'clip_id' => $clip->id,
                    'user_id' => $owner->id, ...$this->media->canonicalAssetAttributes($clip, $key),
                    'mime_type' => 'audio/mpeg', 'file_size_bytes' => strlen($bytes),
                    'duration_seconds' => (int) round($probe['duration_seconds']), 'is_primary' => true, 'is_temp' => false,
                ]);

                return [$clip->id, $jobId];
            });
        } catch (Throwable $error) {
            if (!MediaAsset::where('storage_key', $key)->exists()) {
                $disk->delete($key);
            }
            throw $error;
        }
    }
}
