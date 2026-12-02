<?php

namespace App\Services;

class OwnerStorageSignal
{
    public const WARNING = 80;

    public const CRITICAL = 90;

    public const TEMP_PATHS = ['/home/shrang/.tmp', '/home/shrang/.tmp/runtime',
        '/home/shrang/laravel-app/storage/app/runtime-temp', '/home/.agent-tmp',
        '/home/ajmalaand/.tmp', '/home/shelf/.tmp', '/home/personal/.tmp', '/home/shrang/.cache/pip',
        '/home/shrang/.tmp/experiments', '/home/.agent-cache/root/pip',
        '/home/ajmalaand/.cache/pip', '/home/shelf/.cache/pip', '/home/personal/.cache/pip'];

    /**
     * Alert lines for disks at or above the warning level, keyed by cooldown area.
     * Only path names, sizes and account names are reported; file contents are never read.
     *
     * @return array{storage: list<string>, storage_critical: list<string>}
     */
    public function collect(mixed $observed): array
    {
        $lines = ['storage_critical' => [], 'storage' => []];
        foreach ($this->fromObserver($observed) ?: $this->measured() as $disk) {
            if ($disk['percent'] < self::WARNING) {
                continue;
            }
            $critical = $disk['percent'] >= self::CRITICAL;
            $area = $critical ? 'storage_critical' : 'storage';
            $lines[$area][] = sprintf('%s is %d%% full (%s of %s). %s', $disk['name'], $disk['percent'], self::size($disk['used']), self::size($disk['size']),
                $critical ? 'Critical level (90% or more): free space now.' : 'Warning level (80%); a critical alert follows at 90%.');
            array_push($lines[$area], ...$disk['items']);
        }

        return $lines;
    }

    /** Disks reported by the root observer, which can measure every account's items. */
    private function fromObserver(mixed $observed): array
    {
        $disks = [];
        foreach (is_array($observed) ? array_slice($observed, 0, 16) : [] as $disk) {
            if (! is_array($disk) || ! in_array($disk['mount'] ?? null, ['/tmp', '/', ...self::TEMP_PATHS], true) || ! is_int($disk['percent'] ?? null)
                || ! is_int($disk['used'] ?? null) || ! is_int($disk['size'] ?? null)) {
                continue;
            }
            $items = [];
            foreach (is_array($disk['items'] ?? null) ? array_slice($disk['items'], 0, 5) : [] as $item) {
                if (is_array($item) && is_string($item['path'] ?? null) && is_int($item['bytes'] ?? null)) {
                    $items[] = self::clean($item['path']).' — '.self::size($item['bytes']).' — owner '.self::owner($item['owner'] ?? null);
                }
            }
            if ($items === []) {
                $items = ['Largest items are not available for this disk.'];
            } else {
                array_unshift($items, 'Largest items in '.$disk['mount'].':');
                if (($disk['complete'] ?? null) !== true) {
                    $items[] = 'The size listing ran out of time, so these sizes are incomplete.';
                }
            }
            $disks[] = ['name' => $disk['mount'], 'percent' => max(0, min(100, $disk['percent'])), 'used' => $disk['used'], 'size' => $disk['size'], 'items' => $items];
        }

        return $disks;
    }

    /** Fallback when the observer reported no disks: the application measures what it can see. */
    private function measured(): array
    {
        $disks = [];
        // /tmp by name: sys_get_temp_dir() follows TMPDIR and may point elsewhere.
        foreach (array_unique([storage_path(), '/tmp', sys_get_temp_dir(), config('temporary.root', storage_path('app/runtime-temp')), ...self::TEMP_PATHS]) as $path) {
            [$total, $free] = $this->space($path) ?? [0, 0];
            if ($total <= 0) {
                continue;
            }
            $disks[$total.':'.$free] ??= [
                'name' => 'The disk holding '.$path, 'percent' => intdiv(($total - $free) * 100, $total), 'used' => $total - $free, 'size' => $total,
                'items' => ['Largest items are not available because the server observer did not report this disk.'],
            ];
        }

        return array_values($disks);
    }

    /** @return array{0: int, 1: int}|null total and free bytes */
    protected function space(string $path): ?array
    {
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        return $total === false || $free === false ? null : [(int) $total, (int) $free];
    }

    /** A path name safe for email: one line, bounded, nothing shaped like an address or a token. */
    private static function clean(string $path): string
    {
        $path = preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u', '?', $path);
        if ($path === null) {
            return '[unreadable name]';
        }
        $path = preg_replace(['/[^\s\/@]+@[^\s\/@]+\.[^\s\/@]+/u', '/[A-Za-z0-9+=]{32,}/'], '[redacted]', $path);

        return mb_strlen($path) > 120 ? mb_substr($path, 0, 119).'…' : $path;
    }

    private static function owner(mixed $owner): string
    {
        return is_string($owner) && preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,31}$/D', $owner) ? $owner : 'unknown';
    }

    private static function size(int $bytes): string
    {
        foreach (['TB' => 1024 ** 4, 'GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $unit => $factor) {
            if ($bytes >= $factor) {
                return number_format($bytes / $factor, 1).' '.$unit;
            }
        }

        return $bytes.' B';
    }
}
