@php
    $url = route('admin.library.update', $id);
    $ready = in_array($piece['state'], ['review','approved','rejected'], true);
    $on = $piece['state']==='approved' && $piece['on'];
    $state = $piece['state']==='approved' ? ($on ? 'in_use' : 'inactive') : $piece['state'];
    $mangay = $section==='sitar_mangay';
    $start = $piece['ghazal_start'] ?? $piece['start'];
    $seconds = $piece['seconds'];
@endphp
<section class="row" data-id="{{ $id }}" data-state="{{ $state }}" data-version="{{ md5(json_encode([$state,$piece['mode'],$start,$piece['style'] ?? null])) }}">
    <div class="line">
        <button type="button" class="play" aria-pressed="false" aria-label="{{ __('ui.common.play') }} · {{ $piece['name'] }}"
                data-play="{{ __('ui.common.play') }}" data-pause="{{ __('ui.common.pause') }}" @disabled(!$ready)>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path class="triangle" d="M6 3v18l15-9z"/><path class="bars" d="M5 4h5v16H5zM14 4h5v16h-5z"/></svg>
        </button>
        <div>
            <strong class="sh-song-text" lang="{{ str_replace('_','-',$language) }}" data-song-copy dir="auto">{{ $piece['name'] }}</strong>
            <div @class(['state','active'=>$on,'attention'=>in_array($state,['review','failed'])])>
                <bdi>{{ sprintf('%d:%02d',intdiv($seconds,60),$seconds%60) }}</bdi> · {{ __('library.'.$state) }}
            </div>
        </div>
        @if($piece['state']==='approved')
            <form method="post" action="{{ $url }}" class="report-toggle" data-auto>
                @csrf
                <label class="report-toggle">
                    <input type="checkbox" role="switch" name="enabled" @checked($on) aria-label="{{ $piece['name'] }}">
                    {{ __('interface_admin.'.($on?'on':'off')) }}
                </label>
            </form>
        @endif
    </div>
    <details class="more">
        <summary>{{ __('library.more') }}</summary>
        <div class="box">
            <label>{{ __('library.original') }}<audio controls preload="none" src="{{ route('admin.library.audio',[$id,'original']) }}"></audio></label>
            <p class="hint">{{ __('library.permission') }} · <bdi>{{ $piece['permission'] }}</bdi> · <bdi>{{ $piece['date'] }}</bdi></p>
            @if($ready && $section==='qawwali')
                <p>{{ __('library.whole') }}</p>
            @elseif($ready)
                <form method="post" action="{{ $url }}" class="fields" data-auto>
                    @csrf
                    <input type="hidden" name="action" value="save">
                    <label>{{ __('library.mode') }}
                        <select name="mode" class="sh-input">
                            @foreach(['style','direct'] as $mode)
                                <option value="{{ $mode }}" @selected($piece['mode']===$mode)>{{ __('library.'.$mode) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label @if($mangay) data-mangay @endif @if(($piece['mode']==='direct') !== $mangay) hidden @endif>
                        {{ $mangay ? __('library.mangay_start') : __('library.start') }}
                        <input name="start" type="number" class="sh-input" min="0" max="{{ max(0,$seconds-30) }}" required value="{{ $start }}">
                    </label>
                </form>
            @endif
            <form method="post" action="{{ $url }}" data-auto>
                @csrf
                <input type="hidden" name="action" value="move">
                <label>{{ __('library.move') }}
                    <select name="style" class="sh-input">
                        @if(!isset($available[$section]))<option selected disabled>{{ $tabs[$section] }}</option>@endif
                        @foreach($available as $key=>$label)
                            <option value="{{ $key }}" @selected($key===$section)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </form>
            <div class="actions end">
                @if($piece['state']==='approved')
                    <form method="post" action="{{ $url }}">@csrf<button name="action" value="reject" class="sh-btn sh-btn--ghost">{{ __('library.bad') }}</button></form>
                @endif
                <form method="post" action="{{ $url }}" data-confirm="{{ __('library.confirm') }}">
                    @csrf
                    <input type="hidden" name="confirm" value="">
                    <button name="action" value="delete" class="sh-btn sh-btn--danger">{{ __('internal_songs.delete') }}</button>
                </form>
            </div>
        </div>
    </details>
    @if($ready)
        <audio hidden data-music controls preload="none" aria-label="{{ __('library.music') }}" src="{{ route('admin.library.audio',[$id,'music']) }}"></audio>
        @if($piece['state']!=='approved')
            @if($piece['review'] ?? false)<p class="hint">{{ __('library.check') }}</p>@endif
            <form class="actions" method="post" action="{{ $url }}">
                @csrf
                <button name="action" value="approve" class="sh-btn sh-btn--primary">{{ __('library.good') }}</button>
                @if($state==='review')<button name="action" value="reject" class="sh-btn sh-btn--ghost">{{ __('library.bad') }}</button>@endif
            </form>
        @endif
    @endif
</section>
