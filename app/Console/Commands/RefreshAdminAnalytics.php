<?php

namespace App\Console\Commands;

use App\Services\AdminAnalyticsService;
use Illuminate\Console\Command;

final class RefreshAdminAnalytics extends Command
{
    protected $signature = 'analytics:refresh';

    protected $description = 'Refresh the last successful Admin Analytics snapshots for 7 and 30 days';

    public function handle(AdminAnalyticsService $analytics): int
    {
        $results = $analytics->refresh();
        if ($results === []) {
            $this->info('Analytics refresh already running; skipped.');

            return self::SUCCESS;
        }
        foreach ($results as $days => $success) {
            $this->line($days.'-day analytics: '.($success ? 'refreshed' : 'refresh failed; last successful snapshot retained'));
        }

        return in_array(false, $results, true) ? self::FAILURE : self::SUCCESS;
    }
}
