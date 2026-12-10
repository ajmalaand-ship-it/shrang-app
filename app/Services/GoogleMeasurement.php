<?php

namespace App\Services;

use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Throwable;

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
        $country = $this->country($request->ip());
        $needsChoice = in_array($country, self::CONSENT_COUNTRIES, true);
        $state = [
            'default' => $country !== null && ! $needsChoice ? 'granted' : 'denied',
            'choice' => in_array($choice, ['granted', 'denied'], true) ? $choice : null,
            'prompt' => $needsChoice && ! in_array($choice, ['granted', 'denied'], true),
        ];
        $request->attributes->set(self::CONSENT_COOKIE, $state);

        return $state;
    }

    public function country(?string $ip): ?string
    {
        $database = '/usr/share/GeoIP/GeoLite2-Country.mmdb';
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) || ! is_readable($database)) {
            return null;
        }

        try {
            $lookup = new Process(['/usr/bin/mmdblookup', '--file', $database, '--ip', $ip, 'country', 'iso_code']);
            $lookup->setTimeout(0.5);
            if ($lookup->run() === 0 && preg_match('/"([A-Z]{2})"\s+<utf8_string>/', $lookup->getOutput(), $match)) {
                return $match[1];
            }
        } catch (Throwable) {
            // An unknown country keeps measurement off until the visitor opts in.
        }

        return null;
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

        $orders = PaymentOrder::query()->where('user_id', $user->id)->where('google_purchase_pending', true)
            ->whereNotNull('paid_at')->where('currency', 'USD')->orderBy('paid_at')->orderBy('id')
            ->get(['id', 'amount_cents']);
        foreach ($orders as $order) {
            if (PaymentOrder::whereKey($order->id)->where('google_purchase_pending', true)
                ->toBase()->update(['google_purchase_pending' => false])) {
                $events[] = [
                    'event' => 'purchase',
                    'value' => (int) $order->amount_cents / 100,
                    'currency' => 'USD',
                    'transaction_id' => (string) $order->id,
                ];
            }
        }

        return $events;
    }
}
