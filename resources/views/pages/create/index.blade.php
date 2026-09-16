@extends('layouts.app')
@section('title', 'Create New — Shrang')

@section('content')
<div class="sh-page-wrap create-flow-page">

    <div class="create-page__header">
        <h1 class="sh-heading">{{ __('ui.create.heading') }}</h1>
        <p class="sh-text-muted">{{ __('ui.create.page_sub') }}</p>
    </div>

    @if(session('success'))
        <div class="sh-notice sh-notice--success">{{ session('success') }}</div>
    @endif
    @if($errors->has('credits'))
        <div class="sh-notice sh-notice--danger">{{ $errors->first('credits') }}</div>
    @endif
    @if($errors->has('legal'))
        <div class="sh-notice sh-notice--danger">{{ __('ui.create.legal_error') }}</div>
    @endif

    {{-- Step progress --}}
    <div class="create-stepper create-stepper--step-1" id="create-stepper" aria-label="Create progress">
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
                    data-mode-credit="{{ $songCost }} {{ __('ui.create.credits_unit') }}"
                    data-action-cost="{{ $songCost }}"
                    data-spendable-balance="{{ $songSpendable }}"
                    data-credit-eligible="{{ $songSpendable >= $songCost ? 'true' : 'false' }}"
                    data-insufficient-description="Creating a song requires {{ $songCost }} credits. You currently have {{ $songSpendable }} credits."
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
                    <span class="create-credit-badge create-credit-badge--orange">{{ $songCost }} {{ __('ui.create.credits_unit') }}</span>
                    <span class="create-mode-card__arrow">→</span>
                </span>
            </button>

            <button type="button"
                    class="create-mode-card create-mode-card--bed"
                    data-mode="bed"
                    data-mode-label="{{ __('ui.create.bed') }}"
                    data-mode-intent="{{ __('ui.create.intent_bed') }}"
                    data-mode-credit="{{ $bedCost }} {{ __('ui.create.credits_unit') }}"
                    data-action-cost="{{ $bedCost }}"
                    data-spendable-balance="{{ $songSpendable }}"
                    data-credit-eligible="{{ $songSpendable >= $bedCost ? 'true' : 'false' }}"
                    data-insufficient-description="Creating background music requires {{ $bedCost }} credits. You currently have {{ $songSpendable }} credits."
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
                    <span class="create-credit-badge create-credit-badge--amber">{{ $bedCost }} {{ __('ui.create.credits_unit') }}</span>
                    <span class="create-mode-card__arrow">→</span>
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
            <button type="button" class="create-back-link" onclick="backToCreateModes()">← {{ __('ui.create.back') }}</button>
            <div class="create-form-summary__text">
                <strong id="create-summary-title">{{ __('ui.create.song') }}</strong>
                <span id="create-summary-intent">{{ __('ui.create.intent_song') }}</span>
            </div>
            <span class="create-credit-badge create-credit-badge--orange" id="create-summary-credit">{{ $songCost }} {{ __('ui.create.credits_unit') }}</span>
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
                                $userDefaultLang = auth()->user()->locale ?? 'en';
                                if ($userDefaultLang === 'fa') { $userDefaultLang = 'fa_af'; }
                                if (!in_array($userDefaultLang, ['ps','fa_af','fa_ir','ur','ar','hi','en'], true)) { $userDefaultLang = 'en'; }
                                $songLang = old('language', $userDefaultLang);
                            @endphp
                            <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="song-language" name="language" class="sh-select"
                                    onchange="detectDir('song-lyrics', this.value); updateStyles(this.value)">
                                <option value="ps" @selected($songLang === 'ps')>پښتو — Pashto</option>
                                <option value="fa_af" @selected(in_array($songLang, ['fa', 'fa_af'], true))>دری — Dari</option>
                                <option value="fa_ir" @selected($songLang === 'fa_ir')>فارسی — Farsi</option>
                                <option value="ur" @selected($songLang === 'ur')>اردو — Urdu</option>
                                <option value="ar" @selected($songLang === 'ar')>العربية — Arabic</option>
                                <option value="hi" @selected($songLang === 'hi')>हिन्दी — Hindi</option>
                                <option value="en" @selected($songLang === 'en')>English</option>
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

                <div class="sh-field" id="pashto-singing-options">
                    <label class="sh-label" for="pronunciation-mode">Pashto Singing Version</label>
                    <select data-shrang-select hidden tabindex="-1" aria-hidden="true" id="pronunciation-mode" name="pronunciation_mode" class="sh-select">
                        <option value="original">Use original lyrics</option>
                        <option value="automatic">Build from approved pronunciation rules</option>
                        <option value="manual">Use my edited Singing Version</option>
                    </select>
                    <p class="sh-text-muted">Your original lyrics remain canonical. A Singing Version is derived and used only for this generation.</p>
                    <textarea id="singing-version" name="singing_version" class="sh-textarea sh-textarea--rtl" dir="rtl" rows="5" maxlength="{{ $lyricsMax }}" placeholder="Optional manual Singing Version"></textarea>
                    <button type="button" class="sh-btn sh-btn--ghost" id="build-singing-version">Build/reset from original</button>
                </div>

                <div class="create-form-divider"></div>

                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.voice_label') }}</label>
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
                           placeholder="{{ __('ui.create.creative_dir_ph') }}"
                           value="{{ old('creative_direction') }}">
                </div>

                <div class="create-form-divider"></div>

                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.visibility_label') }}</label>
                    <div class="sh-radio-group sh-radio-group--pills create-visibility-group">
                        <label class="sh-radio">
                            <input type="radio" name="visibility" value="private" @checked(old('visibility', 'private') === 'private')>
                            <span>{{ __('ui.create.private') }}</span>
                        </label>
                        <label class="sh-radio">
                            <input type="radio" name="visibility" value="public" @checked(old('visibility') === 'public')>
                            <span>{{ __('ui.create.public') }}</span>
                        </label>
                    </div>
                    <p class="sh-field-hint create-public-hint" style="display:none;">{{ __('ui.create.visibility_hint') }}</p>
                </div>

                <div class="sh-field">
                    <label class="sh-checkbox">
                        <input type="checkbox" name="legal" value="1" required @checked(old('legal'))>
                        <span>{{ __('ui.create.legal_text') }}</span>
                    </label>
                    @error('legal') <span class="sh-field-error">{{ $message }}</span> @enderror
                </div>

                <p class="sh-text-muted create-credit-balance">Your balance: <strong>{{ $songSpendable }} credits</strong></p>
                <button type="submit" class="sh-btn sh-btn--primary sh-btn--full create-submit-btn">
                    {{ __('ui.create.create_song_btn') }} <span class="sh-btn-badge">{{ $songCost }} {{ __('ui.create.credits_unit') }}</span>
                </button>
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
                            <option value="ps">Pashto</option>
                            <option value="fa_af">Dari</option>
                            <option value="fa_ir">Farsi</option>
                            <option value="ur">Urdu</option>
                            <option value="ar">Arabic</option>
                            <option value="hi">Hindi</option>
                            <option value="en" selected>English / International</option>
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

                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.visibility_label') }}</label>
                    <div class="sh-radio-group sh-radio-group--pills create-visibility-group">
                        <label class="sh-radio">
                            <input type="radio" name="visibility" value="private" @checked(old('visibility', 'private') === 'private')>
                            <span>{{ __('ui.create.private') }}</span>
                        </label>
                        <label class="sh-radio">
                            <input type="radio" name="visibility" value="public" @checked(old('visibility') === 'public')>
                            <span>{{ __('ui.create.public') }}</span>
                        </label>
                    </div>
                    <p class="sh-field-hint create-public-hint" style="display:none;">{{ __('ui.create.visibility_hint') }}</p>
                </div>

                <button type="submit" class="sh-btn sh-btn--primary sh-btn--full create-submit-btn">
                    {{ __('ui.create.generate_music_btn') }} <span class="sh-btn-badge">{{ $bedCost }} {{ __('ui.create.credits_unit') }}</span>
                </button>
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

                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.visibility_label') }}</label>
                    <div class="sh-radio-group sh-radio-group--pills create-visibility-group">
                        <label class="sh-radio">
                            <input type="radio" name="visibility" value="private" @checked(old('visibility', 'private') === 'private')>
                            <span>{{ __('ui.create.private') }}</span>
                        </label>
                        <label class="sh-radio">
                            <input type="radio" name="visibility" value="public" @checked(old('visibility') === 'public')>
                            <span>{{ __('ui.create.public') }}</span>
                        </label>
                    </div>
                    <p class="sh-field-hint create-public-hint" style="display:none;">{{ __('ui.create.visibility_hint') }}</p>
                </div>

                <button type="submit" class="sh-btn sh-btn--primary sh-btn--full create-submit-btn">
                    {{ __('ui.create.upload_audio_btn') }}
                </button>
            </form>
        </div>
    </section>

    <div id="create-credit-dialog-backdrop" class="studio-dialog-backdrop" hidden>
        <section id="create-credit-dialog" class="studio-dialog" role="dialog" aria-modal="true" aria-labelledby="create-credit-dialog-title" aria-describedby="create-credit-dialog-description" tabindex="-1">
            <h2 id="create-credit-dialog-title" class="studio-dialog__title">You need more credits</h2>
            <p id="create-credit-dialog-description" class="studio-dialog__text"></p>
            <p class="studio-dialog__text">Add credits to continue creating music.</p>

            <dl class="studio-dialog__credit-summary">
                <div><dt>Cost</dt><dd id="create-credit-dialog-cost"></dd></div>
                <div><dt>Your balance</dt><dd>{{ $songSpendable }} credits</dd></div>
            </dl>

            <div class="studio-dialog__actions">
                <a href="{{ route('credits') }}" class="sh-btn sh-btn--primary">Get More Credits</a>
                <button type="button" class="sh-btn sh-btn--ghost" onclick="closeCreateCreditDialog()">Cancel</button>
            </div>
        </section>
    </div>

