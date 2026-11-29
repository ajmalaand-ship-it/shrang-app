@php
    $v2Styles = [
        'ps' => ['pashto_folk'=>'Pashto folk','attan_wedding'=>'Attan / wedding','rubab_tabla'=>'Rubab and tabla','slow_ghazal'=>'Slow Pashto ghazal','sad_migration'=>'Sad migration song','romantic'=>'Romantic','patriotic'=>'Patriotic','modern_emotional'=>'Modern emotional'],
        'fa_af' => ['dari_ghazal'=>'Dari ghazal','afghan_folk'=>'Afghan folk','afghan_classical'=>'Afghan classical','rubab_tabla'=>'Rubab and tabla','romantic'=>'Romantic','sad'=>'Sad and reflective','modern_pop'=>'Modern Afghan pop'],
        'fa_ir' => ['persian_classical'=>'Persian classical','persian_ghazal'=>'Persian ghazal','iranian_pop'=>'Iranian pop','romantic'=>'Romantic','sad'=>'Sad and reflective','cinematic'=>'Cinematic'],
        'ur' => ['ghazal'=>'Ghazal','qawwali'=>'Qawwali','classical'=>'Classical','romantic'=>'Romantic','sad'=>'Sad','pop'=>'Modern pop'],
        'ar' => ['arabic_classical'=>'Arabic classical','khaleeji'=>'Khaleeji','romantic'=>'Romantic','sad'=>'Sad','pop'=>'Modern pop'],
        'hi' => ['bollywood'=>'Bollywood','classical'=>'Hindustani classical','folk'=>'Indian folk','romantic'=>'Romantic','sad'=>'Sad and emotional','devotional'=>'Devotional'],
        'en' => ['pop'=>'Pop','folk'=>'Folk','rnb'=>'R&B / Soul','cinematic'=>'Cinematic','acoustic'=>'Acoustic','sad'=>'Sad and emotional'],
    ];
    foreach (['de', 'es', 'fr', 'pt', 'ja', 'ko'] as $language) {
        $v2Styles[$language] = app(\App\Services\PromptService::class)->getStylesForLanguage($language);
    }
    $songLengthCosts = $songLengthCosts ?? [30 => 17, 60 => 17, 180 => 34];
    $lengthLanguage = old('language', $defaultSongLanguage);
    $initialLength = (int) old('song_length', old('pashto_mode') ? array_search(old('pashto_mode'), \App\Services\AI\LyriaModeResolver::SONG_LENGTH_MODES, true) : ($lengthLanguage === 'ps' ? 30 : 60));
    if (! isset($songLengthCosts[$initialLength])) $initialLength = $lengthLanguage === 'ps' ? 30 : 60;
    $initialSongCost = $songLengthCosts[$initialLength];
    $oldLength = old('song_length', old('pashto_mode') ? $initialLength : '');
    $oldLength = is_scalar($oldLength) && in_array((string) $oldLength, ['30', '60', '180'], true) ? (int) $oldLength : '';
