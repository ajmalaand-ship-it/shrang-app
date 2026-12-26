@extends("layouts.admin")
@section("title", "AI Settings")
@section("content")
@php
    $section = request()->query('section');
    if (!in_array($section, ['languages', 'writing', 'providers', 'covers', 'voices', 'limits'], true)) {
        $section = 'music';
    }
@endphp
<x-admin.model-page :section="$section">
<div class="admin-page">
    <section data-model-panel="covers" @if($section !== 'covers') hidden @endif>
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card"><div class="sh-card__body">
        @csrf <input type="hidden" name="key" value="cover_settings">
        <h2>{{ __('ui.covers.settings') }}</h2>
        <label class="sh-label">{{ __('ui.covers.auto_setting') }}<select name="auto_cover_enabled" class="sh-input"><option value="1" @selected($coverSettings['auto_cover_enabled'])>{{ __('ui.covers.on') }}</option><option value="0" @selected(!$coverSettings['auto_cover_enabled'])>{{ __('ui.covers.off') }}</option></select></label>
        <small>{{ __('admin_sections.auto_cover_enabled') }}</small>
        <label class="sh-label">{{ __('ui.covers.model_setting') }}<input class="sh-input" name="cover_model" value="{{ $coverSettings['cover_model'] }}" maxlength="100"></label>
        <small>{{ __('admin_sections.cover_model') }}</small>
        <button class="sh-btn sh-btn--primary" type="submit">{{ __('ui.covers.save') }}</button>
    </div></form>
    </section>
    <section data-model-panel="voices" @if($section !== 'voices') hidden @endif>
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        <div class="sh-card__body">
            @csrf
            <input type="hidden" name="key" value="{{ \App\Services\AdminSettingsService::NEW_VOICE_CHOICES }}">
            <label class="sh-label" for="new-voice-choices">New voice choices</label>
            <select id="new-voice-choices" name="value" class="sh-input">
                @foreach(['off' => 'Off', 'preview' => 'On for admins only', 'on' => 'On for everyone'] as $mode => $label)
                    <option value="{{ $mode }}" @selected(app(\App\Services\AdminSettingsService::class)->newVoiceChoices() === $mode)>{{ $label }}</option>
                @endforeach
            </select>
            <small>{{ __('admin_sections.voices_help') }}</small>
            <button class="sh-btn sh-btn--primary" type="submit">Save voice choices</button>
        </div>
    </form>
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        <div class="sh-card__body">
            @csrf
            <input type="hidden" name="key" value="{{ \App\Services\AdminSettingsService::RECITATION_PUBLIC }}">
            <input type="hidden" name="value" value="0">
            <label class="sh-label">
                <input id="recitation-access" type="checkbox" name="value" value="1" @checked(app(\App\Services\AdminSettingsService::class)->recitationPublic())>
                {{ __('admin_sections.recitation_access') }}
            </label>
            <small>{{ __('admin_sections.recitation_help') }}</small>
            <button class="sh-btn sh-btn--primary" type="submit">{{ __('admin_sections.save_recitation') }}</button>
        </div>
    </form>
    </section>
    <section data-model-panel="languages" @if($section !== 'languages') hidden @endif>
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        <div class="sh-card__body">
            @csrf
            <input type="hidden" name="key" value="{{ \App\Services\AdminSettingsService::THREE_MINUTE_LANGUAGES }}">
            <fieldset>
                <legend>Languages allowed for 3-minute songs</legend>
                @php
                    $allowed = app(\App\Services\AdminSettingsService::class)->threeMinuteLanguages();
                    $names = app(\App\Services\LanguageService::class)->generationLanguages();
                    $persianLabels = config('interface.persian_names.en');
                    $persianLabels['fa'] = $persianLabels['fa_af'].' (legacy)';
                @endphp
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr));gap:.5rem">
                    @foreach(\App\Services\LanguageService::SUPPORTED as $code)
                        <label><input type="checkbox" name="languages[]" value="{{ $code }}" @checked(in_array($code, $allowed, true))> {{ $persianLabels[$code] ?? $names[$code]['english'] }}</label>
                    @endforeach
                </div>
            </fieldset>
            <small>{{ __('admin_sections.length_help') }}</small>
            <button class="sh-btn sh-btn--primary" type="submit">Save languages</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        <div class="sh-card__body">
            @csrf
            <input type="hidden" name="key" value="{{ \App\Services\AdminSettingsService::SONG_LANGUAGE_SUPPORT }}">
            <h2>Song language support</h2>
            <p>Sets the length guidance shown when creating a song.</p>
            @php
                $supportLevels = app(\App\Services\AdminSettingsService::class)->songLanguageSupport();
            @endphp
            @if ($errors->has('support_levels') || $errors->has('support_levels.*'))
                <p class="sh-notice sh-notice--danger" role="alert">Choose a length recommendation for each language.</p>
            @endif
            @foreach ($names as $code => $language)
                <div class="sh-field">
                    <label class="sh-label" for="song-language-support-{{ $code }}">{{ $language['english'] }}</label>
                    <span>30 seconds</span>
                    <input type="hidden" name="support_levels[{{ $code }}]" value="experimental">
                    <input type="checkbox" role="switch" id="song-language-support-{{ $code }}"
                           aria-label="{{ $language['english'] }} — recommend 60 seconds"
                           name="support_levels[{{ $code }}]" value="supported"
                           @checked(old('support_levels.'.$code, $supportLevels[$code]) === 'supported')>
                    <span>60 seconds</span>
                </div>
            @endforeach
            <button class="sh-btn sh-btn--primary" type="submit">Save language support</button>
        </div>
    </form>
    </section>
    <section data-model-panel="limits" @if($section !== 'limits') hidden @endif>
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        <div class="sh-card__body">
            @csrf
            <input type="hidden" name="key" value="{{ \App\Services\AdminSettingsService::LYRIC_WORD_LIMITS }}">
            <h2>{{ __('ui.create_v2.lyrics_word_limits_title', [], 'en') }}</h2>
            <small>{{ __('admin_sections.limit_help') }}</small>
            @php($wordLimits = app(\App\Services\AdminSettingsService::class)->lyricWordLimits())
            @foreach (__('ui.create_v2.lyrics_word_limits_durations', [], 'en') as $seconds => $label)
                <div class="sh-field">
                    <label class="sh-label" for="word-limit-{{ $seconds }}">{{ $label }}</label>
                    <input class="sh-input" type="number" min="1" step="1" required id="word-limit-{{ $seconds }}"
                           name="word_limits[{{ $seconds }}]" value="{{ old('word_limits.'.$seconds, $wordLimits[$seconds]) }}">
                    @error('word_limits.'.$seconds)<p class="sh-notice sh-notice--danger" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <small id="ghazal-approved">{{ __('ui.music_style_labels.ghazal_approved') }}</small>
            @foreach (app(\App\Services\AdminSettingsService::class)->ghazalLimits() as $pace => $limit)
                <div class="sh-field">
                    <label class="sh-label" for="ghazal-{{ $pace }}">{{ __('ui.music_style_labels.ps_'.$pace.'_ghazal') }} · {{ __('ui.music_style_labels.ghazal_limit') }}</label>
                    <input class="sh-input" type="number" min="2" step="1" required id="ghazal-{{ $pace }}" aria-describedby="ghazal-approved"
                           name="word_limits[{{ $pace }}]" value="{{ old('word_limits.'.$pace, $limit) }}">
                    @error('word_limits.'.$pace)<p class="sh-notice sh-notice--danger" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @php($tappa = app(\App\Services\AdminSettingsService::class)->tappaSettings())
            <h3>{{ __('ui.music_style_labels.tappa_limits') }}</h3>
            <small id="tappa-approved">{{ __('ui.music_style_labels.tappa_approved') }}</small>
            @foreach (['tappa' => 180, 'modern_tappa' => 180, 'tappa_60' => 60, 'tappa_30' => 30] as $key => $duration)
                <div class="sh-field">
                    <label class="sh-label" for="limit-{{ $key }}">
                        @if($duration === 180){{ __('ui.music_style_labels.ps_'.$key) }} · @endif
                        {{ __('ui.create_v2.lyrics_word_limits_durations')[$duration] }}
                    </label>
                    <input class="sh-input" type="number" min="1" step="1" required id="limit-{{ $key }}" aria-describedby="tappa-approved"
                           name="word_limits[{{ $key }}]" value="{{ old('word_limits.'.$key, $tappa[$key]) }}">
                    @error('word_limits.'.$key)<p class="sh-notice sh-notice--danger" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <input type="hidden" name="word_limits[tappa_call]" value="0">
            <label class="sh-label">
                <input type="checkbox" aria-describedby="tappa-approved" name="word_limits[tappa_call]" value="1" @checked(old('word_limits.tappa_call', $tappa['tappa_call']))>
                {{ __('ui.music_style_labels.tappa_call') }}
            </label>
            <h3>{{ __('ui.music_style_labels.chaharpareh_limits') }}</h3>
            <small id="chaharpareh-closing">{{ __('ui.music_style_labels.chaharpareh_closing') }}</small>
            @foreach (app(\App\Services\AdminSettingsService::class)->chaharparehLimits() as $key => $limit)
                @php($duration = (int) substr($key, strlen('chaharpareh_')))
                <div class="sh-field">
                    <label class="sh-label" for="limit-{{ $key }}">{{ __('ui.create_v2.lyrics_word_limits_durations')[$duration] }}</label>
                    <input class="sh-input" type="number" min="{{ $duration === 180 ? 2 : 1 }}" step="1" required id="limit-{{ $key }}"
                           aria-describedby="chaharpareh-closing" name="word_limits[{{ $key }}]" value="{{ old('word_limits.'.$key, $limit) }}">
                    @error('word_limits.'.$key)<p class="sh-notice sh-notice--danger" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @error('word_limits')<p class="sh-notice sh-notice--danger" role="alert">{{ $message }}</p>@enderror
            <button class="sh-btn sh-btn--primary" type="submit">{{ __('ui.create_v2.lyrics_word_limits_save', [], 'en') }}</button>
        </div>
    </form>
    </section>
    <section data-model-panel="writing" @if($section !== 'writing') hidden @endif>
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__body">
            <h2>Write for me — lyrics</h2>
            <p>Free for users. The hourly limit applies to each user; rejected output may be retried once within the selected length’s writing deadline. Timeouts are never retried.</p>
            <form method="POST" action="{{ route('admin.ai.update') }}">
                @csrf<input type="hidden" name="key" value="lyrics_settings">
                <div class="sh-field"><label class="sh-label" for="lyrics-enabled">Lyrics writing</label><select class="sh-input" id="lyrics-enabled" name="lyrics_enabled"><option value="1" @selected(old('lyrics_enabled', $lyricsSettings['lyrics_enabled']))>On</option><option value="0" @selected(!old('lyrics_enabled', $lyricsSettings['lyrics_enabled']))>Off</option></select><small>{{ __('admin_sections.lyrics_enabled') }}</small></div>
                <div class="sh-field"><label class="sh-label" for="lyrics-provider">Provider</label><select class="sh-input" id="lyrics-provider" name="lyrics_provider"><option value="gemini">Gemini</option></select><small>{{ __('admin_sections.lyrics_provider') }}</small></div>
                <div class="sh-field"><label class="sh-label" for="lyrics-topic-max">Topic character limit (pronunciation marks excluded)</label><input class="sh-input" id="lyrics-topic-max" name="lyrics_topic_max_chars" type="number" min="1" max="10000" required value="{{ old('lyrics_topic_max_chars', $lyricsSettings['lyrics_topic_max_chars']) }}"><small>{{ __('admin_sections.lyrics_topic_max_chars') }}</small></div>
                @foreach(\App\Services\AdminSettingsService::LYRICS_TIMEOUTS as $seconds=>$default)
                <div class="sh-field"><label class="sh-label" for="lyrics-timeout-{{ $seconds }}">Writing timeout for {{ $seconds === 180 ? '3-minute' : $seconds.'-second' }} songs (seconds)</label><input class="sh-input" id="lyrics-timeout-{{ $seconds }}" name="lyrics_timeout_{{ $seconds }}" type="number" min="5" max="{{ \App\Services\AdminSettingsService::LYRICS_MAX_TIMEOUT }}" required value="{{ old('lyrics_timeout_'.$seconds, $lyricsSettings['lyrics_timeout_'.$seconds]) }}"><small>{{ __('admin_sections.timeout') }}</small></div>
                @endforeach
                <fieldset><legend>Write pronunciation marks for</legend>@foreach(\App\Services\LyricsPromptService::LANGUAGES as $code=>$label)@if(!in_array($code, ['fa','ps'], true))<label><input type="checkbox" name="lyrics_diacritics_languages[]" value="{{ $code }}" @checked(in_array($code, old('lyrics_diacritics_languages', $lyricsSettings['lyrics_diacritics_languages']), true))> {{ $persianLabels[$code] ?? $label }}</label> @endif @endforeach</fieldset>
                <small>{{ __('admin_sections.marks_help') }}</small>
                <div class="sh-field"><label class="sh-label" for="lyrics-model">Model</label><input class="sh-input" id="lyrics-model" name="lyrics_model" maxlength="100" required value="{{ old('lyrics_model', $lyricsSettings['lyrics_model']) }}">@error('lyrics_model')<p class="sh-field-error" role="alert">{{ $message }}</p>@enderror<small>{{ __('admin_sections.lyrics_model') }}</small></div>
                <div class="sh-field"><label class="sh-label" for="lyrics-rate">Requests per hour per user</label><input class="sh-input" id="lyrics-rate" name="lyrics_rate_limit_per_hour" type="number" min="1" max="1000" required value="{{ old('lyrics_rate_limit_per_hour', $lyricsSettings['lyrics_rate_limit_per_hour']) }}"><small>{{ __('admin_sections.lyrics_rate_limit_per_hour') }}</small></div>
                <details><summary>Per-language provider overrides (optional)</summary>
                    @foreach(\App\Services\LyricsPromptService::LANGUAGES as $code => $label)
                        <div class="sh-field"><label class="sh-label" for="lyrics-override-{{ $code }}">{{ $persianLabels[$code] ?? $label }}</label><select class="sh-input" id="lyrics-override-{{ $code }}" name="lyrics_provider_overrides[{{ $code }}]"><option value="">Use default provider</option><option value="gemini" @selected(old('lyrics_provider_overrides.'.$code, $lyricsSettings['lyrics_provider_overrides'][$code] ?? '') === 'gemini')>Gemini</option></select><small>{{ __('admin_sections.override') }}</small></div>
                    @endforeach
                </details>
                <button class="sh-btn sh-btn--primary" type="submit">Save lyrics settings</button>
            </form>
        </div>
    </div>
    </section>
    <section data-model-panel="music" @if($section !== 'music') hidden @endif>
    @foreach([\App\Services\OwnerSongs::CREATE, \App\Services\OwnerSongs::FIX] as $key)
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        @csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <div class="sh-card__body">
            <label for="{{ $key }}" class="sh-label">{{ __('song_edit.'.$key) }}</label>
            <select id="{{ $key }}" class="sh-input" name="value">
                @foreach (['off'=>'pop.off', 'admins'=>'steps.admins', 'everyone'=>'steps.everyone'] as $value=>$label)
                    <option value="{{ $value }}" @disabled($value === 'everyone') @selected($value === (\App\Services\OwnerSongs::enabled(auth()->user(),$key) ? 'admins' : 'off'))>{{ __($label) }}</option>
                @endforeach
            </select>
            <button class="sh-btn sh-btn--primary" type="submit">{{ __('pop.save') }}</button>
        </div>
    </form>
    @endforeach
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        @csrf
        <input type="hidden" name="key" value="pashto_lyria_four">
        <div class="sh-card__body">
            <label for="pashto-four" class="sh-label">{{ __('pop.setting') }}</label>
            <select id="pashto-four" class="sh-input" name="value">
                @foreach (['off'=>'pop.off', 'admins'=>'steps.admins', 'everyone'=>'steps.everyone'] as $value=>$label)
                    <option value="{{ $value }}" @selected($pashtoFour === $value)>{{ __($label) }}</option>
                @endforeach
            </select>
            <button class="sh-btn sh-btn--primary" type="submit">{{ __('pop.save') }}</button>
        </div>
    </form>
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__body">
            <p style="margin:0;">
                <strong>Note:</strong> Vertex Lyria 3 Pro generates full multilingual songs with vocals (up to ~3 min) — currently in Google preview, not guaranteed for production. Developer API modes also work and have their own quota. Vertex Lyria 002 is an English-only short test mode.
            </p>
            <p class="sh-text" style="margin:0.75rem 0 0;">Changing a mode can affect the provider generation path, output duration, and quota/cost behavior.</p>
        </div>
    </div>
    <div class="sh-card">
        <div class="sh-card__body">
            <table class="admin-page__table">
                <thead>
                    <tr><th>Setting</th><th>Value</th><th></th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Song music mode<small>{{ __('admin_sections.song_mode') }}</small></td>
                        <td>
                            <form method="POST" action="{{ route('admin.ai.update') }}" style="display:flex;gap:0.5rem;"
                                  onsubmit="return !!window.ShrangDialog && confirmChangedAiMode(this);">
                                @csrf
                                <input type="hidden" name="key" value="lyria_song_mode">
                                <select name="value" class="sh-input" data-original="{{ $songMode }}" style="max-width:260px;">
                                    <option value="dev_clip_30" @selected($songMode === 'dev_clip_30')>Developer Lyria Clip — 30s</option>
                                    <option value="dev_pro_60" @selected($songMode === 'dev_pro_60')>Developer Lyria Pro — about 60s</option>
                                    <option value="dev_pro_180" @selected($songMode === 'dev_pro_180')>Developer Lyria Pro — up to 3 min</option>
                                    <option value="vertex_002_30" @selected($songMode === 'vertex_002_30')>Vertex Lyria 002 — 30s test mode</option>
                                    <option value="vertex_lyria3_pro" @selected($songMode === 'vertex_lyria3_pro')>Vertex Lyria 3 Pro — full song, vocals (preview)</option>
                                </select>
                                <button type="submit" class="sh-btn sh-btn--sm sh-btn--primary">Save</button>
                            </form>
                        </td>
                    </tr>
                    <tr>
                        <td id="short-song-intro-label">Intro before vocals<small>{{ __('admin_sections.intro') }}</small></td>
                        <td>
                            <form method="POST" action="{{ route('admin.ai.update') }}" aria-labelledby="short-song-intro-label" style="display:flex;flex-wrap:wrap;align-items:center;gap:1rem;">
                                @csrf
                                <input type="hidden" name="key" value="short_song_intro">
                                @foreach ($shortIntroLengths as $seconds => $enabled)
                                    <label>
                                        <input type="hidden" name="lengths[{{ $seconds }}]" value="0">
                                        <input type="checkbox" role="switch" name="lengths[{{ $seconds }}]" value="1" @checked(old("lengths.$seconds", $enabled))>
                                        {{ $seconds }} seconds
                                    </label>
                                @endforeach
                                <label for="short-song-intro-seconds">Intro seconds
                                    <input type="number" class="sh-input" id="short-song-intro-seconds" name="intro_seconds"
                                        value="{{ old('intro_seconds', $shortIntroSeconds) }}" min="4" max="6" step="1" required style="width:5rem;"
                                        @if(session('short_intro_error')) aria-describedby="short-song-intro-error" @endif>
                                </label>
                                <button type="submit" class="sh-btn sh-btn--sm sh-btn--primary">Save</button>
                            </form>
                            @if(session('short_intro_error'))
                                <p class="sh-notice sh-notice--danger" id="short-song-intro-error" role="alert">{{ session('short_intro_error') }}</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td>Background music mode<small>{{ __('admin_sections.bed_mode') }}</small></td>
                        <td>
                            <form method="POST" action="{{ route('admin.ai.update') }}" style="display:flex;gap:0.5rem;"
                                  onsubmit="return !!window.ShrangDialog && confirmChangedAiMode(this);">
                                @csrf
                                <input type="hidden" name="key" value="lyria_bed_mode">
                                <select name="value" class="sh-input" data-original="{{ $bedMode }}" style="max-width:260px;">
                                    <option value="dev_clip_30" @selected($bedMode === 'dev_clip_30')>Developer Lyria Clip — 30s</option>
                                    <option value="dev_pro_60" @selected($bedMode === 'dev_pro_60')>Developer Lyria Pro — about 60s</option>
                                    <option value="dev_pro_180" @selected($bedMode === 'dev_pro_180')>Developer Lyria Pro — up to 3 min</option>
                                    <option value="vertex_002_30" @selected($bedMode === 'vertex_002_30')>Vertex Lyria 002 — 30s test mode</option>
                                    <option value="vertex_lyria3_pro" @selected($bedMode === 'vertex_lyria3_pro')>Vertex Lyria 3 Pro — full song, vocals (preview)</option>
                                </select>
                                <button type="submit" class="sh-btn sh-btn--sm sh-btn--primary">Save</button>
                            </form>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.ai.update') }}" class="sh-card">
        <div class="sh-card__body">
            @csrf
            <input type="hidden" name="key" value="music_provider_preferences">
            <h3>{{ __('admin_sections.music_preferences') }}</h3>
            <p>{{ __('admin_sections.trial_only') }}</p>
            @foreach(\App\Services\LanguageService::SUPPORTED as $code)
                <fieldset style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(155px,100%),1fr));gap:8px">
                    <legend>{{ $persianLabels[$code] ?? $names[$code]['english'] }}</legend>
                    @foreach(['main' => ['lyria','elevenlabs'], 'backup' => ['off','lyria','elevenlabs'], 'long' => ['off','elevenlabs']] as $role => $choices)
                        <label class="sh-label">{{ __('admin_sections.music_'.$role) }}
                            <select class="sh-input" name="providers[{{ $code }}][{{ $role }}]">
                                @foreach($choices as $choice)
                                    <option value="{{ $choice }}" @selected(old("providers.$code.$role", $musicPreferences[$code][$role] ?? $choices[0]) === $choice)>
                                        {{ match ($choice) { 'lyria' => 'Lyria', 'elevenlabs' => 'ElevenLabs', default => __('admin_sections.provider_off') } }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
            <button class="sh-btn sh-btn--primary">{{ __('admin_sections.save_providers') }}</button>
        </div>
    </form>
    </section>
    <section data-model-panel="providers" @if($section !== 'providers') hidden @endif>
        <p>{{ __('admin_sections.providers_help') }}</p>
        <div class="showcase-actions" data-design-nav>
            @foreach(['pashto', 'dari'] as $language)
                <a class="sh-btn sh-btn--ghost" href="{{ route('admin.'.$language.'-pronunciation.index') }}#marking">{{ __('admin_nav.'.$language) }}</a>
            @endforeach
        </div>
    </section>
</div>
</x-admin.model-page>
<script>
function confirmChangedAiMode(form) {
    const control = form.querySelector('[name="value"]');
    if (!control || control.value === control.dataset.original) {
        return true;
    }

    return ShrangDialog.confirmForm(form, 'Change this AI mode? The selection can affect the provider generation path, output duration, and quota/cost behavior.');
}
</script>
@endsection
