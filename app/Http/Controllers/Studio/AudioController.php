<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Http\Middleware\PreservePashtoLyrics;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Services\AdminSettingsService;
use App\Services\GenerationBillingService;
use App\Services\GenerationTerminalService;
use App\Services\PaidSubmissionService;
use App\Services\PashtoPreparationService;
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

        $audioAsset = $clip->mediaAssets()
            ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();

        $newVoices = app(AdminSettingsService::class)->newVoicesEnabled($request->user());
        $savedVoice = $audioAsset?->type === 'song_audio' ? SongVoices::savedFor($audioAsset) : SongVoices::DEFAULT;
        $availableVoices = $newVoices ? SongVoices::values() : [...SongVoices::LEGACY, $savedVoice];
        $savedRetryVoice = $request->attributes->get(SongVoices::class);
        if (is_string($savedRetryVoice) && isset(SongVoices::PROMPTS[$savedRetryVoice])) {
            $availableVoices[] = $savedRetryVoice;
        }

        $rules = [
            'lyrics' => ['nullable', 'string', 'max:5000'],
            'style' => ['nullable', 'string', 'max:100'],
            'voice' => ['nullable', 'string', Rule::in($availableVoices)],
            'creative_direction' => ['nullable', 'string', 'max:500'],
            'pronunciation_mode' => ['nullable', 'in:original,automatic,manual'],
            'singing_version' => ['nullable', 'required_if:pronunciation_mode,manual', 'string', 'max:5000'],
        ];
        $preparationDisabled = $clip->language === 'ps' && ! app(AdminSettingsService::class)->pashtoPreparationEnabled()
            && $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)->where('lifecycle_status', 'ready')->exists();
        if ($preparationDisabled) {
            $request->merge(['pronunciation_mode' => 'original', 'singing_version' => null]);
        }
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
                ->with('error', 'No audio was found for this clip.');
        }

        if ($audioAsset->type === 'uploaded_audio') {
            return redirect()
                ->route('studio.show', $clip)
                ->with('error', 'Uploaded audio cannot be regenerated. You can upload a new audio file from Create.');
        }

        if ($clip->language === 'ps' && $audioAsset->type === 'song_audio') {
            PreservePashtoLyrics::restore($request);
            if ($preparationDisabled) {
                $request->merge(['pronunciation_mode' => 'original', 'singing_version' => null]);
            }
            $validated = $request->validate($rules);
        }

        $user = $request->user();
        $isPashtoSong = $clip->language === 'ps' && $audioAsset->type === 'song_audio';
        $previous = $isPashtoSong && ! $preparationDisabled ? ($clip->generationJobs()->whereNotNull('request_metadata')->where('job_class', 'LIKE', '%GenerateSongJob%')->latest()->first()?->request_metadata ?? []) : [];
        $lyricsForRegeneration = $validated['lyrics'] ?? ($isPashtoSong ? ($previous['original_lyrics'] ?? $clip->lyrics_input ?? '') : ($clip->lyrics_input ?? ''));
        if ($isPashtoSong && ! isset($validated['pronunciation_mode']) && $lyricsForRegeneration === ($previous['original_lyrics'] ?? $clip->lyrics_input)) {
            $validated['pronunciation_mode'] = $previous['pronunciation_mode'] ?? 'automatic';
            $validated['singing_version'] = $previous['singing_version'] ?? null;
            // An already reviewed historical snapshot is a manual selection when its cache expires.
            if ($validated['pronunciation_mode'] === 'automatic' && $validated['singing_version']) {
                $validated['pronunciation_mode'] = 'manual';
            }
        }
        $pronunciationMode = $isPashtoSong ? ($validated['pronunciation_mode'] ?? 'automatic') : 'original';
        $singingVersion = $pronunciationMode === 'manual' ? ($validated['singing_version'] ?? null) : null;
        $preparationEvidence = ['source' => $pronunciationMode === 'original' ? 'original_bypass' : 'manual_selection'];
        if ($pronunciationMode === 'automatic') {
            try {
                $singingVersion = app(PashtoPreparationService::class)->reviewedVersion($lyricsForRegeneration, (string) $user->id, $validated['singing_version'] ?? null);
                $preparationEvidence = app(PashtoPreparationService::class)->reviewedEvidence($lyricsForRegeneration, (string) $user->id, $singingVersion);
            } catch (\RuntimeException) {
                throw ValidationException::withMessages(['singing_version' => 'Prepare and review the Singing Version for these lyrics, or choose Original or Manual.']);
            }
        }

        $isBedMusic = $audioAsset->type === 'bed_audio';
        $songLength = $isBedMusic ? null : app(\App\Services\SongLengthResolver::class)->forAudio($audioAsset);
        if (!$isBedMusic && !$songLength) throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.duration_unknown')]);
        if ($songLength === 180 && ! app(AdminSettingsService::class)->threeMinuteAllowed((string) $clip->language)) {
            throw ValidationException::withMessages(['lyrics' => 'Three-minute songs are unavailable for this language.']);
        }
        if (!$isBedMusic) {
            $validated['song_length'] = $songLength;
            $validated['voice'] = SongVoices::normalize($validated['voice'] ?? $savedVoice);
        }
        $jobClass = $isBedMusic ? GenerateBedMusicJob::class : GenerateSongJob::class;
        $billingType = $isBedMusic ? 'bed' : 'song';

        $genJob = app(PaidSubmissionService::class)->claim(
            $request, $validated, $jobClass, $clip, [GenerateSongJob::class, GenerateBedMusicJob::class],
        );
        if (! $genJob->wasRecentlyCreated) {
            return redirect()->route('progress.show', $genJob);
        }

        $billing = $this->billing->checkAndReserve($user, $billingType, $genJob->id, $songLength);

        if (! $billing['ok']) {
            $genJob->delete();

            return redirect()
                ->route('studio.show', $clip)
                ->withErrors(['credits' => $billing['message']]);
        }

        // Keep the current audio playable while regeneration runs.

        try {
            app(\App\Services\GenerationRetryService::class)->rememberAudio($genJob, $lyricsForRegeneration, $pronunciationMode, $singingVersion);
            if ($isPashtoSong) {
                $genJob->update(['request_metadata' => [...($genJob->request_metadata ?? []), 'pronunciation_mode' => $pronunciationMode, 'singing_version' => $singingVersion, 'original_lyrics' => $lyricsForRegeneration, 'preparation_evidence' => $preparationEvidence]]);
            }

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
                    'pronunciation_mode' => $pronunciationMode,
                    'singing_version' => $singingVersion,
                    ...($isPashtoSong ? ['preparation_evidence' => $preparationEvidence] : []),
                ])->onQueue('ai-generation');
            }
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($genJob->id, 'queue_dispatch_failed');

            return redirect()->route('progress.show', $genJob);
        }

        if (!$isBedMusic) app(\App\Services\SongCoverService::class)->start($genJob, ['title'=>$clip->title, 'lyrics'=>$lyricsForRegeneration, 'language'=>$clip->language, 'style'=>'painting', 'song_style'=>$validated['style']??'', 'sound_description'=>$validated['creative_direction']??'']);

        return redirect()
            ->route('progress.show', $genJob);
    }
}
