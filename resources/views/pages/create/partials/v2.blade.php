@php
    $lyricsWriterEnabled = app(\App\Services\AdminSettingsService::class)->lyricsEnabled();
    $v2Languages = app(\App\Services\LanguageService::class)->generationLanguages();
    $occasionMusic = app(\App\Services\SongOccasions::class);
    $occasionDirections = [];
    $v2Styles = [];
    foreach (array_keys($v2Languages) as $code) {
        $occasionDirections[$code] = $occasionMusic->forLanguage($code);
        $v2Styles[$code] = app(\App\Services\PromptService::class)->getStylesForLanguage($code);
    }
    uasort($v2Languages, fn ($a, $b) => strcmp($a['english'], $b['english']));
    $lengthLanguage = old('language', $defaultSongLanguage);
    if (! is_string($lengthLanguage) || ! isset($v2Languages[$lengthLanguage])) $lengthLanguage = $defaultSongLanguage;

    $supportLevels = app(\App\Services\AdminSettingsService::class)->songLanguageSupport();
    $lengthSupport = $supportLevels[$lengthLanguage];

    $threeMinuteLanguages = app(\App\Services\AdminSettingsService::class)->threeMinuteLanguages();
    $initialLength = (int) old('song_length', old('pashto_mode') ? array_search(old('pashto_mode'), \App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES, true) : ($lengthLanguage === 'ps' ? 30 : 60));
    if (! isset($songLengthCosts[$initialLength])) $initialLength = $lengthLanguage === 'ps' ? 30 : 60;
    if ($initialLength === 180 && ! in_array($lengthLanguage, $threeMinuteLanguages, true)) $initialLength = $lengthLanguage === 'ps' ? 30 : 60;
    $oldLength = old('song_length', old('pashto_mode') ? $initialLength : '');
    $oldLength = is_scalar($oldLength) && in_array((string) $oldLength, ['30', '60', '180'], true) ? (int) $oldLength : '';
    $initialSongCost = $songLengthCosts[$initialLength];
    $errorSteps = ['language'=>1, 'lyrics'=>2, 'style'=>3, 'creative_direction'=>3, 'voice'=>4, 'song_length'=>5, 'pashto_mode'=>5];
    $errorStep = $errors->any() ? min(array_map(fn ($key) => $errorSteps[$key] ?? 6, $errors->keys())) : 0;
    $stepLabels = ['Language', 'Lyrics', 'Style', 'Voice', 'Length', 'Review'];
    $voices = ['no_preference'=>['Any voice', 'Shrang picks the best fit'], 'male'=>['Male', 'A male singing voice'], 'female'=>['Female', 'A female singing voice']];
    $safeOld = fn ($key, $default = '') => is_scalar(old($key, $default)) ? old($key, $default) : $default;
