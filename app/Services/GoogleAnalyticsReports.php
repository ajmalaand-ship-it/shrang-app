<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Throwable;

final class GoogleAnalyticsReports
{
    private array $tokens = [];

    private const REPORTS = [
        'overview' => ['current', 'previous', 'daily'],
        'countries' => ['countries'],
        'languages' => ['languages', 'devices'],
        'traffic' => ['sources', 'campaigns'],
        'pages' => ['pages', 'landing_pages'],
        'journey' => ['funnel'],
    ];

    private bool $refresh = false;

    private function key(string $report, int $days): string
    {
        $property = (string) config('analytics.ga4_property_id');

        return match ($report) {
            'now' => "admin-ga4:v3:$property:realtime",
            'language-traffic' => "admin-language-ga4:v2:$property:$days",
            'search' => "admin-language-search:v2:shrang.com:$days",
            default => "admin-ga4:v3:$property:$days:$report",
        };
    }

    public function ready(string $section, int $days): bool
    {
        $reports = $section === 'by-language' ? ['language-traffic', 'search'] : [$section];
        try {
            foreach ($reports as $report) {
                if (! Cache::has($this->key($report, $days))) {
                    return false;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    public function refresh(bool $refresh): void
    {
        $this->refresh = $refresh;
    }

    public function section(int $days, string $section): array
    {
        $property = (string) config('analytics.ga4_property_id');
        if (! ctype_digit($property) || ! in_array($days, [7, 30, 90], true)) {
            return [];
        }
        if ($section === 'now') {
            return ['realtime' => $this->cached($this->key('now', $days), 60, fn () => $this->realtime($property))];
        }
        if (! isset(self::REPORTS[$section])) {
            return [];
        }

        return $this->cached($this->key($section, $days), 900,
            fn () => $this->historical($property, $days, $section));
    }

    private function cached(string $key, int $seconds, callable $fetch): array
    {
        try {
            if ($this->refresh) {
                Cache::forget($key);
            }

            return Cache::remember($key, $seconds, $fetch);
        } catch (Throwable) {
            return [];
        }
    }

    private function accessToken(string $scope = 'analytics.readonly'): string
    {
        if (isset($this->tokens[$scope])) {
            return $this->tokens[$scope];
        }

        $this->tokens[$scope] = '';
        try {
            $path = (string) config('ai.vertex.key_path');
            if ($path === '' || ! is_readable($path)) {
                return '';
            }

            $credentials = new ServiceAccountCredentials(
                ['https://www.googleapis.com/auth/'.$scope],
                json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR),
            );
            $token = $credentials->fetchAuthToken(fn (RequestInterface $request) => Http::timeout(3)
                ->withoutRedirecting()
                ->withHeaders($request->getHeaders())
                ->withBody((string) $request->getBody(), $request->getHeaderLine('Content-Type'))
                ->send($request->getMethod(), (string) $request->getUri())->toPsrResponse())['access_token'] ?? '';
            $this->tokens[$scope] = is_string($token) ? $token : '';
        } catch (Throwable) {
            // Keep credentials and transport diagnostics out of the Admin response.
        }

        return $this->tokens[$scope];
    }

    private function request(string $property, string $method, array $body, string $version = 'v1beta'): array
    {
        $token = $this->accessToken();
        if ($token === '') {
            return [];
        }

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(3)->withoutRedirecting()
                ->post("https://analyticsdata.googleapis.com/$version/properties/$property:$method", $body);

            return $response->successful() && is_array($response->json()) ? $response->json() : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function languageTraffic(int $days): array
    {
        $property = (string) config('analytics.ga4_property_id');
        if (! ctype_digit($property)) {
            return [];
        }

        return $this->cached($this->key('language-traffic', $days), 900, function () use ($property, $days) {
            $codes = array_keys(config('interface.locales'));
            $translated = implode('|', array_diff($codes, ['en']));
            $requests = [];
            // Request distinct users for each whole folder. Summing per-page users double-counts visitors.
            foreach ($codes as $code) {
                $prefix = $code === 'en' ? "($translated)" : $code;
                $filter = ['filter' => ['fieldName' => 'pagePath', 'stringFilter' => [
                    'matchType' => 'PARTIAL_REGEXP', 'value' => "^/$prefix(/|$)", 'caseSensitive' => true,
                ]]];
                $requests[$code] = [
                    'dateRanges' => [['startDate' => $days.'daysAgo', 'endDate' => 'yesterday']],
                    'metrics' => $this->named(['totalUsers', 'screenPageViews']),
                    'dimensionFilter' => $code === 'en' ? ['notExpression' => $filter] : $filter,
                ];
            }
            $result = [];
            foreach (array_chunk($requests, 5, true) as $chunk) {
                $reports = $this->batch($property, $chunk);
                if (! $reports) {
                    return [];
                }
                foreach ($reports as $code => $report) {
                    $metrics = $report['rows'][0]['metricValues'] ?? [];
                    $result[$code] = ['visitors' => (int) ($metrics[0]['value'] ?? 0), 'views' => (int) ($metrics[1]['value'] ?? 0)];
                }
            }

            return $result;
        });
    }

    public function serviceEmail(): ?string
    {
        try {
            $path = (string) config('ai.vertex.key_path');
            if (! is_readable($path)) {
                return null;
            }
            $email = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)['client_email'] ?? null;

            return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function searchTraffic(int $days): array
    {
        return $this->cached($this->key('search', $days), 900, function () use ($days) {
            $token = $this->accessToken('webmasters.readonly');
            if ($token === '') {
                return [];
            }
            $base = 'https://www.googleapis.com/webmasters/v3/sites';
            $request = Http::withToken($token)->acceptJson()->timeout(5)->withoutRedirecting();
            $sites = $request->get($base);
            if (! $sites->successful()) {
                return [];
            }
            $allowed = [];
            foreach ($sites->json('siteEntry', []) as $entry) {
                if (($entry['permissionLevel'] ?? '') !== 'siteUnverifiedUser') {
                    $allowed[] = $entry['siteUrl'];
                }
            }
            $site = array_values(array_intersect(['sc-domain:shrang.com', 'https://shrang.com/', 'https://www.shrang.com/'], $allowed))[0] ?? null;
            if (! $site) {
                return [];
            }
            $today = CarbonImmutable::now('America/Los_Angeles');
            $rows = array_fill_keys(array_keys(config('interface.locales')), ['clicks' => 0, 'impressions' => 0]);
            // Only dates and the public property go to Google. Discard returned URLs before caching.
            for ($offset = 0; ; $offset += 25000) {
                $response = $request->post($base.'/'.rawurlencode($site).'/searchAnalytics/query', [
                    'startDate' => $today->subDays($days)->toDateString(), 'endDate' => $today->subDay()->toDateString(),
                    'dimensions' => ['page'], 'rowLimit' => 25000, 'startRow' => $offset,
                ]);
                if (! $response->successful() || ! is_array($response->json())) {
                    return [];
                }
                $pages = $response->json('rows', []);
                foreach ($pages as $page) {
                    $path = parse_url($page['keys'][0], PHP_URL_PATH) ?: '/';
                    $code = explode('/', $path, 3)[1] ?? '';
                    $code = isset($rows[$code]) ? $code : 'en';
                    $rows[$code]['clicks'] += (int) $page['clicks'];
                    $rows[$code]['impressions'] += (int) $page['impressions'];
                }
                if (count($pages) < 25000) {
                    return $rows;
                }
            }
        });
    }

    private function realtime(string $property): array
    {
        $base = ['metrics' => [['name' => 'activeUsers']]];
        $report = $this->request($property, 'runRealtimeReport', $base);
        $visitors = (int) ($report['rows'][0]['metricValues'][0]['value'] ?? 0);
        if ($visitors <= 0) {
            return [];
        }

        $countries = $this->request($property, 'runRealtimeReport', $base + [
            'dimensions' => [['name' => 'country']],
            'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]],
            'limit' => '10',
        ]);

        return ['visitors' => $visitors, 'countries' => $this->ranked($countries)];
    }

    private function historical(string $property, int $days, string $section): array
    {
        $current = ['startDate' => $days.'daysAgo', 'endDate' => 'yesterday'];
        $previous = ['startDate' => (2 * $days).'daysAgo', 'endDate' => ($days + 1).'daysAgo'];
        $summary = $this->named(['totalUsers', 'newUsers', 'sessions', 'userEngagementDuration', 'activeUsers']);
        $languageQuery = $this->table($current, 'pagePath', 'screenPageViews', 10000);
        $campaignQuery = [
            'dateRanges' => [$current],
            'dimensions' => $this->named(['sessionCampaignName']),
            'metrics' => $this->named(['sessions', 'purchaseRevenue']),
            'dimensionFilter' => $this->dimensionFilter('sessionCampaignName', ['(not set)', '(direct)', '(organic)', '(referral)', '(none)'], true),
            'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true], ['dimension' => ['dimensionName' => 'sessionCampaignName']]],
            'currencyCode' => 'USD',
            'limit' => '1000',
        ];
        if ($section === 'journey') {
            $funnel = $this->funnel($property, $current);
            $names = ['invite_visible','invite_selected','credit_shortfall','checkout_started','checkout_cancelled','purchase_return','sign_up','purchase'];
            foreach (['create','studio','length','cover','version'] as $surface) {
                $names[] = 'invite_visible_'.$surface;
                $names[] = 'invite_selected_'.$surface;
            }
            $events = $this->request($property, 'runReport', [
                'dateRanges' => [$current], 'dimensions' => $this->named(['eventName']),
                'metrics' => $this->named(['eventCount','totalUsers']),
                'dimensionFilter' => $this->dimensionFilter('eventName', $names),
            ]);
            $signals = [];
            foreach ($events['rows'] ?? [] as $row) {
                $name = $row['dimensionValues'][0]['value'] ?? '';
                if (in_array($name, $names, true)) {
                    $signals['ga_'.$name] = ['events'=>(int) $row['metricValues'][0]['value'], 'users'=>(int) $row['metricValues'][1]['value']];
                }
            }
            return compact('funnel', 'signals');
        }
        $queries = [
            'current' => ['dateRanges' => [$current], 'metrics' => $summary],
            'previous' => ['dateRanges' => [$previous], 'metrics' => $summary],
            'daily' => $this->table($current, 'date', 'totalUsers', $days),
            'countries' => $this->table($current, 'country', 'totalUsers'),
            'sources' => $this->table($current, 'sessionSourceMedium', 'sessions'),
            'languages' => $languageQuery,
            'devices' => $this->table($current, 'deviceCategory', 'sessions'),
            'pages' => $this->table($current, 'pagePath', 'screenPageViews'),
            'landing_pages' => $this->table($current, 'landingPage', 'sessions'),
            'campaigns' => $campaignQuery,
        ];
        $reports = $this->batch($property, array_intersect_key($queries, array_flip(self::REPORTS[$section])));

        $deviceCounts = array_fill_keys(['mobile', 'desktop', 'tablet'], 0);
        foreach ($this->ranked($reports['devices'] ?? []) as [$device, $sessions]) {
            if (array_key_exists($device, $deviceCounts)) {
                $deviceCounts[$device] = $sessions;
            }
        }

        return match ($section) {
            'overview' => [
                'current' => $this->summary($reports['current'] ?? []),
                'previous' => $this->summary($reports['previous'] ?? []),
                'daily' => $this->daily($reports['daily'] ?? [], $days),
            ],
            'countries' => ['countries' => $this->ranked($reports['countries'] ?? [])],
            'languages' => [
                'languages' => $this->languages($this->completeTable($property, $languageQuery, $reports['languages'] ?? [])),
                'devices' => array_sum($deviceCounts) ? $deviceCounts : [],
            ],
            'traffic' => [
                'sources' => $this->ranked($reports['sources'] ?? []),
                ...$this->campaigns($property, $current, $this->completeTable($property, $campaignQuery, $reports['campaigns'] ?? [])),
            ],
            'pages' => [
                'pages' => $this->ranked($reports['pages'] ?? []),
                'landing_pages' => $this->ranked($reports['landing_pages'] ?? []),
            ],
        };
    }

    private function named(array $values): array
    {
        return array_map(fn ($name) => ['name' => $name], $values);
    }

    private function table(array $range, string $dimension, string $metric, int $limit = 10): array
    {
        return [
            'dateRanges' => [$range], 'dimensions' => $this->named([$dimension]), 'metrics' => $this->named([$metric]),
            'orderBys' => [['metric' => ['metricName' => $metric], 'desc' => true], ['dimension' => ['dimensionName' => $dimension]]],
            'limit' => (string) $limit,
        ];
    }

    private function batch(string $property, array $requests): array
    {
        $response = $this->request($property, 'batchRunReports', ['requests' => array_values($requests)]);
        $reports = $response['reports'] ?? [];

        return is_array($reports) && count($reports) === count($requests) ? array_combine(array_keys($requests), $reports) : [];
    }

    private function completeTable(string $property, array $query, array $report): array
    {
        $rows = $report['rows'] ?? [];
        while ($rows !== [] && count($rows) < ($report['rowCount'] ?? 0)) {
            $next = $this->request($property, 'runReport', $query + ['offset' => (string) count($rows)])['rows'] ?? [];
            if ($next === []) {
                // A partial table would skew these aggregates.
                return [];
            }
            array_push($rows, ...$next);
        }

        return ['rows' => $rows];
    }

    private function summary(array $report): array
    {
        $values = array_column($report['rows'][0]['metricValues'] ?? [], 'value');
        if (! ($values[0] ?? 0) && ! ($values[2] ?? 0)) {
            return [];
        }

        return [
            'visitors' => (int) $values[0],
            'new_visitors' => (int) $values[1],
            'sessions' => (int) $values[2],
            'engagement' => ($values[4] ?? 0) > 0 ? (int) round((float) $values[3] / (int) $values[4]) : null,
        ];
    }

    private function ranked(array $report): array
    {
        $rows = [];
        foreach ($report['rows'] ?? [] as $row) {
            $label = $row['dimensionValues'][0]['value'] ?? null;
            $count = (int) ($row['metricValues'][0]['value'] ?? 0);
            if (is_string($label) && $label !== '' && $count > 0) {
                $rows[] = [$label, $count];
            }
        }

        return $rows;
    }

    private function daily(array $report, int $days): array
    {
        $counts = array_column($this->ranked($report), 1, 0);
        if ($counts === []) {
            return [];
        }

        // Include zero-traffic dates using the property's reporting timezone.
        $today = CarbonImmutable::now($report['metadata']['timeZone'] ?? 'UTC')->startOfDay();
        $result = [];
        for ($day = $today->subDays($days); $day < $today; $day = $day->addDay()) {
            $result[] = [$day->format('M j'), $counts[$day->format('Ymd')] ?? 0];
        }

        return $result;
    }

    private function languages(array $report): array
    {
        $counts = [];
        $locales = config('interface.locales', []);
        foreach ($this->ranked($report) as [$path, $views]) {
            if (! str_starts_with($path, '/')) {
                continue;
            }
            $prefix = explode('/', $path, 3)[1];
            $locale = isset($locales[$prefix]) ? $prefix : 'en';
            $counts[$locale] = ($counts[$locale] ?? 0) + $views;
        }
        arsort($counts);
        $top = [];
        foreach (array_slice($counts, 0, 10, true) as $locale => $count) {
            $top[] = [$locales[$locale]['admin_name'] ?? $locales[$locale]['name'] ?? $locale, $count];
        }

        return $top;
    }

    private function dimensionFilter(string $name, array $values, bool $negate = false): array
    {
        $filter = ['filter' => ['fieldName' => $name, 'inListFilter' => ['values' => $values]]];

        return $negate ? ['notExpression' => $filter] : $filter;
    }

    private function campaigns(string $property, array $range, array $report): array
    {
        $campaigns = [];
        foreach ($report['rows'] ?? [] as $row) {
            $label = $row['dimensionValues'][0]['value'] ?? '';
            if ($label !== '') {
                $campaigns[$label] = [
                    'name' => $label,
                    'sessions' => (int) ($row['metricValues'][0]['value'] ?? 0),
                    'revenue' => (float) ($row['metricValues'][1]['value'] ?? 0),
                ];
            }
        }

        if ($campaigns === []) {
            return ['campaigns' => [], 'ad_cost' => false];
        }

        $hasCost = false;
        foreach (array_chunk(array_map('strval', array_keys($campaigns)), 100) as $names) {
            $events = $this->request($property, 'runReport', [
                'dateRanges' => [$range],
                'dimensions' => $this->named(['sessionCampaignName', 'eventName']),
                'metrics' => $this->named(['keyEvents']),
                'dimensionFilter' => ['andGroup' => ['expressions' => [
                    $this->dimensionFilter('sessionCampaignName', $names),
                    $this->dimensionFilter('eventName', ['sign_up', 'purchase']),
                ]]],
                'limit' => '200',
            ]);
            foreach ($names as $name) {
                $campaigns[$name]['sign_up'] = $campaigns[$name]['purchase'] = $events === [] ? null : 0;
            }
            foreach ($events['rows'] ?? [] as $row) {
                [$name, $event] = array_column($row['dimensionValues'], 'value');
                if (isset($campaigns[$name]) && in_array($event, ['sign_up', 'purchase'], true)) {
                    $campaigns[$name][$event] = (int) ($row['metricValues'][0]['value'] ?? 0);
                }
            }

            $costs = $this->request($property, 'runReport', [
                'dateRanges' => [$range],
                'dimensions' => $this->named(['sessionGoogleAdsCampaignName']),
                'metrics' => $this->named(['advertiserAdCost']),
                'dimensionFilter' => $this->dimensionFilter('sessionGoogleAdsCampaignName', $names),
                'currencyCode' => 'USD',
                'limit' => '100',
            ]);
            foreach ($costs['rows'] ?? [] as $row) {
                $name = $row['dimensionValues'][0]['value'] ?? '';
                if (isset($campaigns[$name])) {
                    $campaigns[$name]['cost'] = (float) $row['metricValues'][0]['value'];
                    $hasCost = true;
                }
            }
        }

        return ['campaigns' => array_values($campaigns), 'ad_cost' => $hasCost];
    }

    private function funnel(string $property, array $range): array
    {
        $stepEvents = ['visitors' => 'session_start', 'create' => 'page_view', 'sign_up' => 'sign_up', 'purchase' => 'purchase'];
        $steps = [];
        foreach ($stepEvents as $step => $event) {
            $filter = ['funnelEventFilter' => ['eventName' => $event]];
            if ($step === 'create') {
                $filter['funnelEventFilter']['funnelParameterFilterExpression'] = ['funnelParameterFilter' => [
                    'eventParameterName' => 'page_location',
                    'stringFilter' => ['matchType' => 'FULL_REGEXP', 'value' => '^https?://[^/]+/(?:[a-z]{2}/)?create/?(?:[?#].*)?$'],
                ]];
            }
            $steps[] = ['name' => $step, 'filterExpression' => $filter];
        }

        $report = $this->request($property, 'runFunnelReport', [
            'dateRanges' => [$range], 'funnel' => ['steps' => $steps],
        ], 'v1alpha');
        $counts = array_fill_keys(array_keys($stepEvents), 0);
        foreach ($report['funnelTable']['rows'] ?? [] as $row) {
            $step = preg_replace('/^\d+\.\s*/', '', $row['dimensionValues'][0]['value'] ?? '');
            if (array_key_exists($step, $counts)) {
                $counts[$step] = (int) ($row['metricValues'][0]['value'] ?? 0);
            }
        }

        return $counts['visitors'] > 0 ? $counts : [];
    }
}
