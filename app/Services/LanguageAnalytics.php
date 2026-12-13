<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class LanguageAnalytics
{
    public function report(GoogleAnalyticsReports $google, int $days, CarbonImmutable $end, ReportAccounts $accounts): array
    {
        $traffic = $google->languageTraffic($days);
        $search = $google->searchTraffic($days);
        $rows = [];
        foreach (config('interface.locales') as $code => $locale) {
            $rows[$code] = [
                'code' => $code, 'name' => $locale['admin_name'] ?? $locale['name'],
                'signups' => 0, 'songs' => 0, 'payments' => 0, 'cents' => 0,
            ] + ($traffic[$code] ?? ['visitors' => null, 'views' => null])
              + ($search[$code] ?? ['clicks' => null, 'impressions' => null]);
        }

        $start = $end->subDays($days);
        $users = DB::table('users as u')->where('u.role', 'user')->where('u.is_test', false);
        $accounts->apply($users, 'u.id');
        $current = "COALESCE(NULLIF(u.interface_language, ''), u.preferred_language)";
        $signups = (clone $users)->where('u.created_at', '>=', $start)->where('u.created_at', '<', $end)
            ->selectRaw("COALESCE(u.signup_interface_language, $current) as lang, COUNT(*) as total, COUNT(u.signup_interface_language) as known")
            ->groupBy('lang')->get();
        $estimated = 0;
        foreach ($signups as $signup) {
            $rows[$this->code($signup->lang)]['signups'] += $signup->total;
            $estimated += $signup->total - $signup->known;
        }

        $songs = (clone $users)->join('generation_jobs as j', 'j.user_id', '=', 'u.id')
            ->join('clips as c', 'c.id', '=', 'j.clip_id')
            ->where('j.job_class', GenerateSongJob::class)->where('j.status', 'done')
            ->where('j.completed_at', '>=', $start)->where('j.completed_at', '<', $end)
            ->selectRaw('c.language, COUNT(DISTINCT c.id) as total')->groupBy('c.language')->get();
        foreach ($songs as $song) {
            $rows[$this->code($song->language)]['songs'] += $song->total;
        }

        $sales = (clone $users)->join('payment_orders as p', 'p.user_id', '=', 'u.id')
            ->where('p.paid_at', '>=', $start)->where('p.paid_at', '<', $end)
            ->selectRaw("$current as lang, COUNT(*) as total, SUM(CASE WHEN UPPER(p.currency) = 'USD' THEN p.amount_cents ELSE 0 END) as cents")
            ->groupBy('lang')->get();
        foreach ($sales as $sale) {
            $code = $this->code($sale->lang);
            $rows[$code]['payments'] += $sale->total;
            $rows[$code]['cents'] += $sale->cents;
        }

        uasort($rows, fn ($a, $b) => $b['visitors'] <=> $a['visitors']);

        return [
            'rows' => $rows, 'estimated' => $estimated,
            'signups' => max(array_column($rows, 'signups')),
            'payments' => max(array_column($rows, 'payments')),
            'ga' => $traffic !== [], 'search' => $search !== [],
            'email' => $search === [] ? $google->serviceEmail() : null,
        ];
    }

    private function code(?string $value): string
    {
        $code = match ($value) {
            'fa_af' => 'fa',
            'fa_ir' => 'fa-ir',
            default => $value,
        };

        return isset(config('interface.locales')[$code]) ? $code : 'en';
    }
}
