<?php

namespace App\Services\Pashto;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class HarakatCallLog
{
    public function recent(string $language): array
    {
        return Cache::get($this->key($language), []);
    }

    public function record(string $language, array $attempt): void
    {
        $entry = [
            'at' => now()->toIso8601String(),
            ...array_intersect_key($attempt, array_flip(['provider', 'chunk', 'role', 'latency_ms', 'code', 'repaired'])),
        ];
        Log::info('Harakat marking call', ['language' => $language, ...$entry]);

        $key = $this->key($language);
        try {
            Cache::lock($key.':write', 5)->block(1, function () use ($key, $entry): void {
                $recent = Cache::get($key, []);
                Cache::put($key, array_slice([$entry, ...$recent], 0, 20), now()->addDays(7));
            });
        } catch (\Throwable $error) {
            Log::warning('Recent harakat calls could not be updated', ['exception' => $error::class]);
        }
    }

    private function key(string $language): string
    {
        return 'harakat:recent-calls:'.$language;
    }
}
