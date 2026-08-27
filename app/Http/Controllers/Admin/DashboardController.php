<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\AdminSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
class DashboardController extends Controller
{
    public function index(AdminSettingsService $settings): View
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
            'MAX(CASE WHEN provider = ? AND status = ? THEN created_at END) as last_lyria_success_at,
             SUM(CASE WHEN status IN (?, ?) AND created_at >= ? THEN 1 ELSE 0 END) as recent_errors,
             SUM(CASE WHEN status IN (?, ?) AND created_at >= ? AND (error_code LIKE ? OR error_code LIKE ? OR error_code LIKE ?) THEN 1 ELSE 0 END) as recent_rate_limits,
             SUM(CASE WHEN status = ? AND created_at >= ? THEN 1 ELSE 0 END) as errors_today,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd ELSE 0 END) as spend_today',
            [
                'lyria', 'success',
                'error', 'timeout', $attentionSince,
                'error', 'timeout', $attentionSince,
                '%429%', '%rate%limit%', '%RESOURCE_EXHAUSTED%',
                'error', today(), today(),
            ]
        )->first();

        $stats = [
            "total_users"         => User::count(),
            "total_clips"         => (int) $clipCounts->sum(),
            "ready_clips"         => (int) ($clipCounts['ready'] ?? 0),
            "failed_clips"        => (int) ($clipCounts['failed'] ?? 0),
            "processing_clips"    => (int) ($clipCounts['processing'] ?? 0),
            "pending_jobs"        => (int) ($jobCounts['pending'] ?? 0),
            "running_jobs"        => (int) ($jobCounts['running'] ?? 0),
            "failed_jobs"         => (int) ($jobCounts['failed'] ?? 0),
            "ai_errors_today"     => (int) ($providerAttention?->errors_today ?? 0),
            "today_spend_usd"     => (float) ($providerAttention?->spend_today ?? 0),
            "daily_spend_cap_usd" => $settings->dailySpendCap(),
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

        return view("pages.admin.dashboard", compact("stats", "attention"));
    }
}
