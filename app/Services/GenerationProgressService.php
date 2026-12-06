<?php

namespace App\Services;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use Illuminate\Support\Facades\Cache;

final class GenerationProgressService
{
    public function kind(GenerationJob $job): string
    {
        return match ($job->job_class) {
            GenerateBedMusicJob::class => 'bed',
            GenerateCoverImageJob::class => 'cover',
            GenerateReelJob::class => 'reel',
            default => 'song',
        };
    }

    public function typicalRange(GenerationJob $job): ?array
    {
        $metadata = $job->request_metadata ?? [];
        $mode = $metadata['progress_mode'] ?? $metadata['mode'] ?? null;
        $cohort = $metadata['progress_kind'] ?? null;
        if (! is_string($mode) || ! is_string($cohort)) {
            return null;
        }
        $withCover = (bool)($metadata['auto_cover_included'] ?? false);
        $range = Cache::remember('progress:timing:v2:'.hash('sha256', $job->job_class.'|'.$cohort.'|'.$mode.'|'.(int)$withCover), 300, function () use ($job, $mode, $cohort, $withCover) {
            $durations = GenerationJob::query()->where('job_class', $job->job_class)->where('status', 'done')
                ->whereBetween('completed_at', [now()->subDays(30), now()])
                ->where('request_metadata->progress_kind', $cohort)
                ->where(function ($query) use ($mode) {
                    $query->where('request_metadata->progress_mode', $mode)
                        ->orWhere(fn ($q) => $q->whereNull('request_metadata->progress_mode')->where('request_metadata->mode', $mode));
                })->get()->filter(fn($row)=>(bool)($row->request_metadata['auto_cover_included']??false)===$withCover)->map(function($row)use($withCover){
                    $end=$row->completed_at;
                    if($withCover){
                        $cover=app(SongCoverService::class)->forAudio($row);
                        $cap=($row->audio_saved_at??$end)->copy()->addSeconds(60);
                        $coverEnd=$cover?->completed_at??$cap;
                        $end=$end->max($coverEnd->min($cap));
                    }
                    return $row->created_at->diffInSeconds($end,false);
                })
                ->filter(fn ($seconds) => $seconds >= 0)->sort()->values();
            $n = $durations->count();

            return $n < 10 ? false : ['p50' => (int) ceil($durations[(int) ceil(.5 * $n) - 1]),
                'p75' => (int) ceil($durations[(int) ceil(.75 * $n) - 1]), 'samples' => $n];
        });

        return $range ?: null;
    }

    public function released(GenerationJob $job): bool
    {
        return CreditReservation::where('generation_job_id', $job->id)->where('status', 'released')->whereNotNull('released_at')->exists()
            && ! CreditTransaction::where('reference_id', $job->id)->where('type', 'debit')->exists();
    }

