@php
    $language = $dari ? 'fa_af' : 'ps';
    $rows = \App\Services\Pashto\SingingLetters::rows($controls,$language);
    $labels = __('admin_sounds.headers');
    $switches = \App\Services\Pashto\PronunciationRules::switches($controls,$language);
    $actions = __('admin_sounds.actions') + __('admin_sounds.'.$language);
@endphp
<section data-pashto-panel="letter-sounds" id="letter-sounds" class="sh-card" aria-labelledby="letter-sounds-heading">
    <h2 id="letter-sounds-heading">{{ __('admin_sounds.title') }} · {{ $language }}</h2>
    @include('pages.admin.partials.pashto-card-message', ['card' => 'letter-sounds'])
    <details open>
        <summary>{{ __('admin_sounds.try') }}</summary>
        <p class="sh-text-muted">{{ __('admin_sounds.help') }}</p>
        <form method="POST" class="rule-form" action="{{ route($pronunciationRoute.'try-it') }}" data-try-it>
            @csrf
            <textarea class="sh-input" name="sample" rows="2" dir="rtl" maxlength="1000" aria-label="{{ __('admin_sounds.try') }}" required></textarea>
            <div class="actions">
                <select class="sh-input" name="path" aria-label="Preparation">
                    @foreach(($dari ? ['local','prepared'] : ['prepared','local']) as $path)
                        <option value="{{ $path }}">{{ __('admin_sounds.'.$path) }}</option>
                    @endforeach
                </select>
                <select class="sh-input" name="seconds" aria-label="Duration">
                    @foreach([180,60,30] as $seconds)<option value="{{ $seconds }}">{{ $seconds }} s</option>@endforeach
                </select>
                <button class="sh-btn sh-btn--primary">{{ __('admin_sounds.try') }}</button>
            </div>
            <div aria-live="polite" data-result hidden>
                <strong>{{ __('admin_sounds.result') }}</strong>
                <div data-output dir="rtl" style="white-space:pre-wrap"></div>
                <strong>{{ __('admin_sounds.steps') }}</strong>
                <ol data-none="{{ __('admin_sounds.none') }}"></ol>
            </div>
        </form>
    </details>
    <p>{{ __('admin_sounds.'.($dari?'dari':'priority')) }}</p>
    @unless($dari)<p>{{ __('admin_sounds.ending') }}</p>@endunless
    <p class="sh-text-muted">{{ __('admin_sounds.draft') }}</p>
    <form method="POST" action="{{ route($pronunciationRoute.'sounds') }}" data-sounds>
        @csrf
        <input type="hidden" name="revision" value="{{ hash('sha256',json_encode($rows)) }}">
        @foreach((array) old("sounds", []) as $invalid)
            @if(is_string($invalid["note"] ?? null))<p>{{ $invalid["note"] }}</p>@endif
        @endforeach
        <div class="table-scroll" tabindex="0" style="overflow:auto">
            <table class="admin-page__table">
                <thead><tr>@foreach($labels as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                <tbody id="pashto-sound-rows">
                    @foreach($rows as $i => $row)
                        @include('pages.admin.partials.pashto-letter-row')
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="actions">
            <button type="button" id="pashto-add-letter" class="sh-btn sh-btn--ghost">{{ __('admin_sounds.add') }}</button>
            <button class="sh-btn sh-btn--primary">{{ __('admin_sounds.save') }}</button>
            <button name="action" value="reset" class="sh-btn sh-btn--ghost" formnovalidate>{{ __('admin_sounds.reset') }}</button>
        </div>
    </form>
    <template id="pashto-sound-template">
        @include('pages.admin.partials.pashto-letter-row', ['row'=>['enabled'=>true,'order'=>min(9999,max([0,...array_column($rows,'order')])+10)],'i'=>'__row__'])
    </template>
    <h3>{{ __('admin_sounds.safety') }}</h3>
    @foreach(\App\Services\Pashto\PronunciationRules::safety($language) as $key=>$description)
        <form method="POST" action="{{ route($pronunciationRoute.'safety') }}">
            @csrf
            <input type="hidden" name="key" value="{{ $key }}">
            <input type="hidden" name="enabled" value="0">
            <label class="choice"><input type="checkbox" role="switch" name="enabled" value="1" data-cleanup="{{ $key }}" @checked($switches[$key])> <span>{{ $description }}</span></label>
        </form>
    @endforeach
</section>
