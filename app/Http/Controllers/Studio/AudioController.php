<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Http\Middleware\PreserveSongLyrics;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Services\AdminSettingsService;
use App\Services\GenerationBillingService;
use App\Services\GenerationTerminalService;
use App\Services\PaidSubmissionService;
use App\Services\PromptService;
use App\Services\SongVoices;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AudioController extends Controller
{
    public function __construct(
        private readonly GenerationBillingService $billing,
    ) {}

    public function regenerate(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        abort_if($clip->isNarration(), 404);
        if ($clip->reelPreventsAudioRemake()) {
            return redirect()->route('studio.show', $clip)->withErrors(['reel' => __('ui.song_studio.remake_blocked')]);
        }

        $audioAsset = $clip->mediaAssets()
            ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();

        $newVoices = app(AdminSettingsService::class)->newVoicesEnabled($request->user());
        $savedVoice = $audioAsset?->type === 'song_audio' ? SongVoices::savedFor($audioAsset) : SongVoices::DEFAULT;
        $availableVoices = $newVoices ? SongVoices::values() : [...SongVoices::LEGACY, $savedVoice];
        if (PromptService::restrictedStyle($request->input('style'), $request->user(), $clip->language)) {
            $request->merge(['style' => '']);
            throw ValidationException::withMessages(['style' => __('ui.create_v2.option_unavailable')]);
        }
        $savedRetryVoice = $request->attributes->get(SongVoices::class);
        if (is_string($savedRetryVoice) && isset(SongVoices::PROMPTS[$savedRetryVoice])) {
            $availableVoices[] = $savedRetryVoice;
        }

        $rules = [
            'lyrics' => ['nullable', 'string', 'max:5000'],
            'style' => ['nullable', 'string', 'max:100'],
            'voice' => ['nullable', 'string', Rule::in($availableVoices)],
            'creative_direction' => ['nullable', 'string', 'max:500'],
        ];
        $validated = $request->validate($rules);

        $runningAudioJob = $clip->generationJobs()
            ->where(function ($query) {
                $query->where('job_class', 'LIKE', '%GenerateSongJob%')
                    ->orWhere('job_class', 'LIKE', '%GenerateBedMusicJob%');
            })
            ->whereIn('status', ['pending', 'running'])
            ->latest()
            ->first();

        if ($runningAudioJob) {
            return redirect()
                ->route('progress.show', $runningAudioJob);
        }

        if (! $audioAsset) {
            return redirect()
                ->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.audio_no_audio_was_found_for_this'));
        }

        if ($audioAsset->type === 'uploaded_audio') {
            return redirect()
                ->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.audio_uploaded_audio_cannot_be_regenerated_you'));
        }

        if ($audioAsset->type === 'song_audio') {
            PreserveSongLyrics::restore($request);
            $validated = $request->validate($rules);
        }

        $user = $request->user();
        $lyricsForRegeneration = $validated['lyrics'] ?? ($clip->lyrics_input ?? '');
        $isBedMusic = $audioAsset->type === 'bed_audio';
        $songLength = $isBedMusic ? null : app(\App\Services\SongLengthResolver::class)->forAudio($audioAsset);
        if (!$isBedMusic && !$songLength) throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.duration_unknown')]);
        if ($songLength === 180 && ! app(AdminSettingsService::class)->threeMinuteAllowed((string) $clip->language)) {
            throw ValidationException::withMessages(['lyrics' => __('ui.studio_text_labels.three_minute_songs_are_unavailable_for_this')]);
        }
        if (($validated['style'] ?? '') === 'recitation' && ! in_array($validated['voice'] ?? null, ['male', 'female'], true)) {
            throw ValidationException::withMessages(['voice' => __('ui.create_v2.option_unavailable')]);
        }
        if (!$isBedMusic) {
            $validated['song_length'] = $songLength;
            $validated['voice'] = SongVoices::normalize($validated['voice'] ?? $savedVoice);
        }
        $jobClass = $isBedMusic ? GenerateBedMusicJob::class : GenerateSongJob::class;
        $billingType = $isBedMusic ? 'bed' : 'song';

        $genJob = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $validated, $jobClass, $clip) {
            \App\Services\AccountWriteGuard::lock((string) $request->user()->id);
            if ($clip->reelPreventsAudioRemake()) {
                throw ValidationException::withMessages(['reel' => __('ui.song_studio.remake_blocked')]);
            }

            return app(PaidSubmissionService::class)->claim(
                $request, $validated, $jobClass, $clip, [GenerateSongJob::class, GenerateBedMusicJob::class],
            );
        });
        if (! $genJob->wasRecentlyCreated) {
            return redirect()->route('progress.show', $genJob);
        }

        $billing = $this->billing->checkAndReserve($user, $billingType, $genJob->id, $songLength);

        if (! $billing['ok']) {
            $genJob->delete();

            return redirect()
                ->route('studio.show', $clip)
                ->with('generation_error_help', \App\Services\GenerationErrorCatalog::helpUrl($billing['error_code'] ?? 'billing_reservation_error'))
                ->withErrors(['credits' => $billing['message']]);
        }

        // Keep the current audio playable while regeneration runs.

        try {
            app(\App\Services\GenerationRetryService::class)->rememberAudio($genJob, $lyricsForRegeneration);

            if ($isBedMusic) {
                GenerateBedMusicJob::dispatch($genJob->id, [
                    'user_id' => $user->id,
                    'generation_job_id' => $genJob->id,
                    'lyrics' => $lyricsForRegeneration,
                    'language' => $clip->language,
                    'mood' => $validated['style'] ?? '',
                    'purpose' => $validated['creative_direction'] ?? '',
                    'title' => $clip->title ?: 'Background Music',
                    'is_regeneration' => true,
                ])->onQueue('ai-generation');
            } else {
                GenerateSongJob::dispatch($genJob->id, [
                    'user_id' => $user->id,
                    'generation_job_id' => $genJob->id,
                    'lyrics' => $lyricsForRegeneration,
                    'language' => $clip->language,
                    'title' => $clip->title ?? '',
                    'style' => $validated['style'] ?? '',
                    'voice' => $validated['voice'] ?? 'no_preference',
                    'creative_direction' => $validated['creative_direction'] ?? '',
                    'is_regeneration' => true,
                    'generation_mode' => \App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES[$songLength],
                ])->onQueue('ai-generation');
            }
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($genJob->id, 'queue_dispatch_failed');

            return redirect()->route('progress.show', $genJob);
        }

        return redirect()
            ->route('progress.show', $genJob);
    }
}
