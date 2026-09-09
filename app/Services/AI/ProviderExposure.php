<?php

namespace App\Services\AI;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class ProviderExposure
{
    public function __construct(private readonly LyriaPricing $pricing) {}

    public static function microUsd(mixed $value): int
    {
        if (! is_string($value) && ! is_int($value)) {
            throw new RuntimeException('Trustworthy monetary amount is required.');
        }
        if (! preg_match('/^(\d{1,8})(?:\.(\d{1,6}))?$/D', (string) $value, $match)) {
            throw new RuntimeException('Trustworthy monetary amount is required.');
        }

        return (int) $match[1] * 1000000 + (int) str_pad($match[2] ?? '', 6, '0');
    }

    // Retained only as a transaction mutex for duplicate protection; never a spending cap.
    private function lockDay(string $day): void
    {
        DB::table('provider_spend_days')->insertOrIgnore(['utc_day' => $day]);
        DB::table('provider_spend_days')->where('utc_day', $day)->lockForUpdate()->firstOrFail();
    }

    public function invoke(string $key, string $provider, string $model, int $count, Closure $prepare): mixed
    {
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Provider authorization requires its own committed transaction.');
        }
        if (! preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new RuntimeException('Provider request identity is required.');
        }
        $quote = $this->pricing->quote($provider, $model, $count);
        DB::transaction(function () use ($key, $provider, $model, $count, $quote) {
            $day = now('UTC')->toDateString();
            $this->lockDay($day);
            // A repeated job never authorizes a second paid HTTP call, even after UTC rollover.
            if (DB::table('provider_exposures')->where('request_key', $key)->lockForUpdate()->first()) {
                throw new RuntimeException('Provider request was already authorized.');
            }
            DB::table('provider_exposures')->insert([
                'request_key' => $key, 'utc_day' => $day, 'provider' => $provider, 'model' => $model,
                'billable_count' => $count, 'authorized_micro_usd' => $quote['micro_usd'],
                'settled_cost_usd' => null, 'currency' => 'USD', 'pricing_reference' => $quote['reference'],
                'state' => 'reserved', 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        }, 3);
        try {
            $send = $prepare();
            if (! $send instanceof Closure) {
                throw new RuntimeException('Provider transport preparation failed.');
            }
            DB::transaction(function () use ($key) {
                $day = now('UTC')->toDateString();
                $this->lockDay($day);
                $row = DB::table('provider_exposures')->where('request_key', $key)->lockForUpdate()->firstOrFail();
                if ($row->state !== 'reserved') {
                    throw new RuntimeException('Provider request is not reserved.');
                }
                DB::table('provider_exposures')->where('request_key', $key)->update(['state' => 'chargeable', 'utc_day' => $day, 'updated_at' => now('UTC')]);
            }, 3);
        } catch (Throwable $error) {
            // The transport closure has not been invoked: no paid request could have occurred.
            DB::table('provider_exposures')->where('request_key', $key)->where('state', 'reserved')->update(['state' => 'released', 'updated_at' => now('UTC')]);
            throw $error;
        }

        // Once dispatch might occur, retain exposure even on timeout, denial, parser or storage failure.
        return $send();
    }
}
