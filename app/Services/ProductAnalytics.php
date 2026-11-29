<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use Throwable;

final class ProductAnalytics
{
    // Values must come from persisted business truth, never request payloads.
    public function capture(string $event, string $userId, string $key, string $timestamp, array $properties = [], string $platform = 'web'): bool
    {
        try {
            $token = config('analytics.posthog_token');
            if (! is_string($token) || $token === '' || $userId === '') {
                return false;
            }
            $properties = array_intersect_key($properties, array_flip([
                'generation_type', 'provider', 'language', 'credits_reserved', 'credits_used',
                'result', 'failure_category', 'visibility', 'credits_purchased', 'amount_cents',
                'currency', 'package_id',
                'detected_language', 'selected_language', 'pashto_option',
            ]));
            $response = Http::connectTimeout(0.5)->timeout(1)->withoutRedirecting()->post(
                rtrim((string) config('analytics.posthog_host'), '/').'/capture/',
                [
                    'api_key' => $token,
                    'event' => $event,
                    'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'shrang:'.$key)->toString(),
                    'timestamp' => $timestamp,
                    'properties' => array_merge($properties, [
                        'distinct_id' => $userId,
                        'platform' => in_array($platform, ['web', 'android', 'ios'], true) ? $platform : 'web',
                        'event_source' => 'server',
                        '$geoip_disable' => true,
                        '$process_person_profile' => $event !== 'server_analytics_verified',
                    ]),
                ],
            );
            if ($response->successful() && (in_array(strtolower(trim($response->body())), ['1', 'ok'], true)
                || in_array($response->json('status'), [1, 'Ok', 'ok'], true))) {
                return true;
            }
        } catch (Throwable) {
            // Analytics must never escape into a business transaction or worker.
        }
        try {
            Log::notice('Product analytics delivery unavailable');
        } catch (Throwable) {
            // Even a broken log sink must remain observational.
        }

        return false;
    }
}
