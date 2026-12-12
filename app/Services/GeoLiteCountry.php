<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\Process\Process;
use Throwable;

/** DB-IP Lite reader. Keep the existing binding for country consumers. */
class GeoLiteCountry
{
    public function forRequest(Request $request): ?string
    {
        $key = self::class;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $this->lookup($request->ip()));
        }

        return $request->attributes->get($key);
    }

    public function subdivision(Request $request): ?string
    {
        $key = self::class.'.subdivision';
        if (! $request->attributes->has($key)) {
            // City Lite supplies subdivision names, not ISO subdivision codes.
            $name = $this->lookupValue($request->ip(), 'city', ['subdivisions', '0', 'names', 'en']);
            $request->attributes->set($key, match ($name) {
                'Crimea', 'Autonomous Republic of Crimea', 'Republic of Crimea' => '43',
                'Sevastopol', 'Sevastopol City' => '40',
                'Donetsk', 'Donetsk Oblast' => '14',
                'Luhansk', 'Lugansk', 'Luhansk Oblast', 'Lugansk Oblast' => '09',
                default => null,
            });
        }

        return $request->attributes->get($key);
    }

    public function lookup(?string $ip): ?string
    {
        $code = $this->lookupValue($ip, 'country', ['country', 'iso_code']);

        return $code && preg_match('/^[A-Z]{2}$/D', $code) ? $code : null;
    }

    private function lookupValue(?string $ip, string $edition, array $path): ?string
    {
        $database = "/var/lib/shrang-dbip/current/{$edition}.mmdb";
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) || ! is_readable($database)) {
            return null;
        }

        try {
            $lookup = new Process(['/usr/bin/mmdblookup', '--file', $database, '--ip', $ip, ...$path]);
            $lookup->setTimeout(0.5);
            if ($lookup->run() === 0 && preg_match('/"([^"\r\n]+)"\s+<utf8_string>/', $lookup->getOutput(), $match)) {
                return $match[1];
            }
        } catch (Throwable) {
            // An unavailable lookup leaves the country unknown.
        }

        return null;
    }
}
