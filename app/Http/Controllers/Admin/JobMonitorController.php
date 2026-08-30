<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Services\FailurePresentationService;
use App\Services\GenerationAttentionState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JobMonitorController extends Controller
{
    public function index(Request $request, GenerationAttentionState $attentionState, FailurePresentationService $failurePresenter): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'running', 'done', 'failed', 'cancelled'])],
            'provider' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'type' => ['nullable', Rule::in(array_keys($this->jobTypes()))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $escapedSearch = addcslashes($search, '%_\\');

        $jobs = GenerationJob::query()
            ->with('user', 'clip')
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
            $job->setAttribute('operational_reason', $failurePresenter->jobOperationalReason($job->error_message, $job->status));
        });

        return view('pages.admin.jobs.index', [
            'jobs' => $jobs,
            'filters' => $filters,
            'providers' => ['lyria', 'gemini', 'ffmpeg'],
            'jobTypes' => $this->jobTypes(),
        ]);
    }

    public function retry(GenerationJob $job): RedirectResponse
    {
        if ($job->status !== 'failed') {
            return back()->with('error', 'Only failed jobs can be retried.');
        }

        return back()->with(
            'error',
            'This job cannot be safely retried because the complete original generation parameters are unavailable.'
        );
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
