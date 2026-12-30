@foreach($tools['groups']??[] as $group=>$actions)
    @if($group==='longer' && $tools['full']) @continue @endif
    @foreach($group==='stems'?array_combine($actions,array_map(fn($a)=>[$a],$actions)):[$group=>$actions] as $panel=>$entries)
        <section class="sh-card sh-card__body preview-panel" data-change-panel id="change-{{ $panel }}" hidden>
            <button type="button" class="song-back" data-panel-back>‹ {{ __('workspace.back') }}</button>
            <h2>{{ in_array($panel,['instruments','isolate'])?__('preview.'.$panel):__('changes.'.$panel) }}</h2>
            @if($group==='music')
                <p>{{ __('changes.warning') }}</p><p>{{ __('preview.protected') }}</p>
            @endif
            @if($group==='longer')
                <p>{{ __('preview.time') }} · <bdi>{{ gmdate('i:s',$audioAsset->duration_seconds) }} → <span data-length-after></span></bdi></p>
            @endif
            @foreach($entries as $action)
                @php
                    $selected=old('song_change')===$action;
                    $modes=match($group){
                        'part'=>['soft','strong','different','custom',...($action==='beginning' && ($tools['cues'][0]['start']??0)>=1?['start_voice']:[]),...($action==='ending'?['fade']:[])],
                        'music'=>[...($tools['styles']?['style']:[]),'soft','lively','custom'],
                        default=>['']
                    };
                    $wrap=$group!=='music' && $group!=='stems';
                @endphp
                @if($wrap)
                <details @if($selected) open @endif>
                    <summary class="sh-btn sh-btn--ghost">{{ in_array($action,['prepend','extend_ending'])?__('preview.'.$action):__('changes.'.$action) }}
                        @if(isset($tools['sections'][$action])) · <bdi>{{ gmdate('i:s',$tools['sections'][$action][0]) }} – {{ gmdate('i:s',$tools['sections'][$action][1]) }}</bdi> @endif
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
                    <details @if($restore) open @endif>
                        <summary class="sh-btn sh-btn--ghost">{{ $title }}</summary>
                    @endif
                        <form method="post" action="{{ route('studio.audio.regenerate',$clip) }}">
                            @csrf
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
                                <label>{{ __('preview.length') }}<input class="sh-input" type="number" inputmode="numeric" name="target" required min="{{ $audioAsset->duration_seconds+1 }}" max="300" value="{{ $restore?old('target'):min(300,$audioAsset->duration_seconds+30) }}"></label>
                            @elseif($direction==='custom')
                                <textarea dir="auto" class="sh-input" name="detail" required maxlength="500" aria-label="{{ $title }}">{{ $restore?old('detail'):'' }}</textarea>
                            @elseif($direction==='style')
                                <select data-shrang-select class="sh-input" name="detail" aria-label="{{ $title }}" required>
                                    @foreach($tools['styles'] as $key=>$styleLabel)<option value="{{ $key }}" @selected($restore && old('detail')===$key)>{{ $styleLabel }}</option>@endforeach
                                </select>
                            @elseif($group==='instruments' || $action==='isolate')
                                @foreach($action==='swap'?['detail','other']:['detail'] as $field)
                                    <label>{{ $action==='swap'?__('changes.'.($field==='detail'?'remove':'add')):$title }}
                                        <input class="sh-input" name="{{ $field }}" required maxlength="45" value="{{ $restore?old($field):'' }}" dir="auto">
                                    </label>
                                    <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                                        @foreach($tools['instruments'] as $name)
                                            <button class="sh-btn sh-btn--ghost sh-btn--sm" type="button" data-instrument="{{ $field }}">{{ __('instruments.'.$name) }}</button>
                                        @endforeach
                                    </div>
                                @endforeach
                            @endif
                            <button type="submit" class="sh-btn sh-btn--primary">{{ $title }} · {{ $creditLabel($price) }}</button>
                        </form>
                    @if(count($modes)>1)</details>@endif
                @endforeach
                @if($wrap)</details>@endif
            @endforeach
        </section>
    @endforeach
@endforeach
