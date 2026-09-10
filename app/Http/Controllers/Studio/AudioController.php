<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Services\GenerationBillingService;
use App\Services\GenerationTerminalService;
use App\Services\PaidSubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AudioController extends Controller
{
    public function __construct(
        private readonly GenerationBillingService $billing,
    ) {}

    public function regenerate(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);

        $validated = $request->validate([
            'lyrics' => ['nullable', 'string', 'max:5000'],
            'style' => ['nullable', 'string', 'max:100'],
            'voice' => ['nullable', 'in:male,female,no_preference'],
            'creative_direction' => ['nullable', 'string', 'max:500'],
            'pronunciation_mode' => ['nullable', 'in:original,automatic,manual'],
            'singing_version' => ['nullable', 'required_if:pronunciation_mode,manual', 'string', 'max:5000'],
        ]);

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
                ->route('studio.show', $clip)
                ->with('info', 'Audio regeneration is already running.');
        }

        $audioAsset = $clip->mediaAssets()
            ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();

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

        $user = $request->user();
        $lyricsForRegeneration = $validated['lyrics'] ?? $clip->lyrics_input ?? '';
        $pronunciationMode = $clip->language === 'ps' ? ($validated['pronunciation_mode'] ?? 'original') : 'original';
        $singingVersion = $pronunciationMode === 'manual' ? ($validated['singing_version'] ?? null) : null;

        $isBedMusic = $audioAsset->type === 'bed_audio';
        $jobClass = $isBedMusic ? GenerateBedMusicJob::class : GenerateSongJob::class;
        $billingType = $isBedMusic ? 'bed' : 'song';

        $genJob = app(PaidSubmissionService::class)->claim(
            $request, $validated, $jobClass, $clip, [GenerateSongJob::class, GenerateBedMusicJob::class],
        );
        if (! $genJob->wasRecentlyCreated) {
            return redirect()->route('studio.show', $clip)
                ->with('info', 'Your generation has already been submitted.');
        }

        $billing = $this->billing->checkAndReserve($user, $billingType, $genJob->id);

        if (! $billing['ok']) {
            $genJob->delete();

            return redirect()
                ->route('studio.show', $clip)
                ->withErrors(['credits' => $billing['message']]);
        }

        // Keep the current audio playable while regeneration runs.

        try {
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
                    'pronunciation_mode' => $pronunciationMode,
                    'singing_version' => $singingVersion,
                ])->onQueue('ai-generation');
            }
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($genJob->id, 'queue_dispatch_failed');

            return redirect()->route('studio.show', $clip)->with('error', 'Audio regeneration could not be queued. Please try again.');
        }

        return redirect()
            ->route('studio.show', $clip)
            ->with('success', 'Audio regeneration started.');
    }
}
