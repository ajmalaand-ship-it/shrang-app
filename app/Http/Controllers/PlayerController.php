<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\ClipLike;
use App\Models\MediaAsset;
use App\Services\ClipStatsService;
use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use App\Services\MediaService;
use App\Services\PromptService;
use App\Services\PublicSongIndex;
use App\Services\SongVoices;
use Illuminate\Support\Str;
use Illuminate\Http\Request;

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

        $indexableAdminSong = app(\App\Services\AdminSongPublication::class)->published()->whereKey($clip->id)->exists();
        $duplicateSong = $indexableAdminSong && app(PublicSongIndex::class)->isDuplicate($clip);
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
        $recording = $indexableAdminSong ? array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'MusicRecording',
            'name' => $clip->public_display_title,
            'url' => $playerCanonical,
            'inLanguage' => str_replace('_', '-', $clip->language),
            'image' => $coverUrl,
            'duration' => $audioAsset?->duration_seconds ? 'PT'.$audioAsset->duration_seconds.'S' : null,
            'audio' => $audioUrl ? ['@type' => 'AudioObject', 'contentUrl' => $audioUrl] : null,
        ]) : null;

        $language = $clip->language === 'fa' ? 'fa_af' : $clip->language;
        $langLabel = app(LanguageService::class)->generationLanguages()[$language]['english'] ?? strtoupper($language);
        $seconds = (int) round($audioAsset?->duration_seconds ?? $reelAsset?->duration_seconds ?? 0);
        $durationLabel = $seconds > 0 ? __('ui.song_studio.audio_time', [
            'minutes' => intdiv($seconds, 60),
            'seconds' => sprintf('%02d', $seconds % 60),
        ]) : null;
        [$songStyle, $songVoice] = $this->publicSongDetails($clip, $audioAsset);

        $songDescription = null;
        if ($indexableAdminSong && $clip->lyrics_public && $audioUrl && filled($clip->lyrics_input)) {
            $details = implode(' · ', array_filter([$langLabel, $songStyle, $durationLabel, $songVoice]));
            $words = Str::squish($clip->lyrics_input);
            $limit = max(65, 155 - mb_strlen($details));
            if (mb_strlen($words) > $limit) {
                // Repeated openings can still have the same voice and duration.
                $start = preg_replace('/\s+\S*$/u', '', mb_substr($words, 0, $limit - 38));
                $offset = max($limit - 38, intdiv(mb_strlen($words), 2));
                $excerpt = preg_replace('/^\S*\s+|\s+\S*$/u', '', mb_substr($words, $offset, 35));
                $words = $start.' … '.$excerpt.'…';
            }
            $songDescription = $words.' — '.$details;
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
            'indexableAdminSong',
            'recording',
            'duplicateSong',
            'songDescription',
            'playerCanonical',
            'langLabel',
            'durationLabel',
            'songStyle',
            'songVoice',
        ));

        return $indexableAdminSong && ! $duplicateSong ? $response : $response->header('X-Robots-Tag', 'noindex');
    }

    private function publicSongDetails(Clip $clip, ?MediaAsset $audio): array
    {
        if ($audio?->type !== 'song_audio') {
            return [null, null];
        }

        $jobs = $clip->generationJobs()->where('job_class', GenerateSongJob::class)->where('status', 'done');
        if ($audio->generation_job_id) {
            $jobs->whereKey($audio->generation_job_id);
        }

        $sources = $jobs->limit(2)->get(['request_metadata', 'retry_request']);
        if ($sources->count() !== 1) {
            return [null, null];
        }

        $source = $sources->first();
        $style = $source->request_metadata['style'] ?? $source->retry_request['input']['style'] ?? null;
        $voice = $source->request_metadata['voice'] ?? $source->retry_request['input']['voice'] ?? null;
        $voice = SongVoices::normalize(is_string($voice) ? $voice : null);
        $styleLabel = is_string($style) ? (app(PromptService::class)->getStylesForLanguage($clip->language)[$style] ?? $style) : null;
        $styleKey = config('song-style-labels')[$styleLabel] ?? null;

        return [
            $styleKey ? __($styleKey) : null,
            $voice !== SongVoices::DEFAULT ? __('ui.voices.options.'.$voice.'.0') : null,
        ];
    }
}
