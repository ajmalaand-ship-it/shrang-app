<link rel="stylesheet" href="{{ asset('css/create-steps.css') }}?v={{ filemtime(public_path('css/create-steps.css')) }}">
<script src="{{ asset('js/create-steps.js') }}?v={{ filemtime(public_path('js/create-steps.js')) }}"></script>
<div id="steps-top" data-copy="{{ json_encode(__('steps') + [
    'back'=>__('ui.common.back'), 'next'=>__('ui.common.next'), 'save'=>__('ui.common.save'),
    'create'=>__('ui.nav.create'), 'edit'=>__('ui.common.edit'), 'length'=>__('ui.create_choices.length'),
    'bed'=>__('ui.product.background_music'), 'poem'=>__('create_start.lyrics'), 'idea'=>__('create_start.idea'),
    'voice'=>__('ui.create_choices.voice'), 'again'=>__('ui.lyrics_writer.again'),
    'have'=>__('ui.song_choice.have'), 'write'=>__('ui.song_choice.write'), 'optional'=>__('ui.create.title_opt'),
    'languageHint'=>__('ui.create_v2.lyrics_language_help'), 'checkLength'=>__('ui.create_v2.lyrics_length_warning')
]) }}">
    <div class="steps-line">
        <a id="steps-close" href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('ui.common.close') }}</a>
        <strong></strong>
        <button type="button" id="steps-help">{{ __('steps.help') }}</button>
    </div>
    <progress max="1" value="0"></progress>
    <div id="steps-count" aria-live="polite"></div>
</div>
<div id="steps-alert" role="alert" hidden></div>
<section id="steps-start" hidden>
    <h2>{{ __('steps.start') }}</h2>
    @foreach(['song' => [__('steps.song'), __('steps.vocal'), 'M9 18V5l12-3v13M9 18a3 3 0 1 1-3-3h3m12 0a3 3 0 1 1-3-3h3'],
              ...($readings ? ['narration' => [__('narration.name'), __('narration.intro'), 'M9 5a3 3 0 0 1 6 0v6a3 3 0 0 1-6 0zM5 10v1a7 7 0 0 0 14 0v-1M12 18v4M9 22h6']] : []),
              'bed' => [__('ui.product.background_music'), __('steps.instrumental'), 'M3 10v4m4-8v12M12 2v20m5-15v10m4-7v4']] as $key => [$name, $description, $path])
        <button type="button" class="steps-card" data-kind="{{ $key }}" aria-pressed="false">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="30" height="30" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"><path d="{{ $path }}"/></svg>
            <span><strong>{{ $name }}</strong><small>{{ $description }}</small></span>
        </button>
    @endforeach
</section>
<footer id="steps-actions">
    <button type="button" class="sh-btn sh-btn--secondary" data-back>{{ __('ui.common.back') }}</button>
    <button type="button" class="sh-btn sh-btn--primary" data-advance>{{ __('ui.common.next') }}</button>
    <x-pronunciation-note />
</footer>
