<?php

namespace App\Jobs;

use App\Services\OwnerSongs;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\AdminSettingsService;
use App\Services\LyricsFormatting;
use App\Services\MusicGuide;
use App\Services\SongControls;
use App\Services\AI\AIService;
use App\Services\AI\LyriaModeResolver;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\SongVoices;
use App\Services\SongContentRetry;
use App\Services\GenerationTerminalService;
use App\Services\MediaStorageService;
use App\Services\PromptService;
use App\Services\GenerationOutcome;
use App\Services\Pashto\Automatic;
use App\Services\Pashto\Clean;
use App\Services\Pashto\Marks;
use App\Services\Pashto\Inspiration;
use App\Services\Pashto\ManualMusic;
use App\Services\Pashto\OpenMusic;
use App\Services\Pashto\Qawwali;
use App\Services\Pashto\SongPronunciation;
use App\Services\Pashto\SongShape;
use App\Services\Pashto\WordDictionary;
use Illuminate\Support\Facades\DB;
use App\Services\Pashto\Prompt as PashtoPrompt;
use App\Services\SongChanges;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GenerateSongJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use \App\Jobs\Concerns\UsesGenerationTemporaryStorage;

    public int $timeout = 600;

    public int $tries = 3;

    public bool $failOnTimeout = false;

    public function __construct(
        private readonly string $generationJobId,
        private readonly array $params
    ) {
        if (($params['style'] ?? '') === 'voice_only' || isset($params['change']) || isset($params['narration']) || isset($params['owner_pronounce'])) {
            $this->tries = 1;
            $this->failOnTimeout = true;
        }
    }

    public function handle(AIService $aiService, PromptService $promptService, CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing = null, ?MediaStorageService $mediaStorage = null): void
    {
        $this->withTemporaryStorage($this->generationJobId, fn () => $this->generateWithTemporaryStorage($aiService, $promptService, $creditService, $audioValidation, $billing, $mediaStorage));
    }

    private function coverInput(): array
    {
        return [
            'title' => $this->params['title'] ?? '',
            'lyrics' => $this->params['lyrics'] ?? '',
            'language' => $this->params['language'] ?? 'en',
            'style' => 'painting',
            'song_style' => $this->params['style'] ?? '',
            'sound_description' => $this->params['creative_direction'] ?? '',
        ];
    }

    private function generateWithTemporaryStorage(AIService $aiService, PromptService $promptService, CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing = null, ?MediaStorageService $mediaStorage = null): void
    {
        $action = $this->params['change']['song_change'] ?? null;
        $job = AccountWriteGuard::startGeneration($this->generationJobId,
            prepareWords: $action === null || in_array($action, ['lines', 'omitted'], true));
        if (! $job) {
            return;
        }
        if ((int)$job->attempts === 1 && !isset($this->params['change']) && ($job->request_metadata['auto_cover_included'] ?? false)) {
            try {
                StartIncludedCover::dispatch($job->id, $this->coverInput())->delay(5);
            } catch (\Throwable) {
                Log::warning('Included cover deferred to audio completion');
            }
        }
        if (isset($this->params['change'])) {
            try {
                [$result,$poem,$words] = SongChanges::perform($job,$this->params['change']);
                $bytes = $audioValidation->decode($result['audio_data']);
                if (!$bytes) {
                    if (!empty($this->params['change']['studio_preview'])) $job->update(['request_metadata'=>[...$job->request_metadata,'studio_problem'=>'broken']]);
                    throw new \RuntimeException('Invalid edit');
                }
                if (!empty($this->params['change']['studio_preview'])) {
                    $workspace=app(\App\Services\GenerationTemporaryStorage::class)->begin($job->id);
                    try {
                        $path=$workspace->directory.'/studio.mp3';
                        if (file_put_contents($path,$bytes)!==strlen($bytes)) throw new \RuntimeException('Write failure');
                        $probe=$audioValidation->probeMp3($path);
                        if (!$probe) {
                            $job->update(['request_metadata'=>[...$job->request_metadata,'studio_problem'=>'broken']]);
                            throw new \RuntimeException('Invalid edit');
                        }
                        $section=\App\Services\StudioPreview::verify($job,$this->params['change'],$path,$probe['duration_seconds']);
                        if ($section) $bytes=file_get_contents($section);
                    } finally { $workspace->close(); }
                }
                $this->saveAudio($job,$bytes,$poem,$result,$mediaStorage,$billing,$audioValidation,$creditService,null,['lyrics'=>$words]);
            } catch (\Throwable $error) {
                $failure=$job->request_metadata['studio_failure']??null;
                if ($failure) {
                    app(GenerationTerminalService::class)->failOrDefer($job->id,$failure['error_code'],null,null,$failure);
                } else {
                    $this->failed($error);
                }
            }
            return;
        }
        if ($job->ai_provider === 'gemini_tts') {
            try {
                $result = app(\App\Services\AI\NarrationAudio::class)->render($job, $this->params['lyrics']);
                $this->saveAudio($job, $result['bytes'], $this->params['lyrics'], $result,
                    $mediaStorage, $billing, $audioValidation, $creditService);
            } catch (\Throwable $error) {
                $this->failed($error);
            }

            return;
        }
        $this->performSong($job, $aiService, $promptService, $creditService, $audioValidation, $billing, $mediaStorage);
    }

    private function performSong(GenerationJob $job, AIService $aiService, PromptService $promptService,
        CreditService $creditService, AudioValidationService $audioValidation, ?GenerationBillingService $billing,
        ?MediaStorageService $mediaStorage, bool $oldFallback = false): void
    {
        $controls = app(SongControls::class);
        $settings = app(AdminSettingsService::class);
        $storedMode = $settings->get('lyria_song_mode');
        $language = (string) ($this->params['language'] ?? 'en');
        $effectiveMode = LyriaModeResolver::songMode($storedMode, $language, $this->params['generation_mode'] ?? null);
        $mode = LyriaModeResolver::song($storedMode, $language, $this->params['generation_mode'] ?? null);
        $original = (string) ($this->params['lyrics'] ?? '');
        $preview = isset($this->params['owner_pronounce']);
        if ($preview && !OwnerSongs::enabled($job->user)) {
            $this->failed(new \RuntimeException('Unavailable'));
            return;
        }
        $long = $preview && $this->params['owner_seconds'] >= 240;
        $duration = $long ? $this->params['owner_seconds'] : $mode['duration_seconds'];
        $admin = $job->user?->isAdmin() ?? false;
        if ($long && (!$controls->useFour($language, $duration, $admin, false))) {
            $this->failed(new \RuntimeException('Unavailable'));
            return;
        }
        $singing = LyricsFormatting::forSinging($original, $this->params['style'] ?? '');
        $detector = app(\App\Services\LyricsLanguageDetector::class);
        $readingLanguage = isset($job->request_metadata['poem_language']) || $preview && (!$this->params['owner_pronounce'] || $long || $language === 'fa_ir')
            ? $language : $detector->route($language, $detector->language($singing, $language));
        $legacyFour = $long || ($duration >= 60 && ($preview
            || $readingLanguage === 'ps' && $language === 'ps' && in_array($settings->pashtoFourAudience(), $admin ? ['everyone','admins'] : ['everyone'], true)));
        $expectedFour = !$oldFallback && $controls->useFour($readingLanguage, $duration, $admin, $legacyFour);
        if (!$expectedFour && !$controls->allowed($readingLanguage, false, $duration)) {
            $this->failed(new \RuntimeException('Unavailable'));
            return;
        }
        $mix = $controls->profile($readingLanguage, $expectedFour);
        $plain = $mix !== null && !array_filter($mix);
        // Long admin songs keep their music builder, but read the full poem before arrangement.
        $readWhole = $long && $admin && $this->params['owner_pronounce'] && !$plain
            && in_array($language, ['ps', 'fa_af'], true);
        $previewMusic = $plain || ($mix !== null && $language === 'fa_ir') || $preview && (!$this->params['owner_pronounce'] || $long || $language === 'fa_ir');
        $exact = $previewMusic && !$readWhole;
        $selected = $exact ? $readingLanguage : $language;
        $pronunciation = new SongPronunciation($singing, $selected, $mode['duration_seconds'], $job->user?->isAdmin() ?? false,
            ['user_id' => $job->user_id, 'generation_job_id' => $job->id], $exact ? ['owner_pronounce' => false, 'poem_language'=>$job->request_metadata['poem_language'] ?? null] : ($job->request_metadata ?? []), $exact, $mix['marks'] ?? true);
        $sourceLyrics = $pronunciation->source;
        $detected = $pronunciation->detected;
        $language = $pronunciation->language;
        $skipPashto = $pronunciation->skipPashto;
        $usePashtoPipeline = $language === 'ps' && $pronunciation->enabled;
        $useDariPipeline = $language === 'fa_af' && $pronunciation->enabled;
        $job->update(['request_metadata' => [...($job->request_metadata ?? []), 'detected_language' => $detected,
            'selected_language' => $selected, 'singing_language' => $language,
            'pashto_skipped_for_language' => $skipPashto]]);
        // Keep an explicit Pashto arrangement even when the words require Dari readings.
        $arrangement = $selected === 'ps' ? 'ps' : $language;
        $styleKey = (string) ($this->params['style'] ?? '');
        if ($language === 'ps' && $selected !== 'ps' && in_array($styleKey, ['dari_ghazal', 'persian_ghazal', 'ghazal'], true)) {
            $styleKey = 'slow_ghazal';
        }
        $newPashto = $selected==='ps' && $language==='ps' && !$skipPashto && $expectedFour
            && in_array($duration,[60,180,240,300],true) && Automatic::enabled($job->user);
        $minimal = in_array($styleKey,Automatic::SIMPLE,true);
        if ($minimal && !$newPashto) {
            $this->handleFailure($job,'Unavailable',$creditService);
            return;
        }
        if ($newPashto && $styleKey==='') {
            $styleKey=Automatic::resolve($job,$sourceLyrics,(string)($this->params['creative_direction']??''));
        }
        if ($newPashto && !$pronunciation->enabled) {
            $job->update(['request_metadata'=>[...$job->request_metadata,'pronunciation_off'=>true]]);
        }
        if ($minimal) {
            $previewMusic=true;
            $readWhole=$usePashtoPipeline;
            $exact=!$readWhole;
        }
        $ghazalStyle = SongShape::ghazalStyle($arrangement, $styleKey, $mode['duration_seconds'], $sourceLyrics);
        $ghazal = $ghazalStyle !== null;
        $occasion = app(\App\Services\SongOccasions::class);
        $theme = $this->params['occasion'] ?? 'auto';
        $occasionDirection = ! $ghazal && !isset($job->request_metadata['automatic']) && empty($this->params['style']) && empty($this->params['creative_direction'])
            ? $occasion->direction($language, $theme === 'auto' ? $occasion->detect($sourceLyrics) : $theme)
            : null;
        $retry = $oldFallback ? null : ($job->request_metadata['song_content_retry'] ?? null);
        if ($retry !== null && (int) $job->attempts !== $retry['attempt']) {
            $this->handleFailure($job, 'recitation_copyright', $creditService);

            return;
        }
        $eligible = $retry === null && $selected === 'ps' && $language === 'ps' && !$skipPashto
            && in_array($mode['duration_seconds'], [60, 180], true);
        $audience = $eligible ? $settings->pashtoFourAudience() : 'off';
        $enabled = $audience === 'everyone' || ($audience === 'admins' && $job->user?->isAdmin());
        $route = $retry['mode'] ?? LyriaModeResolver::songRoute($mode, $language, $skipPashto, $enabled);
        if ($preview && ($long || ($mode['duration_seconds'] >= 60))) {
            $route = ['provider'=>'developer_interactions','model'=>'lyria-4','duration_seconds'=>$this->params['owner_seconds'],'hint'=>''];
        }
        if ($retry === null) {
            $four = !$oldFallback && $controls->useFour($language, $duration, $admin, $route['model'] === 'lyria-4');
            $route = $four ? ($route['model'] === 'lyria-4' ? $route : ['provider'=>'developer_interactions','model'=>'lyria-4','duration_seconds'=>$duration,'hint'=>''])
                : LyriaModeResolver::songRoute($mode, $language, $skipPashto, false);
        }
        $four = $route['model'] === 'lyria-4';
        $manualMusic = $admin && $four && $selected === 'ps' && $language === 'ps' && !$skipPashto
            && !$oldFallback && isset(ManualMusic::TEXT[$styleKey]);
        if ($styleKey === 'logari' && !$manualMusic) {
            $this->handleFailure($job, 'Unavailable', $creditService);
            return;
        }
        // Logari shares Rubab and Tabla's poem preparation and singer selection only.
        $arrangementStyle = $styleKey === 'logari' ? 'rubab_tabla' : $styleKey;
        $manualPoem = $manualMusic && !SongShape::isTappa($styleKey);
        $open = !$skipPashto && !$retry && $selected === 'ps'
            && OpenMusic::applies($admin, $route['model'], $language, $styleKey);
        $qawwali = $selected === 'ps' && $styleKey === OpenMusic::QAWWALI;
        if ($qawwali && !$open) {
            $this->handleFailure($job, 'Unavailable', $creditService);
            return;
        }
        if ($styleKey === OpenMusic::MANGAY && (!$open || !in_array($duration, [60,180,240,300], true))) {
            $this->handleFailure($job, 'Unavailable', $creditService);
            return;
        }
        $classical = MusicGuide::classical($admin, $route['model'], $language, $styleKey);
        if ($retry === null) {
            $this->recordRequestMetadata($job, $route, $effectiveMode);
        }
        try {
            $selection = $job->request_metadata['song_first_lyrics'] ?? null;
            $chaharpareh = SongShape::isChaharpareh($this->params['style'] ?? null, $language);
            if (!$previewMusic && $chaharpareh && $retry === null) {
                if ($selection === null) {
                    $selection = SongShape::chaharparehInput($sourceLyrics, $mode['duration_seconds'], $settings->chaharparehLimits());
                    $job->update(['request_metadata' => [...($job->request_metadata ?? []), 'song_first_lyrics' => $selection]]);
                }
                $sourceLyrics = LyricsFormatting::forSinging($selection['lyrics']);
            }
            // The existing clip selection is for reel captions.
            $social = null;
            $lyrics = Clean::withoutTatweel($sourceLyrics);
            $providerParams = [...$this->params, 'language' => $language, 'generation_mode' => $effectiveMode, 'pashto_skipped_for_language' => $skipPashto, 'lyrics' => $language === 'ps' && ! $skipPashto ? Marks::normaliseZwarakai($lyrics) : $lyrics];
            if (isset($job->request_metadata['automatic']) && $newPashto) $providerParams['style']=$styleKey;
            if ($ghazal) {
                $providerParams['ghazal'] = $mode['duration_seconds'] === 180;
                $providerParams['style'] = $ghazalStyle;
            }
            if ($occasionDirection !== null) {
                $providerParams['creative_direction'] = $occasionDirection;
            }
            $pashtoStyle = null;
            $tappa = null;
            if (!$previewMusic && $arrangement === 'ps' && ! $skipPashto) {
                $requested = (string) ($providerParams['style'] ?? '');
                $options = $promptService->getStylesForLanguage('ps');
                if ($open && $requested === OpenMusic::MANGAY) $options[$requested] = 'Sitar and Mangay';
                if ($requested === 'logari') $requested = $arrangementStyle;
                if ($qawwali) $options[$requested] = 'Qawwali';
                if ($requested === 'recitation') {
                    $options['recitation'] = PromptService::poemReadingStyle($selected, $providerParams['voice'] ?? null, $mode['duration_seconds']);
                }
                $pashtoStyle = SongShape::pashtoStyle(isset($options[$requested]) ? $requested : '', $sourceLyrics, $mode['duration_seconds']);
                $style = $occasionDirection ?? $options[$pashtoStyle];
                $voice = $this->params['voice'] ?? null;
                $creativeDirection = (string) ($this->params['creative_direction'] ?? '');
                $seconds = $mode['duration_seconds'];
                if ($retry === null && SongShape::isTappa($pashtoStyle)) {
                    $limits = $settings->tappaSettings();
                    $metadata = $job->request_metadata ?? [];
                    if ($seconds === 180 && $limits['tappa_call'] && ! isset($metadata['tappa_call_index'])) {
                        $metadata['tappa_call_index'] = GenerationJob::where('user_id', $job->user_id)
                            ->whereNotNull('request_metadata->tappa_call_index')->count() % count(SongShape::TAPPA_CALLS);
                    }
                    $tappa = SongShape::tappaInput($pronunciation->converted() ?? $singing, $pashtoStyle, $seconds, $limits, $metadata['tappa_call_index'] ?? 0);
                    // Retries must use the same complete source pairs for reel captions, without the sung call.
                    $selection = ['lyrics' => $tappa['captions'], 'lines' => 2 * $tappa['count']];
                    $job->update(['request_metadata' => [...$metadata, 'song_first_lyrics' => $selection]]);
                }
            }
            if (!$open && !$classical && !$exact && $retry === null && $selection === null && $mode['duration_seconds'] === 30
                && SongContentRetry::words($sourceLyrics, $language) > $settings->lyricWordLimits()[30]) {
                $selection = SongContentRetry::shorten($sourceLyrics, $settings->lyricWordLimits()[30], $language);
                $job->update(['request_metadata' => [...($job->request_metadata ?? []), 'song_first_lyrics' => $selection]]);
            }
            if ($selection === null && $sourceLyrics !== $original && ! $pronunciation->converted()) {
                $selection = ['lyrics' => $sourceLyrics];
            }
            if ($previewMusic) {
                $source = ($open || $readWhole) ? $sourceLyrics : ($long && $classical && $duration !== 240 ? MusicGuide::previewSource($original, $sourceLyrics)
                    : ($long && !$admin ? OwnerSongs::whole($original) : $original));
                $selection = ['lyrics' => $source];
                // The open builder supplies all music directions after voice selection.
                $music = ($minimal || $qawwali || $styleKey === OpenMusic::MANGAY) ? ['music'=>''] : app(\App\Services\AI\LabText::class)->prepare([
                    'language'=>$selected, 'poem'=>$source, 'seconds'=>$duration,
                    'voice'=>$this->params['voice'] ?? null, 'style'=>$arrangementStyle, 'marks'=>false, 'system'=>false,
                ], $job->user_id);
            }
            if ($exact) {
                $providerParams['lyrics'] = $minimal ? $source : OwnerSongs::readings($source, $selected, !$plain && ($this->params['owner_pronounce'] ?? true), $job->user_id, $duration, $four, $admin, $qawwali);
            } elseif (!$previewMusic && $retry !== null) {
                $pronunciation->reuse($job->request_metadata);
                $retry['prompt'] = LyricsFormatting::withoutSocial($retry['prompt']);
                $providerParams['lyrics'] = LyricsFormatting::withoutSocial($retry['lyrics']);
                $providerParams['song_retry_request'] = $retry;
                $prompt = $retry['prompt'];
            } elseif ($usePashtoPipeline) {
                if ($readWhole) {
                    $seconds = $mode['duration_seconds'];
                    $style = $creativeDirection = '';
                    $voice = $this->params['voice'] ?? null;
                    $pashtoStyle = $qawwali ? OpenMusic::QAWWALI : null;
                }
                $metadata = $job->request_metadata ?? [];
                $prepared = $oldFallback ? [] : $metadata['pashto_singing'] ?? [];
                if (($prepared['letter_singer'] ?? null) !== null && $prepared['letter_singer'] !== ($four ? 'four' : 'old')) {
                    $prepared = [];
                }
                if ($open || ($manualPoem && !isset($prepared['sung_lines'])) || empty($prepared['lyrics']) || ($prepared['preparation_input'] ?? $prepared['original'] ?? null) !== $sourceLyrics) {
                    $prepared = $pronunciation->prepare($sourceLyrics, $seconds, $style, $voice, [
                        'user_id' => $job->user_id, 'generation_job_id' => $job->id,
                        ...($four && $admin ? ['pashto_admin'=>true] : []), 'classical'=>$classical, ...($readWhole || $manualPoem ? ['whole_poem'=>true] : []), ...($open ? ['open_music'=>true] : []),
                    ], four: $four, ghazal: !$readWhole && $ghazal, socialGuide: $seconds === 180 ? null : $settings->lyricWordLimits()[$seconds],
                        creativeDirection: $creativeDirection, styleKey: $pashtoStyle, tappa: $tappa);
                    if ($open || $readWhole) {
                        $prepared['lyrics'] = $prepared['sung_lines'];
                        $legacySections = $prepared['social_sections'] ?? [];
                        $prepared['social_sections'] = [];
                    }
                    if ($classical && !$readWhole) {
                        $prepared['lyrics'] = $duration === 240 ? $prepared['sung_lines'] : MusicGuide::classicalLyrics($prepared['sung_lines'], $sourceLyrics, $duration);
                        $prepared['social_sections'] = [];
                    }
                    $prompt = $prepared['prompt'];
                    if ($selection !== null || $sourceLyrics !== $original) {
                        $prepared['preparation_input'] = $sourceLyrics;
                        $prepared['original'] = $original;
                    }
                    $prepared['letter_singer'] = $four ? 'four' : 'old';
                    unset($prepared['prompt'], $prepared['after_harakat'], $prepared['alternate_lines']);
                    if (($mix['dictionary'] ?? true) && ($metadata['source'] ?? null) !== GenerationOutcome::EXPERIMENT) {
                        try {
                            DB::transaction(fn () => app(WordDictionary::class)->recordAI($job->id, $prepared['preparation_input'] ?? $original,
                                $prepared['ai_harakat'], $prepared['dictionary_words'], fullPoem: $original), 3);
                        } catch (\Throwable $error) {
                            $pronunciation->failure('Pashto dictionary learning failed', $error);
                        }
                    }
                    $job->update(['request_metadata' => [...$metadata, 'pashto_singing' => $prepared, 'pronunciation' => $pronunciation->report()]]);
                } else {
                    $pronunciation->reuse($metadata);
                    if (!$four && ($prepared['letter_singer'] ?? 'old') === 'four' && isset($prepared['alternate_lyrics'])) {
                        $prepared['lyrics'] = $prepared['alternate_lyrics'];
                    }
                    if (! array_filter(array_column($prepared['dictionary_words'] ?? [], 'sing_as'))) {
                        $prepared['lyrics'] = Marks::normaliseZwarakai(Clean::withoutTatweel($prepared['lyrics']));
                    }
                    $prompt = PashtoPrompt::build($prepared['lyrics'], $seconds, $style, $voice, $promptService->songIntro($seconds, $ghazal, $pashtoStyle), $creativeDirection, $ghazal, $pashtoStyle, SongShape::authored($sourceLyrics));
                }
                $providerParams['lyrics'] = $prepared['lyrics'];
                $social = ['sections' => $prepared['social_sections'] ?? []];
                $providerParams['pashto_singing'] = true;
            } else {
                if ($language === 'fa_af') {
                    $dariInput = $tappa['input'] ?? $sourceLyrics;
                    $metadata = $job->request_metadata ?? [];
                    $prepared = $oldFallback ? [] : $metadata['dari_pronunciation'] ?? [];
                    if ($useDariPipeline && (empty($prepared['lyrics']) || ($prepared['input_hash'] ?? null) !== hash('sha256', 'kabuli-4:'.$dariInput))) {
                        try {
                            $prepared = $pronunciation->prepare(
                                $dariInput, $mode['duration_seconds'], '', $providerParams['voice'] ?? null,
                                ['user_id' => $job->user_id, 'generation_job_id' => $job->id], language: 'fa_af', four: $four,
                            );
                            if (($mix['dictionary'] ?? true) && ($metadata['source'] ?? null) !== GenerationOutcome::EXPERIMENT) {
                                try {
                                    (new WordDictionary('fa_af'))->recordAI(
                                        $job->id, $dariInput, $prepared['ai_harakat'], $prepared['dictionary_words'], $original,
                                    );
                                } catch (\Throwable $error) {
                                    $pronunciation->failure('Dari dictionary learning failed', $error);
                                }
                            }
                            $prepared = [
                                'status' => $prepared['marking']['applied'] ? 'marked' : 'unmarked',
                                'fallback' => $prepared['marking']['fallback'],
                                'fallback_provider' => $prepared['marking']['fallback_provider'],
                                'ai_harakat' => $prepared['ai_harakat'],
                                'dictionary_hits' => count($prepared['dictionary_words']),
                                'completeness' => $prepared['marking']['completeness'],
                                'two_meanings' => $prepared['marking']['two_meanings'] ?? [],
                                'letter_rule_words' => $prepared['letters_swapped'],
                                'line_readings' => $prepared['line_readings'],
                                'lyrics' => $prepared['lyrics'],
                            ];
                        } catch (\Throwable $exception) {
                            Log::warning('Dari pronunciation preparation fell back', ['exception' => $exception::class]);
                            $prepared = [
                                'status' => 'unmarked', 'fallback' => true, 'dictionary_hits' => 0,
                                'lyrics' => $pronunciation->localDari($dariInput, $exception, $four),
                            ];
                        }
                        $prepared['input_hash'] = hash('sha256', 'kabuli-4:'.$dariInput);
                    } elseif ($useDariPipeline) {
                        $pronunciation->reuse($metadata);
                    } else {
                        $hits = 0;
                        $providerParams['lyrics'] = $pronunciation->localReadings($tappa['input'] ?? $lyrics, $hits, $four);
                        $prepared = ['status' => 'disabled', 'fallback' => false, 'dictionary_hits' => $hits];
                    }
                    $job->update(['request_metadata' => [...$metadata, 'dari_pronunciation' => $prepared, 'pronunciation' => $pronunciation->report()]]);
                    if ($useDariPipeline) {
                        $providerParams['lyrics'] = $prepared['lyrics'];
                        $providerParams['dari_pronunciation'] = true;
                    }
                }
                if ($readWhole) {
                    if ($language === 'ps') {
                        $providerParams['lyrics'] = $pronunciation->localReadings($sourceLyrics, four: $four, completeReading: $qawwali);
                    }
                } elseif ($pashtoStyle !== null) {
                    $marked = $language === 'ps'
                        ? $pronunciation->localReadings(Marks::normaliseZwarakai(Clean::withoutTatweel($tappa['input'] ?? $sourceLyrics)), four: $four, completeReading: $qawwali)
                        : $providerParams['lyrics'];
                    $social = SongShape::pashto($sourceLyrics, $marked, $pashtoStyle, $seconds, $settings->lyricWordLimits()[$seconds] ?? 0, $settings->ghazalLimits(), $tappa);
                    $providerParams['lyrics'] = $social['lyrics'];
                    $prompt = PashtoPrompt::build($social['lyrics'], $seconds, $style, $voice, $promptService->songIntro($seconds, $ghazal, $pashtoStyle), $creativeDirection, $ghazal, $pashtoStyle, SongShape::authored($sourceLyrics));
                } else {
                    [$providerParams['lyrics'], $social] = SongShape::arrange($sourceLyrics, $providerParams['lyrics'],
                        $language, $styleKey, $mode['duration_seconds'], $ghazalStyle, $settings);
                    $prompt = $promptService->buildSongPrompt($providerParams);
                }
            }
            if ($previewMusic) {
                $prompt = $music['music']."\n".PromptService::creativeDirectionLine((string) ($providerParams['creative_direction'] ?? ''))."\n\nLyrics:\n".$providerParams['lyrics'];
            }
            if ($language === 'fa_af') {
                $prompt = \App\Services\Pashto\KabuliDari::singerPrompt($prompt);
                if (isset($providerParams['song_retry_request'])) {
                    $providerParams['song_retry_request']['prompt'] = $prompt;
                }
            }
            $stanzaOrder = !$retry && SongShape::hasStanzas($sourceLyrics)
                && ($pashtoStyle === 'wedding_song'
                    || ($language !== 'ps' && !$ghazal && !$chaharpareh && $mode['duration_seconds'] < 180));
            if (!$open && (isset(SongShape::CHORUS[$pashtoStyle]) || $stanzaOrder) && !$retry) {
                $captions = SongShape::captions($sourceLyrics, $social['sections'] ?? []);
                if ($captions !== null) {
                    $selection = ['lyrics'=>$captions];
                }
            }
            if (isset($selection['lyrics'])) {
                $selection['lyrics'] = $pronunciation->captions($original, $selection['lyrics']);
            }
            // Cached readings and retries can predate editor cleanup.
            if (!$previewMusic) {
                $providerParams['lyrics'] = LyricsFormatting::withoutSocial($providerParams['lyrics']);
                $prompt = LyricsFormatting::withoutSocial($prompt);
            }
            $providerParams['pronunciation'] = $pronunciation;
            if (in_array($language, ['ps', 'fa_af'], true)) {
                $job->update(['request_metadata' => [...$job->request_metadata, 'pronunciation' => $pronunciation->report()]]);
            }
            $outbound = null;
            $hasRules = $usePashtoPipeline || $useDariPipeline || (!$exact && $language === 'fa_af')
                || ($long && $this->params['owner_pronounce'] && in_array($selected, ['ps','fa_af'], true));
            $outboundLyrics = $providerParams['lyrics'];
            $sections = $social['sections'] ?? $retry['social_sections'] ?? [];
            $providerParams['record_song_request'] = function (array $mode, string $finalPrompt) use ($job, &$outboundLyrics, &$sections, &$outbound, $hasRules, $original, $language): void {
                if ($decision = $job->request_metadata['poem_language'] ?? null) {
                    app(\App\Services\PoemLanguage::class)->guard($original, $language, $finalPrompt, $decision);
                }
                $outbound = ['mode' => $mode, 'prompt' => $finalPrompt, 'lyrics' => $outboundLyrics];
                $metadata = $job->request_metadata ?? [];
                if ($sections) {
                    $outbound['social_sections'] = $sections;
                }
                if ($hasRules) {
                    $metadata['letter_singer'] = $outbound['letter_singer'] = $mode['model'] === 'lyria-4' ? 'four' : 'old';
                }
                $metadata['effective_model'] = $mode['model'];
                $metadata['song_outbound_attempts'][] = [...$outbound, 'attempt' => (int) $job->attempts];
                $job->update(['request_metadata' => $metadata]);
            };
            $providerParams['pashto_fallback'] = $oldFallback;
            $providerParams['pashto_four'] = $route['model'] === 'lyria-4';
            $providerParams['provider_retry_number'] = $job->request_metadata['provider_retry_number'] ?? 1;
            $providerParams['prompt'] = $prompt;
            $referenceSeconds = $duration;
            if ($open) {
                $freeFour = $styleKey === OpenMusic::STYLE && $duration === 240;
                $referenceSeconds = $freeFour ? 240 : ($qawwali ? Qawwali::seconds($sourceLyrics) : OpenMusic::seconds($sourceLyrics, $duration));
                $job->update(['request_metadata'=>[...$job->request_metadata, 'open_music'=>['seconds'=>$referenceSeconds]]]);
            }
            // Automatic has already read the poem. Only the manual style builder needs to run here.
            // Keep the legacy keyword scan away from the poem while preserving the original lyrics.
            if (!$minimal && !$qawwali && $four && !$retry && !$skipPashto && $language === 'ps') {
                $shape = $pashtoStyle ?? SongShape::pashtoStyle($arrangementStyle,$sourceLyrics,min(180,$duration));
                $sound = (string) ($this->params['creative_direction'] ?? '');
                $voice = $this->params['voice'] ?? null;
                $perform = fn () => app(\App\Services\Pashto\Performance::class)->forJob(
                    $job, $route['model'], $language, $shape, $prompt,
                    $manualMusic || isset($job->request_metadata['automatic']) ? '' : $sourceLyrics,
                    $styleKey, $voice, $sound, (bool) ($this->params['is_regeneration'] ?? false)
                );
                if ($manualMusic) {
                    $legacyLyrics = $words = $providerParams['lyrics'];
                    $source = $sourceLyrics;
                    if ($manualPoem) {
                        // The pipeline has already applied all selected pronunciation stages.
                        // Use its unarranged lines and the same fit as the old arrangement.
                        $words = $exact ? $words : ($prepared['sung_lines'] ?? $marked ?? $words);
                        if (!$exact && $duration < 180) {
                            $words = ManualMusic::prefix($words, $sections);
                            $source = ManualMusic::prefix($source, $sections);
                            if (!$sections && SongShape::authored($sourceLyrics)) {
                                $words = $providerParams['lyrics'];
                                $source = $words;
                            }
                        }
                        if ($exact) $source = $words;
                        // Preserve the old caption selection but never report generated sections as sent.
                        $legacySections = $sections;
                        $sections = [];
                    } else {
                        // Keep the previously delivered Tappa labels, including the opening switch.
                        [, $words] = \App\Services\SongOpening::apply($prompt, $words, $controls->intro($duration));
                    }
                    $words = ManualMusic::parentheses($words);
                    $inspire = $styleKey !== 'wedding_song' && trim($sound) === '';
                    $reading = \Illuminate\Support\Facades\Context::scope(static function () use ($perform) {
                        $perform();

                        return \Illuminate\Support\Facades\Context::getHidden('manual_reading', []);
                    }, hidden: ['manual_poem' => $sourceLyrics, 'manual_inspiration' => $inspire,
                        'manual_form' => $manualPoem && !ManualMusic::hasRefrain($source)]);
                    if (isset($job->request_metadata['automatic'])) {
                        $reading = ($job->request_metadata['automatic_reading'] ?? []) + $job->request_metadata['automatic'];
                    }
                    if ($inspire) {
                        $reading['inspiration'] = Inspiration::forJob($job, $styleKey, $reading);
                    }
                    $providerParams['lyrics'] = $words;
                    $manualRequest = fn (?string $mode) => ManualMusic::request(
                        $styleKey, $duration, $job->request_metadata['performance'], $sound, $words, $source, $reading, $mode
                    );
                    $providerParams['prompt'] = $manualRequest(null);
                } else {
                    $providerParams['prompt'] = $perform();
                }
            }
            $intro = $classical || $open || $manualMusic ? null : $controls->intro($duration);
            $classicalWords = null;
            $classicalDisplay = $sourceLyrics;
            if ($classical) {
                $classicalDisplay = $previewMusic ? $source : $sourceLyrics;
                $classicalWords = $retry['classical_words'] ?? ($previewMusic ? $providerParams['lyrics']
                    : ($prepared['sung_lines'] ?? $marked ?? $sourceLyrics));
                if (!$previewMusic) {
                    $classicalWords = LyricsFormatting::withoutSocial($classicalWords);
                }
            }
            $newDirections = $admin && $selected === 'ps' && $language === 'ps' && !$skipPashto && $four && !$retry
                && (in_array($styleKey, OpenMusic::REFERENCE_STYLES, true) || $styleKey === 'voice_only')
                && (!in_array($styleKey, SongControls::VERSIONS, true) || !$controls->approved($styleKey));
            $unguided = null;
            if ($classical) {
                $sections = [];
                $referenceSeconds = $duration === 240 ? 240 : MusicGuide::plan($classicalWords, $duration)['seconds'];
                $providerParams['lyrics'] = $duration === 240 ? $classicalWords : MusicGuide::classicalLyrics($classicalWords, $sourceLyrics, $duration);
                $providerParams['prompt'] = MusicGuide::header(null,$referenceSeconds,true,$job->request_metadata['performance']??[],$providerParams['voice']??'')."Lyrics:\n".$providerParams['lyrics'];
            }
            if (!$minimal && $four && $language === 'ps' && !$retry && !$oldFallback) {
                $unguided = $providerParams;
                $providerParams = app(MusicGuide::class)->prepare($job,$styleKey,$referenceSeconds,$classical,$providerParams,$open);
            }
            if ($classical && $newDirections) {
                $providerParams['prompt'] = MusicGuide::newHeader($referenceSeconds, $job->request_metadata['performance'] ?? [], $providerParams['voice'] ?? '')
                    ."Lyrics:\n".$providerParams['lyrics'];
                $unguided['prompt'] = $providerParams['prompt'];
            }
            if ($manualMusic && !$retry && isset($providerParams['music_reference'])) {
                // A refused recording retries with the original, unguided request.
                $providerParams['prompt'] = $manualRequest($job->request_metadata['music_library']['mode']);
                $providerParams['lyrics'] = $unguided['lyrics'];
            }
            if ($open) {
                $sections = [];
                $pick = $job->request_metadata['performance'] ?? [];
                $words = $previewMusic ? $providerParams['lyrics'] : ($usePashtoPipeline ? $prepared['sung_lines'] : $marked);
                $plan = OpenMusic::arrange($sourceLyrics, $words, $pick['form'] ?? null, $pick['stanzaLengths'] ?? [], keepOrder: $qawwali || $freeFour);
                $route['duration_seconds'] = $referenceSeconds;
                $voiceChoice = (string) ($this->params['voice'] ?? '');
                $sound = (string) ($this->params['creative_direction'] ?? '');
                $providerParams['lyrics'] = $unguided['lyrics'] = $plan['lyrics'];
                $build = match ($styleKey) {
                    OpenMusic::MANGAY => OpenMusic::mangayPrompt(...),
                    default => OpenMusic::prompt(...),
                };
                if ($qawwali) {
                    $providerParams['prompt'] = Qawwali::prompt($words, $voiceChoice, $sound, $referenceSeconds);
                } elseif ($styleKey === OpenMusic::MANGAY) {
                    $providerParams['prompt'] = $build($plan, $pick, $voiceChoice, $sound, $referenceSeconds,
                        ($job->request_metadata['music_library']['mode'] ?? null) === 'direct');
                } else {
                    $unguided['prompt'] = $build($plan, $pick, $voiceChoice, $sound, $referenceSeconds, false, $newDirections);
                    $providerParams['prompt'] = $build($plan, $pick, $voiceChoice, $sound, $referenceSeconds, isset($providerParams['music_reference']), $newDirections);
                }
                $job->update(['request_metadata'=>[...$job->request_metadata,
                    'open_music'=>['seconds'=>$referenceSeconds, 'form'=>$plan['form']]]]);
            }
            if ($minimal) {
                $sections=[];
                $outboundLyrics=$providerParams['lyrics'];
                $providerParams['prompt']=Automatic::minimal($styleKey,$duration,$this->params['voice']??null,
                    (string)($this->params['creative_direction']??''),$outboundLyrics);
            } else {
                [$providerParams['prompt'], $outboundLyrics] = \App\Services\SongOpening::apply($providerParams['prompt'], $providerParams['lyrics'], $intro);
            }
            $providerParams['lyrics'] = $outboundLyrics;
            if ($preview || $four || $intro !== null) {
                $providerParams['song_retry_request'] = ['mode' => $route, 'prompt' => $providerParams['prompt']];
            }
            $openLyrics = $open ? $plan['lyrics'] : null;
            $send = function () use ($newDirections, $openLyrics, $aiService, $job, &$providerParams, &$sections, &$outboundLyrics, $sourceLyrics, $styleKey, $pashtoStyle, $ghazal, $chaharpareh, $classicalWords, $duration) {
                $shape = $pashtoStyle ?? $styleKey;
                if ($sections && !$chaharpareh && !SongShape::isTappa($shape)
                    && (!$ghazal || isset(SongShape::CHORUS[$shape]))
                    && ($safe = SongShape::guardRequest($sourceLyrics, $providerParams['lyrics'], $sections))) {
                    $sections = $safe['sections'];
                    $outboundLyrics = $providerParams['lyrics'] = $safe['lyrics'];
                    $header = explode("Lyrics:\n", $providerParams['prompt'], 2)[0];
                    $providerParams['prompt'] = rtrim($header)."\nLyrics:\n".$outboundLyrics;
                    if (isset($providerParams['song_retry_request'])) {
                        $providerParams['song_retry_request']['prompt'] = $providerParams['prompt'];
                    }
                }
                if ($classicalWords !== null && $providerParams['pashto_four']) {
                    if ($duration === 240) {
                        OpenMusic::guard($classicalWords, $providerParams);
                        $outboundLyrics = $classicalWords;
                    } else {
                        $outboundLyrics = MusicGuide::guard($providerParams, $classicalWords, $sourceLyrics, $duration);
                    }
                }
                if ($openLyrics !== null && $providerParams['pashto_four']) {
                    OpenMusic::guard($openLyrics, $providerParams);
                }
                if ($styleKey === OpenMusic::MANGAY && (empty($providerParams['music_reference'])
                    || count($job->request_metadata['mangay_refused'] ?? []) >= 2
                    || $providerParams['song_retry_request']['mode']['model'] !== 'lyria-4')) {
                    return ['status'=>'error','error'=>'missing_recording'];
                }
                if ($newDirections && $providerParams['pashto_four']) {
                    // Decorate a copy so recording retries start with the approved request.
                    $outgoing = $providerParams;
                    $outgoing['prompt'] = $outgoing['song_retry_request']['prompt'] = ManualMusic::directions(
                        $styleKey, $outgoing['prompt'], $outgoing['lyrics']
                    );

                    return $this->sendSong($aiService, $job, $outgoing);
                }

                return $this->sendSong($aiService, $job, $providerParams);
            };
            $result = $qawwali ? Qawwali::send($job, $providerParams, $referenceSeconds, $send) : $send();
            if ($styleKey === OpenMusic::MANGAY) {
                while (($result['error'] ?? null) === 'reference_refused') {
                    $meta = $job->request_metadata;
                    $meta['mangay_refused'][] = $meta['music_library']['id'];
                    $meta['music_library']['reason'] = 'declined';
                    $job->update(['request_metadata'=>$meta]);
                    if (count($meta['mangay_refused']) >= 2) break;

                    $providerParams = app(MusicGuide::class)->prepare($job,$styleKey,$referenceSeconds,false,$providerParams,true);
                    if (empty($providerParams['music_reference'])) break;
                    $providerParams['provider_retry_number'] = 2;
                    $providerParams['prompt'] = $providerParams['song_retry_request']['prompt'] = OpenMusic::mangayPrompt(
                        $plan,$pick,$voiceChoice,$sound,$referenceSeconds,$job->request_metadata['music_library']['mode'] === 'direct');
                    $result = $send();
                }
            } elseif (!$qawwali && isset($providerParams['music_reference']) && ($result['error']??null)==='reference_refused') {
                $job->update(['request_metadata'=>[...$job->request_metadata,
                    'music_library'=>[...$job->request_metadata['music_library'],'reason'=>'declined']]]);
                $providerParams=$unguided;
                [$providerParams['prompt'],$outboundLyrics] = \App\Services\SongOpening::apply($providerParams['prompt'],$providerParams['lyrics'],$intro);
                $providerParams['lyrics']=$outboundLyrics;
                $providerParams['song_retry_request']=['mode'=>$route,'prompt'=>$providerParams['prompt']];
                $result=$send();
            }
            $safePreview=!$minimal && $admin && $preview && !$open && !$classical && !$oldFallback && !in_array($styleKey,OpenMusic::REFERENCE_STYLES,true);
            $confirmedTechnical=$safePreview && $duration<=180 && in_array($result['http_status']??0,[404,410,500,502,503],true)
                && !in_array($result['error_category']??'',['copyright','provider_rejected'],true) && $this->technicalFailure($result);
            if ($confirmedTechnical && $four && $controls->allowed($language,false,$duration)) {
                $job->update(['request_metadata'=>[...$job->request_metadata,'studio_old_singer'=>true]]);
                $this->performSong($job,$aiService,$promptService,$creditService,$audioValidation,$billing,$mediaStorage,true);
                return;
            }
            $fallback = !$minimal && !$qawwali && $styleKey !== OpenMusic::MANGAY && !$preview && $controls->allowed($language, false, $duration) && $providerParams['pashto_four'] && $this->technicalFailure($result);
            if ($fallback && (($retry && isset($job->request_metadata['performance'])) || $mix !== null || $controls->profile($language, false) !== null || $language !== 'ps')) {
                // Prepare again from source without starting a second job or credit reservation.
                $this->performSong($job, $aiService, $promptService, $creditService, $audioValidation, $billing, $mediaStorage, true);
                return;
            }
            if ($fallback) {
                // Retry the saved performance once, in the same job and credit reservation.
                if ($open) {
                    unset($providerParams['music_reference']);
                    $captions = SongShape::captions($sourceLyrics, $legacySections ?? $social['sections'] ?? []);
                    if ($captions !== null) {
                        $selection = ['lyrics'=>$pronunciation->captions($original, $captions)];
                    }
                    $intro = $controls->intro($duration);
                    $sections = $legacySections ?? $social['sections'] ?? [];
                    $outboundLyrics = $providerParams['lyrics'] = $social['lyrics'] ?? $providerParams['lyrics'];
                }
                if ($manualMusic) {
                    $intro = $controls->intro($duration);
                    $sections = $legacySections ?? $sections;
                    $outboundLyrics = $providerParams['lyrics'] = $legacyLyrics ?? $providerParams['lyrics'];
                }
                $providerParams['pashto_four'] = false;
                $providerParams['pashto_fallback'] = true;
                $providerParams['prompt'] = $retry ? self::popDescription($prompt, false) : $prompt;
                // Reuse the same marked, protected words, rendered for the old singer.
                $oldLyrics = $job->request_metadata['pashto_singing']['alternate_lyrics'] ?? null;
                if ($usePashtoPipeline && is_string($oldLyrics)) {
                    $outboundLyrics = $providerParams['lyrics'] = LyricsFormatting::withoutSocial($oldLyrics);
                    $providerParams['prompt'] = LyricsFormatting::withoutSocial(PashtoPrompt::build(
                        $oldLyrics, $seconds, $style, $voice, $promptService->songIntro($seconds, $ghazal, $pashtoStyle),
                        $creativeDirection, $ghazal, $pashtoStyle, SongShape::authored($sourceLyrics)
                    ));
                }
                unset($providerParams['song_retry_request']);
                if ($intro !== null) {
                    [$providerParams['prompt'], $outboundLyrics] = \App\Services\SongOpening::apply($providerParams['prompt'], $providerParams['lyrics'], $intro);
                    $providerParams['lyrics'] = $outboundLyrics;
                    $providerParams['song_retry_request'] = ['mode'=>LyriaModeResolver::songRoute($mode, $language, $skipPashto, false), 'prompt'=>$providerParams['prompt']];
                }
                $result = $send();
            }
            if (is_string($result['lyrics'] ?? null) && $result['lyrics'] !== '') {
                $metadata = $job->request_metadata ?? [];
                $metadata['provider_lyrics_text'][] = mb_substr($result['lyrics'], 0, 40000);
                $job->update(['request_metadata' => $metadata]);
            }
            if ($result['status'] !== 'done') {
                $error = $result['error'] ?? 'AI provider returned non-done status';
                $diagnostics = GenerationFailureDiagnostics::fromResult($result, $error, (int) $job->attempts, song: true);
                if ($classicalWords !== null && !$fallback && $outbound !== null) {
                    $outbound['classical_words'] = $classicalWords;
                }
                if (!$minimal && !$open && !$oldFallback && !$preview && !$fallback && $retry === null && $outbound !== null && SongContentRetry::eligible($diagnostics)
                        && $this->scheduleContentRetry($job, $outbound, $diagnostics)) {
                    return;
                }
                if (($admin && $preview) || $qawwali || $fallback || $styleKey === OpenMusic::MANGAY) {
                    app(GenerationTerminalService::class)->failOrDefer($job->id, 'terminal_provider_or_output_failure', null, (int) $job->attempts, $diagnostics);
                    return;
                }
                $this->handleFailure($job, $error, $creditService, $result);

                return;
            }
            // Require audio_data — do not accept temporary external URLs
            $audioData = $result['audio_data'] ?? null;
            if (empty($audioData)) {
                $this->handleFailure($job, 'Audio data missing from provider response. Cannot save clip.', $creditService);

                return;
            }
            // Decode audio bytes
            $audioBytes = $audioValidation->decode((string) $audioData);
            if ($audioBytes === null) {
                $this->handleFailure($job, 'Audio data decode failed or file too small.', $creditService);

                return;
            }
            if ($open && !$fallback) {
                $display = $pronunciation->captions($original, $sourceLyrics);
                $ordered = OpenMusic::captions($display, $openLyrics, $result['lyria_edit'] ?? null, $styleKey === OpenMusic::MANGAY);
                $selection = ['lyrics'=>$ordered ?? $display, 'open_order_known'=>$ordered !== null];
            }
            if ($classical && !$fallback) {
                $display = $pronunciation->captions($original, $classicalDisplay);
                $selection = ['lyrics' => $duration === 240 ? $display : MusicGuide::captions($display, $sourceLyrics, $duration)];
            }
            if ($newPashto && $styleKey === 'voice_only' && $job->user->isAdmin()) {
                try {
                    FinishVoice::queueOriginal($job, $audioBytes, $this->params, $original, $selection);
                } catch (\Throwable) {
                    app(GenerationTerminalService::class)->failOrDefer($job->id, 'voice_failed');
                }
                return;
            }
            $this->saveAudio($job, $audioBytes, $original, $result, $mediaStorage, $billing, $audioValidation, $creditService, $retry, $selection);
        } catch (\Exception $e) {
            if (! isset($providerParams['pronunciation']) && in_array($language, ['ps', 'fa_af'], true)) {
                $pronunciation->failure('Song preparation interrupted before Lyria', $e);
                $job->update(['request_metadata' => [...$job->request_metadata, 'pronunciation' => $pronunciation->report()]]);
            }
            if (! AccountWriteGuard::generationOutput($job->id, static function () {})) {
                return;
            }
            Log::warning('GenerateSongJob attempt failed', [
                'generation_job_id' => $this->generationJobId,
                'exception' => class_basename($e),
            ]);
            if ($preview && $admin && isset($send)) {
                $this->failed($e);
                return;
            }
            AccountWriteGuard::progress($job->id, 'queued');
            throw $e;
        }
    }

    private static function popDescription(string $prompt, bool $four): string
    {
        $current = SongShape::CHORUS['modern_emotional'];
        $from = $four ? $current : PashtoPrompt::POP_FOUR;
        $offset = strpos($prompt, $from);
        // Only the generated opening direction can change, never user instructions or lyrics.
        if ($offset === false || !preg_match('/^Create a song of about (60|180) seconds\. $/', substr($prompt, 0, $offset))) {
            return $prompt;
        }

        return substr_replace($prompt, $four ? PashtoPrompt::POP_FOUR : $current, $offset, strlen($from));
    }

    private function technicalFailure(array $result): bool
    {
        if ($result['status'] === 'done' || !empty($result['provider_request_blocked'])
            || !empty($result['provider_block_reason']) || !empty($result['provider_finish_reason'])) {
            return false;
        }
        $status = $result['http_status'] ?? 0;
        // The existing queue policy only retries an explicit rate limit before switching.
        if ($status === 429) {
            return !$this->job || $this->attempts() >= $this->tries;
        }

        return in_array($status, [404, 408, 410], true) || $status >= 500
            || in_array($result['diagnostic_fields']['provider_status'] ?? '', ['UNAVAILABLE', 'NOT_FOUND', 'DEADLINE_EXCEEDED'], true)
            || in_array($result['error'] ?? '', ['timeout', 'provider_network'], true);
    }

    private function sendSong(AIService $aiService, GenerationJob $job, array $providerParams): array
    {
        AccountWriteGuard::progress($job->id, 'generating');
        $result = $aiService->generateMusic($providerParams);
        $this->recordMusicTrace($job, $result['generation_trace'] ?? null, $providerParams['lyrics']);
        if (isset($result['generation_trace']) && !empty($job->request_metadata['song_outbound_attempts'])) {
            $metadata = $job->request_metadata ?? [];
            if (isset($result['lyria_edit'])) {
                $metadata['lyria_edit'] = $result['lyria_edit'];
            }
            $index = array_key_last($metadata['song_outbound_attempts']);
            if (isset($result['reference_reason']) && ($metadata['style'] ?? null) === 'modern_ghazal' && $job->user?->isAdmin()) {
                $metadata['song_outbound_attempts'][$index]['recording_reason'] = $result['reference_reason'];
                $metadata['song_outbound_attempts'][$index]['http_status'] = (int) $result['http_status'];
            }
            $metadata['song_outbound_attempts'][$index]['result'] = $result['status'] === 'done'
                ? 'audio_returned'
                : GenerationFailureDiagnostics::fromResult($result, $result['error'] ?? '', (int) $job->attempts, song: true)['error_code'];
            $job->update(['request_metadata' => $metadata]);
        }

        return $result;
    }

    public function saveVoice(GenerationJob $job, string $bytes, string $original, ?array $selection): void
    {
        $this->saveAudio($job, $bytes, $original, ['status'=>'done'], null, null,
            app(AudioValidationService::class), app(CreditService::class), null, $selection);
    }

    private function saveAudio(GenerationJob $job, string $audioBytes, string $original, array $result,
        ?MediaStorageService $mediaStorage, ?GenerationBillingService $billing, AudioValidationService $audioValidation,
        CreditService $creditService, ?array $retry = null, ?array $selection = null): void
    {
        AccountWriteGuard::progress($job->id, 'saving');
        AccountWriteGuard::generationOutput($job->id, function () use ($job, $audioBytes, $original, $result, $mediaStorage, $billing, $audioValidation, $creditService, $retry, $selection) {
            $clip = Clip::findOrFail($job->clip_id);
            $mediaStorage ??= app(MediaStorageService::class);
            $storageDisk = $mediaStorage->writeDisk();
            $filename = 'audio/'.$this->generationJobId.'.mp3';
            $written = Storage::disk($storageDisk)->put($filename, $audioBytes);
            if ($written === false) {
                throw new \RuntimeException('storage_error');
            }
            // Verify file exists on disk
            $fullPath = Storage::disk($storageDisk)->path($filename);
            if (! file_exists($fullPath)) {
                throw new \RuntimeException('storage_error');
            }
            // Verify file size
            $fileSize = filesize($fullPath);
            if ($fileSize < 1000) {
                Storage::disk($storageDisk)->delete($filename);
                $this->handleFailure($job, "Audio file too small after write ({$fileSize} bytes): {$filename}", $creditService);

                return;
            }
            $probe = $audioValidation->probeMp3($fullPath);
            if ($probe === null) {
                Storage::disk($storageDisk)->delete($filename);
                $this->handleFailure($job, 'Generated output is not a valid playable MP3.', $creditService);

                return;
            }
            if (isset($this->params['change']) && empty($this->params['change']['studio_preview'])) {
                $extended = $this->params['change']['song_change']==='prepend' || in_array($this->params['change']['song_change'],SongChanges::GROUPS['longer'],true);
                $length = $probe['duration_seconds'];
                $stem = in_array($this->params['change']['song_change'],SongChanges::GROUPS['stems'],true);
                if (($stem && abs($length-$job->request_metadata['source_seconds']) > 2)
                    || $length > 300.5 || ($extended && $length <= $job->request_metadata['source_seconds'])) {
                    Storage::disk($storageDisk)->delete($filename);
                    throw new \RuntimeException('Invalid edited length');
                }
            }
            $this->recordMeasuredDuration($job, (float) $probe['duration_seconds']);
            // File is confirmed saved — now update DB
            // Make this regenerated audio the active primary audio
            $mediaStorage->retireClipAssets((string) $job->clip_id, ['song_audio', 'bed_audio', 'uploaded_audio'], $filename);

            // Create media asset
            MediaAsset::updateOrCreate([
                'generation_job_id' => $this->generationJobId,
                'type' => 'song_audio',
            ], [
                'clip_id' => $job->clip_id,
                'user_id' => $this->params['user_id'],
                ...$mediaStorage->canonicalAssetAttributes($clip, $filename),
                'mime_type' => 'audio/mpeg',
                'file_size_bytes' => $fileSize,
                ...(isset($result['lyria_edit']) && $job->user?->isAdmin()
                    ? ['metadata'=>isset($job->request_metadata['studio_check']['join'])
                        ? ['local_part'=>true,'local_sha256'=>hash('sha256',$audioBytes)]
                        : (isset($result['line_mix'])
                        ? \App\Services\LineJoin::carriedMetadata($clip,$result['line_mix'],hash('sha256',$audioBytes))
                        : ['native_sha256'=>hash('sha256',$audioBytes)])] : []),
                'duration_seconds' => (int) round($probe['duration_seconds']),
                'is_primary' => true,
                'is_temp' => false,
            ]);
            $job->update(['provider_response' => [
                'status' => $result['status'] ?? 'unknown',
                'provider' => $result['provider'] ?? 'lyria',
                'duration_seconds' => $result['duration_seconds'] ?? null,
            ]]);
            $publication = app(\App\Services\AdminSongPublication::class)->newSongUpdates(
                $clip, $job, (bool) ($this->params['is_regeneration'] ?? false),
            );
            if (isset($this->params['change'])) {
                $publication = ['visibility'=>'private'];
                SongChanges::copyCover($clip,$job,$mediaStorage);
            }
            $clipUpdate = ['status' => 'ready', ...$publication];
            $clipMetadata = $clip->ai_metadata ?? [];
            if (isset($job->request_metadata['voice_finish'])) {
                unset($clipMetadata['reel_lyric_timing_v1']);
            }
            unset($clipMetadata['kept_words'], $clipMetadata['owner_seconds']);
            if (isset($this->params['owner_pronounce'])) {
                $clipMetadata['owner_seconds'] = $this->params['owner_seconds'];
                $clipMetadata['owner_pronounce'] = $this->params['owner_pronounce'];
            } else {
                unset($clipMetadata['owner_pronounce']);
            }
            if (($publication['visibility'] ?? null) === 'private') {
                // Keep default-private recordings out of the legacy catalog backfill.
                $clipMetadata['admin_song_private'] = true;
            }
            unset($clipMetadata['open_order_known']);
            if (isset($selection['open_order_known'])) {
                $clipMetadata['open_order_known'] = $selection['open_order_known'];
            }
            if ($selection !== null || isset($retry['lines'])) {
                // Reels must display the selected source lines, never Dari phonetic spellings.
                $clipMetadata['shortened_song'] = ['lyrics' => $selection['lyrics'] ?? $original];
            } else {
                unset($clipMetadata['shortened_song']);
            }
            if ($clipMetadata !== ($clip->ai_metadata ?? [])) {
                $clipUpdate['ai_metadata'] = json_encode($clipMetadata, JSON_THROW_ON_ERROR);
            }
            if ($retry !== null) {
                $metadata = $job->request_metadata ?? [];
                $metadata['song_content_retry']['result'] = 'recovered';
                $job->update(['request_metadata' => $metadata]);
            }
            if (($this->params['is_regeneration'] ?? false) === true && isset($this->params['lyrics'])) {
                $clipUpdate['lyrics_input'] = $original;
            }
            ($billing ?? app(GenerationBillingService::class))->completeAfterDurableOutput($this->generationJobId, 'song_audio', $clipUpdate);
            if (isset($this->params['change'])) return;
            \Illuminate\Support\Facades\DB::afterCommit(function () use ($job) {
                try {
                    app(\App\Services\SongCoverService::class)->audioCompleted($job->fresh(), $this->coverInput());
                }
                catch (\Throwable $e) { Log::warning('Automatic cover selection deferred', ['failure_code'=>'cover_selection_deferred','exception'=>$e::class]); }
            });
            // Diagnostic success log
            Log::info('Audio file saved', [
                'generation_job_id' => $this->generationJobId,
                'clip_id' => $job->clip_id,
                'storage_key' => $filename,
                'file_exists' => true,
                'file_size_bytes' => $fileSize,
            ]);
        });
    }

    /** Record the lyrics submitted and bounded transport evidence in private job metadata. */
    private function recordMusicTrace(GenerationJob $job, mixed $trace, string $lyrics): void
    {
        $metadata = $job->request_metadata ?? [];
        $metadata['lyrics_sent_to_lyria'] = $lyrics;
        if (is_array($trace)) {
            $safe = [];
            foreach (['requested_model_id', 'reported_model_identity', 'api_route', 'final_prompt_sha256'] as $key) {
                $value = $trace[$key] ?? null;
                $safe[$key] = is_string($value) && strlen($value) <= 80 && preg_match('/\A[a-zA-Z0-9._:-]+\z/', $value) ? $value : null;
            }
            $duration = $trace['duration_requested_seconds'] ?? null;
            $safe['duration_requested_seconds'] = is_int($duration) && $duration > 0 ? $duration : null;
            $safe['duration_measured_seconds'] = null;
            $metadata['music_generation_attempts'][] = $safe;
        }

        $job->update(['request_metadata' => $metadata]);
    }

    private function recordMeasuredDuration(GenerationJob $job, float $seconds): void
    {
        $metadata = $job->request_metadata ?? [];
        if (empty($metadata['music_generation_attempts'])) {
            return;
        }
        $last = array_key_last($metadata['music_generation_attempts']);
        $metadata['music_generation_attempts'][$last]['duration_measured_seconds'] = $seconds;
        $job->update(['request_metadata' => $metadata]);
    }

    private function handleFailure(GenerationJob $job, string $error, CreditService $creditService, array $result = []): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult($result, $error, (int) $job->attempts, song: true);
        if (isset($job->request_metadata['song_content_retry'])) {
            app(GenerationTerminalService::class)->failOrDefer($job->id, 'terminal_provider_or_output_failure', null, (int) $job->attempts, $diagnostics);
        } else {
            $this->retryOrFailGeneration($this->generationJobId, $diagnostics, (int) $job->attempts);
        }
        Log::error('GenerateSongJob failed', [
            'generation_job_id' => $this->generationJobId,
            'clip_id' => $job->clip_id,
            'reason_code' => 'terminal_provider_or_output_failure',
        ]);
    }

    private function scheduleContentRetry(GenerationJob $job, array $outbound, array $diagnostics): bool
    {
        if (! $this->job || $this->attempts() >= $this->tries) {
            return false;
        }

        $scheduled = false;
        AccountWriteGuard::generationOutput($job->id, function () use ($job, $outbound, $diagnostics, &$scheduled): void {
            $current = GenerationJob::findOrFail($job->id);
            $metadata = $current->request_metadata ?? [];
            if ($current->attempts !== $job->attempts || isset($metadata['song_content_retry'])) {
                return;
            }
            $metadata['song_content_retry'] = [...$outbound, 'type' => 'same', 'result' => 'scheduled', 'attempt' => (int) $job->attempts + 1,
                'initial_failure' => $diagnostics['finish_reason'] ?? $diagnostics['block_reason']];
            $metadata['provider_retry_number'] = (int) ($metadata['provider_retry_number'] ?? 1) + 1;
            $current->update(['request_metadata' => $metadata, 'progress_stage' => 'queued']);
            $scheduled = true;
        });
        if ($scheduled) {
            $this->release(25);
        }

        return $scheduled;
    }

    public function failed(?\Throwable $exception): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult([], 'Queue execution failed before durable output.', $this->attempts(), $exception);
        app(GenerationTerminalService::class)->failOrDefer($this->generationJobId, 'queue_attempts_exhausted', null, null, $diagnostics);
    }

    private function recordRequestMetadata(GenerationJob $job, array $mode, string $effectiveMode): void
    {
        $metadata = $job->request_metadata ?? [];
        $job->update(['request_metadata' => [...$metadata,
            ...(($this->params['source'] ?? null) === \App\Services\GenerationOutcome::EXPERIMENT
                ? ['source' => \App\Services\GenerationOutcome::EXPERIMENT] : []),
            'language' => (string) ($this->params['language'] ?? 'en'),
            'style' => $metadata['automatic']['chosen'] ?? (string) ($this->params['style'] ?? ''),
            'voice' => SongVoices::normalize($this->params['voice'] ?? null),
            'creative_direction' => mb_substr((string) ($this->params['creative_direction'] ?? ''), 0, 200),
            'effective_model' => $mode['model'], 'mode' => $effectiveMode,
            'requested_duration' => $mode['duration_seconds'], 'attempt' => (int) $job->attempts,
        ]]);
    }
}
