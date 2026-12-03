<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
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
        $rateLimitSql = AiUsageLog::rateLimitSql();
        $providerAttention = AiUsageLog::query()->selectRaw(
            <<<SQL
            MAX(CASE WHEN provider = ? AND status = ? THEN created_at END) as last_lyria_success_at,
             SUM(CASE WHEN status IN (?, ?) AND created_at >= ? THEN 1 ELSE 0 END) as recent_errors,
             SUM(CASE WHEN created_at >= ? AND {$rateLimitSql} THEN 1 ELSE 0 END) as recent_rate_limits,
             SUM(CASE WHEN status IN ('error', 'timeout') AND created_at >= ? THEN 1 ELSE 0 END) as errors_today,
             SUM(CASE WHEN status = 'error' AND created_at >= ?
                 AND (capability = 'song' OR (capability = 'lyrics' AND generation_job_id IS NULL)) AND provider IN ('lyria', 'gemini')
                 AND (error_code = 'prohibited_content'
                     OR (error_code = 'provider_rejected' AND (provider = 'lyria' OR finish_reason IN ('PROHIBITED_CONTENT', 'SAFETY', 'BLOCKLIST', 'RECITATION', 'SPII'))))
                 THEN 1 ELSE 0 END) as content_filter_today,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd ELSE 0 END) as spend_today
            SQL,
            [
                'lyria', 'success',
                'error', 'timeout', $attentionSince,
                $attentionSince,
                today(), today(), today(),
            ]
        )->first();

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
            'content_filter_today' => (int) ($providerAttention?->content_filter_today ?? 0),
            'real_errors_today' => (int) ($providerAttention?->errors_today ?? 0) - (int) ($providerAttention?->content_filter_today ?? 0),
            'today_spend_usd' => (float) ($providerAttention?->spend_today ?? 0),
        ];

        $attention = [
            'recent_failed_jobs' => GenerationJob::query()
                ->where('status', 'failed')
                ->latest()
                ->limit(5)
                ->get(['id', 'job_class', 'created_at']),
            'last_lyria_success_at' => $providerAttention?->last_lyria_success_at
                ? Carbon::parse($providerAttention->last_lyria_success_at)
                : null,
            'recent_provider_errors' => (int) ($providerAttention?->recent_errors ?? 0),
            'recent_rate_limits' => (int) ($providerAttention?->recent_rate_limits ?? 0),
            'payments_needing_review' => PaymentOrder::query()
                ->whereIn('refund_status', ['manual_review', 'disputed'])
                ->count(),
        ];

        return view('pages.admin.dashboard', compact('stats', 'attention'));
    }
}
