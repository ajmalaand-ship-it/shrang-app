<?php

namespace App\Services;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Throwable;

final class GoogleAnalyticsReports
{
    private const DIMENSIONS = [
        'countries' => 'country',
        'sources' => 'sessionSourceMedium',
        'landing_pages' => 'landingPage',
    ];

    public function dashboard(int $days): ?array
    {
        $property = (string) config('analytics.ga4_property_id');
        if (! ctype_digit($property) || ! in_array($days, [7, 30], true)) {
            return null;
        }

        try {
            $cached = Cache::remember("admin-ga4:v1:$property:$days", 3600, function () use ($property, $days) {
                try {
                    return ['report' => $this->fetch($property, $days)];
                } catch (Throwable) {
                    // Keep missing access and temporary API failures off the Admin page.
                    return ['report' => null];
                }
            });

            return $cached['report'] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    private function fetch(string $property, int $days): ?array
    {
        $path = (string) config('ai.vertex.key_path');
        if ($path === '' || ! is_readable($path)) {
            return null;
        }
        $credentials = new ServiceAccountCredentials(
            ['https://www.googleapis.com/auth/analytics.readonly'],
            json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR),
        );
        $token = $credentials->fetchAuthToken(fn (RequestInterface $request) => Http::timeout(3)
            ->withoutRedirecting()
            ->withHeaders($request->getHeaders())
            ->withBody((string) $request->getBody(), $request->getHeaderLine('Content-Type'))
            ->send($request->getMethod(), (string) $request->getUri())->toPsrResponse())['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            return null;
        }

        $current = ['startDate' => $days.'daysAgo', 'endDate' => 'yesterday'];
        $previous = ['startDate' => ($days * 2).'daysAgo', 'endDate' => ($days + 1).'daysAgo'];
        $metrics = [['name' => 'totalUsers'], ['name' => 'sessions']];
        $requests = [
            ['dateRanges' => [$current], 'metrics' => $metrics],
            ['dateRanges' => [$previous], 'metrics' => $metrics],
        ];
        foreach (self::DIMENSIONS as $dimension) {
            $requests[] = [
                'dateRanges' => [$current],
                'dimensions' => [['name' => $dimension]],
                'metrics' => [['name' => 'sessions']],
                'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
                'limit' => 5,
            ];
        }

        $response = Http::withToken($token)->acceptJson()->timeout(4)->withoutRedirecting()
            ->post("https://analyticsdata.googleapis.com/v1beta/properties/$property:batchRunReports", ['requests' => $requests]);
        $reports = $response->successful() ? $response->json('reports') : null;
        if (! is_array($reports) || count($reports) !== count($requests)) {
            return null;
        }

        $result = [];
        foreach (['current', 'previous'] as $index => $period) {
            $values = $reports[$index]['rows'][0]['metricValues'] ?? [];
            $result[$period] = [
                'visitors' => (int) ($values[0]['value'] ?? 0),
                'sessions' => (int) ($values[1]['value'] ?? 0),
            ];
        }
        if (! array_sum($result['current'])) {
            return null;
        }

        foreach (array_keys(self::DIMENSIONS) as $index => $name) {
            $result[$name] = [];
            foreach (array_slice($reports[$index + 2]['rows'] ?? [], 0, 5) as $row) {
                $label = $row['dimensionValues'][0]['value'] ?? null;
                if (is_string($label)) {
                    $result[$name][] = [$label, (int) ($row['metricValues'][0]['value'] ?? 0)];
                }
            }
        }

        return $result;
    }
}
