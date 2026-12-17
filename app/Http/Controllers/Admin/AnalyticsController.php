<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreditGift;
use App\Services\ReportAccounts;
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

        $sections = ['now', 'overview', 'countries', 'languages', 'traffic', 'pages', 'journey', 'by-language'];
        $section = in_array($request->query('section'), $sections, true) ? $request->query('section') : 'now';
        $accounts = ReportAccounts::selection();
        $refresh = $request->boolean('refresh');
        $analytics->refresh($refresh);
        $deferred = ! $request->boolean('load') && ($refresh || ! $analytics->ready($section, $days));

        $data = compact('days', 'section', 'sections', 'accounts', 'deferred', 'refresh') + [
            'totalsEnd' => $end->format('Y-m-d H:i').' UTC',
        ];
        if (! $deferred) {
            if ($section === 'by-language') {
                $data['byLanguage'] = $languages->report($analytics, $days, $end, $accounts);
            } else {
                $data['analytics'] = $analytics->section($days, $section);
            }
            if ($section === 'journey' && \Illuminate\Support\Facades\Schema::hasColumn('generation_jobs','request_metadata')) {
                $until = $end->startOfDay();
                $data['journeyRows'] = app(\App\Services\CustomerJourneyReport::class)->period($until->subDays($days), $until);
                $data['journeyRange'] = $until->subDays($days)->toDateString().' – '.$until->subDay()->toDateString().' UTC';
            }
            if ($section === 'overview') {
                $data['totals'] = $totals->dashboard($days, $end, $accounts);
                $data['giftCount'] = CreditGift::available() ? $accounts->apply(CreditGift::query(), 'buyer_id')
                    ->where('confirmed_at', '>=', $end->subDays($days))->where('confirmed_at', '<', $end)->count() : null;
            }
            if ($section === 'traffic') {
                $data['campaigns'] = $campaigns->period($end->subDays($days), $end, $accounts);
            }
        }

        return view('pages.admin.analytics', $data);
    }
}
