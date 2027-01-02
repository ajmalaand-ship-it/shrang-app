<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Http\Middleware\PreserveSongLyrics;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Services\StudioChange;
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
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));
        abort_if($clip->isNarration(), 404);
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
            'language_choice' => ['nullable','string',\Illuminate\Validation\Rule::in(\App\Services\LanguageService::SUPPORTED)],
            'song_length' => ['sometimes','integer','in:30,60,180,240,300'],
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
        $lyricsForRegeneration = $audioAsset->type === 'song_audio' ? (string) $clip->lyrics_input : ($validated['lyrics'] ?? $clip->lyrics_input ?? '');
        if ($audioAsset->type === 'song_audio') unset($validated['lyrics']);
        $isBedMusic = $audioAsset->type === 'bed_audio';
        $language = (string) $clip->language;
        $decision = null;
        $change = $request->has('song_change') ? \App\Services\SongChanges::validate($request,$clip,$audioAsset) : null;
        if ($request->boolean('studio_preview')) {
            abort_unless(\App\Services\StudioPreview::enabled($clip),403);
            if ($audioAsset->id!==$request->input('audio')) throw ValidationException::withMessages(['audio'=>__('studio_change.incompatible')]);
            if ($change && $change['range'] && in_array($change['direction'],\App\Services\StudioPreview::CUTS,true)) {
                return redirect(StudioChange::destination(\App\Services\StudioPreview::cut($clip,$audioAsset,$change)));
            }
            if (!$change) $request->validate(['song_length'=>'required|in:60,180,240,300','quoted_cost'=>'required|integer']);
        }
        if ($change) {
            $validated = $change;
            $preview = false;
            $songLength = 180;
        } else {
            if (!$isBedMusic) {
                $decision = app(\App\Services\PoemLanguage::class)->resolve($validated, $lyricsForRegeneration, $validated['language_choice'] ?? $language, $user);
                $decision['selected'] = $language;
                $language = $decision['language'];
            }
            $songLength = $isBedMusic ? null : (int) ($validated['song_length'] ?? app(\App\Services\SongLengthResolver::class)->forAudio($audioAsset));
            $preview = !$isBedMusic && \App\Services\OwnerSongs::enabled($user) && ($songLength >= 240 || isset($clip->ai_metadata['owner_pronounce']));
            if ($songLength >= 240 && !$preview) {
                throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
            }
            if ($isBedMusic && $clip->reelPreventsAudioRemake()) {
                throw ValidationException::withMessages(['reel'=>__('ui.song_studio.remake_blocked')]);
            }
            if (!$isBedMusic && $songLength && $request->has('quoted_cost') && $request->integer('quoted_cost') !== app(AdminSettingsService::class)->songCreditCost($songLength)) {
                throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.changed')]);
            }
            if (!$isBedMusic && !$songLength) throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.duration_unknown')]);
            if (in_array($validated['style']??'', [...\App\Services\Pashto\Automatic::SIMPLE, 'logari'], true)
                && ($language!=='ps' || !in_array($songLength,\App\Services\Pashto\OpenMusic::mangayLengths($user),true))) {
                throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
            }
            if ($language === 'ps' && ($validated['style'] ?? '') === 'qawwali'
                && !in_array($songLength, \App\Services\Pashto\Qawwali::lengths($user), true)) {
                throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
            }
            if (!$isBedMusic && ($validated['style'] ?? '') === \App\Services\Pashto\OpenMusic::MANGAY) {
                if (!in_array($songLength, \App\Services\Pashto\OpenMusic::mangayLengths($user), true)) {
                    throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
                }
                app(\App\Services\MusicLibrary::class)->requireMangay();
            }
            if (!$isBedMusic && (!app(\App\Services\SongControls::class)->available($language, $songLength, $user->isAdmin()))) {
                throw ValidationException::withMessages(['lyrics'=>__('ui.create_v2.option_unavailable')]);
            }
            if ($songLength === 180 && ! app(AdminSettingsService::class)->threeMinuteAllowed($language)) {
                throw ValidationException::withMessages(['lyrics' => __('ui.studio_text_labels.three_minute_songs_are_unavailable_for_this')]);
            }
            if (($validated['style'] ?? '') === 'recitation' && ! in_array($validated['voice'] ?? null, ['male', 'female'], true)) {
                throw ValidationException::withMessages(['voice' => __('ui.create_v2.option_unavailable')]);
            }
            if (!$isBedMusic) {
                $validated['song_length'] = $songLength;
                $validated['voice'] = SongVoices::normalize($validated['voice'] ?? $savedVoice);
            }
        }
        $jobClass = $isBedMusic ? GenerateBedMusicJob::class : GenerateSongJob::class;
        $billingType = $isBedMusic ? 'bed' : 'song';

        $genJob = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $validated, $jobClass, $clip, $language, $decision) {
            \App\Services\AccountWriteGuard::lock((string) $request->user()->id);
            if ($active = StudioChange::active($clip,true)) return $active;
            if ($jobClass !== GenerateSongJob::class && $clip->reelPreventsAudioRemake()) {
                throw ValidationException::withMessages(['reel' => __('ui.song_studio.remake_blocked')]);
            }
            if ($jobClass === GenerateSongJob::class) {
                $pending = \App\Models\GenerationJob::where('user_id',$clip->user_id)
                    ->where('request_metadata->version_source',$clip->id)
                    ->whereIn('status',['pending','running'])->lockForUpdate()->first();
                if ($pending) return $pending;
            }
            return app(PaidSubmissionService::class)->claim(
                $request, $validated, $jobClass, $clip, [GenerateSongJob::class, GenerateBedMusicJob::class],
                $jobClass !== GenerateSongJob::class ? null : function (string $id) use ($clip, $language, $decision, $validated,$request) {
                    $root = $clip->ai_metadata['version_root'] ?? $clip->id;
                    $last = Clip::where('user_id',$clip->user_id)->where('ai_metadata->version_root',$root)
                        ->get(['ai_metadata'])->max(fn ($row) => $row->ai_metadata['version_number'] ?? 1);
                    $result = app(\App\Actions\CreateClipAction::class)->execute([
                        'job_id'=>$id,'user_id'=>$clip->user_id,'language'=>$language,
                        'title'=>$request->boolean('studio_preview')?$clip->display_title:($clip->title ?? ''), 'lyrics'=>$clip->lyrics_input,
                        'visibility'=>'private','job_class'=>GenerateSongJob::class,
                    ]);
                    $child = $result['clip'];
                    $child->update(['ai_metadata'=>[...$child->ai_metadata, 'version_root'=>$root,
                        'version_number'=>max(1,(int)$last)+1, 'version_source'=>$clip->id]]);
                    $result['job']->update(['request_metadata'=>['version_source'=>$clip->id,'poem_language'=>$decision]]);
                    if (StudioChange::enabled($clip)) {
                        $child->update(['ai_metadata'=>[...$child->ai_metadata,'studio_draft'=>$clip->id]]);
                        if ($request->boolean('studio_preview')) {
                            $asset=\App\Services\SongTakes::primary($clip);
                            if ($asset->id!==$request->input('audio')) throw ValidationException::withMessages(['audio'=>__('studio_change.incompatible')]);
                            $result['job']->update(['request_metadata'=>[...$result['job']->request_metadata,
                                ...(!empty($validated['song_change'])?\App\Services\StudioPreview::identity($clip,$asset):[]),
                                'studio_preview'=>true,'preview_parent_hash'=>hash_file('sha256',app(\App\Services\MediaStorageService::class)->path($asset)),
                                'studio_fields'=>encrypt($request->only('detail','other','direction','part_start','part_end','target','style','voice','song_length','creative_direction'))]]);
                        }
                        StudioChange::attach($result['job'],$clip,$validated['song_change'] ?? 'another',detail:$validated['detail'] ?? null);
                    }
                    return $result['job'];
                },
            );
        });
        if (! $genJob->wasRecentlyCreated) {
            if (isset($genJob->request_metadata['studio_change'])) return redirect(StudioChange::destination($genJob));
            return redirect()->route('progress.show', $genJob);
        }

        if ($preview) {
            $genJob->update(['request_metadata'=>[...$genJob->request_metadata,
                'owner_pronounce'=>$clip->ai_metadata['owner_pronounce'] ?? true, 'requested_duration'=>$songLength]]);
        }
        $billing = $this->billing->checkAndReserve($user, $billingType, $genJob->id, $songLength, $change['quoted_cost'] ?? ($request->boolean('studio_preview') ? $request->integer('quoted_cost') : null));

        if (! $billing['ok']) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($genJob,$clip) {
                $genJob->delete();
                if ($genJob->clip_id !== $clip->id) {
                    Clip::whereKey($genJob->clip_id)->where('status','processing')->whereDoesntHave('mediaAssets')->delete();
                }
            });

            return redirect()
                ->route('studio.show', $clip)
                ->with('generation_error_help', \App\Services\GenerationErrorCatalog::helpUrl($billing['error_code'] ?? 'billing_reservation_error'))
                ->withInput($request->except('_token','submission_token'))->withErrors(['credits' => $billing['message']]);
        }

        // Keep the current audio playable while regeneration runs.

        try {
            if (!$change) app(\App\Services\GenerationRetryService::class)->rememberAudio($genJob, $lyricsForRegeneration);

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
                    'language' => $language,
                    'title' => $clip->title ?? '',
                    'style' => $validated['style'] ?? '',
                    'voice' => $validated['voice'] ?? 'no_preference',
                    'creative_direction' => $validated['creative_direction'] ?? '',
                    'is_regeneration' => true,
                    ...($change ? ['change'=>$change] : []),
                    ...($preview ? ['owner_pronounce'=>$clip->ai_metadata['owner_pronounce'] ?? true,'owner_seconds'=>$songLength] : []),
                    'generation_mode' => \App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES[min(180,$songLength)],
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