    public function payload(GenerationJob $job): array
    {
        $kind = $this->kind($job);
        $stage = match ($job->status) {
            'done' => 'done', 'failed' => 'failed',
            default => $job->progress_stage ?? ($job->status === 'pending' ? 'queued' : 'generating'),
        };
        $cover = $kind === 'song' && ($job->request_metadata['auto_cover_included'] ?? false) ? app(SongCoverService::class)->forAudio($job) : null;
        $withCover = $kind === 'song' && (($job->request_metadata['auto_cover_included'] ?? false) || $cover);
        $audioSavedAt = $job->audio_saved_at ?? $job->completed_at;
        $graceExpired = $audioSavedAt && $audioSavedAt->lte(now()->subSeconds(60));
        $waitingForCover = $withCover && $job->status === 'done' && (!$cover || in_array($cover->status,['pending','running'],true)) && !$graceExpired;
        $displayStatus = $waitingForCover ? 'running' : $job->status;
        $busy = in_array($displayStatus, ['pending', 'running'], true);
        $end = $busy ? now() : ($job->completed_at ?? now());
        $elapsed = max(0, (int) $job->created_at->diffInSeconds($end, false));
        $typical = $this->typicalRange($job);
        $delayedAfter = $typical ? 2 * $typical['p75'] : 300;
        $delayed = $busy && $elapsed > $delayedAfter;
        $failure = $job->status === 'failed' && $job->clip ? app(FailurePresentationService::class)->forClip($job->clip, $job) : null;
        $labels = __('ui.progress');
        $steps = null;
        if ($withCover) {
            $audioDone = $job->status === 'done';
            $saving = $job->progress_stage === 'saving';
            $coverState = match($cover?->status) {
                'done'=>'done', 'failed'=>'failed', 'running'=>in_array($cover->progress_stage,['generating','saving'],true)?'current':'waiting', default=>'waiting',
            };
            $steps = [
                ['id'=>'queued','label'=>__('ui.covers.received'),'state'=>$job->status==='pending'?'current':'done'],
                ['id'=>'generating','label'=>__('ui.covers.composing'),'state'=>$audioDone || $saving?'done':($job->status==='failed'?'failed':($job->status==='running'?'current':'waiting'))],
                ['id'=>'painting','label'=>__('ui.covers.painting'),'state'=>$coverState],
                ['id'=>'saving','label'=>__('ui.covers.saving_song'),'state'=>$audioDone?'done':($saving?'current':'waiting')],
                ['id'=>'done','label'=>__('ui.covers.ready_play'),'state'=>$audioDone && !$waitingForCover?'done':'waiting'],
            ];
        }
        $result = $job->clip_id ? route('studio.show', $job->clip_id).match ($kind) {
            'cover' => '#studio-cover', 'reel' => '#studio-reel-player', default => '',
        } : null;
        // Admins can inspect progress without broadening private Studio permissions.
        if (auth()->user()?->isAdmin() && auth()->id() !== $job->user_id) {
            $result = route('admin.clips.index');
        }

        $failureMessage = $failure ? __($failure['reason_key']) : null;
        if ($failure && $kind === 'song' && (int) ($job->request_metadata['requested_duration'] ?? 0) === 30
            && GenerationErrorCatalog::code($job->error_message) === 'provider_rejected') {
            $original = (string) ($job->retry_request['input']['lyrics'] ?? $job->clip?->lyrics_input);
            if (SongContentRetry::words($original) > app(AdminSettingsService::class)->lyricWordLimits()[30]) {
                $failureMessage .= ' Tip: try 60 seconds — it handles longer lyrics much better.';
            }
        }

        return [
            'id' => $job->id, 'status' => $job->status, 'display_status'=>$displayStatus, 'audio_status'=>$job->status, 'cover_status'=>$cover?->status, 'steps'=>$steps, 'included_cover'=>app(SongCoverService::class)->isIncluded($job), 'progress_stage' => $stage,
            'failed_stage' => $job->request_metadata['failed_progress_stage'] ?? 'generating',
            'kind' => $kind, 'elapsed_seconds' => $elapsed, 'created_at' => $job->created_at->toIso8601String(),
            'typical_range' => $typical, 'delayed_after_seconds' => $delayedAfter, 'delayed' => $delayed,
            'status_text' => $waitingForCover ? ($cover?->status==='running' ? __('ui.covers.painting') : __('ui.covers.waiting_cover')) : ($delayed ? $labels['still_working'] : ($labels['stages'][$stage] ?? $labels['composing'][$kind])),
            'title' => $labels[$displayStatus === 'done' ? 'ready' : ($displayStatus === 'failed' ? 'failed' : 'creating')][$kind],
            'failure_presentation' => $failure ? ['message' => $failureMessage, 'help_url' => $failure['help_url'], 'credits_released' => $this->released($job), 'credits_message' => __($failure['billing_key'])] : null,
            'result_url' => $job->status === 'done' ? $result : null,
            'can_retry' => $job->status === 'failed' && $job->user_id === auth()->id() && (bool) $job->retry_request,
        ];
    }
}
