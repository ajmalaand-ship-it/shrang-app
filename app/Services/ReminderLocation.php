<?php

namespace App\Services;

use App\Models\PaymentOrder;
use App\Models\User;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

final class ReminderLocation
{
    public function __construct(private GeoLiteCountry $geo) {}

    private function zone(?string $country): ?string
    {
        return preg_match('/^[A-Z]{2}$/D', $country ?? '')
            ? (DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country)[0] ?? null) : null;
    }

    public function resolve(User $user): string
    {
        if ($zone = $this->zone($user->last_country) ?? $this->zone($user->signup_country)) {
            return $zone;
        }

        $saved = json_decode($user->reminder_location_guess ?? '', true);
        if (isset($saved['timezone']) && in_array($saved['timezone'], DateTimeZone::listIdentifiers(), true)) {
            return $saved['timezone'];
        }

        $guess = $this->guess($user);
        DB::table('users')->where('id', $user->id)->whereNull('reminder_location_guess')
            ->update(['reminder_location_guess' => json_encode($guess, JSON_THROW_ON_ERROR)]);

        return $guess['timezone'];
    }

    private function guess(User $user): array
    {
        foreach (PaymentOrder::whereUserId($user->id)->latest()->get(['stripe_response']) as $order) {
            foreach (['checkout_context.country', 'customer_details.address.country', 'billing_details.address.country', 'latest_charge.billing_details.address.country'] as $path) {
                $country = data_get($order->stripe_response, $path);
                if (is_string($country) && $zone = $this->zone($country)) {
                    return $this->record($country, $zone, 'checkout');
                }
            }
        }
        $ip = DB::table('sessions')->whereRaw('CAST(user_id AS CHAR) = ?', [$user->id])->whereNotNull('ip_address')->latest('last_activity')->value('ip_address');
        if ($ip && ($country = $this->geo->lookup($ip)) && ($zone = $this->zone($country))) {
            return $this->record($country, $zone, 'session');
        }
        foreach ([$user->interface_language, $user->main_song_language, $user->preferred_language] as $code) {
            $country = match ($code) {
                'ps','fa','fa_af' => 'AF','fa-ir','fa_ir' => 'IR','ur' => 'PK','hi' => 'IN','ar' => 'SA',default => null
            };
            if ($country) {
                return $this->record($country, $this->zone($country), 'language');
            }
        }

        return $this->record(null, 'UTC', 'fallback');
    }

    private function record(?string $country, string $timezone, string $source): array
    {
        return ['guessed' => true, ...compact('country', 'timezone', 'source')];
    }
}
