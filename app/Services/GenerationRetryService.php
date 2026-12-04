<?php

namespace App\Services;

use App\Http\Controllers\Creation\BedMusicController;
use App\Http\Controllers\Creation\SongController;
use App\Http\Controllers\Studio\AudioController;
use App\Http\Controllers\Studio\CoverController;
use App\Http\Controllers\Studio\ReelController;
use App\Http\Middleware\PreservePashtoLyrics;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

final class GenerationRetryService
{
    public const ROUTES = ['create.song', 'create.bed', 'studio.audio.regenerate', 'studio.cover', 'studio.reel'];

    public function rememberAudio(GenerationJob $job, string $lyrics, string $mode, ?string $singing): void
    {
        $snapshot = $job->retry_request;
        if (! $snapshot) {
            return;
        }
        $snapshot['input']['lyrics'] = $lyrics;
        // Retain reviewed text without depending on an expiring preparation cache.
        if ($job->job_class === GenerateSongJob::class) {
            $snapshot['input'] = [...$snapshot['input'], 'lyrics' => $lyrics,
                'pronunciation_mode' => $mode === 'automatic' && $singing ? 'manual' : $mode,
                'singing_version' => $singing];
        }
        $job->update(['retry_request' => $snapshot]);
    }

    public function retry(Request $request, GenerationJob $job): RedirectResponse
    {
        if (app(SongCoverService::class)->isIncluded($job)) {
            $next = app(SongCoverService::class)->recover($job->clip);
            return redirect()->route('progress.show',$next);
        }
        $snapshot = $job->retry_request;
        abort_unless(is_array($snapshot) && in_array($snapshot['route'] ?? '', self::ROUTES, true), 409);
        $route = $snapshot['route'];
        $input = $snapshot['input'];
        if ($job->job_class === GenerateSongJob::class && is_string($input['voice'] ?? null)) {
            $input['voice'] = SongVoices::normalize($input['voice']);
        }
        // Stable across double clicks/reloads; a later failed NEW job gets its own token.
        $input['submission_token'] = Uuid::uuid5(Uuid::NAMESPACE_URL, 'shrang:progress-retry:'.$job->id)->toString();
        $replay = Request::create(route($route, str_starts_with($route, 'studio.') ? $job->clip_id : []), 'POST', $input);
        $replay->setUserResolver($request->getUserResolver());
        $replay->setLaravelSession($request->session());
        $replay->setRouteResolver(fn () => app('router')->getRoutes()->getByName($route));
        $replay->attributes->set(PreservePashtoLyrics::class, array_intersect_key($input, array_flip(['lyrics', 'singing_version'])));
        $replay->attributes->set(SongVoices::class, $input['voice'] ?? null);
        $clip = $job->clip;
        abort_unless($clip && $clip->user_id === $request->user()->id, 404);

        return match ($route) {
            'create.song' => app(SongController::class)->store($replay),
            'create.bed' => app(BedMusicController::class)->store($replay),
            'studio.audio.regenerate' => app(AudioController::class)->regenerate($replay, $clip),
            'studio.cover' => app(CoverController::class)->store($replay, $clip),
            'studio.reel' => app(ReelController::class)->store($replay, $clip),
        };
    }
}
