<?php

namespace App\Http\Controllers;

use App\Models\GenerationJob;
use App\Services\AdminSettingsService;
use App\Services\JobFailureDetails;
use App\Services\GenerationProgressService;
use App\Services\GenerationRetryService;
use App\Services\PromptService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
        $knownWork = $kind === 'song' && JobFailureDetails::evidence($generationJob) === 'known_work';
        abort_unless($snapshot || $knownWork, 409);
        $input = $snapshot['input'] ?? [];
        $clip = $generationJob->clip;
        abort_unless($clip && $clip->user_id === $request->user()->id, 404);
        if ($kind === 'song' && isset($input['style'])) {
            $input['style'] = PromptService::styleForReuse($input['style'], $request->user(), $generationJob->clip?->language);
        }
        $input['mode'] = 'song';
        $input['_progress_step'] = $kind === 'song' && $request->query('mode') === 'duration' ? 5 : 2;
        $input['_studio_reuse'] = true;
        $input['submission_token'] = (string) Str::uuid();
        $input += ['title' => $clip->title, 'language' => $clip->language, 'lyrics' => $clip->lyrics_input];
        if ($knownWork) {
            // Ignore stale browser drafts. Never send the refused poem as a writing request.
            $settings = app(AdminSettingsService::class);
            if ($request->query('mode') === 'write' && $settings->lyricsEnabled()) {
                $idea = trim((string) ($input['writer_source']['idea'] ?? ''));
                if ($idea === '') {
                    $subject = trim((string) $input['title']) ?: Str::limit(Str::squish((string) $input['lyrics']), 80);
                    $idea = __('known_work.idea', ['subject' => $subject]);
                }
                $input['_writer_idea'] = mb_substr($idea, 0, $settings->lyricsTopicMaxChars());
                $input['lyrics'] = '';
                unset($input['writer_source'], $input['writer_link']);
            }
        }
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

        if ($kind === 'song') {
            // Link an edit through the server-issued draft token, not a client-supplied job ID.
            $links = collect($request->session()->get('recovery', []))
                ->filter(fn ($link) => ($link['expires'] ?? 0) > time())->take(-19)->all();
            $request->session()->put('recovery', $links);
            $request->session()->put('recovery.'.$input['submission_token'], [
                'owner' => $generationJob->user_id, 'job' => $generationJob->id, 'expires' => now()->addDay()->timestamp,
            ]);
        }

        // Flash only to this owner's session; no URL text or analytics properties.
        return redirect()->route('create')->withInput($input);
    }
}
