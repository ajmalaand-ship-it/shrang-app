<tr>
    @foreach(['letter','position','after','action','eastern','except','enabled','order','example','note'] as $field)
        @php($label = $labels[$loop->index])
        <td>
            @if($field==='position'||$field==='action')
                <select class="sh-input" style="min-width:{{ $field==='action'?'17rem':'10rem' }}" name="{{ $field }}" aria-label="{{ $label }}">
                    @foreach(($field==='position'?__('admin_sounds.positions'):$actions) as $value=>$name)
                        <option value="{{ $value }}" @selected(($row[$field]??null)===$value)>{{ $name }}</option>
                    @endforeach
                </select>
                @if($field==='action' && isset($soundExamples[$i]))
                    <div dir="ltr" style="margin-top:.35rem"><bdi>{{ $row['example'] ?: $soundExamples[$i] }}</bdi></div>
                @endif
            @elseif($field==='enabled')
                <input type="checkbox" role="switch" name="enabled" aria-label="{{ $label }} {{ $row['letter']??'' }}" @checked($row['enabled'])>
            @elseif($field==='order')
                <input class="sh-input" style="min-width:5rem" type="number" min="0" max="9999" name="order" value="{{ $row['order'] }}" aria-label="{{ $label }}" required>
            @elseif($field==='eastern' && !$dari)
                @foreach(['eastern'=>'Eastern','kandahari'=>'Kandahari'] as $key=>$name)
                    <label @if($key==='kandahari') data-dialect @endif><span>{{ $name }}</span><input class="sh-input" style="min-width:5rem" name="{{ $key }}" dir="rtl" maxlength="80" value="{{ $row[$key]??'' }}"></label>
                @endforeach
            @else
                <input class="sh-input" style="min-width:{{ in_array($field,['letter','eastern'])?'4rem':'10rem' }}" name="{{ $field }}" value="{{ $row[$field]??'' }}" dir="auto" aria-label="{{ $label }}" @required($field==='letter') maxlength="{{ ['letter'=>80,'after'=>80,'except'=>1000,'note'=>200,'eastern'=>80][$field]??300 }}">
            @endif
        </td>
    @endforeach
    <td><button type="button" data-remove-letter class="sh-btn sh-btn--ghost">{{ __('admin_sounds.delete') }}</button></td>
</tr>
