@extends('layouts.app')
@section('title', __('seo.titles.create_title'))

@section('content')
@php
    $soundExamples = [];
    foreach ([
        'ps' => ['rubab', 'tappa'],
        'fa_af' => ['rubab', 'afghan_pop'],
        'fa_ir' => ['santur', 'bandari'],
        'ur' => ['ghazal', 'qawwali'],
        'hi' => ['bhangra', 'bollywood'],
        'ar' => ['tarab', 'dabke'],
        'es' => ['guitar', 'salsa'],
        'pt' => ['bossa', 'ballad'],
        'en' => ['acoustic', 'pop'],
        'de' => ['acoustic', 'rock'],
        'fr' => ['ballad', 'acoustic'],
        'ja' => ['pop', 'rock'],
        'ko' => ['rnb', 'ballad'],
    ] as $songCode => [$first, $second]) {
        $soundExamples[$songCode] = [
            __('sound_examples.'.$first),
            __('sound_examples.also', ['example' => __('sound_examples.'.$second)]),
        ];
    }
    $soundExamples['fa'] = $soundExamples['fa_af'];
@endphp
@if($errors->has('accept_legal'))
    <p class="sh-notice sh-notice--danger" role="alert">{{ $errors->first('accept_legal') }}</p>
@endif
@if(($createV2 ?? false) && $errors->has('credits'))
    <p class="sh-notice sh-notice--danger" role="alert">{{ $errors->first('credits') }}
        @if(session('generation_error_help')) <a href="{{ session('generation_error_help') }}">{{ __('ui.help.how_to_fix') }}</a> @endif
    </p>
@endif
@if($createV2 ?? false)
    @include('pages.create.partials.v2')
