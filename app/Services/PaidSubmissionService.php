<?php

namespace App\Services;

use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class PaidSubmissionService
{
    private function remember(GenerationJob $job, Request $request, array $input): void
    {
        if (isset($input['song_change'])) return;
        $route = $request->route()?->getName();
        if (! in_array($route, GenerationRetryService::ROUTES, true)) {
            return;
        }
        $kind = match ($job->job_class) {
            GenerateCoverImageJob::class => 'cover', GenerateReelJob::class => 'reel',
            \App\Jobs\GenerateBedMusicJob::class => 'bed', default => 'song',
        };
        $cohort = $route === 'studio.audio.regenerate' ? $kind.'_regeneration' : $kind;
        $duration = null;
        if (in_array($kind, ['song', 'bed'], true)) {
            $settings = app(AdminSettingsService::class);
            $mode = $kind === 'bed'
                ? ($settings->get('lyria_bed_mode') ?: 'dev_pro_180')
                : \App\Services\AI\LyriaModeResolver::songMode($settings->get('lyria_song_mode'), (string) ($input['language'] ?? $job->clip->language),
                    isset($input['song_length']) ? \App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES[min(180, (int) $input['song_length'])] : ($input['pashto_mode'] ?? null));
            $duration = \App\Services\AI\LyriaModeResolver::resolve($mode, 'dev_pro_60')['duration_seconds'];
        } else {
            $duration = $job->clip->mediaAssets()->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])->where('is_primary', true)->where('lifecycle_status', 'ready')->value('duration_seconds');
        }
        // Persist the audio input in the initial encrypted snapshot, before any later failure.
        if ($route === 'studio.audio.regenerate') {
            $input['lyrics'] ??= $job->clip->lyrics_input ?? '';
        }
        $origin = $request->attributes->get('recovery_origin');
        if (! $origin && $route === 'create.song' && $request->hasSession()) {
            $link = $request->session()->get('recovery.'.$request->input('submission_token'));
            if (($link['owner'] ?? null) === $job->user_id && ($link['expires'] ?? 0) > time()) {
                $origin = $link['job'];
            }
        }
        $job->update(['progress_stage' => 'queued', 'retry_request' => ['route' => $route, 'input' => $input],
            'request_metadata' => [...($job->request_metadata ?? []), ...($origin ? ['recovery_of' => $origin] : []),
            ...($kind === 'song' && $request->attributes->get('recovery_origin') ? ['cover_retry_of'=>$origin] : []), 'progress_kind' => $cohort, 'requested_duration' => $duration, 'auto_cover_included' => $kind === 'song' && app(AdminSettingsService::class)->autoCoverEnabled()]]);
    }

    /** Claim a submitted action before any reservation or queue dispatch. */
    public function claim(Request $request, array $input, string $jobClass, ?Clip $clip = null, array $activeClasses = [], ?Closure $create = null): GenerationJob
    {
        $token = $request->validate(
            ['submission_token' => ['required', 'uuid']],
            ['submission_token.required' => __('Please refresh the page and try again.'), 'submission_token.uuid' => __('Please refresh the page and try again.')],
        )['submission_token'];
        ksort($input);
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, json_encode([
            (string) $request->user()->id, $request->path(), strtolower($token), $input,
        ], JSON_THROW_ON_ERROR))->toString();

        return DB::transaction(function () use ($request, $input, $id, $jobClass, $clip, $activeClasses, $create): GenerationJob {
            // Serialize creation only; this does not limit the user's active jobs.
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            // A current locking read sees the winner even under MySQL REPEATABLE READ.
            $existing = GenerationJob::query()->whereKey($id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            if ($clip && $activeClasses !== []) {
                $active = GenerationJob::query()->where('clip_id', $clip->id)
                    ->whereIn('job_class', $activeClasses)
                    ->whereIn('status', ['pending', 'running'])->lockForUpdate()->first();
                if ($active) {
                    return $active;
                }
            }
            if ($jobClass === GenerateReelJob::class) {
                app(ReelDailyLimit::class)->consume($user);
            }
            if ($create) {
                $job = $create($id);
                $this->remember($job, $request, $input);
                return $job;
            }
            $job = new GenerationJob([
                'user_id' => $request->user()->id, 'clip_id' => $clip->id,
                'job_class' => $jobClass,
                'ai_provider' => match ($jobClass) {
                    GenerateCoverImageJob::class => 'gemini',
                    GenerateReelJob::class => 'ffmpeg',
                    default => 'lyria',
                },
                'status' => 'pending', 'progress_pct' => 0, 'credits_reserved' => 0,
            ]);
            $job->id = $id;
            $job->progress_stage = 'queued';
            $job->save();
            $this->remember($job, $request, $input);

            return $job;
        });
    }
}
