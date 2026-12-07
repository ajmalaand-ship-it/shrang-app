<?php

namespace App\Http\Controllers;

use App\Models\GenerationJob;
use App\Services\GenerationProgressService;
use App\Services\GenerationRetryService;
use App\Services\ProductAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProgressController extends Controller
{
    public function show(Request $request, GenerationJob $generationJob, GenerationProgressService $progress)
    {
        $this->authorize('view', $generationJob);
        abort_unless($generationJob->clip, 404);
        $state = $progress->payload($generationJob);

        return response()->view('pages.progress.index', compact('generationJob', 'state'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'same-origin');
    }

    public function retry(Request $request, GenerationJob $generationJob, GenerationRetryService $retries)
    {
        $this->authorize('retry', $generationJob);
        try {
            return $retries->retry($request, $generationJob);
        } catch (ValidationException $e) {
            return $this->edit($request, $generationJob)->withErrors($e->validator);
        }
    }

    public function edit(Request $request, GenerationJob $generationJob)
    {
        $this->authorize('retry', $generationJob);
        $snapshot = $generationJob->retry_request;
        $kind = app(GenerationProgressService::class)->kind($generationJob);
        if (in_array($kind, ['cover', 'reel'], true)) {
            $response = redirect()->to(route('studio.show', $generationJob->clip_id).($kind === 'cover' ? '#studio-cover' : '#studio-reel-creation'));
            return $kind === 'cover' ? $response->with('progress_cover', $snapshot['input'] ?? []) : $response;
        }
        abort_unless($snapshot, 409);
        $input = $snapshot['input'];
        $clip = $generationJob->clip;
        $input['mode'] = 'song';
        $input['_progress_step'] = 2;
        $input['submission_token'] = (string) Str::uuid();
        $input += ['title' => $clip->title, 'language' => $clip->language, 'lyrics' => $clip->lyrics_input];
        if ($kind === 'bed') {
            $input['mode'] = 'bed';
            $input['description'] ??= $input['lyrics'];
            $input['mood'] ??= $input['style'] ?? '';
            $input['purpose'] ??= $input['creative_direction'] ?? '';
        }

        if ($kind === 'song' && isset($input['writer_source'])) {
            $input['writer_link'] = \Illuminate\Support\Facades\Crypt::encrypt([
                ...$input['writer_source'], 'owner' => $generationJob->user_id, 'expires' => now()->addDay()->timestamp,
            ]);
            unset($input['writer_source']);
        }

        // Flash only to this owner's session; no URL text or analytics properties.
        return redirect()->route('create')->withInput($input);
    }

    public function event(Request $request, GenerationJob $generationJob, ProductAnalytics $analytics)
    {
        $this->authorize('view', $generationJob);
        $data = $request->validate(['event' => ['required', Rule::in(['progress_viewed', 'progress_left_early', 'progress_auto_opened', 'progress_retry_clicked'])], 'event_id' => ['required', 'uuid']]);
        $analytics->capture($data['event'], (string) $request->user()->id, 'progress:'.$generationJob->id.':'.$data['event_id'], now()->toIso8601String(), ['generation_type' => app(GenerationProgressService::class)->kind($generationJob)]);

        return response()->json(['ok' => true]);
    }
}
