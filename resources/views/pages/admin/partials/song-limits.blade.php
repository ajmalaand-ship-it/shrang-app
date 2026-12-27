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
