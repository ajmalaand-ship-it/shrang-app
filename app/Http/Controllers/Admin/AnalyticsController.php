<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreditGift;
use App\Services\AdminCampaignResults;
use App\Services\LanguageAnalytics;
use App\Services\GoogleAnalyticsReports;
use App\Services\AdminAnalyticsTotals;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AnalyticsController extends Controller
{
    public function index(Request $request, GoogleAnalyticsReports $analytics, AdminAnalyticsTotals $totals, AdminCampaignResults $campaigns, LanguageAnalytics $languages): View
    {
        $days = match ($request->query('days')) {
            '90' => 90,
            '30' => 30,
            default => 7,
        };

        $end = CarbonImmutable::now('UTC');

        return view('pages.admin.analytics', [
            'days' => $days,
            'analytics' => $analytics->dashboard($days),
            'byLanguage' => $languages->report($analytics, $days, $end),
            'totals' => $totals->dashboard($days, $end),
            'totalsEnd' => $end->format('Y-m-d H:i').' UTC',
            'giftCount' => CreditGift::available() ? CreditGift::where('confirmed_at', '>=', $end->subDays($days))->where('confirmed_at', '<', $end)->count() : null,
            'campaigns' => $campaigns->period($end->subDays($days), $end),
        ]);
    }
}
