<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Services\Pashto\Automatic;
use App\Models\GenerationJob;
use App\Models\AiUsageLog;
use App\Services\GenerationOutcome;
use App\Services\FailurePresentationService;
use App\Services\GenerationAttentionState;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\Response;

class JobMonitorController extends Controller
{
    public function automatic(Request $request)
    {
        $data=$request->validate(['styles'=>'required|array|min:1','styles.*'=>['distinct',Rule::in(Automatic::STYLES)]]);
        \App\Models\AdminSetting::updateOrCreate(['key'=>Automatic::KEY],[
            'value'=>json_encode(array_values($data['styles'])), 'cast'=>'json','group'=>'ai',
            'label'=>__('automatic.switch',[],'en'),'is_public'=>false,'updated_by'=>$request->user()->id,'updated_at'=>now(),
        ]);
        app(\App\Services\AdminSettingsService::class)->flush(Automatic::KEY);
        return back();
    }

    public function review(Request $request)
    {
        $file=storage_path('app/private/automatic-review.json');
        abort_unless(is_file($file) && filemtime($file)>now()->subDays(7)->timestamp,404);
        $review=json_decode(file_get_contents($file),true);
        abort_unless(($review['owner']??null)===$request->user()->id,404);
        return response()->view('pages.admin.jobs.automatic',compact('review'))
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex');
    }

    public function index(Request $request, GenerationAttentionState $attentionState, FailurePresentationService $failurePresenter): Response
    {
        $filters = $request->validate([
            'source' => ['nullable', Rule::in(['live', GenerationOutcome::EXPERIMENT])],
            'status' => ['nullable', Rule::in(['pending', 'running', 'done', 'failed', 'cancelled'])],
            'provider' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'type' => ['nullable', Rule::in(array_keys($this->jobTypes()))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $escapedSearch = addcslashes($search, '%_\\');

        $jobs = GenerationJob::query()
            ->with('user', 'clip')
            ->when($request->query('section') === 'failed_today', function ($query) {
                $now = now();
                $query->where('status', 'failed')
                    ->whereRaw('COALESCE(completed_at, updated_at, created_at) BETWEEN ? AND ?', [$now->copy()->startOfDay(), $now]);
            })
            ->when(($filters['source'] ?? null) === 'live', fn ($q) => GenerationOutcome::live($q))
            ->when(($filters['source'] ?? null) === GenerationOutcome::EXPERIMENT, fn ($q) => $q->where('request_metadata->source', GenerationOutcome::EXPERIMENT))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['provider'] ?? null, fn ($q, $provider) => $q->where('ai_provider', $provider))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('job_class', $this->jobTypes()[$type]))
            ->when($search !== '', fn ($q) => $q->where(function ($query) use ($escapedSearch) {
                $query->where('id', 'like', $escapedSearch.'%')
                    ->orWhere('clip_id', 'like', $escapedSearch.'%')
                    ->orWhereHas('clip', fn ($clip) => $clip->where('title', 'like', $escapedSearch.'%'));
            }))
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        $jobs->getCollection()->each(function (GenerationJob $job) use ($attentionState, $failurePresenter): void {
            $job->setAttribute('attention_state', $attentionState->forJob($job));
            $job->setAttribute('operational_reason', \App\Services\JobFailureDetails::summary($job, $failurePresenter));
        });

        $usageByJob = AiUsageLog::query()->whereIn('generation_job_id', $jobs->getCollection()->modelKeys())
            ->orderBy('created_at')
            ->get(['generation_job_id', 'provider', 'model', 'finish_reason', 'capability', 'status', 'error_code', 'latency_ms', 'provider_cost_usd', 'created_at'])
            ->groupBy('generation_job_id');

        return response()->view('pages.admin.jobs.index', [
            'jobs' => $jobs,
            'usageByJob' => $usageByJob,
            'attemptNotes' => $usageByJob->map(fn ($entries) => $entries->whereIn('status',['error','timeout'])->values())->filter(fn ($entries) => $entries->isNotEmpty()),
            'filters' => $filters,
            'providers' => ['lyria', 'gemini', 'ffmpeg'],
            'jobTypes' => $this->jobTypes(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function jobTypes(): array
    {
        return [
            'song' => GenerateSongJob::class,
            'bed' => GenerateBedMusicJob::class,
            'cover' => GenerateCoverImageJob::class,
            'reel' => GenerateReelJob::class,
        ];
    }
}
