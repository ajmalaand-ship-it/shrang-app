@php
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
    $styleLabels = [
        'Pashto folk' => 'ui.music_style_labels.pashto_folk',
        'Attan / wedding' => 'ui.music_style_labels.attan_wedding',
        'Rubab and tabla' => 'ui.music_style_labels.rubab_and_tabla',
        'Slow Pashto ghazal' => 'ui.music_style_labels.slow_pashto_ghazal',
        'Sad migration song' => 'ui.music_style_labels.sad_migration_song',
        'Romantic' => 'ui.music_style_labels.romantic',
        'Patriotic' => 'ui.music_style_labels.patriotic',
        'Modern emotional' => 'ui.music_style_labels.modern_emotional',
        'Dari ghazal' => 'ui.music_style_labels.dari_ghazal',
        'Afghan folk' => 'ui.music_style_labels.afghan_folk',
        'Afghan classical' => 'ui.music_style_labels.afghan_classical',
        'Sad and reflective' => 'ui.music_style_labels.sad_and_reflective',
        'Modern Afghan pop' => 'ui.music_style_labels.modern_afghan_pop',
        'Persian classical' => 'ui.music_style_labels.persian_classical',
        'Persian ghazal' => 'ui.music_style_labels.persian_ghazal',
        'Iranian pop' => 'ui.music_style_labels.iranian_pop',
        'Cinematic' => 'ui.create.mood_cinematic',
        'Ghazal' => 'ui.music_style_labels.ghazal',
        'Qawwali' => 'ui.music_style_labels.qawwali',
        'Classical' => 'ui.music_style_labels.classical',
        'Sad' => 'ui.covers.moods.sad',
        'Modern pop' => 'ui.music_style_labels.modern_pop',
        'Arabic classical' => 'ui.music_style_labels.arabic_classical',
        'Khaleeji' => 'ui.music_style_labels.khaleeji',
        'Bollywood' => 'ui.music_style_labels.bollywood',
        'Hindustani classical' => 'ui.music_style_labels.hindustani_classical',
        'Indian folk' => 'ui.music_style_labels.indian_folk',
        'Sad and emotional' => 'ui.music_style_labels.sad_and_emotional',
        'Devotional' => 'ui.music_style_labels.devotional',
        'Pop' => 'ui.music_style_labels.pop',
        'Folk' => 'ui.music_style_labels.folk',
        'R&B / Soul' => 'ui.music_style_labels.r_b_soul',
        'Acoustic' => 'ui.music_style_labels.acoustic',
        'Ballad' => 'ui.music_style_labels.ballad',
        'R&B' => 'ui.music_style_labels.r_b',
        'Rock' => 'ui.music_style_labels.rock',
    ];
    $styleDescriptions = [];
    foreach ($styleLabels as $key) {
        $description = 'style_descriptions.'.substr($key, strlen('ui.music_style_labels.'));
        if (\Illuminate\Support\Facades\Lang::hasForLocale($description, app()->getLocale())) {
            $styleDescriptions[__($key)] = __($description);
        }
    }
    foreach (array_keys($v2Languages) as $code) {
        $occasionDirections[$code] = $occasionMusic->forLanguage($code);
        if (\App\Services\LanguageService::usesTranslatedInterface()) {
            foreach ($occasionDirections[$code] as $occasion => $directionLabel) {
                if ($directionLabel) {
                    $occasionDirections[$code][$occasion] = __('ui.create_smart.occasion_sound');
                }
            }
        }
        $v2Styles[$code] = array_map(fn ($label) => __($styleLabels[$label]), app(\App\Services\PromptService::class)->getStylesForLanguage($code));
    }
    uasort($v2Languages, fn ($a, $b) => strcmp($a['english'], $b['english']));
    $lengthLanguage = old('language', $defaultSongLanguage);
    if (! is_string($lengthLanguage) || ! isset($v2Languages[$lengthLanguage])) $lengthLanguage = $defaultSongLanguage;

    $supportLevels = app(\App\Services\AdminSettingsService::class)->songLanguageSupport();
    $lengthSupport = $supportLevels[$lengthLanguage];
    $emptyTextDirection = app(\App\Services\LanguageService::class)->getDirection($lengthLanguage)->value;
    $hideDuplicateLanguageName = $v2Languages[$lengthLanguage]['native'] === $v2Languages[$lengthLanguage]['english'];

    $threeMinuteLanguages = app(\App\Services\AdminSettingsService::class)->threeMinuteLanguages();
    $initialLength = (int) old('song_length', old('pashto_mode') ? array_search(old('pashto_mode'), \App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES, true) : ($lengthLanguage === 'ps' ? 30 : 60));
    if (! isset($songLengthCosts[$initialLength])) $initialLength = $lengthLanguage === 'ps' ? 30 : 60;
    if ($initialLength === 180 && ! in_array($lengthLanguage, $threeMinuteLanguages, true)) $initialLength = $lengthLanguage === 'ps' ? 30 : 60;
    $oldLength = old('song_length', old('pashto_mode') ? $initialLength : '');
    $oldLength = is_scalar($oldLength) && in_array((string) $oldLength, ['30', '60', '180'], true) ? (int) $oldLength : '';
    $initialSongCost = $songLengthCosts[$initialLength];
    $errorSteps = ['language'=>1, 'lyrics'=>2, 'style'=>3, 'creative_direction'=>3, 'voice'=>4, 'song_length'=>5, 'pashto_mode'=>5];
    $errorStep = $errors->any() ? min(array_map(fn ($key) => $errorSteps[$key] ?? 6, $errors->keys())) : 0;
    $stepLabels = [__('ui.studio.meta_language'), __('ui.studio.timeline_lyrics'), __('ui.covers.style'), __('ui.create_choices.voice'), __('ui.create_choices.length'), __('ui.create_choices.review')];
    $voices = ['no_preference'=>[__('ui.create_choices.any_voice'), __('ui.create_choices.shrang_picks_the_best_fit')], 'male'=>[__('ui.voices.options.male.0'), __('ui.create_choices.a_male_singing_voice')], 'female'=>[__('ui.voices.options.female.0'), __('ui.create_choices.a_female_singing_voice')]];
    $safeOld = fn ($key, $default = '') => is_scalar(old($key, $default)) ? old($key, $default) : $default;