</div>

<script>
var styles = {
    ps: {"pashto_folk":"Pashto folk","attan_wedding":"Attan / wedding","rubab_tabla":"Rubab and tabla","slow_ghazal":"Slow Pashto ghazal","sad_migration":"Sad migration song","romantic":"Romantic","patriotic":"Patriotic","modern_emotional":"Modern emotional"},
    fa_af: {"dari_ghazal":"Dari ghazal","afghan_folk":"Afghan folk","afghan_classical":"Afghan classical","rubab_tabla":"Rubab and tabla","romantic":"Romantic","sad":"Sad and reflective","modern_pop":"Modern Afghan pop"},
    fa_ir: {"persian_classical":"Persian classical","persian_ghazal":"Persian ghazal","iranian_pop":"Iranian pop","romantic":"Romantic","sad":"Sad and reflective","cinematic":"Cinematic"},
    fa: {"dari_ghazal":"Dari ghazal","afghan_folk":"Afghan folk","afghan_classical":"Afghan classical","rubab_tabla":"Rubab and tabla","romantic":"Romantic","sad":"Sad and reflective","modern_pop":"Modern Afghan pop"},
    ur: {"ghazal":"Ghazal","qawwali":"Qawwali","classical":"Classical","romantic":"Romantic","sad":"Sad","pop":"Modern pop"},
    ar: {"arabic_classical":"Arabic classical","khaleeji":"Khaleeji","romantic":"Romantic","sad":"Sad","pop":"Modern pop"},
    hi: {"bollywood":"Bollywood","classical":"Hindustani classical","folk":"Indian folk","romantic":"Romantic","sad":"Sad and emotional","devotional":"Devotional"},
    en: {"pop":"Pop","folk":"Folk","rnb":"R&B / Soul","cinematic":"Cinematic","acoustic":"Acoustic","sad":"Sad and emotional"}
};

