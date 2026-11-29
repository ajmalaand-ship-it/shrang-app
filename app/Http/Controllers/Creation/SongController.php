<?php

namespace App\Http\Controllers\Creation;

use App\Actions\CreateClipAction;
use App\Http\Controllers\Controller;
use App\Http\Middleware\PreservePashtoLyrics;
use App\Jobs\GenerateSongJob;
use App\Services\AdminSettingsService;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\LyricsLanguageDetector;
use App\Services\PaidSubmissionService;
use App\Services\PashtoPreparationService;
use App\Services\ProductAnalytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SongController extends Controller
{
    public function __construct(
        private readonly GenerationBillingService $billing,
        private readonly CreateClipAction $createClip,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $settings = app(AdminSettingsService::class);
        $createV2 = $request->user()->isAdmin() || $settings->createV2Enabled();
        if ($request->input('language') === 'ps') {
            PreservePashtoLyrics::restore($request);
        }

        if ($request->input('language') === 'ps' && ! app(AdminSettingsService::class)->pashtoPreparationEnabled()) {
            // Ignore stale preparation controls while the owner has disabled this workflow.
            $request->merge(['pronunciation_mode' => 'original', 'singing_version' => null]);
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'lyrics' => ['required', 'string', 'max:'.app(AdminSettingsService::class)->lyricsMaxChars()],
            'language' => ['required', 'in:ps,fa_af,fa_ir,ur,ar,hi,en,fa'],
            'style' => ['nullable', 'string', 'max:100'],
            'voice' => ['nullable', 'in:male,female,no_preference'],
            'creative_direction' => ['nullable', 'string', 'max:500'],
            'visibility' => ['nullable', 'in:public,private'],
            'pronunciation_mode' => ['nullable', 'in:original,automatic,manual'],
            'singing_version' => ['nullable', 'required_if:pronunciation_mode,manual', 'string', 'max:'.app(AdminSettingsService::class)->lyricsMaxChars()],
            'legal' => ['required', 'accepted'],
            'pashto_mode' => ['nullable', 'in:dev_clip_30,dev_pro_60'],
            'mismatch_decision' => ['nullable', 'in:continued,switched'],
        ]);

        if ($validated['language'] === 'ps' && $createV2 && empty($validated['pashto_mode'])) {
            throw ValidationException::withMessages(['pashto_mode' => __('ui.create_v2.pashto_option_required')]);
        }
        if ($validated['language'] !== 'ps' && ! empty($validated['pashto_mode'])) {
            throw ValidationException::withMessages(['pashto_mode' => __('ui.create_v2.pashto_option_pashto_only')]);
        }
        if (! $createV2 && ! empty($validated['pashto_mode'])) {
            throw ValidationException::withMessages(['pashto_mode' => __('ui.create_v2.option_unavailable')]);
        }

        $detectedLanguage = app(LyricsLanguageDetector::class)->detect($validated['lyrics']);

        $user = $request->user();
        $pronunciationMode = $validated['language'] === 'ps' ? ($validated['pronunciation_mode'] ?? 'automatic') : 'original';
        $singingVersion = $pronunciationMode === 'manual' ? ($validated['singing_version'] ?? null) : null;
        $preparationEvidence = ['source' => $pronunciationMode === 'original' ? 'original_bypass' : 'manual_selection'];
        if ($pronunciationMode === 'automatic') {
            try {
                $singingVersion = app(PashtoPreparationService::class)->reviewedVersion($validated['lyrics'], (string) $user->id, $validated['singing_version'] ?? null);
                $preparationEvidence = app(PashtoPreparationService::class)->reviewedEvidence($validated['lyrics'], (string) $user->id, $singingVersion);
            } catch (\RuntimeException) {
                throw ValidationException::withMessages(['singing_version' => 'Prepare and review the Singing Version for these lyrics, or choose Original or Manual.']);
            }
        }

        $job = app(PaidSubmissionService::class)->claim(
            $request, $validated, GenerateSongJob::class,
            create: function (string $id) use ($user, $validated) {
                return $this->createClip->execute([
                    'job_id' => $id,
                    'user_id' => $user->id,
                    'title' => $validated['title'] ?? '',
                    'lyrics' => $validated['lyrics'],
                    'language' => $validated['language'],
                    'visibility' => $validated['visibility'] ?? 'private',
                    'job_class' => GenerateSongJob::class,
                    'ai_provider' => 'lyria',
                    'credits_reserved' => 0,
                ])['job'];
            },
        );
        if (! $job->wasRecentlyCreated) {
            return redirect()->route('studio.show', $job->clip_id);
        }
        $result = ['job' => $job, 'clip' => $job->clip];

        $billing = $this->billing->checkAndReserve($user, 'song', $result['job']->id);

        if (! $billing['ok']) {
            $code = $billing['error_code'] ?? 'billing_reservation_error';
            app(GenerationTerminalService::class)->fail($result['job']->id, 'billing_reservation_failed', null,
                GenerationFailureDiagnostics::make($code, $code, 0));

            return redirect()->route('create')
                ->withErrors(['credits' => $billing['message']]);
        }

        try {
            if ($validated['language'] === 'ps') {
                $result['job']->update(['request_metadata' => ['pronunciation_mode' => $pronunciationMode, 'singing_version' => $singingVersion, 'original_lyrics' => $validated['lyrics'], 'preparation_evidence' => $preparationEvidence]]);
            }

            GenerateSongJob::dispatch($result['job']->id, [
                'user_id' => $user->id, 'generation_job_id' => $result['job']->id, 'lyrics' => $validated['lyrics'],
                'language' => $validated['language'], 'title' => $validated['title'] ?? '', 'style' => $validated['style'] ?? '',
                'voice' => $validated['voice'] ?? 'no_preference', 'creative_direction' => $validated['creative_direction'] ?? '',
                'generation_mode' => $validated['language'] === 'ps' ? ($validated['pashto_mode'] ?? 'dev_clip_30') : null,
                'detected_language' => $detectedLanguage['language'] ?? null,
                'pronunciation_mode' => $pronunciationMode, 'singing_version' => $singingVersion,
                ...($validated['language'] === 'ps' ? ['preparation_evidence' => $preparationEvidence] : []),
            ])->onQueue('ai-generation');
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($result['job']->id, 'queue_dispatch_failed');

            return redirect()->route('create')->with('error', 'Generation could not be queued. Please try again.');
        }

        app(ProductAnalytics::class)->capture('song_submitted', (string) $user->id, 'song-submitted:'.$result['job']->id, now()->toIso8601String(), [
            'generation_type' => 'song', 'language' => $validated['language'],
            'selected_language' => $validated['language'],
            'detected_language' => $detectedLanguage['language'] ?? null,
            'pashto_option' => $validated['language'] === 'ps' ? ($validated['pashto_mode'] ?? 'dev_clip_30') : null,
        ]);

        return redirect()->route('studio.show', $result['clip']->id);
    }
}