@endphp
<div class="create-v2" id="create-v2"
     data-create-song="{{ __('copy.create_song') }}" data-background-music="{{ __('copy.background_music') }}"
     data-smart="{{ json_encode(__('create_smart'), JSON_THROW_ON_ERROR) }}" data-occasion-words='@json(\App\Services\SongOccasions::WORDS)' data-occasion-directions='@json($occasionDirections)'
     data-detector='@json($languageDetectorConfig)' data-styles='@json($v2Styles)' data-languages='@json($v2Languages)' data-three-minute-languages='@json($threeMinuteLanguages)' data-language-support='@json($supportLevels)'
     data-lyrics-timeouts='@json(app(\App\Services\AdminSettingsService::class)->lyricsTimeouts())' data-lyrics-timeout-margin="{{ \App\Services\AdminSettingsService::LYRICS_TIMEOUT_MARGIN }}"
     data-intent-url="{{ route('create.lyrics.intent') }}" data-lyrics-url="{{ route('create.lyrics') }}" data-writer-enabled="{{ $lyricsWriterEnabled ? '1' : '0' }}"
     data-word-limits='@json(app(\App\Services\AdminSettingsService::class)->lyricWordLimits())'
     data-word-length-labels='@json(__('ui.create_v2.lyrics_word_fit_lengths', [], 'en'))'
     data-choose-longer-labels='@json(__('ui.create_v2.lyrics_choose_longer', [], 'en'))'
     data-writer-text="{{ json_encode(__('ui.lyrics_writer', [], 'en'), JSON_THROW_ON_ERROR) }}"
     data-bed-price-template="{{ __('ui.create_v2.create_bed_for_credits',['credits'=>'__CREDITS__']) }}" data-pricing-url="{{ route('create.pricing') }}" data-price-changed="{{ __('ui.pricing_live.changed') }}" data-price-unavailable="{{ __('ui.pricing_live.unavailable') }}" data-length-costs='@json($songLengthCosts)' data-error-step="{{ $errorStep }}" data-error-fields='@json($errors->keys())'
     data-old-fields='@json(array_keys(session()->getOldInput() + (!empty($prefilledSongLanguage) ? ['language' => $prefilledSongLanguage] : [])))' data-draft-key="shrang.createV2.wizard.{{ auth()->id() }}"
     data-prefill-step="{{ old('_progress_step', '') }}" data-prefill-mode="{{ old('mode', '') }}" data-event-url="{{ route('create.product-event') }}" data-exit-url="{{ route('dashboard') }}"
     data-switch-template="{{ __('ui.create_v2.switch_to') }}" data-continue-template="{{ __('ui.create_v2.continue_with') }}"
     data-mismatch-template="{{ __('ui.create_v2.mismatch', ['detected'=>'__DETECTED__', 'selected'=>'__SELECTED__']) }}"
     data-uses-template="{{ __('ui.create_v2.uses_balance', ['credits'=>'__CREDITS__', 'balance'=>'__BALANCE__']) }}">
    <header class="create-v2__header">
        <button type="button" class="sh-btn sh-btn--ghost create-v2__back-arrow" id="create-v2-top-back" aria-label="Back"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5-7 7 7 7M7 12h14"/></svg></button>
        <h1 class="create-v2__title" id="create-v2-page-title">{{ __('copy.create_song') }}</h1>
        <span class="create-v2__credits-pill"><span aria-hidden="true">✦</span> {{ $songSpendable }} credits</span>
    </header>
    <nav class="create-v2__progress" aria-label="Create progress" id="create-v2-progress">
        <div class="create-v2__segments">@foreach($stepLabels as $label)<button type="button" data-step-target="{{ $loop->iteration }}" aria-label="Step {{ $loop->iteration }}: {{ $label }}" @if($loop->first) aria-current="step" @else disabled @endif><span class="create-v2__segment"></span><span class="create-v2__step-label">{{ $label }}</span></button>@endforeach</div>
        <p id="create-v2-step-count" class="create-v2__step-count" aria-live="polite">Step 1 of 6</p>
    </nav>
    @if($errors->any())<div class="sh-notice sh-notice--danger create-v2__server-error" role="alert">{{ $errors->first() }}</div>@endif
    <p data-pricing-message role="status" hidden></p>
    <form id="create-v2-song-form" action="{{ route('create.song') }}" method="POST" class="create-v2__form" novalidate
          data-song-action="{{ route('create.song') }}" data-bed-action="{{ route('create.bed') }}" data-bed-cost="{{ $bedCost }}"
          data-action-cost="{{ $initialSongCost }}" data-spendable-balance="{{ $songSpendable }}">
        @csrf
        <input type="hidden" name="submission_token" value="{{ $safeOld('submission_token', (string) \Illuminate\Support\Str::uuid()) }}">
        <fieldset class="create-v2__wizard" id="create-v2-wizard">
            <input type="hidden" name="occasion" value="{{ $safeOld('occasion', 'auto') }}">
            <input type="hidden" name="writer_link" value="{{ $safeOld('writer_link') }}" data-ph-sensitive>
            <input type="hidden" name="mismatch_decision" id="create-v2-mismatch-decision" value="{{ $safeOld('mismatch_decision') }}">
            <section class="create-v2__step create-v2__language-section" data-step="1" aria-labelledby="create-v2-heading-1">
                <h2 id="create-v2-heading-1" tabindex="-1">Which language is your song in?</h2><p class="create-v2__subtitle">This helps Shrang sing every word in the right language.</p>
                <div class="create-v2__selected-language" id="create-v2-selected-language" data-language="{{ $lengthLanguage }}" role="status" aria-live="polite" aria-atomic="true">
                    <span class="create-v2__selected-caption">Your song language</span>
                    <span class="create-v2__language-native" id="create-v2-selected-native" dir="auto">{{ $v2Languages[$lengthLanguage]['native'] }}</span>
                    <span class="create-v2__language-english" id="create-v2-selected-english">{{ $v2Languages[$lengthLanguage]['english'] }}</span>
                    <span class="create-v2__check" aria-hidden="true">✓</span>
                </div>
                <h3 class="create-v2__choose-heading">Choose another language</h3>
                <label class="create-v2__search"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input type="search" id="create-v2-language-search" placeholder="Search languages" aria-label="Search languages" autocomplete="off"></label>
                <div class="create-v2__language-list">
                    @foreach($v2Languages as $code => $names)<label class="create-v2__language-row" dir="ltr" @if($lengthLanguage === $code) hidden @endif data-search="{{ $names['native'].' '.$names['english'] }}"><input type="radio" name="language" value="{{ $code }}" @checked($lengthLanguage === $code)><span class="create-v2__language-native" dir="auto">{{ $names['native'] }}</span><span class="create-v2__language-english">{{ $names['english'] }}</span><span class="create-v2__check" aria-hidden="true">✓</span></label>@endforeach
                </div><p id="create-v2-language-empty" class="create-v2__empty" role="status" hidden>No language found. Try its English name.</p>
                <button type="button" class="sh-btn sh-btn--ghost create-v2__bed-link" id="create-v2-open-bed">Make background music instead <span aria-hidden="true">→</span></button>
            </section>
            <section class="create-v2__step" data-step="2" aria-labelledby="create-v2-heading-2" hidden>
                <h2 id="create-v2-heading-2" tabindex="-1">Your lyrics</h2>
                <div class="create-v2__lyrics-language">
                    <span class="create-v2__lyrics-language-chip" dir="ltr">
                        <span class="create-v2__language-native" id="create-v2-lyrics-language-native" dir="auto">{{ $v2Languages[$lengthLanguage]['native'] }}</span>
                        <span id="create-v2-lyrics-language-english">{{ $v2Languages[$lengthLanguage]['english'] }}</span>
                    </span>
                    <button type="button" class="sh-btn sh-btn--ghost" data-edit-step="1">{{ __('ui.create_v2.lyrics_language_change', [], 'en') }}</button>
                </div>
                <p class="create-v2__subtitle" id="create-v2-lyrics-language-help"
                   data-write-template="{{ __('ui.lyrics_writer.idea_language_help', ['language' => '__LANGUAGE__']) }}"
                   data-template="{{ __('ui.create_v2.lyrics_language_help', ['language' => '__LANGUAGE__'], 'en') }}">{{ __('ui.create_v2.lyrics_language_help', ['language' => $v2Languages[$lengthLanguage]['english']], 'en') }}</p>
                <div data-occasion-tag class="create-v2__mismatch" hidden><p></p><button type="button" class="sh-btn sh-btn--ghost">{{ __('create_smart.remove_occasion') }}</button></div>
                @if($lyricsWriterEnabled)
                <div class="create-v2__lyrics-tabs" role="tablist" aria-label="{{ __('create_smart.source') }}">
                    <button type="button" class="sh-btn sh-btn--secondary" id="create-v2-tab-have" role="tab" aria-selected="true" aria-controls="create-v2-lyrics-editor"><span>{{ __('create_smart.have') }}</span><small data-tab-caption>{{ __('create_smart.have_open') }}</small></button>
                    <button type="button" class="sh-btn sh-btn--secondary" id="create-v2-tab-write" role="tab" aria-selected="false" tabindex="-1" aria-controls="create-v2-writer"><span>{{ __('create_smart.write') }}</span><small data-tab-caption>{{ __('create_smart.write_closed') }}</small></button>
                </div>
                <div id="create-v2-writer" class="create-v2__writer" role="tabpanel" aria-labelledby="create-v2-tab-write" hidden>
                    <label class="sh-label" for="create-v2-topic">{{ __('ui.lyrics_writer.topic', [], 'en') }}</label>
                    <textarea id="create-v2-topic" class="sh-textarea" rows="3" data-character-limit="{{ app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars() }}" dir="auto" placeholder="{{ __('ui.lyrics_writer.placeholder', [], 'en') }}" data-ph-sensitive></textarea>
                    <p class="create-v2__lyrics-meta"><span id="create-v2-topic-count">0</span> / {{ app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars() }}</p>
                    <div id="create-v2-idea-poem" class="create-v2__mismatch" hidden><p>{{ __('create_smart.poem') }}</p><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-use-poem">{{ __('create_smart.move_poem') }}</button> <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-keep-idea">{{ __('create_smart.keep_idea') }}</button></div>
                    <div class="create-v2__writer-lengths" role="group" aria-label="Lyrics song length">@foreach([30=>'30s',60=>'60s',180=>'3 min'] as $seconds=>$label)<button type="button" class="sh-btn sh-btn--secondary" data-writer-length="{{ $seconds }}" aria-pressed="{{ $initialLength === $seconds ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
                    <button type="button" class="sh-btn sh-btn--primary" id="create-v2-write"><span class="create-v2__spinner" data-writing-spinner hidden aria-hidden="true"></span><span data-writing-text></span></button>
                    <p id="create-v2-writer-wait" class="create-v2__lyrics-meta" role="status" hidden>{{ __('ui.lyrics_writer.writing_wait') }}</p>
                    <p id="create-v2-writer-error" data-help-label="{{ __('help.how_to_fix') }}" data-default-help="{{ route('help.error', 'unexpected_error') }}" class="create-v2__inline-error" role="alert" hidden></p>
                </div>
                @endif
                <div id="create-v2-lyrics-editor">
                <p id="create-v2-written" class="create-v2__written" role="status" hidden>{{ __('ui.lyrics_writer.written', [], 'en') }}</p>
                @if($lyricsWriterEnabled)
                <div id="create-v2-lyrics-idea" class="create-v2__mismatch" hidden>
                    <p>{{ __('create_smart.idea') }}</p>
                    <div class="create-v2__mismatch-actions"><button type="button" id="create-v2-move-idea" class="sh-btn sh-btn--secondary">{{ __('create_smart.move_idea') }}</button><button type="button" id="create-v2-keep-lyrics" class="sh-btn sh-btn--ghost">{{ __('create_smart.keep_lyrics') }}</button></div>
                </div>
                @endif
                <div class="create-v2__mismatch" id="create-v2-mismatch" role="status" hidden><p id="create-v2-mismatch-text"></p><div class="create-v2__mismatch-actions"><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-switch">{{ __('create_smart.switch') }}</button><button type="button" class="sh-btn sh-btn--ghost" id="create-v2-continue"></button></div></div>
                <label for="create-v2-lyrics" class="create-v2__sr-only">Your lyrics</label><textarea id="create-v2-lyrics" name="lyrics" class="sh-textarea create-v2__lyrics" rows="12" data-character-limit="{{ $lyricsMax }}" dir="auto" placeholder="{{ __('create_smart.placeholder') }}" data-ph-sensitive>{{ $safeOld('lyrics') }}</textarea>
                <p class="create-v2__lyrics-meta"><span id="create-v2-lyrics-count">0</span> / <span id="create-v2-lyrics-limit">{{ $lyricsMax }}</span></p><p id="create-v2-lyrics-error" class="create-v2__inline-error" role="alert" hidden>Please add your lyrics to continue.</p>
                <p class="create-v2__lyrics-meta" id="create-v2-word-fit" hidden
                   data-fit="{{ __('ui.create_v2.lyrics_word_fit', ['count' => '__COUNT__', 'length' => '__LENGTH__'], 'en') }}"
                   data-long="{{ __('ui.create_v2.lyrics_word_fit_long', ['count' => '__COUNT__'], 'en') }}"></p>
                </div>
            </section>
            <section class="create-v2__step" data-step="3" aria-labelledby="create-v2-heading-3" hidden>
                <div data-occasion-tag class="create-v2__mismatch" hidden><p></p><button type="button" class="sh-btn sh-btn--ghost">{{ __('create_smart.remove_occasion') }}</button></div>
                <h2 id="create-v2-heading-3" tabindex="-1">Choose a music style</h2><p class="create-v2__subtitle" id="create-v2-style-subtitle">Styles for {{ $v2Languages[$lengthLanguage]['english'] }} songs</p>
                <select id="create-v2-style" name="style" class="create-v2__sr-only" tabindex="-1" aria-label="Music style" data-selected="{{ $safeOld('style') }}"></select><div class="create-v2__style-grid" id="create-v2-style-cards"></div>
                <div class="sh-field create-v2__sound-description">
                    <label class="sh-label" for="create-v2-direction">Describe the sound</label>
                    <p class="create-v2__sound-hint" id="create-v2-direction-hint">Optional — instruments, mood, tempo</p>
                    <input id="create-v2-direction" name="creative_direction" class="sh-input" maxlength="500" value="{{ $safeOld('creative_direction') }}" placeholder="e.g. soft rubab, slow and emotional" aria-describedby="create-v2-direction-hint create-v2-direction-status" data-ph-sensitive>
                    <div class="create-v2__sound-chips" id="create-v2-direction-chips" role="group" aria-label="Sound suggestions"></div>
                    <p class="create-v2__inline-error" id="create-v2-direction-status" role="status" hidden>Keep the sound description within 500 characters.</p>
                </div>
            </section>
            <section class="create-v2__step" data-step="4" aria-labelledby="create-v2-heading-4" hidden>
                <h2 id="create-v2-heading-4" tabindex="-1">Who should sing?</h2>
                @if(app(\App\Services\AdminSettingsService::class)->newVoicesEnabled(auth()->user()))
                    @include('pages.create.partials.voice-choices')
                @else
                <div class="create-v2__voice-list">
                    @foreach($voices as $value => [$label, $description])<label class="create-v2__voice-card"><input type="radio" name="voice" value="{{ $value }}" @checked($safeOld('voice', 'no_preference') === $value)><span class="create-v2__voice-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M6 10v2a6 6 0 0 0 12 0v-2M12 18v4m-4 0h8"/></svg></span><span><strong>{{ $label }}</strong><small>{{ $description }}</small></span><span class="create-v2__check" aria-hidden="true">✓</span></label>@endforeach
                </div>
                @endif
            </section>
            <section class="create-v2__step" data-step="5" aria-labelledby="create-v2-heading-5" hidden>
                <h2 id="create-v2-heading-5" tabindex="-1">Song length</h2><p class="create-v2__subtitle">Longer songs use more credits.</p>
                <div class="create-v2__mismatch" id="create-v2-word-warning" hidden>
                    <p id="create-v2-word-warning-text" role="status"
                       data-template="{{ __('ui.create_v2.lyrics_length_warning', ['length' => '__LENGTH__'], 'en') }}"></p>
                    <div class="create-v2__mismatch-actions">
                        <button type="button" class="sh-btn sh-btn--primary" id="create-v2-choose-longer" hidden></button>
                        <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-shorten-lyrics">{{ __('ui.create_v2.lyrics_shorten', [], 'en') }}</button>
                    </div>
                    <small>{{ __('ui.create_v2.lyrics_length_continue', [], 'en') }}</small>
                </div>
                <div id="create-v2-pashto" data-length-support="{{ $lengthSupport }}" data-old-length="{{ $oldLength }}"><div class="create-v2__pashto-notice" id="create-v2-pashto-notice" @if($lengthLanguage !== 'ps') hidden @endif>{{ __('ui.create_v2.pashto_notice') }}</div>
                    <div class="create-v2__option-grid">
                        @foreach([30 => ['Short', 'A short, focused song.'], 60 => ['Recommended', 'A little more room for your words.'], 180 => ['Full song', 'A full song with room to unfold.']] as $seconds => [$tag, $hint])
                            @php
                                $experimentalTag = __('ui.create_v2.experimental_length_'.($seconds === 30 ? 'recommended' : 'experimental'), [], 'en');
                                $experimentalHint = __('ui.create_v2.experimental_length_hint_'.$seconds, [], 'en');
                                $pashtoHint = __('ui.create_v2.pashto_length_hint_'.$seconds, [], 'en');
                            @endphp
                            <label class="create-v2__option-card">
                                <input type="radio" name="song_length" value="{{ $seconds }}" @checked($initialLength === $seconds)>
                                <span class="create-v2__length-main">
                                    <strong>{{ $seconds === 180 ? '3 minutes' : $seconds.' seconds' }}</strong>
                                    <span class="create-v2__length-tag" data-length-tag="{{ $seconds }}" data-experimental="{{ $experimentalTag }}" data-standard="{{ $tag }}">{{ $lengthSupport === 'experimental' ? $experimentalTag : $tag }}</span>
                                </span>
                                <span data-length-description="{{ $seconds }}" data-pashto="{{ $pashtoHint }}" data-experimental="{{ $experimentalHint }}" data-standard="{{ $hint }}">{{ $lengthLanguage === 'ps' ? $pashtoHint : ($lengthSupport === 'experimental' ? $experimentalHint : $hint) }}</span>
                                <strong class="create-v2__option-cost">{{ $songLengthCosts[$seconds] }} credits</strong>
                                <span class="create-v2__check" aria-hidden="true">✓</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </section>
            <section class="create-v2__step" data-step="6" aria-labelledby="create-v2-heading-6" hidden>
                <h2 id="create-v2-heading-6" tabindex="-1">Ready to create</h2><div class="create-v2__review">@foreach(['Language','Lyrics','Style','Voice','Length'] as $label)<div class="create-v2__review-row"><span>{{ $label }}</span><strong data-review-value="{{ strtolower($label) }}" @if($label === 'Lyrics') dir="auto" @endif @if(in_array($label, ['Lyrics', 'Style'], true)) data-ph-sensitive @endif></strong><button type="button" class="sh-btn sh-btn--ghost" data-edit-step="{{ $loop->iteration }}" aria-label="Edit {{ strtolower($label) }}">Edit</button></div>@endforeach</div>
                @if($autoCoverEnabled ?? app(\App\Services\AdminSettingsService::class)->autoCoverEnabled())<p class="create-v2__subtitle" data-cover-included>{{ __('ui.covers.review_included') }}</p>@endif
                <details class="create-v2__more" id="create-v2-more-options" @if($errors->has('title')) open @endif><summary>More options</summary><div class="create-v2__more-body">
                    <div class="sh-field"><label class="sh-label" for="create-v2-title">Song title <span class="sh-label-opt">(optional)</span></label><input id="create-v2-title" name="title" class="sh-input" maxlength="200" value="{{ $safeOld('title') }}"></div>
                </div></details>
                <input type="hidden" name="quoted_cost" value="{{ $initialSongCost }}"><div class="create-v2__create-action"><p id="create-v2-uses-balance">{{ __('ui.create_v2.uses_balance', ['credits'=>$initialSongCost, 'balance'=>max(0,$songSpendable-$initialSongCost)]) }}</p>
                    <x-legal-acceptance />
                    <button type="submit" id="create-v2-song-submit" class="sh-btn sh-btn--primary sh-btn--full" @disabled(app(\App\Services\LegalSettings::class)->needsAcceptance(auth()->user()))><svg data-spinner hidden width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="2"><animateTransform attributeName="transform" type="rotate" from="0 12 12" to="360 12 12" dur="1s" repeatCount="indefinite"/></path></svg><span data-submit-text>{{ __('copy.create_song') }}</span></button>
                    <x-legal-creation-note />
                </div>
            </section>
            <footer class="create-v2__sticky" id="create-v2-step-actions"><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-prev" hidden>Back</button><button type="button" class="sh-btn sh-btn--primary" id="create-v2-next">Next <span aria-hidden="true">→</span></button></footer>
        </fieldset>
        <fieldset class="create-v2__bed" id="create-v2-bed" disabled hidden><h2>Make background music</h2><p class="create-v2__subtitle">{{ __('ui.create.bed_desc') }}</p><button type="button" id="create-v2-close-bed" class="sh-btn sh-btn--ghost">← Back to your song</button>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-purpose">{{ __('ui.create.purpose_label') }}</label><select id="create-v2-bed-purpose" name="purpose" class="sh-input">@foreach(['video background'=>'purpose_video','podcast intro'=>'purpose_podcast','narration bed'=>'purpose_narration','emotional scene'=>'purpose_emotional','social media reel'=>'purpose_reel'] as $value=>$key)<option value="{{ $value }}" @selected($safeOld('purpose', 'video background') === $value)>{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-mood">{{ __('ui.create.mood_label') }}</label><select id="create-v2-bed-mood" name="mood" class="sh-input">@foreach(['calm'=>'mood_calm','hopeful'=>'mood_hopeful','cinematic'=>'mood_cinematic','sad'=>'mood_sad','motivational'=>'mood_motivational','dramatic'=>'mood_dramatic'] as $value=>$key)<option value="{{ $value }}" @selected($safeOld('mood', 'calm') === $value)>{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-language">{{ __('ui.create.cultural_label') }}</label><select id="create-v2-bed-language" name="language" class="sh-input">@foreach(['ps'=>'Pashto','fa_af'=>'Dari','fa_ir'=>'Farsi','ur'=>'Urdu','ar'=>'Arabic','hi'=>'Hindi','en'=>'English / International'] as $value=>$label)<option value="{{ $value }}" @selected($safeOld('language', 'en') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-description">{{ __('ui.create.creative_dir_label') }}</label><textarea id="create-v2-bed-description" name="description" class="sh-textarea" rows="4">{{ $safeOld('description') }}</textarea></div><div class="sh-field"><label class="sh-label" for="create-v2-bed-title">{{ __('ui.create.music_name_label') }}</label><input id="create-v2-bed-title" name="title" class="sh-input" maxlength="200" value="{{ $safeOld('title') }}"></div>
            <x-legal-acceptance />
            <button type="submit" class="sh-btn sh-btn--primary sh-btn--full" id="create-v2-bed-submit" @disabled(app(\App\Services\LegalSettings::class)->needsAcceptance(auth()->user()))>{{ __('ui.create_v2.create_bed_for_credits',['credits'=>$bedCost]) }}</button>
            <x-legal-creation-note />
        </fieldset>
    </form>
    <div id="create-v2-credit-backdrop" class="create-v2__dialog-backdrop" hidden><section class="create-v2__dialog" role="dialog" aria-modal="true" aria-labelledby="create-v2-credit-title" tabindex="-1"><span class="create-v2__dialog-handle" aria-hidden="true"></span><h2 id="create-v2-credit-title">Not enough credits</h2><dl><div><dt>Required</dt><dd id="create-v2-credit-required"></dd></div><div><dt>Your balance</dt><dd id="create-v2-credit-balance">{{ $songSpendable }} credits</dd></div></dl><a href="{{ route('credits') }}" class="sh-btn sh-btn--primary sh-btn--full">Buy credits</a><button type="button" class="sh-btn sh-btn--ghost sh-btn--full" id="create-v2-credit-cancel">Cancel</button></section></div>
    <noscript><p class="sh-notice">Enable JavaScript to use the step-by-step song creator.</p></noscript>
</div>
<script type="module" src="{{ asset('js/create-language-detector.js') }}?v={{ filemtime(public_path('js/create-language-detector.js')) }}"></script>
