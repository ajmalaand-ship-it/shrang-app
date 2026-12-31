@if($audioAsset->mime_type==='audio/mpeg' && $audioAsset->duration_seconds>0 && $audioAsset->duration_seconds<=307)
@if($markPart??false)
    <form data-excerpt="{{ $player }}" data-mark-part>
@else
<details data-download-part>
    <summary class="sh-btn sh-btn--ghost">{{ __('changes.excerpt') }}</summary>
    <form method="get" action="{{ $audioAsset->delivery_url }}" data-excerpt="{{ $player }}">
        <input type="hidden" name="download" value="1">
        @endif
        <div class="part-picker" data-digits="{{ \App\Services\StudioPreview::digits('0123456789') }}"
             data-seconds-label="{{ __('preview.seconds') }}" data-second="{{ __('preview.second') }}">
            @include('pages.studio.partials.media-controls',['mediaId'=>$player,'studioIcons'=>true,'isReel'=>false,'selection'=>true])
            <div class="part-edges">
                @foreach(['start','end'] as $edge)
                    <div>
                        <button class="sh-btn sh-btn--ghost" type="button" data-here="{{ $edge }}">{{ __('preview.'.$edge.'_here') }}</button>
                        <output data-time="{{ $edge }}"></output>
                        <div dir="ltr">
                            @foreach([-1,1] as $delta)
                                <button class="sh-btn sh-btn--ghost" type="button" data-edge="{{ $edge }}" data-step="{{ $delta }}"
                                        aria-label="{{ __('preview.'.$edge.'_here') }} {{ $delta<0?'−':'+' }} {{ __('preview.second') }}">{{ $delta<0?'−':'+' }}{{ \App\Services\StudioPreview::digits('1') }}</button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <button type="button" class="sh-btn sh-btn--ghost" data-preview-excerpt>{{ __('preview.hear_part') }}</button>
            <div class="part-presets">
                @foreach([15,30,60] as $size)
                    @if($size<=$audioAsset->duration_seconds)
                        <button type="button" class="sh-btn sh-btn--ghost" data-seconds="{{ $size }}">{{ \App\Services\StudioPreview::digits($size===60?'1:00':__('preview.seconds',['n'=>$size])) }}</button>
                    @endif
                @endforeach
            </div>
        </div>
        @if($markPart??false)
        @foreach($excerptTools['sections'] as $name=>$times)
            @if($times && in_array($name,$excerptTools['groups']['part'],true))
                <button type="button" class="sh-btn sh-btn--ghost" data-from="{{ floor($times[0]*100)/100 }}" data-until="{{ min($audioAsset->duration_seconds,ceil($times[1]*100)/100) }}">{{ __('changes.'.$name) }}</button>
            @endif
        @endforeach
        @endif
        <input type="hidden" name="part_start" value="{{ ($markPart??false) && is_numeric(old('part_start')) ? old('part_start') : 0 }}">
        <input type="hidden" name="part_end" value="{{ ($markPart??false) && is_numeric(old('part_end')) ? old('part_end') : min(30,$audioAsset->duration_seconds) }}" max="{{ $audioAsset->duration_seconds }}">
        @if(!empty($excerptTools['cues']))
        <details class="part-lyrics"><summary class="sh-btn sh-btn--ghost">{{ __('changes.mark_from') }} · {{ __('ui.studio.timeline_lyrics') }}</summary>
        @foreach($excerptTools['cues'] as $cue)
            @if(isset($excerptTools['words'][$cue['line_id']]) && $cue['start']+1<=$audioAsset->duration_seconds)
                <button type="button" class="sh-btn sh-btn--ghost" dir="auto" lang="{{ $clip->language }}" data-lyric-second="{{ round($cue['start'],2) }}">{{ $excerptTools['words'][$cue['line_id']] }}</button>
            @endif
        @endforeach
        </details>
        @endif
        @if(!($markPart??false))
        <button class="sh-btn sh-btn--primary" disabled data-excerpt-download>{{ __('ui.common.download') }} · MP3 · {{ __('ui.pricing_live.free') }}</button>
        @endif
    </form>
@if(!($markPart??false))</details>@endif
@endif
