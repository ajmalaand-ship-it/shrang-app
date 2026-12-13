<?php

namespace App\Services;

use App\Models\PaymentOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AdminCampaignResults
{
    public function period(CarbonImmutable $start, CarbonImmutable $end, ReportAccounts $accounts): array
    {
        $campaign = DB::connection()->getQueryGrammar()->wrap('users.first_campaign->utm_campaign');
        $signups = $accounts->apply(User::query(), 'users.id')->whereNotNull('first_campaign->utm_campaign')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw("$campaign AS campaign, COUNT(*) AS signups")
            ->groupByRaw($campaign)->pluck('signups', 'campaign');
        $sales = $accounts->apply(PaymentOrder::query(), 'payment_orders.user_id')->join('users', 'users.id', '=', 'payment_orders.user_id')
            ->whereNotNull('users.first_campaign->utm_campaign')
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
            ->selectRaw("$campaign AS campaign, COUNT(*) AS purchases")
            ->selectRaw('SUM(CASE WHEN UPPER(currency) = ? THEN amount_cents ELSE 0 END) AS cents', ['USD'])
            ->groupByRaw($campaign)->get()->keyBy('campaign');

        $result = [];
        foreach ($signups->keys()->merge($sales->keys())->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $name) {
            $result[] = [
                'campaign' => $name,
                'signups' => (int) $signups->get($name),
                'purchases' => (int) ($sales[$name]->purchases ?? 0),
                'cents' => (int) ($sales[$name]->cents ?? 0),
            ];
        }

        return $result;
    }
}
