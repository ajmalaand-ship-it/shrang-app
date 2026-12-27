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
<a class="sh-btn sh-btn--ghost" href="{{ route('admin.song-controls') }}">{{ __('songs.moved') }}</a>
                @php
                    $persianLabels = config('interface.persian_names.en');
                    $persianLabels['fa'] = $persianLabels['fa_af'].' (legacy)';
                @endphp
    </section>
    <section data-model-panel="limits" @if($section !== 'limits') hidden @endif>
<a class="sh-btn sh-btn--ghost" href="{{ route('admin.song-controls') }}">{{ __('songs.moved') }}</a>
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
<a class="sh-btn sh-btn--ghost" href="{{ route('admin.song-controls') }}">{{ __('songs.moved') }}</a>
    <div class="sh-card">
        <div class="sh-card__body">
            <table class="admin-page__table">
                <thead>
                    <tr><th>Setting</th><th>Value</th><th></th></tr>
                </thead>
                <tbody>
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
    </section>
    <section data-model-panel="providers" @if($section !== 'providers') hidden @endif>
<a class="sh-btn sh-btn--ghost" href="{{ route('admin.song-controls') }}">{{ __('songs.moved') }}</a>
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
