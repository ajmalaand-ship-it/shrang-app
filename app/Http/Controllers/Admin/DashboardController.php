<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\GenerationOutcome;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $clipCounts = Clip::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $jobCounts = GenerationJob::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $attentionSince = now()->subDays(7);
        $providerAttention = AiUsageLog::query()->selectRaw(
            "MAX(CASE WHEN provider = 'lyria' AND status = 'success' THEN created_at END) as last_lyria_success_at,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd ELSE 0 END) as spend_today",
            [today()]
        )->first();
        $real = GenerationOutcome::real($attentionSince)->toBase()->selectRaw(
            "COUNT(*) as recent, SUM(CASE WHEN (CASE WHEN status = 'failed' THEN COALESCE(completed_at, updated_at, created_at) ELSE COALESCE(completed_at, started_at, created_at) END) >= ? THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN status = 'failed' AND error_message IN ('provider_rejected', 'prohibited_content')
                AND COALESCE(completed_at, updated_at, created_at) >= ? THEN 1 ELSE 0 END) as content_today",
            [today(), today()]
        )->first();
        $experimentJobs = GenerationJob::query()->where('request_metadata->source', GenerationOutcome::EXPERIMENT)
            ->where('created_at', '>=', today())->count();

        $stats = [
            'bonus_blocked' => app(\App\Services\SignupBonusService::class)->blockedCount(),
            'total_users' => User::count(),
            'total_clips' => (int) $clipCounts->sum(),
            'ready_clips' => (int) ($clipCounts['ready'] ?? 0),
            'failed_clips' => (int) ($clipCounts['failed'] ?? 0),
            'processing_clips' => (int) ($clipCounts['processing'] ?? 0),
            'pending_jobs' => (int) ($jobCounts['pending'] ?? 0),
            'running_jobs' => (int) ($jobCounts['running'] ?? 0),
            'failed_jobs' => (int) ($jobCounts['failed'] ?? 0),
            'content_filter_today' => (int) ($real->content_today ?? 0),
            'real_errors_today' => (int) ($real->today ?? 0),
            'experiment_jobs_today' => $experimentJobs,
            'today_spend_usd' => (float) ($providerAttention?->spend_today ?? 0),
        ];

        $attention = [
            'recent_failed_jobs' => GenerationOutcome::live(GenerationJob::query())
                ->where('status', 'failed')
                ->latest()
                ->limit(5)
                ->get(['id', 'job_class', 'created_at']),
            'last_lyria_success_at' => $providerAttention?->last_lyria_success_at
                ? Carbon::parse($providerAttention->last_lyria_success_at)
                : null,
            'recent_provider_errors' => (int) ($real->recent ?? 0),
            'payments_needing_review' => PaymentOrder::query()
                ->whereIn('refund_status', ['manual_review', 'disputed'])
                ->count(),
        ];

        return view('pages.admin.dashboard', compact('stats', 'attention'));
    }
}
