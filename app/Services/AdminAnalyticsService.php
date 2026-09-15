<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class AdminAnalyticsService
{
    public function dashboard(int $days): ?array
    {
        try {
            $key = config('analytics.personal_api_key');
            $project = (string) config('analytics.project_id');
            $host = config('analytics.app_host');
            if (! in_array($days, [7, 30], true) || ! is_string($key) || $key === '' || ! ctype_digit($project) || $host !== 'https://us.posthog.com') {
                return null;
            }
            // Do not place the key or its hash in cache identifiers, values or logs.
            $cacheKey = 'admin-posthog:v1:'.$project.':'.$days;

            return Cache::remember($cacheKey, 300, function () use ($days, $host, $project, $key, $cacheKey) {
                $end = now()->utc()->startOfMinute();
                $data = ['as_of' => $end->format('Y-m-d H:i').' UTC', 'days' => $days, 'events' => ['current' => [], 'previous' => []], 'audience' => ['current' => [0, 0, 0], 'previous' => [0, 0, 0]], 'languages' => [], 'platforms' => ['web' => 0, 'android' => 0, 'ios' => 0, 'other' => 0], 'pages' => [], 'funnel' => ['account' => 0, 'song' => 0, 'purchase' => 0]];
                foreach ((new AdminAnalyticsQueries)->build($days, $end->toISOString()) as $section => $sql) {
                    $response = Http::withToken($key)->acceptJson()->connectTimeout(2)->timeout(15)->withoutRedirecting()->post($host.'/api/projects/'.$project.'/query/', ['query' => ['kind' => 'HogQLQuery', 'query' => $sql], 'refresh' => 'blocking']);
                    if (! $response->successful() || $response->json('error') || $response->json('query_status.complete') === false) {
                        throw new RuntimeException('Unavailable');
                    }
                    $rows = $response->json('results');
                    if (! is_array($rows) || count($rows) > 26 || $response->json('hasMore') === true) {
                        throw new RuntimeException('Unavailable');
                    }
                    if ($section === 'funnel' && (count($rows) !== 3 || count(array_unique(array_column($rows, 0))) !== 3)) {
                        throw new RuntimeException('Unavailable');
                    }
                    foreach ($rows as $row) {
                        if (! is_array($row)) {
                            throw new RuntimeException('Unavailable');
                        }
                        match ($section) {
                            'metrics' => $this->metric($data, $row),
                            'audience' => $this->audience($data, $row),
                            'breakdown' => $this->breakdown($data, $row),
                            'pages' => $this->page($data, $row),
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
                // Retain the last complete, validated result until another refresh succeeds.
                Cache::forever($cacheKey.':last-success', $data);

                return $data;
            });
        } catch (Throwable) {
            // Never log query exceptions: headers and provider bodies may contain secrets.
            if (! isset($cacheKey)) {
                return null;
            }
            try {
                $last = Cache::get($cacheKey.':last-success');

                return is_array($last) ? array_merge($last, ['refresh_delayed' => true]) : null;
            } catch (Throwable) {
                return null;
            }
        }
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
