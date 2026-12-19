<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\ClipLike;
use App\Models\MediaAsset;
use App\Services\AudioValidationService;
use App\Services\ClipStatsService;
use App\Services\InterfaceFormat;
use App\Services\MediaStorageService;
use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use App\Services\MediaService;
use App\Services\PromptService;
use App\Services\PublicSongIndex;
use App\Services\SongVoices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PlayerController extends Controller
{
    public function __construct(
        private readonly MediaService $mediaService,
        private readonly ClipStatsService $statsService,
    ) {}

    public function show(Request $request, string $slug): \Illuminate\Http\Response
    {
        $clip = Clip::where('slug', $slug)
            ->publiclyAvailable()
            ->first();
        return $clip && app(\App\Services\DiscoverService::class)->isInShowcase($clip) ? $this->renderPlayer($request, $clip) : $this->unavailable();
    }

    public function share(): \Illuminate\Http\Response
    {
        return $this->unavailable();
    }

    private function unavailable(): \Illuminate\Http\Response
    {
        return response()->view('pages.player.unavailable', ['privateShare' => true], 404)->withHeaders([
            'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function renderPlayer(Request $request, Clip $clip): \Illuminate\Http\Response
    {
        $mediaUrl = fn ($asset, bool $download = false) => ($download ? $this->mediaService->signedDownloadUrl($asset) : $this->mediaService->publicUrl($asset));
        $audioAsset = $this->mediaService->primaryAssetForClip($clip->id, 'song_audio')
            ?? $this->mediaService->primaryAssetForClip($clip->id, 'bed_audio')
            ?? $this->mediaService->primaryAssetForClip($clip->id, 'uploaded_audio');
        $coverAsset = $this->mediaService->primaryAssetForClip($clip->id, 'cover_image');
        $reelAsset = $this->mediaService->primaryAssetForClip($clip->id, 'reel_video');
        $audioUrl = $audioAsset ? $mediaUrl($audioAsset) : null;
        $coverUrl = $coverAsset ? $mediaUrl($coverAsset) : null;
        $reelUrl = $reelAsset ? $mediaUrl($reelAsset) : null;
        $downloadUrl = $clip->allow_download && $audioAsset
            ? $mediaUrl($audioAsset, true)
            : null;
        $reelDownloadUrl = $clip->allow_download && $reelAsset
            ? $mediaUrl($reelAsset, true)
            : null;

        $guestToken = $this->statsService->getGuestToken($request);
        $likeCount = $clip->stat?->like_count ?? 0;

        if (auth()->check()) {
            $liked = ClipLike::where('clip_id', $clip->id)
                ->where('user_id', auth()->id())
                ->exists();
        } else {
            $liked = ClipLike::where('clip_id', $clip->id)
                ->where('guest_token', $guestToken)
                ->exists();
        }
        // OG image uses cover until reel thumbnail extraction is available.
        // Do not use MP4 reel URL as og:image.
        $ogImageUrl = $coverUrl;

        $playerCanonical = InterfaceLinks::playerCanonical($clip);
        $language = $clip->language === 'fa' ? 'fa_af' : $clip->language;
        $langLabel = app(LanguageService::class)->generationLanguages()[$language]['english'] ?? strtoupper($language);
        $seconds = (int) round($audioAsset?->duration_seconds ?? 0);
        if (! $seconds && $audioAsset?->type === 'song_audio') {
            // Older recordings lack a measured duration. Read the local file without modifying it.
            $seconds = Cache::remember('player-duration:'.$audioAsset->id.':'.$audioAsset->updated_at?->timestamp,
                now()->addDay(), function () use ($audioAsset) {
                    $path = app(MediaStorageService::class)->path($audioAsset);
                    try {
                        $probe = app(AudioValidationService::class)->probeMp3($path);
                    } catch (\Symfony\Component\Process\Exception\RuntimeException) {
                        // Keep the player available if a legacy file cannot be probed.
                        return 0;
                    }

                    return (int) round($probe['duration_seconds'] ?? 0);
                });
        }
        $seconds = $seconds ?: (int) round($reelAsset?->duration_seconds ?? 0);
        $durationLabel = $seconds > 0 ? __('ui.song_studio.audio_time', [
            'minutes' => intdiv($seconds, 60),
            'seconds' => sprintf('%02d', $seconds % 60),
        ]) : null;
        [$songStyle, $songVoice, $style] = $this->publicSongDetails($clip, $audioAsset);

        $songLinks = collect();
        $songTitle = __('seo.title_formats.title_shrang', ['title' => $clip->public_display_title]);
        $songDescription = null;
        $recording = $breadcrumbs = null;
        if ($audioAsset?->type === 'song_audio') {
            $songs = app(PublicSongIndex::class);
            $songLinks = $songs->links($language, $clip, $style);
            $songStyle ??= __('search.unspecified');
            $locale = InterfaceLinks::playerLocale($clip);
            $recording = array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'MusicRecording',
                'name' => $clip->public_display_title,
                'url' => $playerCanonical,
                'inLanguage' => str_replace('_', '-', $language),
                'genre' => $songStyle,
                'image' => $coverUrl,
                'duration' => $seconds ? 'PT'.$seconds.'S' : null,
                'datePublished' => $clip->created_at?->toDateString(),
                'audio' => $audioUrl ? ['@type' => 'AudioObject', 'contentUrl' => $audioUrl] : null,
            ]);
            $breadcrumbs = [
                '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('ui.home.brand'),
                        'item' => InterfaceLinks::route('home', locale: $locale)],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('ui.nav.discover'),
                        'item' => InterfaceLinks::route('discover', locale: $locale)],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $clip->public_display_title, 'item' => $playerCanonical],
                ],
            ];
            $publicWords = $clip->lyrics_public && filled($clip->lyrics_input);
            if ($publicWords || filled($clip->title)) {
                $edition = $publicWords ? $songs->edition($clip, $language) : 1;
                $date = $clip->created_at ? InterfaceFormat::date($clip->created_at, 'M j, Y') : '';
                $label = __('search.listen', ['title' => $clip->public_display_title]);
                if ($edition > 1) {
                    $label .= ' · #'.InterfaceFormat::number($edition);
                }
                $songTitle = __('seo.title_formats.title_shrang', [
                    'title' => $publicWords ? $label : $label.' · '.$langLabel,
                ]);
                $songDescription = implode(' · ', array_filter([$label, $langLabel, $songStyle, $durationLabel, $date]));
            }
        }

        $response = response()->view('pages.player.show', compact(
            'clip',
            'audioUrl',
            'coverUrl',
            'reelUrl',
            'downloadUrl',
            'reelDownloadUrl',
            'ogImageUrl',
            'liked',
            'likeCount',
            'guestToken',
            'songLinks',
            'songTitle',
            'language',
            'recording',
            'breadcrumbs',
            'songDescription',
            'playerCanonical',
            'langLabel',
            'durationLabel',
            'songStyle',
            'songVoice',
        ));

        return ($clip->lyrics_public && $recording) ? $response : $response->header('X-Robots-Tag', 'noindex');
    }

    private function publicSongDetails(Clip $clip, ?MediaAsset $audio): array
    {
        if ($audio?->type !== 'song_audio') {
            return [null, null, null];
        }

        $jobs = $clip->generationJobs()->where('job_class', GenerateSongJob::class)->where('status', 'done');
        if ($audio->generation_job_id) {
            $jobs->whereKey($audio->generation_job_id);
        }

        $sources = $jobs->limit(2)->get(['request_metadata', 'retry_request']);
        if ($sources->count() !== 1) {
            return [null, null, null];
        }

        $source = $sources->first();
        $style = $source->request_metadata['style'] ?? $source->retry_request['input']['style'] ?? null;
        $voice = $source->request_metadata['voice'] ?? $source->retry_request['input']['voice'] ?? null;
        $voice = SongVoices::normalize(is_string($voice) ? $voice : null);
        $styleKey = is_string($style) ? app(PromptService::class)->styleTranslation($clip->language, $style) : null;

        return [
            $style === '' ? __('search.automatic') : ($styleKey ? __($styleKey) : null),
            $voice !== SongVoices::DEFAULT ? __('ui.voices.options.'.$voice.'.0') : null,
            is_string($style) ? $style : null,
        ];
    }
}
