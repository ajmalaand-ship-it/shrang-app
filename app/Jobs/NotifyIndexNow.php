<?php

namespace App\Jobs;

use App\Services\AdminSettingsService;
use App\Services\InterfaceLinks;
use App\Services\PublicSongIndex;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class NotifyIndexNow implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    private const SNAPSHOT = 'indexnow:public:v1';

    private const DAILY = 200;

    private const BATCH = 20;

    public static function verification(): string
    {
        return hash_hmac('sha256', 'shrang-indexnow-v1', app('encrypter')->getKey());
    }

    public function handle(PublicSongIndex $index, AdminSettingsService $settings): void
    {
        Cache::lock('indexnow:sync', 120)->get(function () use ($index, $settings) {
            $previous = Cache::get(self::SNAPSHOT);
            $songs = $index->sitemap();
            $current = [];
            foreach ($songs as $song) {
                $current[$song->id] = hash('sha256', serialize([
                    $song->slug, $song->title, $song->language, $song->getRawOriginal('updated_at'), $song->lyrics_input,
                ]));
            }

            // Establish a baseline on installation or cache loss without flooding search engines.
            if ($previous === null || ! $settings->get(AdminSettingsService::INDEX_NOW, true)) {
                Cache::forever(self::SNAPSHOT, $current);

                return;
            }

            $today = now('UTC');
            $counter = 'indexnow:sent:'.$today->toDateString();
            $used = (int) Cache::get($counter, 0);
            $limit = min(self::BATCH, self::DAILY - $used);
            if ($limit <= 0) {
                return;
            }

            // Never retain or resubmit withdrawn URLs, even on a failed request.
            $next = array_intersect_key($previous, $current);
            $urls = count($next) < count($previous) ? [route('sitemap')] : [];
            foreach ($songs as $song) {
                if (count($urls) >= $limit) {
                    break;
                }
                if (($previous[$song->id] ?? null) !== $current[$song->id]) {
                    $urls[] = InterfaceLinks::playerCanonical($song);
                    $next[$song->id] = $current[$song->id];
                }
            }
            if (! $urls) {
                return;
            }

            // Reserve attempts before sending. Only accepted batches advance the snapshot.
            Cache::put($counter, $used + count($urls), $today->copy()->addDay()->startOfDay());
            $response = Http::withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->post('https://api.indexnow.org/indexnow', [
                    'host' => parse_url(config('app.url'), PHP_URL_HOST),
                    'key' => self::verification(),
                    'urlList' => $urls,
                ]);
            if (in_array($response->status(), [200, 202], true)) {
                Cache::forever(self::SNAPSHOT, $next);
            } else {
                Log::warning('IndexNow batch rejected', ['status' => $response->status()]);
            }
        });
        app(\App\Services\ScheduleHealth::class)->completed('indexnow');
    }
}