@endphp
<div class="create-v2" id="create-v2"
     data-labels="{{ json_encode([
        'review' => array_replace(__('ui.create_review', [], 'en'), __('ui.create_review')),
        'sound_labels' => array_combine(
            array_values(__('ui.create_sound_chips', [], 'en')),
            array_values(array_replace(__('ui.create_sound_chips', [], 'en'), __('ui.create_sound_chips')))
        ),'step_count' => __('ui.create_v2_text_labels.step_count'), 'style_default' => __('ui.create_v2_text_labels.style_default'), 'style_description' => __('ui.create_v2_text_labels.style_description'), 'style_descriptions' => $styleDescriptions, 'style_default_description' => __('ui.create_v2_text_labels.style_default_description'), 'styles_for_language' => __('ui.create_v2_text_labels.styles_for_language'), 'lyrics_too_long' => __('ui.create_v2_text_labels.lyrics_too_long'), 'lyrics_required' => __('ui.create_v2_text_labels.please_add_your_lyrics_to_continue'), 'creating' => __('ui.create_v2_text_labels.creating'), 'credit_count' => __('ui.create_v2_text_labels.credit_count')], JSON_THROW_ON_ERROR) }}"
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
     data-short-lyrics-warning="{{ __('create.short_lyrics_warning') }}"
     @endif
     @if(\App\Services\LanguageService::interfaceProfile()['preserve_style_label_case'] ?? false)
     data-preserve-style-label-case
     @endif
     data-create-song="{{ __('ui.product.create_song') }}" data-background-music="{{ __('ui.product.background_music') }}"
     data-smart="{{ json_encode(array_replace_recursive(__('ui.create_smart', [], 'en'), __('ui.create_smart')), JSON_THROW_ON_ERROR) }}" data-occasion-words='@json(\App\Services\SongOccasions::WORDS)' data-occasion-directions='@json($occasionDirections)'
     data-detector='@json($languageDetectorConfig)' data-styles='@json($v2Styles)' data-languages='@json($v2Languages)' data-three-minute-languages='@json($threeMinuteLanguages)' data-language-support='@json($supportLevels)'
     data-lyrics-timeouts='@json(app(\App\Services\AdminSettingsService::class)->lyricsTimeouts())' data-lyrics-timeout-margin="{{ \App\Services\AdminSettingsService::LYRICS_TIMEOUT_MARGIN }}"
     data-intent-url="{{ route('create.lyrics.intent') }}" data-lyrics-url="{{ route('create.lyrics') }}" data-writer-enabled="{{ $lyricsWriterEnabled ? '1' : '0' }}"
     data-lyric-length-rules='@json(\App\Services\SongContentRetry::lengthRules())'
     data-word-limits='@json(app(\App\Services\AdminSettingsService::class)->lyricWordLimits())'
     data-word-length-labels="{{ json_encode(array_replace_recursive(__('ui.create_v2.lyrics_word_fit_lengths', [], 'en'), __('ui.create_v2.lyrics_word_fit_lengths')), JSON_THROW_ON_ERROR) }}"
     data-choose-longer-labels="{{ json_encode(array_replace_recursive(__('ui.create_v2.lyrics_choose_longer', [], 'en'), __('ui.create_v2.lyrics_choose_longer')), JSON_THROW_ON_ERROR) }}"
     data-writer-text="{{ json_encode(array_replace_recursive(__('ui.lyrics_writer', [], 'en'), __('ui.lyrics_writer')), JSON_THROW_ON_ERROR) }}"
     data-bed-price-template="{{ \App\Services\ArabicCount::label('ui.create_v2.create_bed_for_credits', ['credits'=>'__CREDITS__']) }}" data-pricing-url="{{ route('create.pricing') }}" data-price-changed="{{ __('ui.pricing_live.changed') }}" data-price-unavailable="{{ __('ui.pricing_live.unavailable') }}" data-length-costs='@json($songLengthCosts)' data-error-step="{{ $errorStep }}" data-error-fields='@json($errors->keys())'
     data-old-fields='@json(array_keys(session()->getOldInput() + (!empty($prefilledSongLanguage) ? ['language' => $prefilledSongLanguage] : [])))' data-draft-key="shrang.createV2.wizard.{{ auth()->id() }}"
     data-prefill-step="{{ old('_progress_step', '') }}" data-prefill-mode="{{ old('mode', '') }}" data-event-url="{{ route('create.product-event') }}" data-exit-url="{{ route('dashboard') }}"
     data-switch-template="{{ __('ui.create_v2.switch_to') }}" data-continue-template="{{ __('ui.create_v2.continue_with') }}"
     data-mismatch-template="{{ __('ui.create_v2.mismatch', ['detected'=>'__DETECTED__', 'selected'=>'__SELECTED__']) }}"
     data-uses-template="{{ \App\Services\ArabicCount::label('ui.create_v2.uses_balance', ['credits'=>'__CREDITS__', 'balance'=>'__BALANCE__']) }}">
    <header class="create-v2__header">
        <button type="button" class="sh-btn sh-btn--ghost create-v2__back-arrow" id="create-v2-top-back" aria-label="{{ __('ui.common.back') }}"><svg class="sh-directional-arrow" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5-7 7 7 7M7 12h14"/></svg></button>
        <h1 class="create-v2__title" id="create-v2-page-title">{{ __('ui.product.create_song') }}</h1>
        <span class="create-v2__credits-pill"><span aria-hidden="true">✦</span> @if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', $songSpendable) }}@else{{ (\App\Services\LanguageService::interfaceProfile()['group_create_counts'] ?? false) ? \App\Services\InterfaceFormat::number($songSpendable) : $songSpendable }}{{ \App\Services\InterfaceFormat::countSeparator() }}{{ __('ui.home.credits_word') }}@endif</span>
    </header>
    <nav class="create-v2__progress" aria-label="{{ __('ui.create_text_labels.create_progress') }}" id="create-v2-progress">
        <div class="create-v2__segments">@foreach($stepLabels as $label)<button type="button" data-step-target="{{ $loop->iteration }}" aria-label="{{ __('ui.create_choices.step_step_label', ['step' => $loop->iteration, 'label' => $label]) }}" @if($loop->first) aria-current="step" @else disabled @endif><span class="create-v2__segment"></span><span class="create-v2__step-label">{{ $label }}</span></button>@endforeach</div>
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
            <input type="hidden" name="mismatch_decision" id="create-v2-mismatch-decision" value="{{ $safeOld('mismatch_decision') }}">
            <section class="create-v2__step create-v2__language-section" data-step="1" aria-labelledby="create-v2-heading-1">
                <h2 id="create-v2-heading-1" tabindex="-1">{{ __('ui.create_v2.language_question') }}</h2><p class="create-v2__subtitle">{{ __('ui.create_v2_text_labels.this_helps_shrang_sing_every_word_in') }}</p>
                <div class="create-v2__selected-language" id="create-v2-selected-language" data-language="{{ $lengthLanguage }}" role="status" aria-live="polite" aria-atomic="true">
                    <span class="create-v2__selected-caption">{{ __('ui.create_v2_text_labels.your_song_language') }}</span>
                    <span class="create-v2__language-native" id="create-v2-selected-native" dir="{{ $emptyTextDirection }}">{{ $v2Languages[$lengthLanguage]['native'] }}</span>
                    <span class="create-v2__language-english" id="create-v2-selected-english" @if($hideDuplicateLanguageName) hidden @endif>{{ $v2Languages[$lengthLanguage]['english'] }}</span>
                    <span class="create-v2__check" aria-hidden="true">✓</span>
                </div>
                <h3 class="create-v2__choose-heading">{{ __('ui.create_v2_text_labels.choose_another_language') }}</h3>
                <label class="create-v2__search"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input type="search" id="create-v2-language-search" placeholder="{{ __('ui.create_v2_text_labels.search_languages') }}" aria-label="{{ __('ui.create_v2_text_labels.search_languages') }}" autocomplete="off"></label>
                <div class="create-v2__language-list">
                    @foreach($v2Languages as $code => $names)<label class="create-v2__language-row" dir="ltr" @if($lengthLanguage === $code) hidden @endif data-search="{{ $names['native'].' '.$names['english'] }}"><input type="radio" name="language" value="{{ $code }}" @checked($lengthLanguage === $code)><span class="create-v2__language-native" dir="{{ app(\App\Services\LanguageService::class)->getDirection($code)->value }}">{{ $names['native'] }}</span><span class="create-v2__language-english" @if($names['native'] === $names['english']) hidden @endif>{{ $names['english'] }}</span><span class="create-v2__check" aria-hidden="true">✓</span></label>@endforeach
                </div><p id="create-v2-language-empty" class="create-v2__empty" role="status" hidden>{{ __('ui.create_v2_text_labels.no_language_found_try_its_english_name') }}</p>
                <button type="button" class="sh-btn sh-btn--ghost create-v2__bed-link" id="create-v2-open-bed">{{ __('ui.create_v2_text_labels.make_background_music_instead') }} <span aria-hidden="true">{{ \App\Services\InterfaceFormat::navigationArrow(true) }}</span></button>
            </section>
            <section class="create-v2__step" data-step="2" aria-labelledby="create-v2-heading-2" hidden>
                <h2 id="create-v2-heading-2" tabindex="-1">{{ __('ui.create_v2_text_labels.your_lyrics') }}</h2>
                <div class="create-v2__lyrics-language">
                    <span class="create-v2__lyrics-language-chip" dir="ltr">
                        <span class="create-v2__language-native" id="create-v2-lyrics-language-native" dir="{{ $emptyTextDirection }}">{{ $v2Languages[$lengthLanguage]['native'] }}</span>
                        <span id="create-v2-lyrics-language-english" @if($hideDuplicateLanguageName) hidden @endif>{{ $v2Languages[$lengthLanguage]['english'] }}</span>
                    </span>
                    <button type="button" class="sh-btn sh-btn--ghost" data-edit-step="1">{{ __('ui.create_v2.lyrics_language_change') }}</button>
                </div>
                <p class="create-v2__subtitle" id="create-v2-lyrics-language-help"
                   data-write-template="{{ __('ui.lyrics_writer.idea_language_help', ['language' => '__LANGUAGE__']) }}"
                   data-template="{{ __('ui.create_v2.lyrics_language_help', ['language' => '__LANGUAGE__']) }}">{{ __('ui.create_v2.lyrics_language_help', ['language' => $v2Languages[$lengthLanguage]['in_sentence']]) }}</p>
                <div data-occasion-tag class="create-v2__mismatch" hidden><p></p><button type="button" class="sh-btn sh-btn--ghost">{{ __('ui.create_smart.remove_occasion') }}</button></div>
                @if($lyricsWriterEnabled)
                <div class="create-v2__lyrics-tabs" role="tablist" aria-label="{{ __('ui.create_smart.source') }}">
                    <button type="button" class="sh-btn sh-btn--secondary" id="create-v2-tab-have" role="tab" aria-selected="true" aria-controls="create-v2-lyrics-editor"><span>{{ __('ui.create_smart.have') }}</span><small data-tab-caption>{{ __('ui.create_smart.have_open') }}</small></button>
                    <button type="button" class="sh-btn sh-btn--secondary" id="create-v2-tab-write" role="tab" aria-selected="false" tabindex="-1" aria-controls="create-v2-writer"><span>{{ __('ui.create_smart.write') }}</span><small data-tab-caption>{{ __('ui.create_smart.write_closed') }}</small></button>
                </div>
                <div id="create-v2-writer" class="create-v2__writer" role="tabpanel" aria-labelledby="create-v2-tab-write" hidden>
                    <label class="sh-label" for="create-v2-topic">{{ __('ui.lyrics_writer.topic') }}</label>
                    <textarea id="create-v2-topic" class="sh-textarea" rows="3" data-character-limit="{{ app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars() }}" dir="auto" data-empty-direction="{{ $emptyTextDirection }}" placeholder="{{ __('ui.lyrics_writer.placeholder') }}" data-ph-sensitive></textarea>
                    <p class="create-v2__lyrics-meta" @if(app()->isLocale('ar')) dir="ltr" @endif><span id="create-v2-topic-count">0</span> / {{ (\App\Services\LanguageService::interfaceProfile()['group_character_counts'] ?? false) ? \App\Services\InterfaceFormat::number(app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars()) : app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars() }}@if(\App\Services\LanguageService::interfaceProfile()['create_count_units'] ?? false) {{ __('create.character_unit') }}@endif</p>
                    <div id="create-v2-idea-poem" class="create-v2__mismatch" hidden><p>{{ __('ui.create_smart.poem') }}</p><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-use-poem">{{ __('ui.create_smart.move_poem') }}</button> <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-keep-idea">{{ __('ui.create_smart.keep_idea') }}</button></div>
                    <div class="create-v2__writer-lengths" role="group" aria-label="{{ __('ui.create_v2_text_labels.lyrics_song_length') }}">@foreach([30=>__('ui.create_lengths.30s'),60=>__('ui.create_lengths.60s'),180=>__('ui.create_lengths.3min')] as $seconds=>$label)<button type="button" class="sh-btn sh-btn--secondary" data-writer-length="{{ $seconds }}" aria-pressed="{{ $initialLength === $seconds ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
                    <button type="button" class="sh-btn sh-btn--primary" id="create-v2-write"><span class="create-v2__spinner" data-writing-spinner hidden aria-hidden="true"></span><span data-writing-text></span></button>
                    <p id="create-v2-writer-wait" class="create-v2__lyrics-meta" role="status" hidden>{{ __('ui.lyrics_writer.writing_wait') }}</p>
                    <p id="create-v2-writer-error" data-help-label="{{ __('ui.help.how_to_fix') }}" data-default-help="{{ \App\Services\InterfaceLinks::route('help.error', 'unexpected_error') }}" class="create-v2__inline-error" role="alert" hidden></p>
                </div>
                @endif
                <div id="create-v2-lyrics-editor">
                <p id="create-v2-written" class="create-v2__written" role="status" hidden>{{ __('ui.lyrics_writer.written') }}</p>
                @if($lyricsWriterEnabled)
                <div id="create-v2-lyrics-idea" class="create-v2__mismatch" hidden>
                    <p>{{ __('ui.create_smart.idea') }}</p>
                    <div class="create-v2__mismatch-actions"><button type="button" id="create-v2-move-idea" class="sh-btn sh-btn--secondary">{{ __('ui.create_smart.move_idea') }}</button><button type="button" id="create-v2-keep-lyrics" class="sh-btn sh-btn--ghost">{{ __('ui.create_smart.keep_lyrics') }}</button></div>
                </div>
                @endif
                <div class="create-v2__mismatch" id="create-v2-mismatch" role="status" hidden><p id="create-v2-mismatch-text"></p><div class="create-v2__mismatch-actions"><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-switch">{{ __('ui.create_smart.switch') }}</button><button type="button" class="sh-btn sh-btn--ghost" id="create-v2-continue"></button></div></div>
                <label for="create-v2-lyrics" class="create-v2__sr-only">{{ __('ui.create_v2_text_labels.your_lyrics') }}</label><textarea id="create-v2-lyrics" name="lyrics" class="sh-textarea create-v2__lyrics" rows="12" data-character-limit="{{ $lyricsMax }}" dir="auto" data-empty-direction="{{ $emptyTextDirection }}" placeholder="{{ __('ui.create_smart.placeholder') }}" data-ph-sensitive>{{ $safeOld('lyrics') }}</textarea>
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
                <select id="create-v2-style" name="style" class="create-v2__sr-only" tabindex="-1" aria-label="{{ __('ui.create.music_style_label') }}" data-selected="{{ $safeOld('style') }}"></select><div class="create-v2__style-grid" id="create-v2-style-cards"></div>
                <div class="sh-field create-v2__sound-description">
                    <label class="sh-label" for="create-v2-direction">{{ __('ui.create_v2_text_labels.describe_the_sound') }}</label>
                    <p class="create-v2__sound-hint" id="create-v2-direction-hint">{{ __('ui.create_v2_text_labels.optional_instruments_mood_tempo') }}</p>
                    <input id="create-v2-direction" name="creative_direction" class="sh-input" maxlength="500" value="{{ $safeOld('creative_direction') }}" placeholder="{{ __('ui.create_v2_text_labels.e_g_soft_rubab_slow_and_emotional') }}" aria-describedby="create-v2-direction-hint create-v2-direction-status" data-ph-sensitive>
                    <div class="create-v2__sound-chips" id="create-v2-direction-chips" role="group" aria-label="{{ __('ui.create_v2_text_labels.sound_suggestions') }}"></div>
                    <p class="create-v2__inline-error" id="create-v2-direction-status" role="status" hidden>{{ __('ui.create_v2_text_labels.keep_the_sound_description_within_500_characters') }}</p>
                </div>
            </section>
            <section class="create-v2__step" data-step="4" aria-labelledby="create-v2-heading-4" hidden>
                <h2 id="create-v2-heading-4" tabindex="-1">{{ __('ui.create_v2_text_labels.who_should_sing') }}</h2>
                @if(app(\App\Services\AdminSettingsService::class)->newVoicesEnabled(auth()->user()))
                    @include('pages.create.partials.voice-choices')
                @else
                <div class="create-v2__voice-list">
                    @foreach($voices as $value => [$label, $description])<label class="create-v2__voice-card"><input type="radio" name="voice" value="{{ $value }}" @checked($safeOld('voice', 'no_preference') === $value)><span class="create-v2__voice-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M6 10v2a6 6 0 0 0 12 0v-2M12 18v4m-4 0h8"/></svg></span><span><strong>{{ $label }}</strong><small>{{ $description }}</small></span><span class="create-v2__check" aria-hidden="true">✓</span></label>@endforeach
                </div>
                @endif
            </section>
            <section class="create-v2__step" data-step="5" aria-labelledby="create-v2-heading-5" hidden>
                <h2 id="create-v2-heading-5" tabindex="-1">{{ __('ui.create_v2_text_labels.song_length') }}</h2><p class="create-v2__subtitle">{{ __('ui.create_v2_text_labels.longer_songs_use_more_credits') }}</p>
                <div class="create-v2__mismatch" id="create-v2-word-warning" hidden>
                    <p id="create-v2-word-warning-text" @if(app()->isLocale('ar')) data-arabic-short="{{ __('counts.short_lyrics_warning') }}" @endif role="status"
                       data-template="{{ __('ui.create_v2.lyrics_length_warning', ['length' => '__LENGTH__']) }}"></p>
                    <div class="create-v2__mismatch-actions">
                        <button type="button" class="sh-btn sh-btn--primary" id="create-v2-choose-longer" hidden></button>
                        <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-shorten-lyrics">{{ __('ui.create_v2.lyrics_shorten') }}</button>
                    </div>
                    <small>{{ __('ui.create_v2.lyrics_length_continue') }}</small>
                </div>
                <div id="create-v2-pashto" data-length-support="{{ $lengthSupport }}" data-old-length="{{ $oldLength }}"><div class="create-v2__pashto-notice" id="create-v2-pashto-notice" @if($lengthLanguage !== 'ps') hidden @endif>{{ __('ui.create_v2.pashto_notice') }}</div>
                    <div class="create-v2__option-grid">
                        @foreach([30 => [__('ui.create_lengths.short'), __('ui.create_lengths.short_hint')], 60 => [__('ui.create_lengths.recommended'), __('ui.create_lengths.recommended_hint')], 180 => [__('ui.create_lengths.full_song'), __('ui.create_lengths.full_song_hint')]] as $seconds => [$tag, $hint])
                            @php
                                $experimentalTag = __('ui.create_v2.experimental_length_'.($seconds === 30 ? 'recommended' : 'experimental'));
                                $experimentalHint = __('ui.create_v2.experimental_length_hint_'.$seconds);
                                $pashtoHint = __('ui.create_v2.pashto_length_hint_'.$seconds);
                            @endphp
                            <label class="create-v2__option-card">
                                <input type="radio" name="song_length" value="{{ $seconds }}" @checked($initialLength === $seconds)>
                                <span class="create-v2__length-main">
                                    <strong>{{ $seconds === 180 ? __('ui.create_lengths.three_minutes') : trans_choice('ui.create_lengths.seconds', $seconds) }}</strong>
                                    <span class="create-v2__length-tag" data-length-tag="{{ $seconds }}" data-experimental="{{ $experimentalTag }}" data-standard="{{ $tag }}">{{ $lengthSupport === 'experimental' ? $experimentalTag : $tag }}</span>
                                </span>
                                <span data-length-description="{{ $seconds }}" data-pashto="{{ $pashtoHint }}" data-experimental="{{ $experimentalHint }}" data-standard="{{ $hint }}">{{ $lengthLanguage === 'ps' ? $pashtoHint : ($lengthSupport === 'experimental' ? $experimentalHint : $hint) }}</span>
                                <strong class="create-v2__option-cost">@if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', $songLengthCosts[$seconds]) }}@else{{ $songLengthCosts[$seconds] }}{{ \App\Services\InterfaceFormat::countSeparator() }}{{ __('ui.home.credits_word') }}@endif</strong>
                                <span class="create-v2__check" aria-hidden="true">✓</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </section>
            <section class="create-v2__step" data-step="6" aria-labelledby="create-v2-heading-6" hidden>
                <h2 id="create-v2-heading-6" tabindex="-1">{{ __('ui.create_v2_text_labels.ready_to_create') }}</h2><div class="create-v2__review">@foreach(['language','lyrics','style','voice','length'] as $index => $field)
                    @php($label = $stepLabels[$index])<div class="create-v2__review-row"><span>{{ $label }}</span><strong data-review-value="{{ $field }}" @if($field === 'lyrics') dir="auto" @endif @if(in_array($field, ['lyrics', 'style'], true)) data-ph-sensitive @endif></strong><button type="button" class="sh-btn sh-btn--ghost" data-edit-step="{{ $loop->iteration }}" aria-label="{{ __('ui.create_review.edit_'.$field) }}">{{ __('ui.common.edit') }}</button></div>@endforeach</div>
                @if($autoCoverEnabled ?? app(\App\Services\AdminSettingsService::class)->autoCoverEnabled())<p class="create-v2__subtitle" data-cover-included>{{ __('ui.covers.review_included') }}</p>@endif
                <details class="create-v2__more" id="create-v2-more-options" @if($errors->has('title')) open @endif><summary>{{ __('ui.create_v2.more_options') }}</summary><div class="create-v2__more-body">
                    <div class="sh-field"><label class="sh-label" for="create-v2-title">{{ __('ui.create.title_label') }} <span class="sh-label-opt">{{ __('ui.create.title_opt') }}</span></label><input id="create-v2-title" name="title" class="sh-input" maxlength="200" value="{{ $safeOld('title') }}"></div>
                </div></details>
                <input type="hidden" name="quoted_cost" value="{{ $initialSongCost }}"><div class="create-v2__create-action"><p id="create-v2-uses-balance">{{ \App\Services\ArabicCount::label('ui.create_v2.uses_balance', ['credits'=>$initialSongCost, 'balance'=>max(0,$songSpendable-$initialSongCost)]) }}</p>
                    <x-legal-acceptance />
                    <button type="submit" id="create-v2-song-submit" class="sh-btn sh-btn--primary sh-btn--full" @disabled(app(\App\Services\LegalSettings::class)->needsAcceptance(auth()->user()))><svg data-spinner hidden width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="2"><animateTransform attributeName="transform" type="rotate" from="0 12 12" to="360 12 12" dur="1s" repeatCount="indefinite"/></path></svg><span data-submit-text>{{ __('ui.product.create_song') }}</span></button>
                    <x-legal-creation-note />
                </div>
            </section>
            <footer class="create-v2__sticky" id="create-v2-step-actions"><button type="button" class="sh-btn sh-btn--secondary" id="create-v2-prev" hidden>{{ __('ui.common.back') }}</button><button type="button" class="sh-btn sh-btn--primary" id="create-v2-next">{{ __('ui.common.next') }} <span aria-hidden="true">{{ \App\Services\InterfaceFormat::navigationArrow(true) }}</span></button></footer>
        </fieldset>
        <fieldset class="create-v2__bed" id="create-v2-bed" disabled hidden><h2>{{ __('ui.create_v2_text_labels.make_background_music') }}</h2><p class="create-v2__subtitle">{{ __('ui.create.bed_desc') }}</p><button type="button" id="create-v2-close-bed" class="sh-btn sh-btn--ghost">{{ \App\Services\InterfaceFormat::navigationLabel('ui.create_v2_text_labels.back_to_your_song', false) }}</button>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-purpose">{{ __('ui.create.purpose_label') }}</label><select id="create-v2-bed-purpose" name="purpose" class="sh-input">@foreach(['video background'=>'purpose_video','podcast intro'=>'purpose_podcast','narration bed'=>'purpose_narration','emotional scene'=>'purpose_emotional','social media reel'=>'purpose_reel'] as $value=>$key)<option value="{{ $value }}" @selected($safeOld('purpose', 'video background') === $value)>{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-mood">{{ __('ui.create.mood_label') }}</label><select id="create-v2-bed-mood" name="mood" class="sh-input">@foreach(['calm'=>'mood_calm','hopeful'=>'mood_hopeful','cinematic'=>'mood_cinematic','sad'=>'mood_sad','motivational'=>'mood_motivational','dramatic'=>'mood_dramatic'] as $value=>$key)<option value="{{ $value }}" @selected($safeOld('mood', 'calm') === $value)>{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-language">{{ __('ui.create.cultural_label') }}</label><select id="create-v2-bed-language" name="language" class="sh-input">@foreach(['ps'=>__('ui.create_bed_languages.pashto'),'fa_af'=>__('ui.create_bed_languages.dari'),'fa_ir'=>__('ui.create_bed_languages.farsi'),'ur'=>__('ui.create_bed_languages.urdu'),'ar'=>__('ui.create_bed_languages.arabic'),'hi'=>__('ui.create_bed_languages.hindi'),'en'=>__('ui.create_bed_languages.english_international')] as $value=>$label)<option value="{{ $value }}" @selected($safeOld('language', 'en') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="sh-field"><label class="sh-label" for="create-v2-bed-description">{{ __('ui.create.creative_dir_label') }}</label><textarea id="create-v2-bed-description" name="description" class="sh-textarea" rows="4">{{ $safeOld('description') }}</textarea></div><div class="sh-field"><label class="sh-label" for="create-v2-bed-title">{{ __('ui.create.music_name_label') }}</label><input id="create-v2-bed-title" name="title" class="sh-input" maxlength="200" value="{{ $safeOld('title') }}"></div>
            <x-legal-acceptance />
            <button type="submit" class="sh-btn sh-btn--primary sh-btn--full" id="create-v2-bed-submit" @disabled(app(\App\Services\LegalSettings::class)->needsAcceptance(auth()->user()))>{{ \App\Services\ArabicCount::label('ui.create_v2.create_bed_for_credits', ['credits'=>$bedCost]) }}</button>
            <x-legal-creation-note />
        </fieldset>
    </form>
    <div id="create-v2-credit-backdrop" class="create-v2__dialog-backdrop" hidden><section class="create-v2__dialog" role="dialog" aria-modal="true" aria-labelledby="create-v2-credit-title" tabindex="-1"><span class="create-v2__dialog-handle" aria-hidden="true"></span><h2 id="create-v2-credit-title">{{ __('ui.create_v2_text_labels.not_enough_credits') }}</h2><dl><div><dt>{{ __('ui.create_v2.required') }}</dt><dd id="create-v2-credit-required"></dd></div><div><dt>{{ __('ui.credits.balance') }}</dt><dd id="create-v2-credit-balance">@if(app()->isLocale('ar')){{ \App\Services\ArabicCount::phrase('points', $songSpendable) }}@else{{ (\App\Services\LanguageService::interfaceProfile()['group_create_counts'] ?? false) ? \App\Services\InterfaceFormat::number($songSpendable) : $songSpendable }}{{ \App\Services\InterfaceFormat::countSeparator() }}{{ __('ui.home.credits_word') }}@endif</dd></div></dl><a href="{{ route('credits') }}" class="sh-btn sh-btn--primary sh-btn--full">{{ __('ui.create_v2.buy_credits') }}</a><button type="button" class="sh-btn sh-btn--ghost sh-btn--full" id="create-v2-credit-cancel">{{ __('ui.common.cancel') }}</button></section></div>
    <noscript><p class="sh-notice">{{ __('ui.create_v2_text_labels.enable_javascript_to_use_the_step_by') }}</p></noscript>
</div>
<script type="module" src="{{ asset('js/create-language-detector.js') }}?v={{ filemtime(public_path('js/create-language-detector.js')) }}"></script>
