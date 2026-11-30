<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class OwnerProviderLogSignal
{
    public function repeatedFailure(): bool
    {
        $counts = [];
        foreach ($this->paths((string) config('logging.default')) as $path) {
            if (! is_readable($path)) {
                continue;
            }
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                continue;
            }
            try {
                $size = fstat($handle)['size'];
                fseek($handle, max(0, $size - 262144));
                $tail = stream_get_contents($handle, 262144);
            } finally {
                fclose($handle);
            }
            foreach (explode("\n", (string) $tail) as $line) {
                // Exact production messages only: shared files may contain testing/local entries.
                // Context is inspected locally and never returned.
                if (! preg_match('/^\[([0-9-]{10} [0-9:]{8})\] production\.ERROR: (LyriaProvider developer error|LyriaProvider exception|Gemini31 cover error|GeminiProvider error|Gemini31 cover exception|GeminiProvider exception) (\{[^\r\n]*\})\s*$/D', $line, $match)) {
                    continue;
                }
                try {
                    $at = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $match[1], config('app.timezone', 'UTC'));
                } catch (\Throwable) {
                    continue;
                }
                if (! $at || $at->lt(now()->subMinutes(15)) || $at->gt(now())) {
                    continue;
                }
                $context = json_decode($match[3], true);
                if (! is_array($context)) {
                    continue;
                }
                $status = $context['http_status'] ?? $context['status'] ?? null;
                $connectionFailure = ($context['exception'] ?? null) === 'Illuminate\\Http\\Client\\ConnectionException';
                if (! $connectionFailure && (! is_int($status) || ($status !== 429 && ($status < 500 || $status > 599)))) {
                    continue;
                }
                // Five identical signal types exceed one job's existing three-attempt maximum.
                $counts[$match[2]] = ($counts[$match[2]] ?? 0) + 1;
                if ($counts[$match[2]] >= 5) {
                    return true;
                }
            }
        }

        return false;
    }

    private function paths(string $channel, int $depth = 0): array
    {
        if ($depth > 3) {
            return [];
        }
        $definition = config('logging.channels.'.$channel, []);
        if (($definition['driver'] ?? null) === 'stack') {
            $paths = [];
            foreach (array_slice($definition['channels'] ?? [], 0, 4) as $child) {
                $paths = array_merge($paths, $this->paths($child, $depth + 1));
            }

            return array_slice(array_values(array_unique($paths)), 0, 4);
        }
        $path = $definition['path'] ?? null;
        if (! is_string($path)) {
            return [];
        }
        if (($definition['driver'] ?? null) === 'single') {
            return [$path];
        }
        if (($definition['driver'] ?? null) === 'daily') {
            $info = pathinfo($path);

            return array_map(fn ($date) => ($info['dirname'] ?? '.').'/'.$info['filename'].'-'.$date.'.'.($info['extension'] ?? 'log'), [now()->format('Y-m-d'), now()->subDay()->format('Y-m-d')]);
        }

        return [];
    }
}
