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

    private function lockDay(string $day): void
    {
        DB::table('provider_spend_days')->insertOrIgnore(['utc_day' => $day]);
        DB::table('provider_spend_days')->where('utc_day', $day)->lockForUpdate()->firstOrFail();
    }

    private function cap(): int
    {
        // Read exact stored decimal, never the float convenience getter or cached value.
        $value = DB::table('admin_settings')->where('key', 'daily_spend_cap_usd')->value('value') ?? '50';
        $cap = self::microUsd($value);
        if ($cap <= 0) {
            throw new RuntimeException('Provider budget is unavailable.');
        }

        return $cap;
    }

    private function exposure(string $day): int
    {
        $total = 0;
        // Current reads under the day mutex avoid stale MySQL repeatable-read snapshots.
        foreach (DB::table('provider_exposures')->where(function ($query) use ($day) {
            $query->where('state', 'reserved')->orWhere(function ($q) use ($day) {
                $q->where('utc_day', $day)->where('state', 'chargeable');
            });
        })->selectRaw('provider_exposures.*, CAST(settled_cost_usd AS CHAR) AS settled_cost_usd')->lockForUpdate()->get() as $row) {
            $total += max((int) $row->authorized_micro_usd,
                $row->settled_cost_usd === null ? 0 : self::microUsd($row->settled_cost_usd));
        }
        foreach (DB::table('ai_usage_logs')->whereNull('provider_exposure_key')
            ->where('created_at', '>=', $day.' 00:00:00')->where('created_at', '<', now('UTC')->startOfDay()->addDay()->format('Y-m-d H:i:s'))
            ->selectRaw('CAST(provider_cost_usd AS CHAR) AS provider_cost_usd')->lockForUpdate()->get() as $row) {
            if ($row->provider_cost_usd === null) {
                throw new RuntimeException('Today contains unknown provider spend.');
            }
            $total += self::microUsd($row->provider_cost_usd);
        }

        return $total;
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
            if ($this->exposure($day) + $quote['micro_usd'] > $this->cap()) {
                throw new RuntimeException('Provider budget is unavailable.');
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
                if ($row->state !== 'reserved' || $this->exposure($day) > $this->cap()) {
                    throw new RuntimeException('Provider budget is unavailable.');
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