@endphp
<div class="sh-page-wrap create-v2" id="create-v2"
     data-length-costs='@json($songLengthCosts)'
     data-uses-template="{{ __('ui.create_v2.uses_balance', ['credits' => '__CREDITS__', 'balance' => '__BALANCE__']) }}"
     data-submit-template="{{ __('ui.create_v2.create_for_credits', ['credits' => '__CREDITS__']) }}"
     data-detector='@json($languageDetectorConfig)'
     data-styles='@json($v2Styles)'
     data-event-url="{{ route('create.product-event') }}"
     data-switch-template="{{ __('ui.create_v2.switch_to') }}"
     data-continue-template="{{ __('ui.create_v2.continue_with') }}"
     data-mismatch-template="{{ __('ui.create_v2.mismatch', ['detected' => '__DETECTED__', 'selected' => '__SELECTED__']) }}">
    <header class="create-v2__header">
        <h1 class="sh-heading">{{ __('ui.create_v2.heading') }}</h1>
        <p class="sh-text-muted">{{ __('ui.create_v2.subheading') }}</p>
    </header>

    @if($errors->any())
        <div class="sh-notice sh-notice--danger">{{ $errors->first() }}</div>
    @endif

    <form id="create-v2-song-form" method="POST" action="{{ route('create.song') }}" class="create-v2__form"
          data-action-cost="{{ $initialSongCost }}" data-spendable-balance="{{ $songSpendable }}">
        @csrf
        <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="mismatch_decision" id="create-v2-mismatch-decision" value="{{ old('mismatch_decision') }}">

        <fieldset class="create-v2__section create-v2__language-section">
            <legend class="create-v2__legend">{{ __('ui.create_v2.language_question') }}</legend>
            <div class="create-v2__language-grid">
                @foreach(['ps', 'en', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'de', 'es', 'fr', 'pt', 'ja', 'ko'] as $code)
                    <label class="create-v2__language-card">
                        <input type="radio" name="language" value="{{ $code }}" @checked(old('language', $defaultSongLanguage) === $code)>
                        <span class="create-v2__language-native">{{ __('ui.create_v2.languages.'.$code.'_native') }}</span>
                        <span class="create-v2__language-english">{{ __('ui.create_v2.languages.'.$code.'_english') }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <section class="create-v2__pashto" id="create-v2-pashto" data-old-length="{{ $oldLength }}">
            <div class="sh-notice" id="create-v2-pashto-notice" @if($lengthLanguage !== 'ps') hidden @endif>{{ __('ui.create_v2.pashto_notice') }}</div>
            <div class="create-v2__option-grid">
                @foreach([30, 60, 180] as $seconds)
                    <label class="create-v2__option-card">
                        <input type="radio" name="song_length" value="{{ $seconds }}" @checked($initialLength === $seconds)>
                        <strong data-length-label data-pashto="{{ __('ui.create_v2.length_'.$seconds.'_pashto') }}" data-other="{{ __('ui.create_v2.length_'.$seconds.'_other') }}">{{ __('ui.create_v2.length_'.$seconds.'_'.($lengthLanguage === 'ps' ? 'pashto' : 'other')) }}</strong>
                        <span>{{ __('ui.create_v2.length_credits', ['credits' => $songLengthCosts[$seconds]]) }}</span>
                        @if($seconds > 30)
                            <span data-length-warning @if($lengthLanguage !== 'ps') hidden @endif>{{ __($seconds === 60 ? 'ui.create_v2.pashto_experimental_warning' : 'ui.create_v2.length_180_warning') }}</span>
                        @endif
                    </label>
                @endforeach
            </div>
        </section>

        <div class="sh-field create-v2__section">
            <label class="sh-label create-v2__legend" for="create-v2-lyrics">{{ __('ui.create.lyrics_label') }}</label>
            <textarea id="create-v2-lyrics" name="lyrics" class="sh-textarea create-v2__lyrics" maxlength="{{ $lyricsMax }}" rows="9"
                      placeholder="{{ __('ui.create.lyrics_ph') }}" data-ph-sensitive>{{ old('lyrics') }}</textarea>
            <div class="create-v2__lyrics-meta"><span id="create-v2-lyrics-count">0</span> / {{ $lyricsMax }}</div>
            <div class="sh-notice sh-notice--warning create-v2__mismatch" id="create-v2-mismatch" role="status" hidden>
                <p id="create-v2-mismatch-text"></p>
                <div class="create-v2__mismatch-actions">
                    <button type="button" class="sh-btn sh-btn--secondary" id="create-v2-switch"></button>
                    <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-continue"></button>
                </div>
            </div>
        </div>

        <div class="sh-field create-v2__section">
            <label class="sh-label create-v2__legend" for="create-v2-style">{{ __('ui.create.music_style_label') }}</label>
            <select id="create-v2-style" name="style" class="sh-input" data-selected="{{ old('style') }}"></select>
        </div>

        <details class="create-v2__more create-v2__section" @if($errors->has('voice') || $errors->has('creative_direction') || $errors->has('title') || $errors->has('singing_version')) open @endif>
            <summary>{{ __('ui.create_v2.more_options') }}</summary>
            <div class="create-v2__more-body">
                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.create.voice_label') }}</label>
                    <div class="sh-radio-group sh-radio-group--pills">
                        @foreach(['no_preference' => 'voice_none', 'male' => 'voice_male', 'female' => 'voice_female'] as $value => $key)
                            <label class="sh-radio"><input type="radio" name="voice" value="{{ $value }}" @checked(old('voice', 'no_preference') === $value)><span>{{ __('ui.create.'.$key) }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div class="sh-field">
                    <label class="sh-label" for="create-v2-direction">{{ __('ui.create.creative_dir_label') }} <span class="sh-label-opt">{{ __('ui.create.creative_dir_opt') }}</span></label>
                    <input id="create-v2-direction" name="creative_direction" class="sh-input" maxlength="500" value="{{ old('creative_direction') }}" placeholder="{{ __('ui.create.creative_dir_ph') }}">
                </div>
                <div class="sh-field">
                    <label class="sh-label" for="create-v2-title">{{ __('ui.create.title_label') }} <span class="sh-label-opt">{{ __('ui.create.title_opt') }}</span></label>
                    <input id="create-v2-title" name="title" class="sh-input" maxlength="200" value="{{ old('title') }}" placeholder="{{ __('ui.create.title_ph') }}">
                </div>
                @if(app(\App\Services\AdminSettingsService::class)->pashtoPreparationEnabled())
                    @include('partials.pashto-singing-controls', [
                        'panelId' => 'create-v2-pashto-singing-options', 'modeId' => 'create-v2-pronunciation-mode', 'singingId' => 'create-v2-singing-version',
                        'selectedMode' => old('pronunciation_mode', 'automatic'), 'selectedSinging' => old('singing_version', ''), 'maximumLyrics' => $lyricsMax,
                    ])
                @endif
            </div>
        </details>

        <button type="submit" id="create-v2-song-submit" class="sh-btn sh-btn--primary sh-btn--full">{{ __('ui.create_v2.create_for_credits', ['credits' => $initialSongCost]) }}</button>
        <p class="create-v2__balance-after" id="create-v2-uses-balance">{{ __('ui.create_v2.uses_balance', ['credits' => $initialSongCost, 'balance' => max(0, $songSpendable - $initialSongCost)]) }}</p>
    </form>

    <details class="create-v2__other">
        <summary>{{ __('ui.create_v2.other_ways') }}</summary>
        <div class="create-v2__bed">
            <h2 class="sh-heading-sm">{{ __('ui.create.bed') }}</h2>
            <p class="sh-text-muted">{{ __('ui.create.bed_desc') }}</p>
            <form method="POST" action="{{ route('create.bed') }}" class="create-v2__form" data-action-cost="{{ $bedCost }}" data-spendable-balance="{{ $songSpendable }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="sh-field"><label class="sh-label" for="create-v2-bed-purpose">{{ __('ui.create.purpose_label') }}</label><select id="create-v2-bed-purpose" name="purpose" class="sh-input">@foreach(['video background'=>'purpose_video','podcast intro'=>'purpose_podcast','narration bed'=>'purpose_narration','emotional scene'=>'purpose_emotional','social media reel'=>'purpose_reel'] as $value=>$key)<option value="{{ $value }}">{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
                <div class="sh-field"><label class="sh-label" for="create-v2-bed-mood">{{ __('ui.create.mood_label') }}</label><select id="create-v2-bed-mood" name="mood" class="sh-input">@foreach(['calm'=>'mood_calm','hopeful'=>'mood_hopeful','cinematic'=>'mood_cinematic','sad'=>'mood_sad','motivational'=>'mood_motivational','dramatic'=>'mood_dramatic'] as $value=>$key)<option value="{{ $value }}">{{ __('ui.create.'.$key) }}</option>@endforeach</select></div>
                <div class="sh-field"><label class="sh-label" for="create-v2-bed-language">{{ __('ui.create.cultural_label') }}</label><select id="create-v2-bed-language" name="language" class="sh-input"><option value="ps">Pashto</option><option value="fa_af">Dari</option><option value="fa_ir">Farsi</option><option value="ur">Urdu</option><option value="ar">Arabic</option><option value="hi">Hindi</option><option value="en" selected>English / International</option></select></div>
                <div class="sh-field"><label class="sh-label" for="create-v2-bed-description">{{ __('ui.create.creative_dir_label') }}</label><textarea id="create-v2-bed-description" name="description" class="sh-textarea" rows="4"></textarea></div>
                <div class="sh-field"><label class="sh-label" for="create-v2-bed-title">{{ __('ui.create.music_name_label') }}</label><input id="create-v2-bed-title" name="title" class="sh-input"></div>
                <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">{{ __('ui.create_v2.create_bed_for_credits', ['credits' => $bedCost]) }}</button>
            </form>
        </div>
    </details>

    <div id="create-v2-credit-backdrop" class="studio-dialog-backdrop" hidden>
        <section class="studio-dialog" role="dialog" aria-modal="true" aria-labelledby="create-v2-credit-title" tabindex="-1">
            <h2 id="create-v2-credit-title" class="studio-dialog__title">{{ __('ui.create_v2.insufficient_title') }}</h2>
            <dl class="studio-dialog__credit-summary">
                <div><dt>{{ __('ui.create_v2.required') }}</dt><dd id="create-v2-credit-required"></dd></div>
                <div><dt>{{ __('ui.create_v2.current_balance') }}</dt><dd>{{ $songSpendable }} {{ __('ui.create.credits_unit') }}</dd></div>
            </dl>
            <div class="studio-dialog__actions">
                <a href="{{ route('credits') }}" class="sh-btn sh-btn--primary">{{ __('ui.create_v2.buy_credits') }}</a>
                <button type="button" class="sh-btn sh-btn--ghost" id="create-v2-credit-cancel">{{ __('ui.common.cancel') }}</button>
            </div>
        </section>
    </div>
</div>
<script type="module" src="{{ asset('js/create-language-detector.js') }}?v={{ filemtime(public_path('js/create-language-detector.js')) }}"></script>
