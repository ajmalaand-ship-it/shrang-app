@php
    $styles = [''=>__('ui.music_style_labels.ps_automatic')] + app(\App\Services\PromptService::class)->createChoices($reading['language']);
    if (\App\Services\PromptService::canRecite(auth()->user(),$reading['language'])) $styles['recitation'] = __('ui.music_style_labels.ps_recitation'); else unset($styles['recitation']);
    $newVoices = $settings->newVoicesEnabled(auth()->user());
    $savedVoice = \App\Services\SongVoices::savedFor($audioAsset);
    $choices = $newVoices ? \App\Services\SongVoices::values() : \App\Services\SongVoices::LEGACY;
    if (!in_array($savedVoice, $choices, true)) $choices[] = $savedVoice;
@endphp
<section id="studio-audio-regenerate" class="sh-card studio-audio-regenerate-card" data-change-panel @unless($errors->hasAny(['credits','voice','accept_legal','lyrics','style','song_length'])) hidden @endunless>
    <button type="button" class="song-back" data-panel-back>@include('pages.studio.partials.icon',['icon'=>'back']) {{ __('workspace.back') }}</button>
    <h2>{{ __('song_edit.another') }}</h2>
    <p>{{ __('song_edit.help') }}</p>
    <form id="audio-regeneration-form" method="POST" action="{{ route('studio.audio.regenerate', $clip) }}"
          data-regeneration-cost="{{ $regenerationCost }}" data-spendable-balance="{{ $regenerationSpendable }}">
        @csrf
        @include('pages.studio.partials.language-note')
        <input type="hidden" name="submission_token" value="{{ Str::uuid() }}">
        <input type="hidden" name="quoted_cost" value="{{ $regenerationCost }}">
        <label>{{ __('ui.studio.music_style_label') }}
            <select class="sh-input" name="style">
                @foreach($styles as $key=>$label)
                    <option value="{{ $key }}" @if($key==='recitation') data-spoken @endif @selected(old('style',$versionStyle)===$key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('ui.studio.voice_pref_label') }}
            <select class="sh-input" name="voice">
                @foreach($choices as $voice)
                    <option value="{{ $voice }}" @selected(old('voice',$savedVoice)===$voice)>{{ !$newVoices && in_array($voice,\App\Services\SongVoices::LEGACY,true)
                        ? __('ui.studio.voice_'.($voice==='no_preference'?'none':$voice)) : __('ui.voices.options.'.$voice.'.0') }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('ui.create_v2_text_labels.song_length') }}
            <select class="sh-input" name="song_length">
                @foreach($lengthPrices as $seconds=>$cost)
                    <option value="{{ $seconds }}" data-cost="{{ $cost }}" data-price="{{ $creditLabel($cost) }}" @selected((int)old('song_length',$songLength)===$seconds)>{{ $seconds===300 ? __('music_lab.five') : __('ui.song_studio.lengths.'.$seconds) }}</option>
                @endforeach
            </select>
        </label>
        <div>{{ __('ui.credits.balance') }} · {{ \App\Services\ArabicCount::points($regenerationSpendable,'ui.home.credits_word') }}</div>
        <x-legal-acceptance />
        @foreach($errors->all() as $message)<p role="alert">{{ $message }}</p>@endforeach
        <button class="sh-btn sh-btn--primary" id="audio-regeneration-open" type="submit" @disabled($regenerationSpendable<$regenerationCost)>{{ __('song_edit.another') }} · <span data-price-label>{{ $creditLabel($regenerationCost) }}</span></button>
        <a href="{{ route('credits') }}" data-top-up @if($regenerationSpendable >= $regenerationCost) hidden @endif>{{ __('ui.studio_text_labels.get_more_credits') }}</a>
        <x-legal-creation-note />
    </form>
</section>
<script>
(() => {
    const form=document.getElementById('audio-regeneration-form'), fields=form.elements;
    function refresh() {
        const {cost,price}=fields.song_length.selectedOptions[0].dataset;
        fields.quoted_cost.value=cost;
        form.querySelector('[data-price-label]').textContent=price;
        const enough=Number(cost)<=Number(form.dataset.spendableBalance);
        form.querySelector('button[type=submit]').disabled=!enough;
        form.querySelector('[data-top-up]').hidden=enough;
        for (const option of fields.voice.options)
            option.disabled=fields.style.selectedOptions[0]?.hasAttribute("data-spoken") && !['male','female'].includes(option.value);
        if (fields.voice.selectedOptions[0]?.disabled) fields.voice.value='male';
    }
    form.addEventListener('change',refresh);
    refresh();
})();
</script>
