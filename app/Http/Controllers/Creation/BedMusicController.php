<?php

namespace App\Http\Controllers\Creation;

use App\Actions\CreateClipAction;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateBedMusicJob;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\PaidSubmissionService;
use App\Services\LanguageService;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BedMusicController extends Controller
{
    public function __construct(
        private readonly GenerationBillingService $billing,
        private readonly CreateClipAction $createClip,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'language' => ['required', Rule::in(LanguageService::SUPPORTED)],
            'mood' => ['nullable', 'string', 'max:100'],
            'purpose' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();

        $job = app(PaidSubmissionService::class)->claim(
            $request, $validated, GenerateBedMusicJob::class,
            create: function (string $id) use ($user, $validated) {
                return $this->createClip->execute([
                    'job_id' => $id,
                    'user_id' => $user->id,
                    'title' => $validated['title'] ?? 'Background Music',
                    'lyrics' => $validated['description'] ?? '',
                    'language' => $validated['language'],
                    'job_class' => GenerateBedMusicJob::class,
                    'ai_provider' => 'lyria',
                    'credits_reserved' => 0,
                ])['job'];
            },
        );
        if (! $job->wasRecentlyCreated) {
            return redirect()->route('studio.show', $job->clip_id);
        }
        $result = ['job' => $job, 'clip' => $job->clip];

        $billing = $this->billing->checkAndReserve($user, 'bed', $result['job']->id);

        if (! $billing['ok']) {
            $code = $billing['error_code'] ?? 'billing_reservation_error';
            app(GenerationTerminalService::class)->fail($result['job']->id, 'billing_reservation_failed', null,
                GenerationFailureDiagnostics::make($code, $code, 0));

            return redirect()->route('create')
                ->withErrors(['credits' => $billing['message']]);
        }

        try {
            GenerateBedMusicJob::dispatch($result['job']->id, [
                'user_id' => $user->id, 'generation_job_id' => $result['job']->id,
                'lyrics' => $validated['description'] ?? '', 'language' => $validated['language'],
                'mood' => $validated['mood'] ?? '', 'purpose' => $validated['purpose'] ?? '',
                'title' => $validated['title'] ?? 'Background Music',
            ])->onQueue('ai-generation');
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($result['job']->id, 'queue_dispatch_failed');

            return redirect()->route('create')->with('error', 'Generation could not be queued. Please try again.');
        }

        return redirect()->route('studio.show', $result['clip']->id);
    }
}
