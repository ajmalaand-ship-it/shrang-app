<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\Process\Process;
use Throwable;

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
            $request->attributes->set($key, $this->lookupCode($request->ip(), 'City', ['subdivisions', '0', 'iso_code']));
        }

        return $request->attributes->get($key);
    }

    public function lookup(?string $ip): ?string
    {
        return $this->lookupCode($ip, 'Country', ['country', 'iso_code']);
    }

    private function lookupCode(?string $ip, string $edition, array $path): ?string
    {
        $database = "/usr/share/GeoIP/GeoLite2-{$edition}.mmdb";
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) || ! is_readable($database)) {
            return null;
        }

        try {
            $lookup = new Process(['/usr/bin/mmdblookup', '--file', $database, '--ip', $ip, ...$path]);
            $lookup->setTimeout(0.5);
            if ($lookup->run() === 0 && preg_match('/"([A-Z0-9]{2})"\s+<utf8_string>/', $lookup->getOutput(), $match)) {
                return $match[1];
            }
        } catch (Throwable) {
            // An unavailable lookup leaves the country unknown.
        }

        return null;
    }
}
