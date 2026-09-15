<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AnalyticsController extends Controller
{
    public function index(Request $request, AdminAnalyticsService $analytics): View
    {
        $days = $request->query('days') === '30' ? 30 : 7;

        return view('pages.admin.analytics', ['days' => $days, 'analytics' => $analytics->dashboard($days), 'posthogUrl' => 'https://us.posthog.com/project/'.(ctype_digit((string) config('analytics.project_id')) ? config('analytics.project_id') : '609911')]);
    }
}
