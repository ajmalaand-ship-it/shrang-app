@php
    $readings = \App\Services\Narration::choices(auth()->user());
    $newSteps = auth()->user()?->isAdmin() || app(\App\Services\AdminSettingsService::class)->get(\App\Services\AdminSettingsService::CREATE_STEPS, false);
    $lyricsWriterEnabled = app(\App\Services\AdminSettingsService::class)->lyricsEnabled();
    $v2Languages = app(\App\Services\LanguageService::class)->generationLanguages();
    $lowercaseLanguage = \App\Services\LanguageService::interfaceProfile()['lowercase_language_in_sentences'] ?? false;
    foreach ($v2Languages as &$name) {
        $name['in_sentence'] = $lowercaseLanguage ? mb_strtolower($name['english']) : $name['english'];
    }
    unset($name);
    $occasionMusic = app(\App\Services\SongOccasions::class);
    $occasionDirections = [];
    $v2Styles = [];
    $qawwaliLengths = \App\Services\Pashto\Qawwali::lengths(auth()->user());
    $mangayLengths = \App\Services\Pashto\OpenMusic::mangayLengths(auth()->user());
    // Key descriptions by the song language and style, even when translated names coincide.
    $sentences = __('style_descriptions');
    $cardKeys = [
        'ps' => ['modern_chaharpareh'=>'ps_soft_pop', 'slow_ghazal'=>'slow', 'fast_ghazal'=>'fast'],
        'fa_af' => ['fast_ghazal'=>'fast', 'afghan_classical'=>'classical', 'modern_pop'=>'afghan_pop'],
        'ur' => ['ghazal'=>'slow', 'fast_ghazal'=>'fast', 'sad'=>'ur_sad', 'pop'=>'ur_pop'],
        'hi' => ['classical'=>'indian_classical', 'folk'=>'indian_folk'],
        'ar' => ['pop'=>'modern_pop', 'romantic'=>'arabic_romantic', 'sad'=>'arabic_sad'],
        'en' => ['rnb'=>'r_b_soul'],
    ];
    $styleDescriptions = [];
    foreach (array_keys($v2Languages) as $code) {
        $occasionDirections[$code] = $occasionMusic->forLanguage($code);
        if (\App\Services\LanguageService::usesTranslatedInterface()) {
            foreach ($occasionDirections[$code] as $occasion => $directionLabel) {
                if ($directionLabel) {
                    $occasionDirections[$code][$occasion] = __('ui.create_smart.occasion_sound');
                }
            }
        }
        $v2Styles[$code] = $code === 'ps' && $mangayLengths
            ? app(\App\Services\PromptService::class)->pashtoOptions(forCreate: true, mangay: true)
            : app(\App\Services\PromptService::class)->createChoices($code);
        if ($code === 'ps' && $qawwaliLengths) $v2Styles[$code]['qawwali'] = __('ui.music_style_labels.qawwali');
        if ($code==='ps' && \App\Services\Pashto\Automatic::enabled(auth()->user())) {
            $v2Styles[$code]=\App\Services\Pashto\Automatic::options();
            $sentences['pashto_groups']=[];
            if (isset($v2Styles[$code]['logari'])) $sentences['ps']['logari'] = __('automatic.logari_help');
            foreach (\App\Services\Pashto\Automatic::SIMPLE as $id) $sentences['ps'][$id]=__('automatic.'.$id.'_help');
        }
        foreach (array_keys($v2Styles[$code]) as $styleKey) {
            if ($styleKey === '') continue;
            $cardKey = $cardKeys[$code][$styleKey] ?? ($styleKey === 'rnb' ? 'r_b' : $styleKey);
            if ($code === 'fa_ir') {
                $cardKey = $newSteps ? (isset($sentences['card_'.$styleKey]) ? 'card_'.$styleKey : $styleKey)
                    : (['romantic'=>'iranian_romantic', 'sad'=>'iranian_sad', 'cinematic'=>'iranian_cinematic'][$styleKey] ?? $styleKey);
            }
            $styleDescriptions[$code][$styleKey] = $sentences[$code][$styleKey] ?? $sentences[$cardKey];
        }
    }
    uasort($v2Languages, fn ($a, $b) => strcmp($a['english'], $b['english']));
    $firstLanguages = [\App\Services\LanguageService::interfaceProfile()['song_default'], $lastSongLanguage === 'fa' ? 'fa_af' : $lastSongLanguage];
    $v2Languages = array_replace(array_fill_keys(array_filter($firstLanguages), null), $v2Languages);
    $v2Languages = array_filter($v2Languages);
    $lengthLanguage = old('language', $prefilledSongLanguage ?? $defaultSongLanguage);
    foreach ($v2Languages as $code => &$names) {
        $locale = ['fa_af' => 'fa', 'fa_ir' => 'fa-ir'][$code] ?? $code;
        $names['idea'] = __('create_start.idea_example', [], $locale);
        $names['lyrics'] = __('create_start.lyrics_example', [], $locale);
    }
    unset($names);
    if (! is_string($lengthLanguage) || ! isset($v2Languages[$lengthLanguage])) $lengthLanguage = $defaultSongLanguage;

    $supportLevels = app(\App\Services\AdminSettingsService::class)->songLanguageSupport();
    $lengthSupport = $supportLevels[$lengthLanguage];
    $emptyTextDirection = app(\App\Services\LanguageService::class)->getDirection($lengthLanguage)->value;
    $hideDuplicateLanguageName = $v2Languages[$lengthLanguage]['native'] === $v2Languages[$lengthLanguage]['english'];

    $threeMinuteLanguages = app(\App\Services\AdminSettingsService::class)->threeMinuteLanguages();
    $ownerSong = \App\Services\OwnerSongs::enabled(auth()->user());
    $songControls = app(\App\Services\SongControls::class);
    $unavailable = [];
    if (!empty($songControls->values()['length']) || !$songControls->permits('short', (bool)auth()->user()?->isAdmin())) {
        foreach (\App\Services\LanguageService::GENERATION as $code) {
            foreach ([30,60,180] as $duration) {
                if (!$songControls->available($code,$duration,(bool)auth()->user()?->isAdmin())) $unavailable[$code][] = $duration;
            }
        }
    }
    $fiveLanguages = $ownerSong ? $songControls->fiveLanguages(300, auth()->user()->isAdmin()) : [];
    $fourLanguages = $ownerSong ? $songControls->fiveLanguages(240, auth()->user()->isAdmin()) : [];
    if ($fourLanguages) $songLengthCosts[240] = app(\App\Services\AdminSettingsService::class)->songCreditCost(240);
    if ($ownerSong) $songLengthCosts[300] = app(\App\Services\AdminSettingsService::class)->songCreditCost(300);
    $initialLength = (int) old('song_length', old('pashto_mode') ? array_search(old('pashto_mode'), \App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES, true) : ($lengthLanguage === 'ps' && !auth()->user()->isAdmin() ? 30 : 60));
    if (! isset($songLengthCosts[$initialLength])) $initialLength = $lengthLanguage === 'ps' ? 30 : 60;
    if ($initialLength === 180 && ! in_array($lengthLanguage, $threeMinuteLanguages, true)) $initialLength = $lengthLanguage === 'ps' ? 30 : 60;
    $oldLength = old('song_length', old('pashto_mode') ? $initialLength : '');
    $oldLength = is_scalar($oldLength) && in_array((string) $oldLength, ['30', '60', '180'], true) ? (int) $oldLength : '';
    if (auth()->user()?->isAdmin() && $initialLength===30) $initialLength=60;
    $initialSongCost = $songLengthCosts[$initialLength];
    $errorSteps = ['language'=>1, 'lyrics'=>2, 'style'=>3, 'creative_direction'=>3, 'voice'=>4, 'song_length'=>5, 'pashto_mode'=>5];
    $errorStep = $errors->any() ? min(array_map(fn ($key) => $errorSteps[$key] ?? 6, $errors->keys())) : 0;
    $stepLabels = [__('ui.studio.meta_language'), __('ui.studio.timeline_lyrics'), __('ui.covers.style'), __('ui.create_choices.voice'), __('ui.create_choices.length'), __('ui.create_choices.review')];
    $voices = ['no_preference'=>[__('ui.create_choices.any_voice'), __('ui.create_choices.shrang_picks_the_best_fit')], 'male'=>[__('ui.voices.options.male.0'), __('ui.create_choices.a_male_singing_voice')], 'female'=>[__('ui.voices.options.female.0'), __('ui.create_choices.a_female_singing_voice')]];
    $safeOld = fn ($key, $default = '') => is_scalar(old($key, $default)) ? old($key, $default) : $default;
