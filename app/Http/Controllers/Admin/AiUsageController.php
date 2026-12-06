<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\GenerationJob;
use App\Jobs\GenerateSongJob;
use App\Services\GenerationErrorCatalog;
use App\Services\FailurePresentationService;
use App\Services\GenerationOutcome;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AiUsageController extends Controller
{
    public function index(Request $request, FailurePresentationService $failurePresenter): View
    {
        $filters = $request->validate([
            'exclude_admin_test' => ['sometimes', 'boolean'],
            'provider' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'capability' => ['nullable', Rule::in(['song', 'bed', 'voice', 'cover', 'transcribe', 'lyrics'])],
            'status' => ['nullable', Rule::in(['success', 'error', 'timeout'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $exclude = $request->boolean('exclude_admin_test', true);
        $excludeAccounts = fn ($query) => $query->when($exclude, fn ($query) => $query
            ->whereDoesntHave('user', fn ($user) => $user->where('role', 'admin')->orWhere('is_test', true)));
        $excludeTaggedUsage = fn ($query) => $query->whereDoesntHave('generationJob',
            fn ($job) => $job->where('request_metadata->source', GenerationOutcome::EXPERIMENT));
        $today = today();
        $week = now()->startOfWeek();
        $aggregate = $excludeTaggedUsage($excludeAccounts(AiUsageLog::query()))->selectRaw(
            'COUNT(*) total_calls,
             AVG(latency_ms) avg_latency_ms,
             SUM(created_at >= ?) week_calls,
             SUM(created_at >= ?) today_calls,
             SUM(provider_cost_usd IS NOT NULL) cost_records,
             SUM(CASE WHEN provider_cost_usd IS NOT NULL THEN provider_cost_usd END) total_cost_usd,
             SUM(created_at >= ? AND provider_cost_usd IS NOT NULL) week_cost_records,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd END) week_cost_usd,
             SUM(created_at >= ? AND provider_cost_usd IS NOT NULL) today_cost_records,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd END) today_cost_usd',
            [$week, $today, $week, $week, $today, $today]
        )->first();
        $stats = [
            'total_calls' => (int) $aggregate->total_calls,
            'total_errors' => $excludeAccounts(GenerationOutcome::real())->count(),
            'avg_latency_ms' => (int) $aggregate->avg_latency_ms,
            'week_calls' => (int) $aggregate->week_calls,
            'today_calls' => (int) $aggregate->today_calls,
            'cost_records' => (int) $aggregate->cost_records,
            'total_cost_usd' => $aggregate->total_cost_usd,
            'week_cost_records' => (int) $aggregate->week_cost_records,
            'week_cost_usd' => $aggregate->week_cost_usd,
            'today_cost_records' => (int) $aggregate->today_cost_records,
            'today_cost_usd' => $aggregate->today_cost_usd,
        ];

        $since = isset($filters['date_from']) ? \Illuminate\Support\Carbon::parse($filters['date_from']) : null;
        $before = isset($filters['date_to']) ? \Illuminate\Support\Carbon::parse($filters['date_to'])->addDay() : null;
        $outcomes = $excludeAccounts(GenerationOutcome::real($since, $before))
            ->when($filters['provider'] ?? null, fn ($q, $provider) => $q->where('ai_provider', $provider))
            ->when($filters['capability'] ?? null, function ($q, $capability) {
                $class = match ($capability) {
                    'song' => \App\Jobs\GenerateSongJob::class, 'bed' => \App\Jobs\GenerateBedMusicJob::class,
                    'cover' => \App\Jobs\GenerateCoverImageJob::class, default => null,
                };
                $q->where('job_class', $class ?? '');
            })
            ->when(($filters['status'] ?? null) === 'success', fn ($q) => $q->whereRaw('1 = 0'))
            ->when(($filters['status'] ?? null) === 'timeout', fn ($q) => $q->where('status', 'failed')->where('error_message', 'timeout'))
            ->orderByRaw('coalesce(completed_at, started_at, created_at) desc')->paginate(30, ['*'], 'outcomes')->withQueryString();

        $usage = $excludeTaggedUsage($excludeAccounts(AiUsageLog::query()))
            ->with(['user', 'generationJob.clip'])
            ->where('status', 'success')
            ->when($filters['provider'] ?? null, fn ($q, $provider) => $q->where('provider', $provider))
            ->when($filters['capability'] ?? null, fn ($q, $capability) => $q->where('capability', $capability))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', $date.' 00:00:00'))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->where('created_at', '<=', $date.' 23:59:59'))
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString();
        $usage->getCollection()->each(fn (AiUsageLog $log) => $log->setAttribute(
            'operational_reason',
            $failurePresenter->operationalReason($log->error_code, $log->status),
        ));

        $refusals = [];
        $recovered = ['same' => 0, 'shortened' => 0];
        $songs = $excludeAccounts(GenerationOutcome::live(GenerationJob::query()))
            ->where('job_class', GenerateSongJob::class)
            ->where('completed_at', '>=', now()->subDays(7))
            ->where(fn ($jobs) => $jobs->where('status', 'failed')
                ->orWhere('request_metadata->song_content_retry->result', 'recovered'));
        foreach ($songs->select(['id', 'error_message', 'status', 'request_metadata'])->lazyById() as $song) {
            $metadata = $song->request_metadata ?? [];
            $retry = $metadata['song_content_retry'] ?? [];
            if ($song->status === 'done' && isset($recovered[$retry['type'] ?? ''])) {
                $recovered[$retry['type']]++;
            } elseif ($song->status === 'failed' && GenerationErrorCatalog::code($song->error_message) === 'provider_rejected') {
                $length = $metadata['requested_duration'] ?? 'Unknown';
                $model = $retry['mode']['model'] ?? $metadata['effective_model'] ?? 'Unknown';
                $refusals[$length][$model] = ($refusals[$length][$model] ?? 0) + 1;
            }
        }
        ksort($refusals, SORT_NATURAL);

        return view('pages.admin.ai-usage.index', [
            'stats' => $stats,
            'exclude' => $exclude,
            'refusals' => $refusals,
            'recovered' => $recovered,
            'outcomes' => $outcomes,
            'usage' => $usage,
            'filters' => $filters,
            'providers' => ['lyria', 'gemini', 'openai', 'claude', 'ffmpeg'],
        ]);
    }
}
