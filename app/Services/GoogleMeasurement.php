<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class GoogleMeasurement
{
    public const CONSENT_COOKIE = 'shrang_measurement_consent';

    public const CAMPAIGN_COOKIE = 'shrang_first_campaign';

    public const EVENTS_PLACEHOLDER = '/* shrang measurement events */[]';

    public const COOKIE_MINUTES = 60 * 24 * 180;

    private const CONSENT_COUNTRIES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
        'IS', 'IT', 'LV', 'LI', 'LT', 'LU', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SK', 'SI',
        'ES', 'SE', 'GB', 'CH',
    ];

    public static function enabled(): bool
    {
        if (app()->environment('testing')) {
            return (bool) config('analytics.google_measurement', false);
        }
        $attributes = request()->attributes;
        $key = 'shrang.google_measurement_schema_ready';
        if (! $attributes->has($key)) {
            $attributes->set($key, Schema::hasColumn('users', 'google_signup_pending'));
        }

        return $attributes->getBoolean($key);
    }

    public function consent(Request $request): array
    {
        if ($request->attributes->has(self::CONSENT_COOKIE)) {
            return $request->attributes->get(self::CONSENT_COOKIE);
        }

        $choice = $request->cookie(self::CONSENT_COOKIE);
        $country = app(GeoLiteCountry::class)->forRequest($request);
        $needsChoice = in_array($country, self::CONSENT_COUNTRIES, true);
        $state = [
            'default' => $country !== null && ! $needsChoice ? 'granted' : 'denied',
            'choice' => in_array($choice, ['granted', 'denied'], true) ? $choice : null,
            'prompt' => $needsChoice && ! in_array($choice, ['granted', 'denied'], true),
        ];
        $request->attributes->set(self::CONSENT_COOKIE, $state);

        return $state;
    }

    public function campaign(Request $request): array
    {
        $cookie = json_decode((string) $request->cookie(self::CAMPAIGN_COOKIE, ''), true);
        if (is_array($cookie) && $cookie !== []) {
            return $cookie;
        }

        $campaign = [];
        foreach ($request->query() as $key => $value) {
            if (count($campaign) === 12) {
                break;
            }
            if (preg_match('/\Autm_[a-z0-9_]{1,32}\z/', $key) && is_string($value)
                && preg_match('/\A[\p{L}\p{N}_ .+\-]{1,120}\z/u', trim($value))) {
                $campaign[$key] = trim($value);
            }
        }

        return $campaign;
    }

    public function signupAttributes(Request $request): array
    {
        if (! self::enabled()) {
            return [];
        }
        $consent = $this->consent($request);
        $campaign = ($consent['choice'] ?? $consent['default']) === 'granted' ? $this->campaign($request) : [];

        return ['first_campaign' => $campaign ?: null, 'google_signup_pending' => true];
    }

    public function events(Request $request): array
    {
        if (! $request->isMethod('GET') || ! ($user = $request->user())) {
            return [];
        }

        $events = [];
        if (User::whereKey($user->id)->where('google_signup_pending', true)->toBase()->update(['google_signup_pending' => false])) {
            $events[] = ['event' => 'sign_up'];
        }

        // A rendered response can be a fetch, a prefetch or an immediate redirect.
        // Only a loaded browser tag can request the actual purchase payload.
        if (PurchaseMeasurement::pending($user)) {
            $events[] = ['event' => 'purchase_pending'];
        }

        return $events;
    }
}