@endphp
<div class="create-v2" id="create-v2" @if($ownerSong) data-owner-preview @endif @if($fourLanguages) data-four-languages="{{ implode(',', $fourLanguages) }}" data-four="{{ __('changes.four') }}" @endif @if($fiveLanguages) data-five-languages="{{ implode(',', $fiveLanguages) }}" data-five="{{ __('music_lab.five') }}" data-five-limit="{{ \App\Services\OwnerSongs::LIMIT }}" @endif @if($newSteps) data-new-steps @endif
     data-social-line="{{ \App\Services\LyricsFormatting::ACTION }}"
     data-labels="{{ json_encode([
        'review' => array_replace(__('ui.create_review', [], 'en'), __('ui.create_review')),
        'sound_examples' => $soundExamples,
        'sound_labels' => array_combine(
            array_values(__('ui.create_sound_chips', [], 'en')),
            array_values(array_replace(__('ui.create_sound_chips', [], 'en'), __('ui.create_sound_chips')))
        ),'step_count' => __('ui.create_v2_text_labels.step_count'), 'style_default' => __('ui.create_v2_text_labels.style_default'), 'pashto_groups' => $sentences['pashto_groups'], 'style_descriptions' => $styleDescriptions, 'style_default_description' => $newSteps ? $sentences['automatic'] : __('ui.create_v2_text_labels.style_default_description'), 'styles_for_language' => __('ui.create_v2_text_labels.styles_for_language'), 'lyrics_too_long' => __('ui.create_v2_text_labels.lyrics_too_long'), 'lyrics_required' => __('ui.create_v2_text_labels.please_add_your_lyrics_to_continue'), 'creating' => __('ui.create_v2_text_labels.creating'), 'credit_count' => __('ui.create_v2_text_labels.credit_count')], JSON_THROW_ON_ERROR) }}"
     @if(app()->isLocale('ar'))
     data-arabic-counts="{{ json_encode(['points' => \App\Services\ArabicCount::browserForms('points'), 'lines' => \App\Services\ArabicCount::browserForms('lines')], JSON_THROW_ON_ERROR) }}"
     @endif
     @if((\App\Services\LanguageService::interfaceProfile()['group_create_counts'] ?? false) || \App\Services\LanguageService::interfaceProfile()['plural'] === 'arabic')
     data-number-locale="{{ str_replace('_', '-', \App\Services\LanguageService::interfaceProfile()['number']) }}"
     @endif
     @if($singularCountUnits = \App\Services\LanguageService::interfaceProfile()['singular_count_units'] ?? [])
     data-singular-count-units="{{ json_encode($singularCountUnits, JSON_THROW_ON_ERROR) }}"
     @endif
     @if(\App\Services\LanguageService::interfaceProfile()['create_count_units'] ?? false)
     data-character-unit="{{ __('create.character_unit') }}"
     @endif
     data-short-lyrics-warning="{{ __('create.short_lyrics_warning') }}"
     @if(\App\Services\LanguageService::interfaceProfile()['preserve_style_label_case'] ?? false)
     data-preserve-style-label-case
     @endif
     data-create-title="{{ __('seo.titles.create_title') }}" data-create-song="{{ __('ui.product.create_song') }}" data-background-music="{{ __('ui.product.background_music') }}"
     data-smart="{{ json_encode(array_replace_recursive(__('ui.create_smart', [], 'en'), __('ui.create_smart')), JSON_THROW_ON_ERROR) }}" data-occasion-words='@json(\App\Services\SongOccasions::WORDS)' data-occasion-directions='@json($occasionDirections)'
     data-detector='@json($languageDetectorConfig)' data-styles='@json($v2Styles)' data-languages='@json($v2Languages)' data-unavailable='@json($unavailable)' data-three-minute-languages='@json($threeMinuteLanguages)' data-language-support='@json($supportLevels)'
     data-lyrics-timeouts='@json(app(\App\Services\AdminSettingsService::class)->lyricsTimeouts())' data-lyrics-timeout-margin="{{ \App\Services\AdminSettingsService::LYRICS_TIMEOUT_MARGIN }}"
     data-lyrics-url="{{ route('create.lyrics') }}" data-writer-enabled="{{ $lyricsWriterEnabled ? '1' : '0' }}"
     data-lyric-length-rules='@json(\App\Services\SongContentRetry::lengthRules())'
     @if(auth()->user()->isAdmin())
     data-admin-lengths
     data-qawwali-lengths='@json($qawwaliLengths)'
     data-mangay-lengths='@json($mangayLengths)'
     data-classical-limits='{{ json_encode(array_filter(\App\Services\MusicGuide::limits(), fn($limit,$seconds) => app(\App\Services\SongControls::class)->useFour("ps",$seconds,true,$seconds>=60 && ($ownerSong || app(\App\Services\AdminSettingsService::class)->pashtoFourAudience()!=="off")), ARRAY_FILTER_USE_BOTH)) }}'
     data-classical-times='@json(\App\Services\MusicGuide::estimates())' data-expected="{{ __('library.expected') }}"
     data-classical-name="{{ isset($v2Styles['ps']['free_music']) ? $v2Styles['ps']['modern_ghazal'] : __('changes.classical') }}"
     data-classical-description="{{ __('library.classical') }}"
     @endif
     data-ghazal-limits='@json(app(\App\Services\AdminSettingsService::class)->ghazalLimits())'
     data-modern-ghazal-fit="{{ __('ui.music_style_labels.modern_ghazal_fit') }}"
     data-ghazal-fit="{{ __('ui.music_style_labels.ghazal_fit') }}"
     data-chaharpareh-limits='@json(app(\App\Services\AdminSettingsService::class)->chaharparehLimits())'
     data-chaharpareh-fit="{{ __('ui.music_style_labels.chaharpareh_fit') }}"
     data-chaharpareh-required="{{ __('ui.music_style_labels.chaharpareh_required') }}"
     data-tappa-limits='@json(app(\App\Services\AdminSettingsService::class)->tappaSettings())'
     data-tappa-fit="{{ __('ui.music_style_labels.tappa_fit') }}"
     @if(isset($v2Styles['ps']['recitation']))
     data-poem-reading
     @endif
     data-left-out="{{ __('ui.music_style_labels.omitted_lines') }}" data-word-limits='@json(app(\App\Services\AdminSettingsService::class)->lyricWordLimits())'
     data-word-length-labels="{{ json_encode(array_replace_recursive(__('ui.create_v2.lyrics_word_fit_lengths', [], 'en'), __('ui.create_v2.lyrics_word_fit_lengths')), JSON_THROW_ON_ERROR) }}"
     data-choose-longer-labels="{{ json_encode(array_replace_recursive(__('ui.create_v2.lyrics_choose_longer', [], 'en'), __('ui.create_v2.lyrics_choose_longer')), JSON_THROW_ON_ERROR) }}"
     data-writer-text="{{ json_encode(array_replace_recursive(__('ui.lyrics_writer', [], 'en'), __('ui.lyrics_writer'), ['retry' => __('ui.progress.retry')]), JSON_THROW_ON_ERROR) }}"
     data-bed-price-template="{{ \App\Services\ArabicCount::label('ui.create_v2.create_bed_for_credits', ['credits'=>'__CREDITS__']) }}" data-pricing-url="{{ route('create.pricing') }}" data-price-changed="{{ __('ui.pricing_live.changed') }}" data-price-unavailable="{{ __('ui.pricing_live.unavailable') }}" data-length-costs='@json($songLengthCosts)' data-error-step="{{ $errorStep }}" data-error-fields='@json($errors->keys())'
     data-old-fields='@json(array_keys(session()->getOldInput() + (isset($prefilledStyle) ? ['style' => $prefilledStyle] : []) + (!empty($prefilledSongLanguage) ? ['language' => $prefilledSongLanguage] : [])))' data-draft-key="shrang.createV2.wizard.{{ auth()->id() }}{{ app()->isLocale('fa-ir') ? '.fa-ir' : '' }}"
     @if($studioReturn ?? null) data-return-song @endif data-studio-reuse="{{ old('_studio_reuse') ? '1' : '0' }}" data-prefill-step="{{ old('_progress_step', '') }}" data-prefill-mode="{{ old('mode', request('mode') === 'bed' ? 'bed' : (isset($prefilledStyle) ? 'song' : '')) }}" data-exit-url="{{ \App\Services\InterfaceLinks::route('dashboard') }}"
     data-uses-template="{{ \App\Services\ArabicCount::label('ui.create_v2.uses_balance', ['credits'=>'__CREDITS__', 'balance'=>'__BALANCE__']) }}">
    <style>
        #create-v2-style-cards > h3 { grid-column: 1 / -1; font-size: .95rem; margin: .6rem 0 0; }
        #create-v2-check mark {display:block;white-space:pre-wrap;overflow-wrap:anywhere;text-align:start;padding:.5rem;margin-block:.5rem;max-height:28vh;overflow:auto;border-radius:.4rem;background:#ffe39d;color:#281e09}
        #create-v2-cleaned {font-size:.9rem;margin-block:.3rem}
        #create-v2-cleaned button {min-height:44px}
        #create-v2-lyrics-hint {font-size:.9rem;margin-block:.5rem}
            #create-v2 .create-v2__segments {grid-template-columns:repeat(7,minmax(0,1fr))}
            #create-v2 .create-v2__mismatch button {white-space:normal;height:auto;min-height:44px;max-width:100%}
            #create-v2 [data-choice-screen] {padding-block:0}
            #create-v2 [data-choice-screen] div {margin-top:1rem;gap:.75rem}
            @media(max-width:600px) {
                #create-v2 [data-choice-screen] [data-choice] {padding:12px;min-height:110px;gap:4px}
            }
            [data-choice-screen] {padding:clamp(16px,5vw,48px) 0;text-align:center}
            [data-choice-screen] div {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(230px,100%),1fr));gap:16px;margin-top:24px}
            #create-v2 [data-choice] {display:grid;align-content:center;gap:10px;white-space:normal;height:auto;min-height:150px;padding:24px;border:2px solid #8885;border-radius:18px}
            #create-v2 [data-choice]:is(:hover,:focus-visible,.preferred) {border-color:#e8732a;background:#e8732a12}
            [data-choice] strong {font-size:1.15rem;color:#faf5ee}
            [data-choice] small {font-size:.95rem;font-weight:400;line-height:1.6;color:#c9bcab}
            #create-v2 [data-start-bed] {margin-top:.6rem}
            #create-v2 {padding-block-start:.4rem}
            #create-v2 .create-v2__header {margin:0;gap:.5rem}
            #create-v2 .create-v2__buy {margin-inline-start:auto;font-size:.86rem;color:var(--sh-text-muted);padding:.65rem .2rem;text-decoration:underline;text-underline-offset:.22em}
            #create-v2 .create-v2__buy[data-needed] {color:var(--sh-orange)}
            #create-v2 .create-v2__quote {font-size:.875rem;line-height:1.45;margin:.2rem 0}
            #writer-progress {width:min(92vw,480px);margin:auto;padding:0;color:var(--sh-text);background:var(--sh-bg,#171411)}
            #writer-progress::backdrop {background:rgba(0,0,0,.74)}
            #create-v2 .create-v2__progress {margin-bottom:.6rem}
            #create-v2 .create-v2__option-grid {margin-top:.6rem;gap:.5rem}
            #create-v2 .create-v2__option-card {padding:.7rem .85rem;gap:.25rem}
            @media(max-width:600px) {
                #create-v2 .create-v2__option-card {scroll-margin-bottom:11rem}
            }
            @media(max-width:600px) and (max-height:640px) {
                #create-v2 .create-v2__option-card {padding:.4rem .7rem;gap:.1rem}
                #create-v2 .create-v2__option-grid {gap:.3rem}
            }
            #create-v2 [data-affordable] button {font-size:.8rem;padding:.4rem .55rem;margin:.15rem;min-height:38px;white-space:normal}
            #create-v2 [data-review-fit] {border-inline-start:3px solid var(--sh-orange);padding:.65rem;margin-block:.6rem}
        </style>
    @if($newSteps)
        @include('pages.create.partials.steps')
    @endif
    <header class="create-v2__header">
        <button type="button" class="sh-btn sh-btn--ghost create-v2__back-arrow" id="create-v2-top-back" aria-label="{{ __('ui.common.back') }}"><svg class="sh-directional-arrow" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5-7 7 7 7M7 12h14"/></svg></button>
        <h1 class="create-v2__title" id="create-v2-page-title">{{ __('seo.titles.create_title') }}</h1>
    </header>
    @include('pages.create.partials.step-help')
    <div class="create-v2__quote">
        <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" data-step-help aria-haspopup="dialog">{{ __('create_start.how_link') }}</button>
        <span hidden data-quote data-short="{{ __('conversion.short') }}" data-left="{{ __('conversion.left') }}" data-cost="{{ __('ui.studio_text_labels.cost') }}" data-bed="{{ __('ui.product.background_music') }}"></span>
        <div data-affordable hidden></div>
    </div>
    <nav class="create-v2__progress" aria-label="{{ __('ui.create_text_labels.create_progress') }}" id="create-v2-progress">
        <div class="create-v2__segments">@foreach($stepLabels as $label)
            @if($loop->iteration === 2)
                <button type="button" data-start-target data-change-choice disabled aria-label="{{ __('create_start.start') }}"><span class="create-v2__segment"></span><span class="create-v2__step-label">{{ __('create_start.start') }}</span></button>
            @endif
            <button type="button" data-step-target="{{ $loop->iteration }}" aria-label="{{ __('ui.create_choices.step_step_label', ['step' => $loop->first ? 1 : $loop->iteration + 1, 'label' => $label]) }}" @if($loop->first) aria-current="step" @else disabled @endif><span class="create-v2__segment"></span><span class="create-v2__step-label">{{ $label }}</span></button>@endforeach</div>
        <p id="create-v2-step-count" class="create-v2__step-count" aria-live="polite">{{ __('ui.create_v2_text_labels.step_count', ['step' => 1]) }}</p>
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
            <section class="create-v2__step create-v2__language-section" data-step="1" aria-labelledby="create-v2-heading-1">
                <h2 id="create-v2-heading-1" tabindex="-1">{{ __('create_start.language') }}</h2><p class="create-v2__subtitle">{{ __('create_start.helper') }}</p>
                <div class="create-v2__selected-language" id="create-v2-selected-language" data-language="{{ $lengthLanguage }}" role="status" aria-live="polite" aria-atomic="true">
                    <span class="create-v2__selected-caption">{{ __('ui.create_v2_text_labels.your_song_language') }}</span>
                    <span class="create-v2__language-native" id="create-v2-selected-native" dir="{{ $emptyTextDirection }}">{{ $v2Languages[$lengthLanguage]['native'] }}</span>
                    <span class="create-v2__language-english" id="create-v2-selected-english" @if($hideDuplicateLanguageName) hidden @endif>{{ $v2Languages[$lengthLanguage]['english'] }}</span>
                    <span class="create-v2__check" aria-hidden="true">✓</span>
                </div>
                <button type="button" class="sh-btn sh-btn--ghost" data-start-bed>{{ __('ui.product.background_music') }}</button>
                <h3 class="create-v2__choose-heading">{{ __('ui.create_v2_text_labels.choose_another_language') }}</h3>
                <label class="create-v2__search"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input type="search" id="create-v2-language-search" placeholder="{{ __('ui.create_v2_text_labels.search_languages') }}" aria-label="{{ __('ui.create_v2_text_labels.search_languages') }}" autocomplete="off"></label>
                <div class="create-v2__language-list">
                    @foreach($v2Languages as $code => $names)<label class="create-v2__language-row" dir="ltr" @if($lengthLanguage === $code) hidden @endif data-search="{{ $names['native'].' '.$names['english'] }}"><input type="radio" name="language" value="{{ $code }}" @checked($lengthLanguage === $code)><span class="create-v2__language-native" dir="{{ app(\App\Services\LanguageService::class)->getDirection($code)->value }}">{{ $names['native'] }}</span><span class="create-v2__language-english" @if($names['native'] === $names['english']) hidden @endif>{{ $names['english'] }}</span><span class="create-v2__check" aria-hidden="true">✓</span></label>@endforeach
                </div><p id="create-v2-language-empty" class="create-v2__empty" role="status" hidden>{{ __('ui.create_v2_text_labels.no_language_found_try_its_english_name') }}</p>
            </section>
            <section class="create-v2__step" data-choice-screen hidden aria-labelledby="create-v2-start-heading">
                <h2 id="create-v2-start-heading" tabindex="-1">{{ __('create_start.how') }}</h2>
                <div>
                    @foreach($lyricsWriterEnabled ? ['write','have','bed'] : ['have','bed'] as $path)
                        <button type="button" class="sh-btn sh-btn--ghost" data-choice="{{ $path }}">
                            <strong>{{ $path === 'bed' ? __('ui.product.background_music') : __('ui.song_choice.'.$path) }}</strong>
                            <small>{{ __('create_start.'.$path.'_help') }}</small>
                        </button>
                    @endforeach
                </div>
            </section>
            <section class="create-v2__step" data-step="2" aria-labelledby="create-v2-heading-2" hidden>
                <h2 id="create-v2-heading-2" data-idea="{{ __('create_start.idea') }}" data-poem="{{ __('create_start.lyrics') }}" tabindex="-1">{{ __('create_start.lyrics') }}</h2>
                <div class="create-v2__lyrics-language">
                    <span class="create-v2__lyrics-language-chip" dir="ltr">
                        <span class="create-v2__language-native" id="create-v2-lyrics-language-native" dir="{{ $emptyTextDirection }}">{{ $v2Languages[$lengthLanguage]['native'] }}</span>
                        <span id="create-v2-lyrics-language-english" @if($hideDuplicateLanguageName) hidden @endif>{{ $v2Languages[$lengthLanguage]['english'] }}</span>
                    </span>
                    <button type="button" class="sh-btn sh-btn--ghost" data-edit-step="1">{{ __('ui.create_v2.lyrics_language_change') }}</button>
                </div>
                <p class="create-v2__subtitle" id="create-v2-lyrics-language-help"
                   data-write-template="{{ __('create_start.idea_help') }}"
                   data-template="{{ __('create_start.lyrics_help') }}">{{ __('create_start.lyrics_help') }}</p>
                <div data-occasion-tag class="create-v2__mismatch" hidden><p></p><button type="button" class="sh-btn sh-btn--ghost">{{ __('ui.create_smart.remove_occasion') }}</button></div>
                @if($lyricsWriterEnabled)
                <div id="create-v2-writer" class="create-v2__writer" hidden>
                    <label class="sh-label" for="create-v2-topic">{{ __('ui.lyrics_writer.topic') }}</label>
                    <textarea id="create-v2-topic" aria-describedby="create-v2-writer-error" class="sh-textarea" rows="3" data-character-limit="{{ app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars() }}" dir="auto" data-empty-direction="{{ $emptyTextDirection }}" placeholder="{{ $v2Languages[$lengthLanguage]['idea'] }}" data-ph-sensitive>{{ $safeOld('_writer_idea') }}</textarea>
                    <p id="create-v2-writer-error" data-help-label="{{ __('ui.help.how_to_fix') }}" data-default-help="{{ \App\Services\InterfaceLinks::route('help.error', 'unexpected_error') }}" class="create-v2__inline-error" role="alert" hidden></p>
                    <p class="create-v2__lyrics-meta" @if(app()->isLocale('ar')) dir="ltr" @endif><span id="create-v2-topic-count">0</span> / {{ (\App\Services\LanguageService::interfaceProfile()['group_character_counts'] ?? false) ? \App\Services\InterfaceFormat::number(app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars()) : app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars() }}@if(\App\Services\LanguageService::interfaceProfile()['create_count_units'] ?? false) {{ __('create.character_unit') }}@endif</p>
                    <div id="create-v2-idea-poem" class="create-v2__mismatch" role="alert" hidden><p>{{ __('create_start.poem') }}</p><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-use-poem">{{ __('create_start.use_poem') }}</button> <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-keep-idea">{{ __('create_start.keep') }}</button></div>
                    <div class="create-v2__writer-lengths" role="group" aria-label="{{ __('ui.create_v2_text_labels.lyrics_song_length') }}">@foreach([30=>__('ui.create_lengths.30s'),60=>__('ui.create_lengths.60s'),180=>__('ui.create_lengths.3min')] + ($fourLanguages ? [240=>__('changes.four')] : []) + ($fiveLanguages ? [300=>__('music_lab.five')] : []) as $seconds=>$label)<button type="button" class="sh-btn sh-btn--secondary" data-writer-length="{{ $seconds }}" aria-pressed="{{ $initialLength === $seconds ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
                    <button type="button" class="sh-btn sh-btn--secondary sh-btn--sm" id="create-v2-write" hidden>{{ __('ui.lyrics_writer.again') }}</button>
                    <link rel="stylesheet" href="{{ asset('css/progress.css') }}?v={{ filemtime(public_path('css/progress.css')) }}">
                    <dialog id="writer-progress" class="sh-card" aria-labelledby="writer-progress-title">
                        <div class="shrang-progress" role="status">
                            <div class="shrang-progress__symbol" aria-hidden="true">
                                <div class="shrang-progress__ring"></div>
                                <div class="shrang-progress__equalizer">@for($i=0;$i<5;$i++)<i></i>@endfor</div>
                            </div>
                            <h2 id="writer-progress-title">{{ __('ui.lyrics_writer.writing') }}</h2>
                            <p id="create-v2-writer-wait" class="shrang-progress__subtitle">{{ __('ui.lyrics_writer.writing_wait') }}</p>
                            <ol class="shrang-progress__stages">
                                <li data-state="done"><span class="shrang-progress__dot"></span>{{ __('ui.progress.stages.queued') }}</li>
                                <li data-state="current"><span class="shrang-progress__dot"></span>{{ __('ui.lyrics_writer.writing') }}</li>
                                <li><span class="shrang-progress__dot"></span>{{ __('ui.progress.stages.done') }}</li>
                            </ol>
                        </div>
                    </dialog>
                </div>
                @endif
                <div id="create-v2-lyrics-editor">
                <p id="writer-shortened" role="status" hidden>{{ __('ui.lyrics_writer.shortened') }}</p>
                <p id="create-v2-written" class="create-v2__written" role="status" hidden>{{ $newSteps ? __('steps.change') : __('ui.lyrics_writer.written') }}</p>
                @if($lyricsWriterEnabled)
                <div id="create-v2-lyrics-idea" role="alert" class="create-v2__mismatch" hidden>
                    <p>{{ __('create_start.instruction') }}</p>
                    <div class="create-v2__mismatch-actions"><button type="button" id="create-v2-move-idea" class="sh-btn sh-btn--secondary">{{ __('create_start.use_idea') }}</button><button type="button" id="create-v2-keep-lyrics" class="sh-btn sh-btn--ghost">{{ __('create_start.keep') }}</button></div>
                </div>
                @endif
                <div id="create-v2-check" class="create-v2__mismatch" role="alert" hidden data-copy="{{ json_encode(__('create_start.check')) }}">
                    <p></p>
                    <mark dir="auto" data-ph-sensitive></mark>
                    <small hidden>{{ __('ui.create_v2_text_labels.keep_the_sound_description_within_500_characters') }}</small>
                    <div class="create-v2__mismatch-actions">
                        <button type="button" class="sh-btn sh-btn--secondary" data-accept></button>
                        <button type="button" class="sh-btn sh-btn--ghost" data-keep></button>
                    </div>
                </div>
                <div id="create-v2-cleaned" role="status" hidden>
                    {{ __('create_start.cleaned') }}
                    <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('create_start.undo') }}</button>
                </div>
                <label for="create-v2-lyrics" class="create-v2__sr-only">{{ __('create_start.lyrics') }}</label><textarea id="create-v2-lyrics" aria-describedby="create-v2-lyrics-hint" name="lyrics" class="sh-textarea create-v2__lyrics" rows="12" data-character-limit="{{ $lyricsMax }}" dir="auto" data-empty-direction="{{ $emptyTextDirection }}" placeholder="{{ $v2Languages[$lengthLanguage]['lyrics'] }}" data-ph-sensitive>{{ $safeOld('lyrics') }}</textarea>
                <p id="create-v2-lyrics-hint">{{ __('create_start.check.hint') }}</p>
                <p class="create-v2__lyrics-meta" @if(app()->isLocale('ar')) dir="ltr" @endif><span id="create-v2-lyrics-count">0</span> / <span id="create-v2-lyrics-limit">{{ (\App\Services\LanguageService::interfaceProfile()['group_character_counts'] ?? false) ? \App\Services\InterfaceFormat::number($lyricsMax) : $lyricsMax }}</span>@if(\App\Services\LanguageService::interfaceProfile()['create_count_units'] ?? false) {{ __('create.character_unit') }}@endif</p><p id="create-v2-lyrics-error" class="create-v2__inline-error" role="alert" hidden>{{ __('ui.create_v2_text_labels.please_add_your_lyrics_to_continue') }}</p>
                <p class="create-v2__lyrics-meta" id="create-v2-word-fit" hidden
                   data-fit="{{ __('ui.create_v2.lyrics_word_fit', ['count' => '__COUNT__', 'length' => '__LENGTH__']) }}"
                   data-long="{{ __('ui.create_v2.lyrics_word_fit_long', ['count' => '__COUNT__']) }}"
                   data-native-fit="{{ __('create.native_fit', ['measure' => '__MEASURE__', 'length' => '__LENGTH__']) }}"
                   data-native-long="{{ __('create.native_long', ['measure' => '__MEASURE__']) }}"
                   data-japanese-units="{{ __('create.japanese_units', ['count' => '__COUNT__']) }}"
                   data-hangul-units="{{ __('create.hangul_units', ['count' => '__COUNT__']) }}"
                   data-mixed-units="{{ __('create.mixed_units', ['native' => '__NATIVE__', 'latin' => '__LATIN__']) }}"></p>
                </div>
            </section>
            <section class="create-v2__step" data-step="3" aria-labelledby="create-v2-heading-3" hidden>
                <div data-occasion-tag class="create-v2__mismatch" hidden><p></p><button type="button" class="sh-btn sh-btn--ghost">{{ __('ui.create_smart.remove_occasion') }}</button></div>
                <h2 id="create-v2-heading-3" tabindex="-1">{{ __('ui.create_v2_text_labels.choose_a_music_style') }}</h2><p class="create-v2__subtitle" id="create-v2-style-subtitle">{{ __('ui.create_v2_text_labels.styles_for_language', ['language' => $v2Languages[$lengthLanguage]['in_sentence']]) }}</p>
                @include('pages.create.partials.language-note')
                <select id="create-v2-style" name="style" class="create-v2__sr-only" tabindex="-1" aria-label="{{ __('ui.create.music_style_label') }}" data-selected="{{ $safeOld('style', $prefilledStyle ?? '') }}"></select><div class="create-v2__style-grid" id="create-v2-style-cards"></div>
                <div class="sh-field create-v2__sound-description">
                    <label class="sh-label" for="create-v2-direction">{{ __('ui.create_v2_text_labels.describe_the_sound') }}</label>
                    <p class="create-v2__sound-hint" id="create-v2-direction-hint">{{ __('ui.create_v2_text_labels.optional_instruments_mood_tempo') }}</p>
                    @if($newSteps)
                        <textarea id="create-v2-direction" name="creative_direction" class="sh-textarea" rows="6" maxlength="500" aria-describedby="create-v2-direction-hint create-v2-direction-example create-v2-direction-status" data-ph-sensitive>{{ $safeOld('creative_direction') }}</textarea>
                    @else
                        <input id="create-v2-direction" name="creative_direction" class="sh-input" maxlength="500" value="{{ $safeOld('creative_direction') }}" placeholder="{{ ($soundExamples[$lengthLanguage] ?? $soundExamples['en'])[0] }}" aria-describedby="create-v2-direction-hint create-v2-direction-example create-v2-direction-status" data-ph-sensitive>
                    @endif
                    <small id="create-v2-direction-example" class="sh-text-muted">{{ ($soundExamples[$lengthLanguage] ?? $soundExamples['en'])[1] }}</small>
                    <div class="create-v2__sound-chips" id="create-v2-direction-chips" role="group" aria-label="{{ __('ui.create_v2_text_labels.sound_suggestions') }}"></div>
                    <p class="create-v2__inline-error" id="create-v2-direction-status" role="status" hidden>{{ __('ui.create_v2_text_labels.keep_the_sound_description_within_500_characters') }}</p>
                </div>
            </section>
            <section class="create-v2__step" data-step="4" aria-labelledby="create-v2-heading-4" hidden>
                <h2 data-voice-heading="{{ __('ui.create_choices.voice') }}" id="create-v2-heading-4" tabindex="-1">{{ __('ui.create_v2_text_labels.who_should_sing') }}</h2>
                @if(app(\App\Services\AdminSettingsService::class)->newVoicesEnabled(auth()->user()))
                    @include('pages.create.partials.voice-choices')
                @else
                <div class="create-v2__voice-list">
                    @foreach($voices as $value => [$label, $description])<label class="create-v2__voice-card"><input type="radio" name="voice" value="{{ $value }}" @checked($safeOld('voice', 'no_preference') === $value)><span class="create-v2__voice-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M6 10v2a6 6 0 0 0 12 0v-2M12 18v4m-4 0h8"/></svg></span><span><strong>{{ $label }}</strong><small>{{ $description }}</small></span><span class="create-v2__check" aria-hidden="true">✓</span></label>@endforeach
                </div>
                @endif
            </section>
            <section class="create-v2__step" data-step="5" aria-labelledby="create-v2-heading-5" hidden>
                <h2 id="create-v2-heading-5" tabindex="-1">{{ __('ui.create_v2_text_labels.song_length') }}</h2>@unless($ownerSong)<p class="create-v2__subtitle">{{ __('ui.create_v2_text_labels.longer_songs_use_more_credits') }}</p>@endunless
                @if(auth()->user()->isAdmin())<p data-classical-time aria-live="polite" hidden></p>@endif
                <div class="create-v2__mismatch" id="create-v2-couplets" role="alert" hidden data-lengths="{{ json_encode(__('ui.song_studio.lengths') + ($fourLanguages ? [240=>__('changes.four')] : []) + ($fiveLanguages ? [300=>__('music_lab.five')] : [])) }}">
                    <p></p>
                    <div class="create-v2__mismatch-actions">
                        <button type="button" class="sh-btn sh-btn--secondary" data-change-style>{{ __('create_start.check.style') }}</button>
                        <button type="button" class="sh-btn sh-btn--secondary" data-edit-lyrics>{{ __('create_start.check.edit') }}</button>
                        <button type="button" class="sh-btn sh-btn--primary" data-proceed>{{ __('create_start.continue') }}</button>
                    </div>
                </div>
                <div class="create-v2__mismatch" id="create-v2-word-warning" hidden>
                    <p id="create-v2-word-warning-text" @if(app()->isLocale('ar')) data-arabic-short="{{ __('counts.short_lyrics_warning') }}" @endif role="status"
                       data-template="{{ __('ui.create_v2.lyrics_length_warning', ['length' => '__LENGTH__']) }}"></p>
                    <div class="create-v2__mismatch-actions">
                        <button type="button" class="sh-btn sh-btn--primary" id="create-v2-choose-longer" hidden></button>
                        <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-shorten-lyrics">{{ __('ui.create_v2.lyrics_shorten') }}</button>
                    </div>
                    <small>{{ __('ui.create_v2.lyrics_length_continue') }}</small>
                </div>
                <div id="create-v2-pashto" data-length-support="{{ $lengthSupport }}" data-old-length="{{ $oldLength }}">
                    <div class="create-v2__option-grid">
                        @foreach([30 => [__('ui.create_lengths.short'), __('ui.create_lengths.short_hint')], 60 => [__('ui.create_lengths.recommended'), __('ui.create_lengths.recommended_hint')], 180 => [__('ui.create_lengths.full_song'), __('ui.create_lengths.full_song_hint')]] + ($fourLanguages ? [240 => [__('ui.create_lengths.full_song'), __('song_edit.whole')]] : []) + ($fiveLanguages ? [300 => [__('ui.create_lengths.full_song'), __('song_edit.whole')]] : []) as $seconds => [$tag, $hint])
                            @php
                                $experimentalTag = match ($seconds) {
                                    30 => $tag,
                                    60 => __('ui.create_v2.short_song'),
                                    default => $tag,
                                };
                                $experimentalHint = $seconds === 30 ? __('ui.create_v2.experimental_length_hint_30') : $hint;

                            @endphp
                            <label class="create-v2__option-card">
                                <input type="radio" name="song_length" value="{{ $seconds }}" @checked($initialLength === $seconds)>
                                <span class="create-v2__length-main">
                                    <strong>{{ ($ownerSong && auth()->user()?->isAdmin()) ? \App\Services\StudioPreview::digits($seconds >= 240 ? ($seconds === 240 ? __('changes.four') : __('music_lab.five')) : ($seconds === 180 ? __('ui.create_lengths.three_minutes') : trans_choice('ui.create_lengths.seconds', $seconds))) : ($seconds >= 240 ? ($seconds === 240 ? __('changes.four') : __('music_lab.five')) : ($seconds === 180 ? __('ui.create_lengths.three_minutes') : trans_choice('ui.create_lengths.seconds', $seconds))) }}</strong>
                                    <span class="create-v2__length-tag" data-length-tag="{{ $seconds }}" data-experimental="{{ $experimentalTag }}" data-standard="{{ $tag }}">{{ $lengthSupport === 'experimental' ? $experimentalTag : $tag }}</span>
                                </span>
                                <span data-length-description="{{ $seconds }}" data-pashto="{{ $experimentalHint }}" data-experimental="{{ $experimentalHint }}" data-standard="{{ $hint }}">{{ $lengthLanguage === 'ps' ? $experimentalHint : ($lengthSupport === 'experimental' ? $experimentalHint : $hint) }}</span>
                                <strong class="create-v2__option-cost">@if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', $songLengthCosts[$seconds]) }}@else{{ $songLengthCosts[$seconds] }}{{ \App\Services\InterfaceFormat::countSeparator() }}{{ __('ui.home.credits_word') }}@endif</strong>
                                <span class="create-v2__check" aria-hidden="true">✓</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </section>
            <section class="create-v2__step" data-step="6" aria-labelledby="create-v2-heading-6" hidden>
                @if(auth()->user()->isAdmin())<p data-classical-time aria-live="polite" hidden></p>@endif
                <h2 id="create-v2-heading-6" tabindex="-1">{{ __('ui.create_v2_text_labels.ready_to_create') }}</h2><p data-review-fit role="alert" hidden></p><div class="create-v2__review">@foreach(['language','lyrics','style','voice','length'] as $index => $field)
                    @php($label = $stepLabels[$index])<div class="create-v2__review-row"><span>{{ $label }}</span><strong data-review-value="{{ $field }}" @if($field === 'lyrics') dir="auto" @endif @if(in_array($field, ['lyrics', 'style'], true)) data-ph-sensitive @endif></strong><button type="button" class="sh-btn sh-btn--ghost" data-edit-step="{{ $loop->iteration }}" aria-label="{{ __('ui.create_review.edit_'.$field) }}">{{ __('ui.common.edit') }}</button></div>@endforeach</div>
                @if($ownerSong && !$songControls->feature("button"))
                    <input type="hidden" name="owner_preview" value="1">
                @elseif($ownerSong)
                    <input type="hidden" name="pronounce" value="0">
                    <label class="create-v2__review-row sh-song-text" style="display:flex;align-items:center;gap:.75rem;min-height:48px">
                        <span>{{ __('song_edit.pronounce') }}</span>
                        <input type="checkbox" name="pronounce" role="switch" value="1" style="width:24px;height:24px;accent-color:var(--sh-orange)" @checked(old('pronounce', true))>
                    </label>
                @endif
                @if($autoCoverEnabled ?? app(\App\Services\AdminSettingsService::class)->autoCoverEnabled())<p class="create-v2__subtitle" data-cover-included>{{ __('ui.covers.review_included') }}</p>@endif
                <details class="create-v2__more" id="create-v2-more-options" @if($errors->has('title')) open @endif><summary>{{ __('ui.create_v2.more_options') }}</summary><div class="create-v2__more-body">
                    <div class="sh-field"><label class="sh-label" for="create-v2-title">{{ __('ui.create.title_label') }} <span class="sh-label-opt">{{ __('ui.create.title_opt') }}</span></label><input id="create-v2-title" name="title" class="sh-input" maxlength="200" value="{{ $safeOld('title') }}"></div>
                </div></details>
                @if(auth()->user()->isAdmin())<input type="hidden" name="studio_lengths" value="1">@endif
                <input type="hidden" name="quoted_cost" value="{{ $initialSongCost }}"><div class="create-v2__create-action"><p id="create-v2-uses-balance">{{ \App\Services\ArabicCount::label('ui.create_v2.uses_balance', ['credits'=>$initialSongCost, 'balance'=>max(0,$songSpendable-$initialSongCost)]) }}</p>
                    @include('components.song-choice')
                    <x-legal-acceptance :action="$newSteps ? __('ui.nav.create') : null" />
                    <button type="submit" id="create-v2-song-submit" class="sh-btn sh-btn--primary sh-btn--full"><svg data-spinner hidden width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="2"><animateTransform attributeName="transform" type="rotate" from="0 12 12" to="360 12 12" dur="1s" repeatCount="indefinite"/></path></svg><span data-submit-text>{{ __('ui.product.create_song') }}</span></button>
                    @unless($newSteps)<x-pronunciation-note />@endunless
                    <x-legal-creation-note />
                </div>
            </section>
            <footer class="create-v2__sticky" id="create-v2-step-actions"><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-prev">{{ __('ui.common.back') }}</button><button type="button" class="sh-btn sh-btn--primary" id="create-v2-next"><span class="create-v2__spinner" data-writing-spinner hidden aria-hidden="true"></span><span data-writing-text data-continue="{{ __('create_start.continue') }}">{{ __('ui.common.next') }}</span> <span data-next-arrow aria-hidden="true">{{ \App\Services\InterfaceFormat::navigationArrow(true) }}</span></button></footer>
        </fieldset>
        <fieldset class="create-v2__bed" id="create-v2-bed" disabled hidden><h2>{{ __('ui.create_v2_text_labels.make_background_music') }}</h2><p class="create-v2__subtitle">{{ __('ui.create.bed_desc') }}</p><button type="button" id="create-v2-close-bed" class="sh-btn sh-btn--ghost">{{ __('ui.common.back') }}</button>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-purpose">{{ __('ui.create.purpose_label') }}</label><select id="create-v2-bed-purpose" name="purpose" class="sh-input">@foreach(['video background'=>'purpose_video','podcast intro'=>'purpose_podcast','narration bed'=>'purpose_narration','emotional scene'=>'purpose_emotional','social media reel'=>'purpose_reel'] as $value=>$key)<option value="{{ $value }}" @selected($safeOld('purpose', 'video background') === $value)>{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-mood">{{ __('ui.create.mood_label') }}</label><select id="create-v2-bed-mood" name="mood" class="sh-input">@foreach(['calm'=>'mood_calm','hopeful'=>'mood_hopeful','cinematic'=>'mood_cinematic','sad'=>'mood_sad','motivational'=>'mood_motivational','dramatic'=>'mood_dramatic'] as $value=>$key)<option value="{{ $value }}" @selected($safeOld('mood', 'calm') === $value)>{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-language">{{ __('ui.create.cultural_label') }}</label><select id="create-v2-bed-language" name="language" class="sh-input">@foreach(['ps'=>__('ui.create_bed_languages.pashto'),'fa_af'=>__('ui.create_bed_languages.dari'),'fa_ir'=>__('ui.create_bed_languages.farsi'),'ur'=>__('ui.create_bed_languages.urdu'),'ar'=>__('ui.create_bed_languages.arabic'),'hi'=>__('ui.create_bed_languages.hindi'),'en'=>__('ui.create_bed_languages.english_international')] as $value=>$label)<option value="{{ $value }}" @selected($safeOld('language', 'en') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-description">{{ __('ui.create.creative_dir_label') }}</label><textarea id="create-v2-bed-description" name="description" class="sh-textarea" rows="4">{{ $safeOld('description') }}</textarea></div><div class="sh-field"><label class="sh-label" for="create-v2-bed-title">{{ __('ui.create.music_name_label') }}</label><input id="create-v2-bed-title" name="title" class="sh-input" maxlength="200" value="{{ $safeOld('title') }}"></div>
            <x-legal-acceptance :action="$newSteps ? __('ui.nav.create') : __('ui.create.generate_music_btn')" />
            <button type="submit" class="sh-btn sh-btn--primary sh-btn--full" id="create-v2-bed-submit">{{ \App\Services\ArabicCount::label('ui.create_v2.create_bed_for_credits', ['credits'=>$bedCost]) }}</button>
            <x-legal-creation-note />
        </fieldset>
    </form>
    @if($newSteps && $readings)
        @include('pages.create.partials.narration')
    @endif
    <noscript><p class="sh-notice">{{ __('ui.create_v2_text_labels.enable_javascript_to_use_the_step_by') }}</p></noscript>
</div>
<script type="module" src="{{ asset('js/create-language-detector.js') }}?v={{ filemtime(public_path('js/create-language-detector.js')) }}"></script>