function updateStyles(lang) {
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

function updateVisibilityHints() {
    document.querySelectorAll('.create-visibility-group').forEach(function(group) {
        var field = group.closest('.sh-field');
        if (!field) return;

        var hint = field.querySelector('.create-public-hint');
        var publicInput = group.querySelector('input[value="public"]');

        if (hint && publicInput) {
            hint.style.display = publicInput.checked ? 'block' : 'none';
        }
    });
}

function formatFileSize(bytes) {
    if (!bytes) return '';
    var mb = bytes / (1024 * 1024);
    if (mb >= 1) return mb.toFixed(1) + ' MB';
    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
}

(function() {
    var selectedStyle = @json(old('style'));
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
        var singingOptions = document.getElementById('pashto-singing-options');
        var syncSingingVisibility = function() {
            if (singingOptions) singingOptions.style.display = languageSelect.value === 'ps' ? '' : 'none';
        };
        languageSelect.addEventListener('change', function() {
            updateStyles(this.value);
            detectDir('song-lyrics', this.value);
            syncSingingVisibility();
        });
        syncSingingVisibility();
    }

    var buildSinging = document.getElementById('build-singing-version');
    if (buildSinging) {
        buildSinging.addEventListener('click', function() {
            var original = document.getElementById('song-lyrics');
            var derived = document.getElementById('singing-version');
            if (!original || !derived || !original.value) return;
            fetch(@json(route('create.pronunciation-preview')), {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json'},
                body: JSON.stringify({lyrics: original.value})
            }).then(function(response) { return response.ok ? response.json() : Promise.reject(); })
              .then(function(data) {
                  derived.value = data.singing_version;
                  document.getElementById('pronunciation-mode').value = 'manual';
                  document.getElementById('pronunciation-mode').dispatchEvent(new Event('change', {bubbles: true}));
              });
        });
    }

    updateVisibilityHints();

    document.querySelectorAll('.create-visibility-group input[type="radio"]').forEach(function(input) {
        input.addEventListener('change', updateVisibilityHints);
    });

    var createCreditDialogReturnFocus = null;
    window.openCreateCreditDialog = function(description, cost) {
        var backdrop = document.getElementById('create-credit-dialog-backdrop');
        var dialog = document.getElementById('create-credit-dialog');
        if (!backdrop || !dialog) return;
        var descriptionElement = document.getElementById('create-credit-dialog-description');
        var costElement = document.getElementById('create-credit-dialog-cost');
        if (descriptionElement) descriptionElement.textContent = description;
        if (costElement) costElement.textContent = cost + ' credits';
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
                    ? 'Creating background music requires ' + cost + ' credits. You currently have ' + spendable + ' credits.'
                    : 'Creating a song requires ' + cost + ' credits. You currently have ' + spendable + ' credits.';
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
            var controls = Array.from(creditDialogBackdrop.querySelectorAll('button:not([disabled]), a[href]'));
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
        if (filemeta) filemeta.textContent = formatFileSize(file.size) + ' · {{ __('ui.create.upload_change') }}';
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
        selectCreateMode('bed', @json(__('ui.create.bed')), @json(__('ui.create.intent_bed')), @json($bedCost . ' ' . __('ui.create.credits_unit')));
    @elseif($errors->any())
        selectCreateMode('song', @json(__('ui.create.song')), @json(__('ui.create.intent_song')), @json($songCost . ' ' . __('ui.create.credits_unit')));
    @endif
})();
</script>
@endsection
