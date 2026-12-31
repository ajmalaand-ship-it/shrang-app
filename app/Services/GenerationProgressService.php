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
        $range = Cache::remember('progress:timing:v3:'.hash('sha256', $job->job_class.'|'.$cohort.'|'.$mode), 300, function () use ($job, $mode, $cohort) {
            $durations = GenerationJob::query()->where('job_class', $job->job_class)->where('status', 'done')
                ->whereBetween('completed_at', [now()->subDays(30), now()])
                ->where('request_metadata->progress_kind', $cohort)
                ->where(function ($query) use ($mode) {
                    $query->where('request_metadata->progress_mode', $mode)
                        ->orWhere(fn ($q) => $q->whereNull('request_metadata->progress_mode')->where('request_metadata->mode', $mode));
                })->get()->map(fn (GenerationJob $row) => $row->created_at->diffInSeconds($row->completed_at, false))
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
        $spoken = isset($job->request_metadata['narration']);
        $stage = match ($job->status) {
            'done' => 'done', 'failed' => 'failed',
            default => $job->progress_stage ?? ($job->status === 'pending' ? 'queued' : 'generating'),
        };
        $cover = $kind === 'song' && ($job->request_metadata['auto_cover_included'] ?? false) ? app(SongCoverService::class)->forAudio($job) : null;
        $displayStatus = $job->status;
        $busy = in_array($displayStatus, ['pending', 'running'], true);
        $end = $busy ? now() : ($job->completed_at ?? now());
        $elapsed = max(0, (int) $job->created_at->diffInSeconds($end, false));
        $typical = $this->typicalRange($job);
        $delayedAfter = $typical ? 2 * $typical['p75'] : 300;
        $delayed = $busy && $elapsed > $delayedAfter;
        $failure = $job->status === 'failed' && $job->clip ? app(FailurePresentationService::class)->forClip($job->clip, $job) : null;
        $labels = array_replace_recursive(__('ui.progress', [], 'en'), __('ui.progress'));
        $result = $job->clip_id ? route('studio.show', $job->clip_id).match ($kind) {
            'cover' => '#studio-cover', 'reel' => '#studio-reel-player', default => '',
        } : null;
        if ($job->status === 'done' && ($job->request_metadata['scene_style'] ?? '') === Reels\ReelScenes::WIDE
            && StudioAccess::enabled(auth()->user())) {
            $asset = $job->clip?->mediaAssets()->finishedReels()->where('generation_job_id',$job->id)->first();
            if ($asset) $result = route('studio.show',$job->clip_id).'#watch-'.$asset->id;
        }
        if ($job->status === 'done' && isset($job->request_metadata['studio_change']) && auth()->user()?->isAdmin()) {
            $result = StudioChange::destination($job);
        }
        // Admins can inspect progress without broadening private Studio permissions.
        if (auth()->user()?->isAdmin() && auth()->id() !== $job->user_id) {
            $result = route('admin.clips.index');
        }

        $refused = in_array($job->request_metadata['scene_style'] ?? '', ['living_cover', 'music_video'], true)
            && Reels\SceneFailure::refused($job->request_metadata['scene_error'] ?? []);
        $failureMessage = $failure ? __($failure['reason_key']) : null;
        if ($failure && isset($job->request_metadata['studio_change'])) {
            $failureMessage = StudioChange::failure($job);
        } elseif ($failure && $kind === 'reel' && $job->error_message === 'alignment_failed') {
            $failureMessage = __('ui.errors.error_alignment_failed');
        } elseif ($failure && isset($job->request_metadata['scene_style'])) {
            $failureMessage = $refused && $this->released($job) ? __('scenes.refused') : __('scenes.failed');
        }
        if ($failure && $kind === 'song' && (int) ($job->request_metadata['requested_duration'] ?? 0) === 30
            && GenerationErrorCatalog::code(JobFailureDetails::evidence($job)) === 'provider_rejected') {
            $original = (string) ($job->retry_request['input']['lyrics'] ?? $job->clip?->lyrics_input);
            if (SongContentRetry::words($original, $job->retry_request['input']['language'] ?? $job->clip?->language) > app(AdminSettingsService::class)->lyricWordLimits()[30]) {
                $failureMessage .= ' '.__('ui.progress.long_lyrics_tip');
            }
        }

        $preview=!empty($job->request_metadata['studio_preview']);
        $action=$job->request_metadata['studio_change']['action']??'';
        $task=null;
        if ($preview && $action!=='another') {
            $fields=isset($job->request_metadata['studio_fields'])?decrypt($job->request_metadata['studio_fields']):[];
            $task=match ($action) {
                'vocals','instrumental','isolate'=>$action,
                'prepend','lines','extend_ending','omitted'=>'longer',
                'passage','beginning','break','chorus','ending'=>'part',
                'add','remove','swap'=>'instrument',
                default=>in_array($fields['direction']??'',['soft','lively'],true)?$fields['direction']:'music',
            };
        }
        $steps = null;
        if (!$spoken && in_array($kind, ['song','bed'], true)) {
            $names = ['queued'=>'waiting'];
            if ($kind === 'song' && in_array($action, ['', 'another','lines','omitted'], true)) {
                $names['preparing'] = 'preparing';
            }
            $names['generating']='making';
            if (isset($job->request_metadata['voice_finish'])) $names['removing']='removing';
            $names += [ 'saving'=>'saving', 'done'=>'ready'];
            $current = $job->status === 'failed' ? ($job->request_metadata['failed_progress_stage'] ?? 'generating') : $stage;
            $steps = [];
            $past = true;
            foreach ($names as $id=>$key) {
                if ($id === 'queued' && $current !== 'queued') continue;
                if ($current === $id) $past = false;
                $steps[] = ['id'=>$id, 'label'=>__('preview.'.$key),
                    'state'=>$past || $stage === 'done' ? 'done' : ($current !== $id ? 'waiting' : ($stage === 'failed' ? 'failed' : 'current'))];
            }
        }
        $released=$failure && $this->released($job);
        if ($released && $preview && $action!=='fix' && ($job->request_metadata['studio_problem']??null)==='refused') {
            $failureMessage.=' '.__($failure['billing_key']);
        }
        $studioTask=$task ? __('preview.working_'.$task) : null;
        if ($failure && isset($job->request_metadata['voice_finish'])) {
            $failureMessage = __('preview.voice_failed');
        }
        $balance=$failure && auth()->id()===$job->user_id
            ? InterfaceFormat::number(app(CreditService::class)->spendableBalance($job->user->fresh())) : null;
        return [
            'balance_after_failure'=>$balance,'studio_task'=>$studioTask,
            'id' => $job->id, 'status' => $job->status, 'display_status'=>$displayStatus, 'audio_status'=>$job->status, 'cover_status'=>$cover?->status, 'steps'=>$steps, 'included_cover'=>app(SongCoverService::class)->isIncluded($job), 'progress_stage' => $stage,
            'failed_stage' => $job->request_metadata['failed_progress_stage'] ?? 'generating',
            'kind' => $kind, 'elapsed_seconds' => $elapsed, 'created_at' => $job->created_at->toIso8601String(),
            'typical_range' => $typical, 'delayed_after_seconds' => $delayedAfter, 'delayed' => $delayed,
            'status_text' => isset($names[$stage]) ? __('preview.'.$names[$stage]) : ($spoken && $busy ? __('narration.working') : ($delayed ? $labels['still_working'] : ($labels['stages'][$stage] ?? $labels['composing'][$kind]))),
            'title' => $task && $displayStatus!=='done' ? __('preview.'.($failure?'failed':'working_'.$task)) : ($spoken ? __('narration.'.($displayStatus === 'done' ? 'ready' : ($displayStatus === 'failed' ? 'failed' : 'working'))) : $labels[$displayStatus === 'done' ? 'ready' : ($displayStatus === 'failed' ? 'failed' : 'creating')][$kind]),
            'failure_presentation' => $failure ? ['recovery' => $failure['recovery'] ?? null, 'known_work' => isset($failure['known_work_job']), 'message' => $failureMessage, 'help_url' => $preview?null:$failure['help_url'], 'credits_released' => $released, 'credits_message' => $preview && (!$released || in_array($job->request_metadata['studio_problem']??'',['failed','incompatible','refused','foreign','preserve'],true)) ? null : __($failure['billing_key'])] : null,
            'result_url' => $job->status === 'done' ? $result : null,
            'can_retry' => !isset($job->request_metadata['studio_change']) && !$refused && ($failure['recovery']['action'] ?? 'retry') === 'retry' && !isset($failure['known_work_job']) && $job->status === 'failed' && $job->user_id === auth()->id() && GenerationRetryService::hasReplay($job),
        ];
    }
}
