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
            @foreach ($names as $code => $songName)
                <div class="sh-field">
                    <label class="sh-label" for="song-language-support-{{ $code }}">{{ $songName['english'] }}</label>
                    <span>30 seconds</span>
                    <input type="hidden" name="support_levels[{{ $code }}]" value="experimental">
                    <input type="checkbox" role="switch" id="song-language-support-{{ $code }}"
                           aria-label="{{ $songName['english'] }} — recommend 60 seconds"
                           name="support_levels[{{ $code }}]" value="supported"
                           @checked(old('support_levels.'.$code, $supportLevels[$code]) === 'supported')>
                    <span>60 seconds</span>
                </div>
            @endforeach
            <button class="sh-btn sh-btn--primary" type="submit">Save language support</button>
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
                        <p>Song music mode<small>{{ __('admin_sections.song_mode') }}</small></p>
                            <form method="POST" action="{{ route('admin.ai.update') }}" style="display:flex;flex-wrap:wrap;gap:0.5rem;"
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
<script>
function confirmChangedAiMode(form) {
    const control = form.querySelector('[name="value"]');
    if (!control || control.value === control.dataset.original) {
        return true;
    }

    return ShrangDialog.confirmForm(form, 'Change this AI mode? The selection can affect the provider generation path, output duration, and quota/cost behavior.');
}
</script>

@if(in_array($language, ['ps','fa_af'], true))
@php
    $settings = $service->pashtoPronunciation($language);
    $controls = $service->pashtoControls($language);
    $presets = \App\Services\Pashto\SingingLetters::PRESETS;
    $markingProviders = \App\Services\Pashto\HarakatProviders::options();
    $providerChoices = $service->harakatProviders($language);
@endphp
        <p class="sh-text-muted">{{ $dari ? __('admin_pronunciation.when_help') : 'Choose which Pashto songs use pronunciation preparation and how Lyria gets their letters.' }}</p>
        <form method="POST" action="{{ route($pronunciationRoute.'settings') }}">
            @csrf
            <fieldset>
                <legend>{{ __('songs.help') }} · {{ __('songs.length') }}</legend>
                <div class="choices">
                    @foreach([30 => '30 seconds', 60 => '60 seconds', 180 => '3 minutes'] as $seconds => $label)
                        <label class="choice">
                            <input type="hidden" name="lengths[{{ $seconds }}]" value="0">
                            <input type="checkbox" role="switch" name="lengths[{{ $seconds }}]" value="1"
                                @checked(old("lengths.$seconds", $settings['lengths'][$seconds]))>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @if($dari)
            <fieldset>
                <legend>{{ __('admin_pronunciation.audience') }}</legend>
                <div class="choices">
                    @foreach(['all', 'admin'] as $audience)
                        <label class="choice">
                            <input type="radio" name="audience" value="{{ $audience }}" @checked($settings['audience'] === $audience)>
                            {{ __('admin_pronunciation.'.$audience) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @else
            <fieldset>
                <legend>Way of singing</legend>
                <div class="choices">
                    @foreach($presets as $value => $label)
                        <label class="choice">
                            <input type="radio" name="letters" value="{{ $value }}" @checked(old('letters', $settings['letters']) === $value)>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @endif
            <label>
                {{ __('admin_pronunciation.minimum') }}
                <input class="sh-input" type="number" name="harakat_minimum" min="0" max="100" required
                    value="{{ old('harakat_minimum', $controls['harakat_minimum']) }}">
            </label>
            @if(count($markingProviders) >= 2)
                <div class="choices">
                    @foreach(['main', 'backup'] as $role)
                        <label>
                            {{ __('admin_pronunciation.'.$role.'_provider') }}
                            <select class="sh-input" name="{{ $role }}_provider" required>
                                @foreach($markingProviders as $provider => $label)
                                    <option value="{{ $provider }}" @selected(old($role.'_provider', $providerChoices[$role] ?? '') === $provider)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
            @endif
            <button class="sh-btn sh-btn--primary">Save</button>
        </form>
@endif
