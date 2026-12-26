@php($draft = $i === '__row__')
<article class="letter-card" data-letter-row="{{ $i }}">
    @unless($draft)
        <h4 dir="auto">{{ \App\Services\Pashto\SingerRules::title($row, $controls['letters']) }}</h4>
        <div class="letter-example" dir="rtl" lang="{{ $dari ? 'fa' : 'ps' }}">
            <bdi>{{ $soundExamples[$i][0] }}</bdi><span aria-hidden="true">→</span><bdi>{{ $soundExamples[$i][1] }}</bdi>
        </div>
    @endunless
    <div class="letter-switches">
        @foreach(['enabled'=>'Old singer', 'four'=>'New singer (Lyria 4)'] as $field=>$name)
            <label>
                <input type="checkbox" role="switch" name="{{ $field }}" aria-label="{{ $name }}" @checked($row[$field] ?? true)>
                <span>@if($field === 'four')New singer <bdi style="white-space:nowrap">(Lyria 4)</bdi>@else{{ $name }}@endif<strong aria-hidden="true">{{ ($row[$field] ?? true) ? 'On' : 'Off' }}</strong></span>
            </label>
        @endforeach
    </div>
    <div data-feedback aria-live="polite"></div>
    <details @if($draft) open @endif>
        <summary>Advanced</summary>
        <div class="letter-fields">
            @foreach(['letter','position','after','action','eastern','except','enabled','order','example','note'] as $field)
                @continue($field === 'enabled')
                @php($label = $labels[$loop->index])
                @if($field === 'eastern' && !$dari)
                    @foreach(['eastern'=>'Eastern','kandahari'=>'Kandahari'] as $key=>$name)
                        <label @if($key==='kandahari') data-dialect @endif><span>{{ $name }}</span>
                            <input class="sh-input" name="{{ $key }}" dir="rtl" maxlength="80" value="{{ $row[$key]??'' }}" aria-label="{{ $name }}">
                        </label>
                    @endforeach
                @else
                    <label>{{ $label }}
                        @if($field==='position'||$field==='action')
                            <select class="sh-input" name="{{ $field }}">
                                @foreach(($field==='position'?__('admin_sounds.positions'):$actions) as $value=>$name)
                                    <option value="{{ $value }}" @selected(($row[$field]??null)===$value)>{{ $name }}</option>
                                @endforeach
                            </select>
                        @elseif($field==='order')
                            <input class="sh-input" type="number" min="0" max="9999" name="order" value="{{ $row['order'] }}" required>
                        @else
                            <input class="sh-input" name="{{ $field }}" value="{{ $row[$field]??'' }}" dir="auto" @required($field==='letter') maxlength="{{ ['letter'=>80,'after'=>80,'except'=>1000,'note'=>200,'eastern'=>80][$field]??300 }}">
                        @endif
                    </label>
                @endif
            @endforeach
        </div>
        <div class="actions">
            <button class="sh-btn sh-btn--primary">{{ __('admin_sounds.save') }}</button>
            <button type="button" data-remove-letter class="sh-btn sh-btn--ghost">{{ __('admin_sounds.delete') }}</button>
            <button type="button" data-add-letter class="sh-btn sh-btn--ghost">{{ __('admin_sounds.add') }}</button>
        </div>
    </details>
</article>
