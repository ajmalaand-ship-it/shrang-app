<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class AdminAnalyticsService
{
    /** Cache-only read: never query or enqueue work from an Admin request. */
    public function dashboard(int $days): ?array
    {
        $data = null;
        try {
            $cacheKey = $this->cacheKey($days);
            $data = Cache::get($cacheKey.':last-success');
            if (! is_array($data)) {
                return null;
            }
            $failed = Cache::get($cacheKey.':failure');

            return array_merge($data, ['refresh_delayed' => $failed !== null]);
        } catch (Throwable) {
            return is_array($data) ? array_merge($data, ['refresh_delayed' => true]) : null;
        }
    }

    /** One lock covers scheduled and manual refreshes, across both periods. */
    public function refresh(): array
    {
        $lock = null;
        $acquired = false;
        try {
            $project = (string) config('analytics.project_id');
            if (! ctype_digit($project)) {
                throw new RuntimeException('Unavailable');
            }
            // Eight sequential requests at <=50s each fit inside the 15-minute lease.
            $lock = Cache::lock('admin-posthog:refresh:'.$project, 900);
            $acquired = $lock->get();
            if (! $acquired) {
                return [];
            }
            $results = [];
            foreach ([7, 30] as $days) {
                $results[$days] = $this->refreshPeriod($days);
            }

            return $results;
        } catch (Throwable) {
            $this->logFailure(0);

            return [7 => false, 30 => false];
        } finally {
            if ($acquired) {
                try {
                    $lock->release();
                } catch (Throwable) {
                    $this->logFailure(0);
                }
            }
        }
    }

    private function cacheKey(int $days): string
    {
        $project = (string) config('analytics.project_id');
        if (! in_array($days, [7, 30], true) || ! ctype_digit($project)) {
            throw new RuntimeException('Unavailable');
        }

        return 'admin-posthog:v1:'.$project.':'.$days;
    }

    private function refreshPeriod(int $days): bool
    {
        $cacheKey = $this->cacheKey($days);
        try {
            $key = config('analytics.personal_api_key');
            $project = (string) config('analytics.project_id');
            $host = config('analytics.app_host');
            if (! is_string($key) || $key === '' || $host !== 'https://us.posthog.com') {
                throw new RuntimeException('Unavailable');
            }
            $end = now()->utc()->startOfMinute();
            $end->minute(intdiv($end->minute, 5) * 5);
            $data = ['as_of' => $end->format('Y-m-d H:i').' UTC', 'days' => $days, 'events' => ['current' => [], 'previous' => []], 'audience' => ['current' => [0, 0, 0], 'previous' => [0, 0, 0]], 'languages' => [], 'platforms' => ['web' => 0, 'android' => 0, 'ios' => 0, 'other' => 0], 'pages' => [], 'funnel' => ['account' => 0, 'song' => 0, 'purchase' => 0]];
            foreach ((new AdminAnalyticsQueries)->build($days, $end->toISOString()) as $section => $sql) {
                $response = Http::withToken($key)->acceptJson()->connectTimeout(5)->timeout(50)->withoutRedirecting()->post($host.'/api/projects/'.$project.'/query/', ['query' => ['kind' => 'HogQLQuery', 'query' => $sql], 'refresh' => 'blocking', 'name' => 'Shrang Admin '.$section.' '.$days.'d']);
                if (! $response->successful() || $response->json('error') || $response->json('query_status.complete') === false) {
                    throw new RuntimeException('Unavailable');
                }
                $rows = $response->json('results');
                if (! is_array($rows) || ! array_is_list($rows) || count($rows) > ['metrics' => 26, 'traffic' => 10, 'breakdown' => 12, 'funnel' => 3][$section] || $response->json('hasMore') === true) {
                    throw new RuntimeException('Unavailable');
                }
                if ($section === 'funnel' && (count($rows) !== 3 || count(array_unique(array_column($rows, 0))) !== 3)) {
                    throw new RuntimeException('Unavailable');
                }
                foreach ($rows as $row) {
                    if (! is_array($row) || ! array_is_list($row)) {
                        throw new RuntimeException('Unavailable');
                    }
                    match ($section) {
                        'metrics' => $this->metric($data, $row),
                        'traffic' => $this->traffic($data, $row),
                        'breakdown' => $this->breakdown($data, $row),
                        'funnel' => $this->funnel($data, $row),
                    };
                }
            }
            arsort($data['languages']);
            foreach (['current', 'previous'] as $period) {
                $success = 0;
                $failed = 0;
                foreach (['song', 'bed', 'cover', 'reel'] as $type) {
                    $success += $data['events'][$period][$type.'_generation_succeeded'][0] ?? 0;
                    $failed += $data['events'][$period][$type.'_generation_failed'][0] ?? 0;
                }
                $data['rate'][$period] = $success + $failed ? number_format(100 * $success / ($success + $failed), 1).'%' : '—';
                $cents = $data['events'][$period]['credit_purchase_completed'][1] ?? 0;
                $data['money'][$period] = number_format(intdiv($cents, 100), 0, '.', ',').'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT).' USD';
            }

            $data['refreshed_at'] = now()->utc()->format('Y-m-d H:i:s').' UTC';
            // Publish only complete validated snapshots, atomically and without expiry.
            if (! Cache::forever($cacheKey.':last-success', $data)) {
                throw new RuntimeException('Unavailable');
            }
            Cache::forget($cacheKey.':failure');

            return true;
        } catch (Throwable) {
            // Never save/log exception objects, messages, response bodies or credentials.
            try {
                Cache::forever($cacheKey.':failure', ['failed_at' => now()->utc()->toISOString()]);
            } catch (Throwable) {
                // Cache failures must not escape into other scheduled work.
            }
            $this->logFailure($days);

            return false;
        }
    }

    private function logFailure(int $days): void
    {
        try {
            Log::warning('Admin analytics background refresh failed; last successful snapshot retained.', ['period_days' => $days]);
        } catch (Throwable) {
            // Operational logging is best-effort, with no alert email per failure.
        }
    }

    private function traffic(array &$data, array $row): void
    {
        if (count($row) !== 5) {
            throw new RuntimeException('Unavailable');
        }
        if ($row[0] === 'audience') {
            $this->audience($data, array_slice($row, 1));
        } elseif ($row[0] === 'page' && $row[3] === 0 && $row[4] === 0) {
            $this->page($data, [$row[1], $row[2]]);
        } else {
            throw new RuntimeException('Unavailable');
        }
        arsort($data['pages']);
    }

    private function number(mixed $value): int
    {
        if (! (is_int($value) || (is_string($value) && ctype_digit($value))) || $value < 0 || strlen((string) $value) > 15) {
            throw new RuntimeException('Unavailable');
        }

        return (int) $value;
    }

    private function metric(array &$data, array $r): void
    {
        if (count($r) !== 5 || ! in_array($r[0], ['current', 'previous'], true) || ! in_array($r[1], AdminAnalyticsQueries::EVENTS, true)) {
            throw new RuntimeException('Unavailable');
        }
        $data['events'][$r[0]][$r[1]] = [$this->number($r[2]), $this->number($r[3]), $this->number($r[4])];
    }

    private function audience(array &$data, array $r): void
    {
        if (count($r) !== 4 || ! in_array($r[0], ['current', 'previous'], true)) {
            throw new RuntimeException('Unavailable');
        }
        $data['audience'][$r[0]] = [$this->number($r[1]), $this->number($r[2]), $this->number($r[3])];
    }

    private function breakdown(array &$data, array $r): void
    {
        if (count($r) !== 3) {
            throw new RuntimeException('Unavailable');
        }
        if ($r[0] === 'language' && in_array($r[1], ['ps', 'fa', 'prs', 'ur', 'ar', 'hi', 'en', 'other'], true)) {
            $data['languages'][$r[1]] = $this->number($r[2]);
        } elseif ($r[0] === 'platform' && in_array($r[1], ['web', 'android', 'ios', 'other'], true)) {
            $data['platforms'][$r[1]] = $this->number($r[2]);
        } else {
            throw new RuntimeException('Unavailable');
        }
    }

    private function page(array &$data, array $r): void
    {
        if (count($r) !== 2 || ! in_array($r[0], AdminAnalyticsQueries::PAGES, true)) {
            throw new RuntimeException('Unavailable');
        }
        $data['pages'][$r[0]] = $this->number($r[1]);
    }

    private function funnel(array &$data, array $r): void
    {
        if (count($r) !== 2 || ! in_array($r[0], ['account', 'song', 'purchase'], true)) {
            throw new RuntimeException('Unavailable');
        }
        $data['funnel'][$r[0]] = $this->number($r[1]);
    }
}
