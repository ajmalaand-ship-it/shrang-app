@php
    $studioClock = static fn($s) => $s < 60 ? __('ui.progress.length',['seconds'=>(int)$s]) : intdiv((int)$s,60).gmdate(':s',(int)$s);
@endphp
@foreach($tools['groups']??[] as $group=>$actions)
    @if($group==='longer' && $tools['full']) @continue @endif
    @foreach($group==='stems'?array_combine($actions,array_map(fn($a)=>[$a],$actions)):[$group=>$actions] as $panel=>$entries)
        <section class="sh-card sh-card__body preview-panel" data-change-panel id="change-{{ $panel }}" hidden>
            <button type="button" class="song-back" data-panel-back>‹ {{ __('workspace.back') }}</button>
            <h2>{{ in_array($panel,['instruments','isolate'])?__('preview.'.$panel):__('changes.'.$panel) }}</h2>
            @if($group==='music')
                <p>{{ __('preview.resing') }}</p><p>{{ __('preview.protected') }}</p>
            @endif
            @if($group==='part')
                @php $manual=in_array('passage',$entries,true); @endphp
                @if($manual)
                    @include('pages.studio.partials.excerpt',['player'=>'studioAudio','excerptTools'=>$tools,'markPart'=>true])
                @elseif(isset($tools['reason']) && $tools['reason']!=='incompatible')
                    <p>{{ __('changes.'.$tools['reason']) }}</p>
                @endif
                @php
                    $entries=array_values(array_filter(['passage','beginning','ending'],fn($key)=>in_array($key,$entries,true) && ($key!=='beginning' || ($tools['first_voice']??0)>=1)));
                @endphp
            @endif
            @foreach($entries as $action)
                @php
                    $selected=old('song_change')===$action;
                    $modes=match($group){
                        'part'=>$action==='passage'?['soft','strong','different','custom']:[$action==='ending'?'fade':'start_voice'],
                        'music'=>[...($tools['styles']?['style']:[]),'soft','lively','custom'],
                        default=>['']
                    };
                    if (in_array($action,$tools['local_only']??[],true)) $modes=$action==='ending'?['fade']:['start_voice'];
                    $wrap=$action!=='passage' && $group!=='music' && $group!=='stems';
                @endphp
                @if($wrap)
                <details name="studio-{{ $panel }}" @if($selected) open @endif>
                    <summary class="sh-btn sh-btn--ghost">@if($group==='part'){{ __('ui.pricing_live.free') }} · @endif{{ count($modes)===1 && $modes[0]!==''?__('preview.'.$modes[0]):(in_array($action,['prepend','extend_ending'])?__('preview.'.$action):__('changes.'.$action)) }}
                    </summary>
                @endif
                @foreach($modes as $direction)
                    @php
                        $local=in_array($direction,\App\Services\StudioPreview::CUTS,true);
                        $price=$local?0:$tools['price'];
                        $restore=$selected && old('direction','')===$direction;
                        $title=$direction?($direction==='style'?__('changes.style'):__('preview.'.$direction)):($action==='isolate'?__('preview.isolate'):(in_array($action,['prepend','extend_ending'])?__('preview.'.$action):__('changes.'.$action)));
                    @endphp
                    @if(count($modes)>1)
                    <details name="mode-{{ $action }}" @if($restore) open @endif>
                        <summary class="sh-btn sh-btn--ghost">{{ $title }}</summary>
                    @endif
                        <form method="post" action="{{ route('studio.audio.regenerate',$clip) }}">
                            @csrf
                            @if($action==='passage')
                                <input type="hidden" name="part_start">
                                <input type="hidden" name="part_end">
                            @endif
                            <input type="hidden" name="studio_preview" value="1">
                            <input type="hidden" name="submission_token" value="{{ Str::uuid() }}">
                            <input type="hidden" name="audio" value="{{ $audioAsset->id }}">
                            <input type="hidden" name="song_change" value="{{ $action }}">
                            <input type="hidden" name="direction" value="{{ $direction }}">
                            <input type="hidden" name="quoted_cost" value="{{ $price }}">
                            @if($group==='longer')
                                @if($action==='omitted')
                                    <p lang="{{ $clip->language }}" dir="auto" style="white-space:pre-line">{{ $tools['missing'] }}</p>
                                @elseif($action==='lines')
                                    <textarea lang="{{ $clip->language }}" dir="auto" name="detail" rows="4" class="sh-input" required maxlength="5000" aria-label="{{ $title }}">{{ $restore?old('detail'):(session('studio_restore.action')===$action?session('studio_restore.detail'):'') }}</textarea>
                                @endif
                                @php
                                    $now=(int)$audioAsset->duration_seconds;
                                    $increments=array_unique(array_map(fn($n)=>min(300-$now,$n),[15,30,60]));
                                    $target=(int)($restore?old('target'):$now+($increments[1]??$increments[0]));
                                    if (!in_array($target-$now,$increments,true)) $target=$now+$increments[0];
                                @endphp
                                <div data-increment>
                                    @foreach($increments as $extra)
                                    <button type="button" class="sh-btn sh-btn--ghost" data-total="{{ $now+$extra }}" aria-pressed="{{ $target===$now+$extra?'true':'false' }}">+{{ in_array($extra,[15,30,60])?__('preview.plus'.$extra):$studioClock($extra) }}</button>
                                    @endforeach
                                </div>
                                <input type="hidden" name="target" value="{{ $target }}">
                                <bdi dir="ltr">{{ $studioClock($now) }} → <span data-length-after data-seconds-label="{{ __('ui.progress.length',['seconds'=>'__n__']) }}">{{ $studioClock($target) }}</span></bdi>
                            @elseif($direction==='custom')
                                <textarea dir="auto" class="sh-input" name="detail" required maxlength="500" aria-label="{{ $title }}">{{ $restore?old('detail'):'' }}</textarea>
                            @elseif($direction==='style')
                                <select data-shrang-select class="sh-input" name="detail" aria-label="{{ $title }}" required>
                                    @foreach($tools['styles'] as $key=>$styleLabel)<option value="{{ $key }}" @selected($restore && old('detail')===$key)>{{ $styleLabel }}</option>@endforeach
                                </select>
                            @elseif($group==='instruments' || $action==='isolate')
                                @foreach($action==='swap'?['detail','other']:['detail'] as $field)
                                    <label>{{ $action==='swap'?__('changes.'.($field==='detail'?'remove':'add')):$title }}
                                        <input class="sh-input" name="{{ $field }}" readonly required maxlength="45" value="{{ $restore?old($field):'' }}" dir="auto">
                                    </label>
                                    <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                                        @foreach(($action==='add' || $field==='other' ? $tools['available_instruments'] : $tools['instruments']) as $name)
                                            <button class="sh-btn sh-btn--ghost sh-btn--sm" type="button" data-instrument="{{ $field }}" data-name="{{ $name }}">{{ __('instruments.'.$name) }}</button>
                                        @endforeach
                                    </div>
                                @endforeach
                            @endif
                            <button type="submit" class="sh-btn sh-btn--primary">{{ __('preview.go') }} · {{ $creditLabel($price) }}</button>
                        </form>
                    @if(count($modes)>1)</details>@endif
                @endforeach
                @if($wrap)</details>@endif
            @endforeach
        </section>
    @endforeach
@endforeach
