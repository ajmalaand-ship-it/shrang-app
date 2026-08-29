<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Services\FailurePresentationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AiUsageController extends Controller
{
    public function index(Request $request, FailurePresentationService $failurePresenter): View
    {
        $filters = $request->validate([
            'provider' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'capability' => ['nullable', Rule::in(['song', 'bed', 'voice', 'cover', 'transcribe'])],
            'status' => ['nullable', Rule::in(['success', 'error', 'timeout'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $today = today();
        $week = now()->startOfWeek();
        $aggregate = AiUsageLog::query()->selectRaw(
            'COUNT(*) total_calls,
             SUM(status IN (?, ?)) total_errors,
             AVG(latency_ms) avg_latency_ms,
             SUM(created_at >= ?) week_calls,
             SUM(created_at >= ?) today_calls,
             SUM(provider_cost_usd IS NOT NULL) cost_records,
             SUM(CASE WHEN provider_cost_usd IS NOT NULL THEN provider_cost_usd END) total_cost_usd,
             SUM(created_at >= ? AND provider_cost_usd IS NOT NULL) week_cost_records,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd END) week_cost_usd,
             SUM(created_at >= ? AND provider_cost_usd IS NOT NULL) today_cost_records,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd END) today_cost_usd',
            ['error', 'timeout', $week, $today, $week, $week, $today, $today]
        )->first();
        $stats = [
            'total_calls' => (int) $aggregate->total_calls,
            'total_errors' => (int) $aggregate->total_errors,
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

        $health = AiUsageLog::query()->where('created_at', '>=', now()->subDays(7))->selectRaw(
            'SUM(status = ?) successes,
             SUM(status = ?) errors,
             SUM(status = ?) timeouts,
             SUM(status IN (?, ?) AND (error_code LIKE ? OR error_code LIKE ? OR error_code LIKE ?)) rate_limits',
            ['success', 'error', 'timeout', 'error', 'timeout', '%429%', '%rate%limit%', '%RESOURCE_EXHAUSTED%']
        )->first();

        $usage = AiUsageLog::query()
            ->with(['user', 'generationJob.clip'])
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

        return view('pages.admin.ai-usage.index', [
            'stats' => $stats,
            'health' => $health,
            'usage' => $usage,
            'filters' => $filters,
            'providers' => ['lyria', 'gemini', 'ffmpeg'],
        ]);
    }
}
