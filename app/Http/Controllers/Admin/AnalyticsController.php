<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAnalyticsService;
use App\Services\AdminAnalyticsTotals;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AnalyticsController extends Controller
{
    public function index(Request $request, AdminAnalyticsService $analytics, AdminAnalyticsTotals $totals): View
    {
        $days = $request->query('days') === '30' ? 30 : 7;

        $end = CarbonImmutable::now('UTC');

        return view('pages.admin.analytics', [
            'days' => $days,
            'analytics' => $analytics->dashboard($days),
            'totals' => $totals->dashboard($days, $end),
            'totalsEnd' => $end->format('Y-m-d H:i').' UTC',
            'posthogUrl' => 'https://us.posthog.com/project/'.(ctype_digit((string) config('analytics.project_id')) ? config('analytics.project_id') : '609911'),
        ]);
    }
}
