<?php

namespace App\Services;

use App\Http\Controllers\Creation\BedMusicController;
use App\Http\Controllers\Creation\SongController;
use App\Http\Controllers\Studio\AudioController;
use App\Http\Controllers\Studio\CoverController;
use App\Http\Controllers\Studio\ReelController;
use App\Http\Middleware\PreserveSongLyrics;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

final class GenerationRetryService
{
    public const ROUTES = ['create.song', 'create.bed', 'studio.audio.regenerate', 'studio.cover', 'studio.reel'];

    public static function hasReplay(GenerationJob $job): bool
    {
        if (isset($job->request_metadata['voice_finish'])) return false;
        if ($job->status !== 'failed' || ! $job->clip || $job->clip->user_id !== $job->user_id) {
            return false;
        }
        try {
            $snapshot = $job->retry_request;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return false;
        }
        $input = $snapshot['input'] ?? null;
        if (! is_array($input)) {
            return false;
        }

        return match ($snapshot['route'] ?? null) {
            'create.song' => $job->job_class === GenerateSongJob::class && filled($input['lyrics'] ?? null) && filled($input['language'] ?? null),
            'create.bed' => $job->job_class === \App\Jobs\GenerateBedMusicJob::class && filled($input['language'] ?? null),
            'studio.audio.regenerate' => in_array($job->job_class, [GenerateSongJob::class, \App\Jobs\GenerateBedMusicJob::class], true) && isset($input['lyrics']),
            'studio.cover' => $job->job_class === \App\Jobs\GenerateCoverImageJob::class,
            'studio.reel' => $job->job_class === \App\Jobs\GenerateReelJob::class,
            default => false,
        };
    }

    public function rememberAudio(GenerationJob $job, string $lyrics): void
    {
        $snapshot = $job->retry_request;
        if (! $snapshot) {
            return;
        }
        $snapshot['input']['lyrics'] = $lyrics;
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
        if ($job->job_class === GenerateSongJob::class && isset($input['style'])) {
            $input['style'] = PromptService::styleForReuse($input['style'], $request->user(), $job->clip?->language);
        }
        // Replaying a failed request must never upgrade a private or legacy song.
        if ($route === 'create.song' && ! ($job->clip?->ai_metadata['owner_public'] ?? false)) {
            $input['visibility'] = 'private';
        }
        if ($job->job_class === GenerateSongJob::class && is_string($input['voice'] ?? null)) {
            $input['voice'] = SongVoices::normalize($input['voice']);
        }
        // Stable across double clicks/reloads; a later failed NEW job gets its own token.
        $input['submission_token'] = Uuid::uuid5(Uuid::NAMESPACE_URL, 'shrang:progress-retry:'.$job->id)->toString();
        $replay = Request::create(route($route, str_starts_with($route, 'studio.') ? $job->clip_id : []), 'POST', $input);
        $replay->attributes->set('recovery_origin', $job->id);
        if ($route === 'create.song' && $request->has('quoted_cost')) {
            $replay->merge(['quoted_cost' => $request->integer('quoted_cost')]);
        }
        $replay->setUserResolver($request->getUserResolver());
        $replay->setLaravelSession($request->session());
        $replay->setRouteResolver(fn () => app('router')->getRoutes()->getByName($route));
        $replay->attributes->set(PreserveSongLyrics::class, array_intersect_key($input, ['lyrics' => true]));
        $replay->attributes->set('reel_interface_locale', $input['interface_locale'] ?? app()->getLocale());
        $replay->attributes->set('writer_source', $input['writer_source'] ?? null);
        $replay->attributes->set(SongVoices::class, $input['voice'] ?? null);
        $clip = $job->clip;
        if ($route === 'studio.audio.regenerate' && isset($job->request_metadata['version_source'])) {
            $clip = \App\Models\Clip::where('user_id',$job->user_id)->find($job->request_metadata['version_source']);
        }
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