@else
<div class="sh-page-wrap create-flow-page">

    <div class="create-page__header">
        <h1 class="sh-heading">{{ __('ui.create.heading') }}</h1>
        <p class="sh-text-muted">{{ __('ui.create.page_sub') }}</p>
    </div>

    @if(session('success'))
        <div class="sh-notice sh-notice--success">{{ session('success') }}</div>
    @endif
    @if($errors->has('credits'))
        <div class="sh-notice sh-notice--danger">{{ $errors->first('credits') }}
            @if(session('generation_error_help')) <a href="{{ session('generation_error_help') }}">{{ __('ui.help.how_to_fix') }}</a> @endif
        </div>
    @endif


    {{-- Step progress --}}
    <div class="create-stepper create-stepper--step-1" id="create-stepper" aria-label="{{ __('ui.create_text_labels.create_progress') }}">
        <div class="create-step create-step--active" data-step="1">
            <span class="create-step__circle">1</span>
            <span class="create-step__label">{{ __('ui.create.step_choose_type') }}</span>
        </div>
        <span class="create-stepper__line" data-line="1"></span>
        <div class="create-step" data-step="2">
            <span class="create-step__circle">2</span>
            <span class="create-step__label">{{ __('ui.create.step_fill_details') }}</span>
        </div>
        <span class="create-stepper__line" data-line="2"></span>
        <div class="create-step" data-step="3">
            <span class="create-step__circle">3</span>
            <span class="create-step__label">{{ __('ui.create.step_generating') }}</span>
        </div>
    </div>

    {{-- STEP 1: Choose type --}}
    <section class="create-step-panel create-step-panel--active" id="create-step-1">
        <div class="create-outcome-strip">
            <span class="create-outcome-strip__label">{{ __('ui.create.outcome_label') }}</span>
            <span class="create-outcome-pill"><svg class="create-outcome-pill__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" width="15" height="15" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg> {{ __('ui.create.outcome_song_music') }}</span>
            <span class="create-outcome-pill"><svg class="create-outcome-pill__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" width="15" height="15" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg> {{ __('ui.create.outcome_cover') }}</span>
            <span class="create-outcome-pill"><svg class="create-outcome-pill__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" width="15" height="15" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><line x1="11" y1="18" x2="13" y2="18"/></svg> {{ __('ui.create.outcome_reel') }}</span>
            <span class="create-outcome-pill"><svg class="create-outcome-pill__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" width="15" height="15" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> {{ __('ui.create.outcome_downloads') }}</span>
        </div>

        <div class="create-mode-list">
            <button type="button"
                    class="create-mode-card create-mode-card--song"
                    data-mode="song"
                    data-mode-label="{{ __('ui.create.song') }}"
                    data-mode-intent="{{ __('ui.create.intent_song') }}"
                    data-mode-credit="{{ \App\Services\ArabicCount::points($songCost, 'ui.create.credits_unit') }}"
                    data-action-cost="{{ $songCost }}"
                    data-spendable-balance="{{ $songSpendable }}"
                    data-credit-eligible="{{ $songSpendable >= $songCost ? 'true' : 'false' }}"
                    data-insufficient-description="{{ \App\Services\ArabicCount::label('ui.create_messages.creating_a_song_requires_cost_credits_you', ['cost' => $songCost, 'balance' => $songSpendable]) }}"
                    onclick="selectCreateModeFromCard(this)">
                <span class="create-mode-card__icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="24" height="24"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                </span>
                <span class="create-mode-card__body">
                    <span class="create-mode-card__intent">{{ __('ui.create.intent_song') }}</span>
                    <span class="create-mode-card__title">{{ __('ui.create.song') }}</span>
                    <span class="create-mode-card__desc">{{ __('ui.create.song_desc') }}</span>
                </span>
                <span class="create-mode-card__side">
                    <span class="create-credit-badge create-credit-badge--orange">{{ \App\Services\ArabicCount::points($songCost, 'ui.create.credits_unit') }}</span>
                    <span class="create-mode-card__arrow">{{ \App\Services\InterfaceFormat::navigationArrow(true) }}</span>
                </span>
            </button>

            <button type="button"
                    class="create-mode-card create-mode-card--bed"
                    data-mode="bed"
                    data-mode-label="{{ __('ui.create.bed') }}"
                    data-mode-intent="{{ __('ui.create.intent_bed') }}"
                    data-mode-credit="{{ \App\Services\ArabicCount::points($bedCost, 'ui.create.credits_unit') }}"
                    data-action-cost="{{ $bedCost }}"
                    data-spendable-balance="{{ $songSpendable }}"
                    data-credit-eligible="{{ $songSpendable >= $bedCost ? 'true' : 'false' }}"
                    data-insufficient-description="{{ \App\Services\ArabicCount::label('ui.create_messages.creating_background_music_requires_cost_credits_you', ['cost' => $bedCost, 'balance' => $songSpendable]) }}"
                    onclick="selectCreateModeFromCard(this)">
                <span class="create-mode-card__icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="24" height="24"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                </span>
                <span class="create-mode-card__body">
                    <span class="create-mode-card__intent">{{ __('ui.create.intent_bed') }}</span>
                    <span class="create-mode-card__title">{{ __('ui.create.bed') }}</span>
                    <span class="create-mode-card__desc">{{ __('ui.create.bed_desc') }}</span>
                </span>
                <span class="create-mode-card__side">
                    <span class="create-credit-badge create-credit-badge--amber">{{ \App\Services\ArabicCount::points($bedCost, 'ui.create.credits_unit') }}</span>
                    <span class="create-mode-card__arrow">{{ \App\Services\InterfaceFormat::navigationArrow(true) }}</span>
                </span>
            </button>

            <button type="button"
                    class="create-mode-card create-mode-card--upload create-mode-card--soon"
                    data-mode="upload"
                    aria-disabled="true"
                    disabled>
                <span class="create-mode-card__icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="24" height="24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                </span>
                <span class="create-mode-card__body">
                    <span class="create-mode-card__intent">{{ __('ui.create.intent_upload') }}</span>
                    <span class="create-mode-card__title">{{ __('ui.create.upload') }}</span>
                    <span class="create-mode-card__desc">{{ __('ui.create.upload_desc') }}</span>
                </span>
                <span class="create-mode-card__side">
                    <span class="create-credit-badge create-credit-badge--soon">{{ __('ui.create.upload_soon') }}</span>
                </span>
            </button>
        </div>
    </section>

    {{-- STEP 2: Fill details --}}
    <section class="create-step-panel" id="create-step-2" style="display:none;">
        <div class="create-form-summary">
            <button type="button" class="create-back-link" onclick="backToCreateModes()">{{ \App\Services\InterfaceFormat::navigationArrow(false) }} {{ __('ui.create.back') }}</button>
            <div class="create-form-summary__text">
                <strong id="create-summary-title">{{ __('ui.create.song') }}</strong>
                <span id="create-summary-intent">{{ __('ui.create.intent_song') }}</span>
            </div>
            <span class="create-credit-badge create-credit-badge--orange" id="create-summary-credit">{{ \App\Services\ArabicCount::points($songCost, 'ui.create.credits_unit') }}</span>
        </div>

        {{-- CREATE SONG FORM --}}
        <div class="create-form-card create-form-card--active" id="song-form" data-create-form="song">
            <form id="create-song-form" method="POST" action="{{ route('create.song') }}" class="create-form"
                  data-action-type="song"
                  data-action-cost="{{ $songCost }}"
                  data-song-cost="{{ $songCost }}"
                  data-spendable-balance="{{ $songSpendable }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                <div class="sh-field sh-field--row">
                    <div>
                        <label class="sh-label" for="song-language">{{ __('ui.create.language_label') }}</label>
                        <div class="sh-select-wrap">
                            @php
                                $userDefaultLang = app()->isLocale('fa-ir') ? $defaultSongLanguage : (auth()->user()->locale ?? 'en');
                                if ($userDefaultLang === 'fa') { $userDefaultLang = 'fa_af'; }
                                if (!in_array($userDefaultLang, ['ps','fa_af','fa_ir','ur','ar','hi','en'], true)) { $userDefaultLang = 'en'; }
                                $songLang = old('language', $prefilledSongLanguage ?? auth()->user()->song_language ?? $userDefaultLang);
                            @endphp
                            <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="song-language" name="language" class="sh-select"
                                    onchange="detectDir('song-lyrics', this.value); updateStyles(this.value)">
                                @foreach(app(\App\Services\LanguageService::class)->generationLanguages() as $code => $language)
                                    <option value="{{ $code }}" @selected(($songLang === 'fa' ? 'fa_af' : $songLang) === $code)>{{ $language['native'] }}@if($language['native'] !== $language['english']) — {{ $language['english'] }}@endif</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="sh-label" for="song-style">{{ __('ui.create.music_style_label') }}</label>
                        <div class="sh-select-wrap">
                            <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="song-style" name="style" class="sh-select"></select>
                        </div>
                    </div>
                </div>

                <div id="song-duration-info" class="sh-field" @if($songLang !== 'ps') style="display:none;" @endif data-duration-seconds="30" role="status">
                    <strong>{{ __('ui.create.pashto_duration_label') }}</strong>
                    <p class="sh-field-hint">{{ __('ui.create.pashto_duration_hint') }}</p>
                </div>

                <div class="sh-field">
                    <label class="sh-label" for="song-lyrics">{{ __('ui.create.lyrics_label') }}</label>
                    <textarea id="song-lyrics" name="lyrics" class="sh-textarea sh-textarea--ltr create-lyrics-textarea" maxlength="{{ $lyricsMax }}"
                              rows="8" placeholder="{{ __('ui.create.lyrics_ph') }}">{{ old('lyrics') }}</textarea>
                    @error('lyrics') <span class="sh-field-error">{{ $message }}</span> @enderror
                    <div class="create-lyrics-meta">
                        <span class="create-lyrics-rtl" id="song-rtl-hint" style="display:none;">✓ {{ __('ui.create.rtl_detected') }}</span>
                        <span class="create-lyrics-count"><span id="song-lyrics-count">0</span> / {{ $lyricsMax }}</span>
                    </div>
                </div>


                <div class="create-form-divider"></div>

                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.voice_label') }}</label>
                    @if(app(\App\Services\AdminSettingsService::class)->newVoicesEnabled(auth()->user()))
                        @include('pages.create.partials.voice-choices')
                    @else
                    <div class="sh-radio-group sh-radio-group--pills">
                        <label class="sh-radio">
                            <input type="radio" name="voice" value="no_preference" @checked(old('voice', 'no_preference') === 'no_preference')>
                            <span>{{ __('ui.create.voice_none') }}</span>
                        </label>
                        <label class="sh-radio">
                            <input type="radio" name="voice" value="male" @checked(old('voice') === 'male')>
                            <span>{{ __('ui.create.voice_male') }}</span>
                        </label>
                        <label class="sh-radio">
                            <input type="radio" name="voice" value="female" @checked(old('voice') === 'female')>
                            <span>{{ __('ui.create.voice_female') }}</span>
                        </label>
                    </div>
                    @endif
                </div>

                <div class="sh-field">
                    <label class="sh-label" for="song-title">{{ __('ui.create.title_label') }} <span class="sh-label-opt">{{ __('ui.create.title_opt') }}</span></label>
                    <input id="song-title" name="title" type="text" class="sh-input"
                           placeholder="{{ __('ui.create.title_ph') }}"
                           value="{{ old('title') }}">
                </div>

                <div class="sh-field">
                    <label class="sh-label" for="song-direction">{{ __('ui.create.creative_dir_label') }} <span class="sh-label-opt">{{ __('ui.create.creative_dir_opt') }}</span></label>
                    <input id="song-direction" name="creative_direction" type="text" class="sh-input"
                           placeholder="{{ ($soundExamples[$songLang] ?? $soundExamples['en'])[0] }}"
                           aria-describedby="song-direction-example" value="{{ old('creative_direction') }}">
                    <small id="song-direction-example" class="sh-text-muted">{{ ($soundExamples[$songLang] ?? $soundExamples['en'])[1] }}</small>
                </div>

                <div class="create-form-divider"></div>





                <p class="sh-text-muted create-credit-balance">{{ __('ui.create_text_labels.your_balance') }} <strong>{{ \App\Services\ArabicCount::points($songSpendable, 'ui.home.credits_word') }}</strong> <a data-credit-route href="{{ route('credits', ['from'=>'create']) }}" data-invite="create">{{ __('conversion.buy') }}</a></p>
                @include('components.song-choice')
                    <x-legal-acceptance />
                <button type="submit" class="sh-btn sh-btn--primary sh-btn--full create-submit-btn">
                    {{ __('ui.create.create_song_btn') }} <span class="sh-btn-badge">{{ \App\Services\ArabicCount::points($songCost, 'ui.create.credits_unit') }}</span>
                </button>
                <x-legal-creation-note />
            </form>

        </div>

        {{-- BACKGROUND MUSIC FORM --}}
        <div class="create-form-card" id="bed-form" data-create-form="bed" style="display:none;">
            <form method="POST" action="{{ route('create.bed') }}" class="create-form"
                  data-action-type="bed"
                  data-action-cost="{{ $bedCost }}"
                  data-spendable-balance="{{ $songSpendable }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.purpose_label') }}</label>
                    <div class="sh-radio-group sh-radio-group--pills">
                        @foreach (['video background' => 'purpose_video', 'podcast intro' => 'purpose_podcast', 'narration bed' => 'purpose_narration', 'emotional scene' => 'purpose_emotional', 'social media reel' => 'purpose_reel'] as $val => $lbl)
                            <label class="sh-radio">
                                <input type="radio" name="purpose" value="{{ $val }}" @checked(old('purpose', 'video background') === $val)>
                                <span>{{ __('ui.create.' . $lbl) }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.mood_label') }}</label>
                    <div class="sh-radio-group sh-radio-group--pills">
                        @foreach (['calm' => 'mood_calm', 'hopeful' => 'mood_hopeful', 'cinematic' => 'mood_cinematic', 'sad' => 'mood_sad', 'motivational' => 'mood_motivational', 'dramatic' => 'mood_dramatic'] as $val => $lbl)
                            <label class="sh-radio">
                                <input type="radio" name="mood" value="{{ $val }}" @checked(old('mood', 'calm') === $val)>
                                <span>{{ __('ui.create.' . $lbl) }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="sh-field">
                    <label class="sh-label" for="bed-language">{{ __('ui.create.cultural_label') }}</label>
                    <div class="sh-select-wrap">
                        <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="bed-language" name="language" class="sh-select">
                            <option value="ps">{{ __('ui.progress.languages.ps') }}</option>
                            <option value="fa_af">{{ __('ui.progress.languages.fa_af') }}</option>
                            <option value="fa_ir">{{ __('ui.progress.languages.fa_ir') }}</option>
                            <option value="ur">{{ __('ui.progress.languages.ur') }}</option>
                            <option value="ar">{{ __('ui.progress.languages.ar') }}</option>
                            <option value="hi">{{ __('ui.progress.languages.hi') }}</option>
                            <option value="en" selected>{{ __('ui.create_text_labels.english_international') }}</option>
                        </select>
                    </div>
                </div>

                <div class="sh-field">
                    <label class="sh-label" for="bed-desc">{{ __('ui.create.creative_dir_label') }} <span class="sh-label-opt">{{ __('ui.create.creative_dir_opt') }}</span></label>
                    <textarea id="bed-desc" name="description" class="sh-textarea" rows="4"
                              placeholder="{{ __('ui.create.bed_dir_ph') }}">{{ old('description') }}</textarea>
                </div>

                <div class="sh-field">
                    <label class="sh-label" for="bed-title">{{ __('ui.create.music_name_label') }} <span class="sh-label-opt">{{ __('ui.create.title_opt') }}</span></label>
                    <input id="bed-title" name="title" type="text" class="sh-input"
                           placeholder="{{ __('ui.create.music_name_ph') }}"
                           value="{{ old('title') }}">
                </div>

                <div class="create-form-divider"></div>



                <x-legal-acceptance :action="__('ui.create.generate_music_btn')" />
                <button type="submit" class="sh-btn sh-btn--primary sh-btn--full create-submit-btn">
                    {{ __('ui.create.generate_music_btn') }} <span class="sh-btn-badge">{{ \App\Services\ArabicCount::points($bedCost, 'ui.create.credits_unit') }}</span>
                </button>
                <x-legal-creation-note />
            </form>
        </div>

        {{-- UPLOAD AUDIO FORM --}}
        <div class="create-form-card" id="upload-form" data-create-form="upload" style="display:none;">
            <form method="POST" action="{{ route('create.upload') }}" enctype="multipart/form-data" class="create-form">
                @csrf

                <div class="sh-field">
                    <label class="sh-label" for="upload-file">{{ __('ui.create.audio_file_label') }}</label>
                    <div class="create-upload-accepts">{{ __('ui.create.upload_accepts') }}</div>
                    <label class="sh-upload-zone create-upload-zone" id="upload-zone" for="upload-file">
                        <input id="upload-file" name="audio" type="file" accept=".mp3,.wav,audio/mpeg,audio/wav">
                        <span class="create-upload-empty" id="upload-empty">
                            <span class="sh-upload-zone__icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="28" height="28"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            </span>
                            <span class="sh-upload-zone__label">{{ __('ui.create.upload_drop') }}</span>
                            <span class="sh-upload-zone__hint"><u>{{ __('ui.create.upload_browse') }}</u></span>
                        </span>
                        <span class="create-upload-selected" id="upload-selected" style="display:none;">
                            <span class="create-upload-selected__check">✓</span>
                            <span class="create-upload-selected__name" id="upload-filename">{{ __('ui.create.no_file_chosen') }}</span>
                            <span class="create-upload-selected__meta" id="upload-filemeta">{{ __('ui.create.upload_change') }}</span>
                        </span>
                    </label>
                    @error('audio') <span class="sh-field-error">{{ $message }}</span> @enderror
                </div>

                <div class="sh-field">
                    <label class="sh-label" for="upload-title">{{ __('ui.create.clip_title_label') }} <span class="sh-label-opt">{{ __('ui.create.title_opt') }}</span></label>
                    <input id="upload-title" name="title" type="text" class="sh-input"
                           placeholder="{{ __('ui.create.clip_title_ph') }}"
                           value="{{ old('title') }}">
                </div>

                <div class="create-form-divider"></div>



                <button type="submit" class="sh-btn sh-btn--primary sh-btn--full create-submit-btn">
                    {{ __('ui.create.upload_audio_btn') }}
                </button>
            </form>
        </div>
    </section>

    <div id="create-credit-dialog-backdrop" class="studio-dialog-backdrop" hidden>
        <section id="create-credit-dialog" class="studio-dialog" role="dialog" aria-modal="true" aria-labelledby="create-credit-dialog-title" aria-describedby="create-credit-dialog-description" tabindex="-1">
            <h2 id="create-credit-dialog-title" class="studio-dialog__title">{{ __('ui.create_v2.insufficient_title') }}</h2>
            <p id="create-credit-dialog-description" class="studio-dialog__text"></p>
            <p class="studio-dialog__text">{{ __('ui.studio_text_labels.add_credits_to_continue_creating_music') }}</p>

            <dl class="studio-dialog__credit-summary">
                <div><dt>{{ __('ui.studio_text_labels.cost') }}</dt><dd id="create-credit-dialog-cost"></dd></div>
                <div><dt>{{ __('ui.credits.balance') }}</dt><dd>{{ \App\Services\ArabicCount::points($songSpendable, 'ui.home.credits_word') }}</dd></div>
            </dl>

            @include('pages.create.partials.credit-offer')
            <div class="studio-dialog__actions">
                <button type="button" class="sh-btn sh-btn--ghost" onclick="closeCreateCreditDialog()">{{ __('ui.common.cancel') }}</button>
            </div>
        </section>
    </div>

</div>
@endif

@unless($createV2 ?? false)
<script>
var styles = {
    ps: @js(app(\App\Services\PromptService::class)->pashtoOptions(forCreate: true)),
    fa_af: {"dari_ghazal":@js(__('ui.music_style_labels.dari_ghazal')),"fast_ghazal":@js(__('ui.music_style_labels.ps_fast_ghazal')),"afghan_folk":@js(__('ui.music_style_labels.afghan_folk')),"afghan_classical":@js(__('ui.music_style_labels.afghan_classical')),"rubab_tabla":@js(__('ui.music_style_labels.rubab_and_tabla')),"romantic":@js(__('ui.music_style_labels.romantic')),"sad":@js(__('ui.music_style_labels.sad_and_reflective')),"modern_pop":@js(__('ui.music_style_labels.modern_afghan_pop'))},
    fa_ir: @js(\App\Services\StyleGuide::options('fa_ir')),
    fa: {"dari_ghazal":@js(__('ui.music_style_labels.dari_ghazal')),"fast_ghazal":@js(__('ui.music_style_labels.ps_fast_ghazal')),"afghan_folk":@js(__('ui.music_style_labels.afghan_folk')),"afghan_classical":@js(__('ui.music_style_labels.afghan_classical')),"rubab_tabla":@js(__('ui.music_style_labels.rubab_and_tabla')),"romantic":@js(__('ui.music_style_labels.romantic')),"sad":@js(__('ui.music_style_labels.sad_and_reflective')),"modern_pop":@js(__('ui.music_style_labels.modern_afghan_pop'))},
    ur: {"ghazal":@js(__('ui.music_style_labels.ghazal')),"fast_ghazal":@js(__('ui.music_style_labels.ps_fast_ghazal')),"qawwali":@js(__('ui.music_style_labels.qawwali')),"classical":@js(__('ui.music_style_labels.classical')),"romantic":@js(__('ui.music_style_labels.romantic')),"sad":@js(__('ui.covers.moods.sad')),"pop":@js(__('ui.music_style_labels.modern_pop'))},
    pt: @js(\App\Services\StyleGuide::options('pt')),
    es: @js(\App\Services\StyleGuide::options('es')),
    ar: @js(\App\Services\StyleGuide::options('ar')),
    hi: @js(\App\Services\StyleGuide::options('hi')),
    en: {"pop":@js(__('ui.music_style_labels.pop')),"folk":@js(__('ui.music_style_labels.folk')),"rnb":@js(__('ui.music_style_labels.r_b_soul')),"cinematic":@js(__('ui.create.mood_cinematic')),"acoustic":@js(__('ui.music_style_labels.acoustic')),"sad":@js(__('ui.music_style_labels.sad_and_emotional'))}
};

@if(isset($prefilledStyle))
styles[@js($prefilledSongLanguage)] = @js(\App\Services\StyleGuide::options($prefilledSongLanguage));
@endif
const soundExamples = @js($soundExamples);
function updateStyles(lang) {
    const [placeholder, example] = soundExamples[lang] || soundExamples.en;
    document.getElementById('song-direction').placeholder = placeholder;
    document.getElementById('song-direction-example').textContent = example;
    var durationInfo = document.getElementById('song-duration-info');
    if (durationInfo) durationInfo.style.display = lang === 'ps' ? '' : 'none';
    var sel = document.getElementById('song-style');
    if (!sel) return;

    var selectedStyle = sel.getAttribute('data-selected-style') || '';
    sel.innerHTML = '';

    var opts = styles[lang] || styles.en;
    Object.keys(opts).forEach(function(k){
        var o = document.createElement('option');
        o.value = k;
        o.textContent = opts[k];
        if (selectedStyle && selectedStyle === k) {
            o.selected = true;
        }
        sel.appendChild(o);
    });
}

function isRtlLanguage(lang) {
    return ['ps', 'fa', 'fa_af', 'fa_ir', 'ur', 'ar'].includes(lang);
}

function detectDir(id, lang) {
    var el = document.getElementById(id);
    if (!el) return;

    var isRtl = isRtlLanguage(lang);

    el.classList.remove('sh-textarea--ltr', 'sh-textarea--rtl');
    el.classList.add(isRtl ? 'sh-textarea--rtl' : 'sh-textarea--ltr');

    var rtlHint = document.getElementById('song-rtl-hint');
    if (rtlHint && id === 'song-lyrics') {
        rtlHint.style.display = isRtl ? 'inline' : 'none';
    }

    el.setAttribute('dir', isRtl ? 'rtl' : 'ltr');
    el.style.direction = isRtl ? 'rtl' : 'ltr';
    el.style.textAlign = isRtl ? 'right' : 'left';

    if (isRtl) {
        el.style.fontFamily = 'var(--sh-font-rtl), var(--sh-font-en), sans-serif';
    } else {
        el.style.fontFamily = 'var(--sh-font-en), sans-serif';
    }
}

function setCreateStep(step) {
    var stepper = document.getElementById('create-stepper');
    if (!stepper) return;

    stepper.classList.remove('create-stepper--step-1', 'create-stepper--step-2', 'create-stepper--step-3');
    stepper.classList.add('create-stepper--step-' + step);

    document.querySelectorAll('.create-step').forEach(function(item) {
        var itemStep = parseInt(item.getAttribute('data-step'), 10);
        var circle = item.querySelector('.create-step__circle');

        item.classList.remove('create-step--active', 'create-step--complete');

        if (itemStep < step) {
            item.classList.add('create-step--complete');
            if (circle) circle.textContent = '✓';
        } else {
            if (circle) circle.textContent = String(itemStep);
            if (itemStep === step) {
                item.classList.add('create-step--active');
            }
        }
    });
}

function selectCreateModeFromCard(card) {
    var cost = Number(card.getAttribute('data-action-cost') || 0);
    if (card.getAttribute('data-credit-eligible') !== 'true') {
        window.openCreateCreditDialog(
            card.getAttribute('data-insufficient-description') || '',
            cost
        );
        return;
    }

    selectCreateMode(
        card.getAttribute('data-mode'),
        card.getAttribute('data-mode-label'),
        card.getAttribute('data-mode-intent'),
        card.getAttribute('data-mode-credit')
    );
}

function selectCreateMode(mode, label, intent, credit) {
    var step1 = document.getElementById('create-step-1');
    var step2 = document.getElementById('create-step-2');

    if (step1) {
        step1.classList.remove('create-step-panel--active');
        step1.style.display = 'none';
    }

    if (step2) {
        step2.classList.add('create-step-panel--active');
        step2.style.display = 'block';
    }

    document.querySelectorAll('[data-create-form]').forEach(function(formCard) {
        var isSelected = formCard.getAttribute('data-create-form') === mode;
        formCard.style.display = isSelected ? 'block' : 'none';
        formCard.classList.toggle('create-form-card--active', isSelected);
    });

    document.getElementById('create-summary-title').textContent = label || '';
    document.getElementById('create-summary-intent').textContent = intent || '';
    document.getElementById('create-summary-credit').textContent = credit || '';

    var creditBadge = document.getElementById('create-summary-credit');
    if (creditBadge) {
        creditBadge.classList.remove('create-credit-badge--orange', 'create-credit-badge--amber', 'create-credit-badge--green');
        creditBadge.classList.add(mode === 'bed' ? 'create-credit-badge--amber' : (mode === 'upload' ? 'create-credit-badge--green' : 'create-credit-badge--orange'));
    }

    setCreateStep(2);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function backToCreateModes() {
    var step1 = document.getElementById('create-step-1');
    var step2 = document.getElementById('create-step-2');

    if (step2) {
        step2.classList.remove('create-step-panel--active');
        step2.style.display = 'none';
    }

    if (step1) {
        step1.classList.add('create-step-panel--active');
        step1.style.display = 'block';
    }

    setCreateStep(1);
}

function formatFileSize(bytes) {
    if (!bytes) return '';
    var mb = bytes / (1024 * 1024);
    if (mb >= 1) return mb.toFixed(1) + ' MB';
    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
}

(function() {
    var selectedStyle = @json(old('style', $prefilledStyle ?? null));
    var selectedLang = document.getElementById('song-language') ? document.getElementById('song-language').value : 'en';
    var songStyle = document.getElementById('song-style');
    if (songStyle && selectedStyle) {
        songStyle.setAttribute('data-selected-style', selectedStyle);
    }

    updateStyles(selectedLang || 'en');
    detectDir('song-lyrics', selectedLang || 'en');

    var lyricsEl = document.getElementById('song-lyrics');
    var lyricsCount = document.getElementById('song-lyrics-count');
    if (lyricsEl && lyricsCount) {
        var updateCount = function() { lyricsCount.textContent = lyricsEl.value.length; };
        lyricsEl.addEventListener('input', updateCount);
        updateCount();
    }

    var languageSelect = document.getElementById('song-language');
    if (languageSelect) {
        languageSelect.addEventListener('change', function() {
            updateStyles(this.value);
            detectDir('song-lyrics', this.value);
        });
    }

    if (location.hash === '#resume-create') {
        history.replaceState(null, '', location.pathname);
        try {
            const key = @js('shrang.returnToCreate.'.auth()->id().'.legacy');
            const saved = JSON.parse(sessionStorage.getItem(key));
            sessionStorage.removeItem(key);
            if (saved && ['song', 'bed'].includes(saved.mode)) {
                const form = document.querySelector('.create-form[data-action-type="' + saved.mode + '"]');
                const card = document.querySelector('.create-mode-card[data-mode="' + saved.mode + '"]');
                for (const [name, value] of Object.entries(saved.fields)) {
                    const input = form.elements.namedItem(name);
                    if (!input || input.type === 'hidden') continue;
                    input.value = value;
                    if (name === 'language') input.dispatchEvent(new Event('change'));
                }
                selectCreateMode(saved.mode, card.dataset.modeLabel, card.dataset.modeIntent, card.dataset.modeCredit);
                updateCount();
            }
        } catch { /* An expired draft leaves the normal Create form available. */ }
    }

    const createPointForms = @js(\App\Services\ArabicCount::browserForms('points'));
    function formatCreatePoints(cost, fallback) {
        if (!createPointForms) return fallback;
        const count = Number(cost);
        const index = count <= 2 ? count : count <= 10 ? 3 : count < 100 ? 4 : 5;
        return createPointForms[index].replace(':count', new Intl.NumberFormat('en-US').format(count));
    }
    var createCreditDialogReturnFocus = null;
    window.openCreateCreditDialog = function(description, cost) {
        var backdrop = document.getElementById('create-credit-dialog-backdrop');
        var dialog = document.getElementById('create-credit-dialog');
        if (!backdrop || !dialog) return;
        var descriptionElement = document.getElementById('create-credit-dialog-description');
        var costElement = document.getElementById('create-credit-dialog-cost');
        const missing = Number(cost) - @js($songSpendable);
        backdrop.querySelector('[data-credit-offer]')?.dispatchEvent(new CustomEvent('shortage', {detail:missing}));
        if (missing > 0) {
            const count = formatCreatePoints(missing, @js(__('ui.create_v2_text_labels.credit_count')).replace(':count', missing));
            description += ' · ' + @js(__('conversion.short')).replace(':n', count);
            window.shrangConversion?.('credit_shortfall', 'create');
        }
        if (descriptionElement) descriptionElement.textContent = description;
        if (costElement) costElement.textContent = formatCreatePoints(cost, @js(__('ui.create_v2_text_labels.credit_count')).replace(':count', cost));
        createCreditDialogReturnFocus = document.activeElement;
        backdrop.hidden = false;
        document.body.classList.add('studio-dialog-open');
        var firstAction = dialog.querySelector('a.sh-btn--primary, button');
        (firstAction || dialog).focus();
    };
    window.closeCreateCreditDialog = function() {
        var backdrop = document.getElementById('create-credit-dialog-backdrop');
        if (!backdrop) return;
        backdrop.hidden = true;
        document.body.classList.remove('studio-dialog-open');
        if (createCreditDialogReturnFocus) createCreditDialogReturnFocus.focus();
    };

    document.querySelectorAll('.create-form[data-action-cost]').forEach(function(form) {
        form.addEventListener('submit', function(event) {
            var cost = Number(form.dataset.actionCost || 0);
            var spendable = Number(form.dataset.spendableBalance || 0);
            if (spendable < cost) {
                event.preventDefault();
                var description = form.dataset.actionType === 'bed'
                    ? @js(__('ui.create_messages.creating_background_music_requires_cost_credits_you')).replace(':cost', cost).replace(':balance', spendable)
                    : @js(__('ui.create_messages.creating_a_song_requires_cost_credits_you')).replace(':cost', cost).replace(':balance', spendable);
                window.openCreateCreditDialog(description, cost);
            }
        });
    });

    var creditDialogBackdrop = document.getElementById('create-credit-dialog-backdrop');
    if (creditDialogBackdrop) {
        creditDialogBackdrop.addEventListener('click', function(event) {
            if (event.target === this) window.closeCreateCreditDialog();
        });
        document.addEventListener('keydown', function(event) {
            if (creditDialogBackdrop.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                window.closeCreateCreditDialog();
                return;
            }
            if (event.key !== 'Tab') return;
            var controls = Array.from(creditDialogBackdrop.querySelectorAll('button:not([disabled]), a[href]')).filter(el => el.getClientRects().length);
            if (!controls.length) return;
            var first = controls[0];
            var last = controls[controls.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
    }

    document.querySelectorAll('.create-form').forEach(function(form) {
        form.addEventListener('submit', function() {
            var actionCost = Number(form.dataset.actionCost || 0);
            if (actionCost > 0 && Number(form.dataset.spendableBalance || 0) < actionCost) return;
            setCreateStep(3);
            form.classList.add('create-form--submitting');
        });
    });

    var input = document.getElementById('upload-file');
    var zone = document.getElementById('upload-zone');
    var empty = document.getElementById('upload-empty');
    var selected = document.getElementById('upload-selected');
    var filename = document.getElementById('upload-filename');
    var filemeta = document.getElementById('upload-filemeta');

    function showSelectedFile(file) {
        if (!file) return;

        if (zone) zone.classList.add('sh-upload-zone--has-file');
        if (empty) empty.style.display = 'none';
        if (selected) selected.style.display = 'flex';
        if (filename) filename.textContent = file.name;
        if (filemeta) filemeta.textContent = @js(__('ui.media_display.upload_size_and_change', ['change' => __('ui.create.upload_change')])).replace(':size', formatFileSize(file.size));
    }

    if (input) {
        input.addEventListener('change', function() {
            if (input.files && input.files.length > 0) {
                showSelectedFile(input.files[0]);
            }
        });
    }

    if (zone) {
        zone.addEventListener('dragover', function(event) {
            event.preventDefault();
            zone.classList.add('create-upload-zone--dragover');
        });

        zone.addEventListener('dragleave', function() {
            zone.classList.remove('create-upload-zone--dragover');
        });

        zone.addEventListener('drop', function(event) {
            event.preventDefault();
            zone.classList.remove('create-upload-zone--dragover');

            if (!input || !event.dataTransfer || !event.dataTransfer.files.length) return;

            input.files = event.dataTransfer.files;
            showSelectedFile(event.dataTransfer.files[0]);
        });
    }

    @if($errors->has('mood') || $errors->has('purpose') || $errors->has('description'))
        selectCreateMode('bed', @json(__('ui.create.bed')), @json(__('ui.create.intent_bed')), @json(\App\Services\ArabicCount::points($bedCost, 'ui.create.credits_unit')));
    @elseif($errors->any())
        selectCreateMode('song', @json(__('ui.create.song')), @json(__('ui.create.intent_song')), @json(\App\Services\ArabicCount::points($songCost, 'ui.create.credits_unit')));
    @endif
})();
</script>

@endunless
<script>
document.addEventListener('DOMContentLoaded', function () {
    const prices = @json($legacySongCosts);
    const language = document.getElementById('song-language');
    const form = document.querySelector('form[action="{{ route('create.song') }}"]');
    const card = document.querySelector('[data-mode="song"]');
    if (!language || !form || !card) return;
    function syncPrice() {
        const cost = prices[language.value], balance = Number(form.dataset.spendableBalance);
        const pointForms = @js(\App\Services\ArabicCount::browserForms('points'));
        const pointLabel = amount => pointForms
            ? pointForms[amount <= 2 ? amount : amount <= 10 ? 3 : amount < 100 ? 4 : 5].replace(':count', new Intl.NumberFormat('en-US').format(amount))
            : String(amount);
        const label = pointForms ? pointLabel(cost) : cost + @json(\App\Services\InterfaceFormat::countSeparator()) + @json(__('ui.create.credits_unit'));
        form.dataset.actionCost = cost; form.dataset.songCost = cost;
        card.dataset.actionCost = cost; card.dataset.modeCredit = label;
        card.dataset.creditEligible = String(balance >= cost);
        card.dataset.insufficientDescription = @js(__('ui.create_messages.creating_a_song_requires_cost_credits_you')).replace(':cost', pointLabel(cost)).replace(':balance', pointLabel(balance));
        card.querySelector('.create-credit-badge').textContent = label;
        form.querySelectorAll('.sh-btn-badge').forEach(node => { node.textContent = label; });
        const summary = document.getElementById('create-summary-credit');
        if (summary && !document.querySelector('[data-mode="bed"].is-selected')) summary.textContent = label;
    }
    language.addEventListener('change', syncPrice); syncPrice();
});
</script>
@endsection
