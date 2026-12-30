@if($audioAsset->mime_type==='audio/mpeg' && $audioAsset->duration_seconds>0 && $audioAsset->duration_seconds<=307)
<details data-download-part>
    <summary class="sh-btn sh-btn--ghost">{{ __('changes.excerpt') }}</summary>
    <form method="get" action="{{ $audioAsset->delivery_url }}" data-excerpt="{{ $player }}">
        <input type="hidden" name="download" value="1">
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            @foreach([15,30,60] as $size)
                @if($size<=$audioAsset->duration_seconds)<button type="button" class="sh-btn sh-btn--ghost" data-seconds="{{ $size }}">{{ gmdate('i:s',$size) }}</button>@endif
            @endforeach
        </div>
        <label>{{ __('changes.from_second') }}
            <input type="number" class="sh-input" name="part_start" required value="0" min="0" step=".01" max="{{ $audioAsset->duration_seconds-1 }}">
        </label>
        <label>{{ __('changes.to_second') }}
            <input type="number" class="sh-input" name="part_end" required value="{{ min(30,$audioAsset->duration_seconds) }}" step=".01" min="1" max="{{ $audioAsset->duration_seconds }}">
        </label>
        @foreach($excerptTools['cues']??[] as $cue)
            @if(isset($excerptTools['words'][$cue['line_id']]) && $cue['start']+1<=$audioAsset->duration_seconds)
                <button type="button" class="sh-btn sh-btn--ghost" dir="auto" lang="{{ $clip->language }}" data-lyric-second="{{ round($cue['start'],2) }}">{{ $excerptTools['words'][$cue['line_id']] }}</button>
            @endif
        @endforeach
        <button type="button" class="sh-btn sh-btn--ghost" data-preview-excerpt>{{ __('changes.play_range') }}</button>
        <button class="sh-btn sh-btn--primary" disabled data-excerpt-download>{{ __('ui.common.download') }} · MP3 · {{ __('ui.pricing_live.free') }}</button>
    </form>
</details>
@endif
