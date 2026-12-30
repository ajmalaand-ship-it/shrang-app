@php($post = route('admin.pashto-pronunciation.word-readings'))
<div class="reading-options">
@if($source === 'meanings')
    <h3>{{ __('admin_pronunciation.pending_readings',['count'=>count($pendingReadings)]) }}</h3>
    @foreach($pendingReadings as $word=>$pair)
        <form class="sh-card" data-reading method="post" action="{{ $post }}">
            @csrf
            <input type="hidden" name="word" value="{{ $word }}">
            <strong><bdi>{{ $word }}</bdi> · {{ $pair['count'] }}</strong>
            @foreach($pair['readings'] as $reading)
                <div>{{ $loop->first ? __('admin_pronunciation.mine') : 'AI' }} · <bdi>{{ $reading['marked'] }}</bdi> · {{ $reading['hint'] }}</div>
            @endforeach
            @if(isset($pair['example']))<p dir="rtl">{{ $pair['example'] }}</p>@endif
            <div class="actions">
                <button class="sh-btn sh-btn--primary" name="action" value="both">{{ __('admin_pronunciation.both_right') }}</button>
                <button class="sh-btn sh-btn--ghost" name="action" value="mine">{{ __('admin_pronunciation.keep_mine') }}</button>
            </div>
        </form>
    @endforeach
    @foreach($wordPolicy['choices'] as $word=>$readings)
        <article class="sh-card"><strong><bdi>{{ $word }}</bdi></strong>
            @foreach($readings as $reading)<div><bdi>{{ $reading['marked'] }}</bdi> · {{ $reading['hint'] }}</div>@endforeach
        </article>
    @endforeach
@else
    <a class="sh-btn sh-btn--primary" href="{{ route($pronunciationRoute.'index',['source'=>'meanings']) }}#dictionary">{{ __('admin_pronunciation.two') }} · {{ count($wordPolicy['pending'] ?? []) }}</a>
    <details class="sh-card">
        <summary>{{ __('admin_pronunciation.reading_settings') }}</summary>
        <p>{{ __('admin_pronunciation.reading_order') }}</p>
        <form data-reading method="post" action="{{ $post }}">@csrf
            <label><input name="enabled" type="checkbox" value="1" @checked($wordPolicy['old'])> {{ __('admin_pronunciation.old_switch') }}</label>
            <button class="sh-btn sh-btn--primary" name="action" value="old">{{ __('admin_settings.save') }}</button>
        </form>
        <p>{{ __('admin_pronunciation.separate_rules') }}</p>
        <form data-reading method="post" action="{{ $post }}">@csrf
            <label>{{ __('admin_pronunciation.base_word') }}<input class="sh-input" name="word" required dir="rtl" value="{{ $editingWord }}"></label>
            <label>{{ __('admin_pronunciation.four_spelling') }}<input class="sh-input" name="writing" dir="rtl" value="{{ $wordPolicy['writing'][$editingWord] ?? '' }}"></label>
            <button class="sh-btn sh-btn--primary" name="action" value="writing">{{ __('admin_settings.save') }}</button>
        </form>
        @foreach($wordPolicy['writing'] ?? [] as $key=>$value)
            <a class="sh-btn sh-btn--ghost" href="{{ route($pronunciationRoute.'index',['correct'=>$key]) }}#dictionary"><bdi>{{ $key }}</bdi> → <bdi>{{ $value }}</bdi></a>
        @endforeach
        <form data-reading method="post" action="{{ $post }}">@csrf
            <label>{{ __('admin_pronunciation.four_letters') }}
                <select class="sh-input" name="letters">@foreach($presets as $key=>$label)<option value="{{ $key }}" @selected($fourControls['letters']===$key)>{{ $label }}</option>@endforeach</select>
            </label>
            <label>{{ __('admin_pronunciation.four_end') }}<textarea name="endings" class="sh-input" dir="rtl">{{ implode(' ',$fourControls['spoken_heh']) }}</textarea></label>
            <button class="sh-btn sh-btn--primary" name="action" value="profile">{{ __('admin_settings.save') }}</button>
        </form>
        @foreach($fourControls['sound_rows'] as $row)
            @continue(!in_array($row['action'],['preset','swap','connected','replace'],true))
            <details><summary><bdi>{{ $row['letter'] }}</bdi> · {{ $row['position'] }} · Lyria 4</summary>
                <form data-reading method="post" action="{{ $post }}">@csrf
                    <input type="hidden" name="row" value="{{ \App\Services\Pashto\WordReadings::rowKey($row) }}">
                    @foreach(['eastern','kandahari'] as $field)
                    <label>{{ $presets[$field] }}<input class="sh-input" dir="rtl" name="{{ $field }}" value="{{ $row[$field] ?? '' }}"></label>
                    @endforeach
                    <button class="sh-btn sh-btn--primary" name="action" value="letter">{{ __('admin_settings.save') }}</button>
                </form>
            </details>
        @endforeach
        @foreach($fourControls['rules'] + \App\Services\Pashto\PronunciationRules::extra($fourControls,'ps') as $key=>$rule)
            <details><summary>Lyria 4 · {{ $key }}</summary>
                <form data-reading method="post" action="{{ $post }}">@csrf
                    <input type="hidden" name="rule" value="{{ $key }}">
                    <label><input type="checkbox" name="enabled" value="1" @checked($rule['enabled'] ?? true)> {{ __('interface_admin.on') }}</label>
                    <textarea class="sh-input" rows="5" name="text" required>{{ $rule['text'] }}</textarea>
                    <button class="sh-btn sh-btn--primary" name="action" value="rule">{{ __('admin_settings.save') }}</button>
                </form>
            </details>
        @endforeach
    </details>
@endif
</div>
