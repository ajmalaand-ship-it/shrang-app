@if($audioAsset->mime_type==='audio/mpeg' && $audioAsset->duration_seconds>0 && $audioAsset->duration_seconds<=307)
@if($markPart??false)
    <form data-excerpt="{{ $player }}" data-mark-part>
        @foreach($excerptTools['sections'] as $name=>$times)
            @if($times && in_array($name,$excerptTools['groups']['part'],true))
                <button type="button" class="sh-btn sh-btn--ghost" data-from="{{ floor($times[0]*100)/100 }}" data-until="{{ min($audioAsset->duration_seconds,ceil($times[1]*100)/100) }}">{{ __('changes.'.$name) }}</button>
            @endif
        @endforeach
@else
<details data-download-part>
    <summary class="sh-btn sh-btn--ghost">{{ __('changes.excerpt') }}</summary>
    <form method="get" action="{{ $audioAsset->delivery_url }}" data-excerpt="{{ $player }}">
        <input type="hidden" name="download" value="1">
        @endif
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            @foreach([15,30,60] as $size)
                @if($size<=$audioAsset->duration_seconds)<button type="button" class="sh-btn sh-btn--ghost" data-seconds="{{ $size }}">{{ $size===60?'1:00':__('preview.plus'.$size) }}</button>@endif
            @endforeach
        </div>
        @foreach(['start'=>'mark_from','end'=>'mark_to'] as $edge=>$label)
            <label>{{ __('changes.'.$label) }}
                <input type="text" dir="ltr" class="sh-input" required maxlength="9" placeholder="1:30"
                       data-clock="{{ $edge }}" autocomplete="off">
            </label>
        @endforeach
        <input type="hidden" name="part_start" value="{{ ($markPart??false) && is_numeric(old('part_start')) ? old('part_start') : 0 }}">
        <input type="hidden" name="part_end" value="{{ ($markPart??false) && is_numeric(old('part_end')) ? old('part_end') : min(30,$audioAsset->duration_seconds) }}" max="{{ $audioAsset->duration_seconds }}">
        @foreach($excerptTools['cues']??[] as $cue)
            @if(isset($excerptTools['words'][$cue['line_id']]) && $cue['start']+1<=$audioAsset->duration_seconds)
                <button type="button" class="sh-btn sh-btn--ghost" dir="auto" lang="{{ $clip->language }}" data-lyric-second="{{ round($cue['start'],2) }}">{{ $excerptTools['words'][$cue['line_id']] }}</button>
            @endif
        @endforeach
        <button type="button" class="sh-btn sh-btn--ghost" data-preview-excerpt>{{ ($markPart??false)?__('preview.hear_part'):__('changes.play_range') }}</button>
        @if(!($markPart??false))
        <button class="sh-btn sh-btn--primary" disabled data-excerpt-download>{{ __('ui.common.download') }} · MP3 · {{ __('ui.pricing_live.free') }}</button>
        @endif
    </form>
@if(!($markPart??false))</details>@endif
@endif
