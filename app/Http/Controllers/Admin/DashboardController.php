<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\GenerationOutcome;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\ReportAccounts;
use App\Services\AdminAnalyticsTotals;
use App\Services\MailReputation;
use App\Services\OwnerAlertState;
use App\Services\ReminderHealth;
use App\Services\Reminders;
use App\Services\ScheduleHealth;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $sections = ['summary', 'activity', 'failures', 'shortcuts'];
        $selected = request()->query('section');
        $section = in_array($selected, $sections, true) ? $selected : 'summary';
        $accounts = ReportAccounts::selection();
        $clipCounts = $accounts->apply(Clip::query())
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $jobCounts = $accounts->apply(GenerationJob::query())
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $attentionSince = now()->subDays(7);
        $providerAttention = $accounts->apply(AiUsageLog::query())->selectRaw(
            "MAX(CASE WHEN provider = 'lyria' AND status = 'success' THEN created_at END) as last_lyria_success_at,
             SUM(CASE WHEN created_at >= ? THEN provider_cost_usd ELSE 0 END) as spend_today",
            [today()]
        )->first();
        $real = $accounts->apply(GenerationOutcome::real($attentionSince))->toBase()->selectRaw(
            "COUNT(*) as recent, SUM(CASE WHEN (CASE WHEN status = 'failed' THEN COALESCE(completed_at, updated_at, created_at) ELSE COALESCE(completed_at, started_at, created_at) END) >= ? THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN status = 'failed' AND error_message IN ('provider_rejected', 'prohibited_content')
                AND COALESCE(completed_at, updated_at, created_at) >= ? THEN 1 ELSE 0 END) as content_today",
            [today(), today()]
        )->first();
        $experimentJobs = $accounts->apply(GenerationJob::query())->where('request_metadata->source', GenerationOutcome::EXPERIMENT)
            ->where('created_at', '>=', today())->count();

        $pronunciation = $accounts->apply(GenerationJob::query())
            ->where('created_at', '>=', today())->where('request_metadata->pronunciation->partial', 1)
            ->toBase()->select('request_metadata->pronunciation->low_harakat as low')
            ->selectRaw('COUNT(*) as total')->groupBy('low')->get();

        $stats = [
            'low_harakat' => (int) $pronunciation->where('low', 1)->sum('total'),
            'pronunciation_skipped' => (int) $pronunciation->sum('total'),
            'bonus_blocked' => app(\App\Services\SignupBonusService::class)->blockedCount(),
            'total_users' => $accounts->apply(User::query(), 'users.id')->count(),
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
            'recent_failed_jobs' => GenerationOutcome::live($accounts->apply(GenerationJob::query()))
                ->where('status', 'failed')
                ->latest()
                ->limit(5)
                ->get(['id', 'job_class', 'created_at']),
            'last_lyria_success_at' => $providerAttention?->last_lyria_success_at
                ? Carbon::parse($providerAttention->last_lyria_success_at)
                : null,
            'recent_provider_errors' => (int) ($real->recent ?? 0),
            'payments_needing_review' => $accounts->apply(PaymentOrder::query())
                ->whereIn('refund_status', ['manual_review', 'disputed', 'dispute_won', 'dispute_lost'])
                ->count(),
        ];

        $data = compact('stats', 'attention', 'sections', 'section', 'accounts');
        if ($section === 'summary') {
            $end = CarbonImmutable::now('UTC');
            $totals = app(AdminAnalyticsTotals::class);
            $data['today'] = $totals->period($end->startOfDay(), $end, $accounts);
            $data['week'] = $totals->period($end->subDays(7), $end, $accounts);
            // Match the live failures list and count terminal time, even for jobs started yesterday.
            $data['failedToday'] = GenerationOutcome::live($accounts->apply(GenerationJob::query()))
                ->where('status', 'failed')
                ->whereRaw('COALESCE(completed_at, updated_at, created_at) >= ?', [$end->startOfDay()])
                ->whereRaw('COALESCE(completed_at, updated_at, created_at) <= ?', [$end])
                ->count();
            $data['alerts'] = $this->alerts($attention, $stats, $data['failedToday']);
        }

        return view('pages.admin.dashboard', $data);
    }

    private function alerts(array $attention, array $stats, int $failedToday): array
    {
        $alerts = [];
        if ($failedToday) {
            $alerts[] = ['failed', route('admin.jobs.index', ['status' => 'failed', 'source' => 'live']), $failedToday];
        }
        if ($attention['payments_needing_review']) {
            $alerts[] = ['payments', route('admin.payments.index'), $attention['payments_needing_review']];
        }
        if ($stats['real_errors_today']) {
            $alerts[] = ['provider', route('admin.ai-usage.index'), $stats['real_errors_today']];
        }
        // Read existing alerts only. Viewing the dashboard must never send mail or start a monitor.
        $state = app(OwnerAlertState::class);
        $started = $state->read('schedule-start.json')['runs'][0] ?? null;
        $schedule = app(Schedule::class);
        $issues = $started ? app(ScheduleHealth::class)->issues($schedule, dashboard: true) : [];
        // HTTP requests may not boot the Artisan schedule. Read the independent watcher's alerts.
        foreach ($state->read('cooldown.json') as $area => $at) {
            if (str_starts_with($area, 'schedule-') && $at >= now()->subHours(6)->timestamp) {
                $issues[$area] ??= __('admin_reports.recent_schedule', ['task' => substr($area, 9)]);
            }
        }
        if (! app(ReminderHealth::class)->fresh()) {
            $issues[] = __('admin_reports.heartbeat');
        }
        foreach ($issues as $issue) {
            $alerts[] = ['scheduler', route('admin.email'), $issue];
        }
        if (app(MailReputation::class)->unsafe()) {
            $alerts[] = ['email', route('admin.email'), __('admin_reports.reputation')];
        }
        foreach (Reminders::TYPES as $type) {
            if (Cache::has('reminder-alert:'.$type)) {
                $alerts[] = ['email', route('admin.email'), __('email_admin.'.$type).' · '.__('admin_reports.stalled')];
            }
        }

        return $alerts;
    }
}
