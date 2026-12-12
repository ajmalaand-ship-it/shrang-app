<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

final class CheckoutLocation
{
    private const COUNTRIES = ['IR', 'CU', 'KP', 'SY'];

    public function __construct(private GeoLiteCountry $geo) {}

    public function restrictedRegion(Request $request): bool
    {
        // DB-IP records the affected subdivisions under both country codes.
        return in_array($this->geo->forRequest($request), ['UA', 'RU'], true)
            && in_array($this->geo->subdivision($request), ['43', '40', '14', '09'], true);
    }

    public function blocked(Request $request): bool
    {
        return in_array($this->geo->forRequest($request), self::COUNTRIES, true)
            || $this->restrictedRegion($request);
    }

    public static function restrictedReceiver(?User $user): bool
    {
        return $user && (in_array($user->signup_country, self::COUNTRIES, true)
            || in_array($user->last_country, self::COUNTRIES, true)
            || $user->signup_restricted_region || $user->last_restricted_region);
    }
}
