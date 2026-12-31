@php
    $panels=[
        'change'=>['longer','part','music','instruments'],
        'create'=>['another','instrumental','vocals','isolate'],
        'picture'=>['cover','reel','download'],
    ];
    $titles=['another'=>__('preview.version_title'),'cover'=>__('preview.cover_title'),'reel'=>__('preview.reel_title'),
        'download'=>__('ui.common.download'),'isolate'=>__('preview.isolate'),'instruments'=>__('preview.instruments')];
    $charges=['another'=>$regenerationCost,'cover'=>$freeRetry?0:$coverNewCost,'reel'=>null,'download'=>0];
    $targets=['another'=>'studio-audio-regenerate','cover'=>'studio-cover','reel'=>'studio-reel-creation'];
@endphp
<section aria-labelledby="studio-next-title" class="preview-list" data-studio-preview data-credit-owner="{{ hash('sha256', auth()->id().'|'.$clip->id) }}">
    @if(!empty($clip->generationJobs()->find($audioAsset->generation_job_id)?->request_metadata['studio_old_singer']))
        <p role="status">{{ __('songs.old') }} · {{ __('songs.fallback') }}</p>
    @endif
    @foreach($errors->all() as $message)<p role="alert">{{ $message }}</p>@endforeach
    @foreach($panels as $heading=>$items)
        <h2 @if($loop->first) id="studio-next-title" @endif>{{ __('preview.'.$heading) }}</h2>
        <div class="song-improvements">
            @if($heading==='change' && ($tools['reason']??null)==='incompatible')
                @php $previous=\App\Services\StudioPreview::earlierNative($clip); @endphp
                @if(!$previous)<p>{{ __('changes.incompatible') }}</p>@else
                    <form method="post" action="{{ route('studio.earlier',[$clip,$previous]) }}">
                        @csrf
                        <p>{{ __('preview.previous_audio') }}</p>
                        <button class="sh-btn sh-btn--ghost" data-native-restore>{{ __('song_edit.back') }} · {{ \App\Services\InterfaceFormat::date($previous->created_at,'M j, Y H:i') }}</button>
                    </form>
                @endif
            @endif
            @foreach($items as $item)
                @php
                    $on=match($item) {
                        'another'=>$canRegenerate && filled($clip->lyrics_input),
                        'reel'=>!$reelPending,'cover'=>true,'download'=>(bool)$audioDownload,
                        'instrumental','vocals','isolate'=>in_array($item,$tools['groups']['stems']??[],true),
                        default=>!empty($tools['groups'][$item])
                    };
                    $cost=array_key_exists($item,$charges)?$charges[$item]:($tools['price']??0);
                @endphp
                @if($on && !($item==='longer' && $tools['full']))
                    @include('pages.studio.partials.change-card',[
                        'panel'=>$targets[$item]??'change-'.$item,'title'=>$titles[$item]??__('changes.'.$item),
                        'description'=>__('preview.'.match($item){'instruments'=>'instrument','music'=>'resing','isolate'=>'solo',default=>$item}),
                        'price'=>$item==='part' && !array_diff($tools['groups']['part'],$tools['local_only'])?$creditLabel(0):$creditLabel($cost),'charge'=>0,'icon'=>match($item){'cover'=>'picture','reel'=>'video','longer'=>'plus','part'=>'pencil','another'=>'refresh',default=>$item}])
                @else
                    @php
                        $why=match(true) {
                            !empty($tools['voice_only']) && in_array($item,['instruments','instrumental','isolate'],true)=>__('automatic.no_music'),
                            $item==='reel'=>__('ui.create_v2.option_unavailable'),
                            $item==='another' && !filled($clip->lyrics_input)=>__('preview.no_words'),
                            in_array($item,['another','download'],true)=>__('ui.create_v2.option_unavailable'),
                            ($tools['reason']??null)==='incompatible'=>__('preview.unavailable_version'),
                            isset($tools['reason'])=>__('changes.'.$tools['reason']),
                            $item==='longer' && $tools['full']=>__('changes.full'),
                            $item==='isolate' && empty($tools['instruments'])=>__('preview.unknown_instrument'),
                            default=>__('ui.create_v2.option_unavailable')
                        };
                    @endphp
                    <div class="song-studio-change-card" data-unavailable="{{ $item }}">
                        <span class="song-studio-change-card__copy"><strong>{{ $titles[$item]??__('changes.'.$item) }}</strong><span>{{ $why }}</span></span>
                    </div>
                @endif
            @endforeach
        </div>
    @endforeach
</section>
<div id="change-download" class="studio-secondary-actions sh-card sh-card__body preview-panel" data-change-panel hidden>
    <button type="button" class="song-back" data-panel-back>‹ {{ __('workspace.back') }}</button>
    @include('pages.studio.partials.downloads')
    @include('pages.studio.partials.caption')
</div>
@php
    $siblings=\App\Models\Clip::where('user_id',auth()->id())->where('status','ready')->where('moderation_status','active')
        ->where('ai_metadata->version_source',$clip->id)->whereNull('ai_metadata->studio_draft')->latest()->get();
@endphp
@foreach($siblings as $sibling)
    @php
        if ($sibling->filesUnavailable()) continue;
        $track=$sibling->mediaAssets()->where('user_id',auth()->id())->where('type','song_audio')->where('is_primary',true)->where('lifecycle_status','ready')->where('is_temp',false)->first();
        if (!$track) continue;
        $trackMeta=$sibling->generationJobs()->find($track->generation_job_id)?->request_metadata??[];
        $kind=$trackMeta['song_change']??'another';
        $trackTools=in_array($kind,\App\Services\StudioPreview::STEMS,true) && ($trackMeta['studio_change']['old']??null)===$audioAsset->id ? $tools : [];
    @endphp
    <article class="sh-card sh-card__body preview-panel" data-saved-recording>
        <a class="sh-btn sh-btn--ghost" href="{{ route('studio.show',$sibling) }}">{{ in_array($kind,\App\Services\StudioPreview::STEMS,true)?__('changes.'.$kind):__('song_edit.another') }} · {{ \App\Services\InterfaceFormat::date($sibling->created_at,'M j, Y H:i') }}</a>
        @include('pages.studio.partials.version-player',['recording'=>$track])
        @if($sibling->allow_download)
            <a class="sh-btn sh-btn--ghost" download href="{{ $track->download_url }}">{{ __('ui.common.download') }} · MP3</a>
            @include('pages.studio.partials.excerpt',['audioAsset'=>$track,'player'=>'version-'.$track->id,'excerptTools'=>$trackTools])
        @endif
        @include('pages.studio.partials.remove',['clip'=>$sibling])
    </article>
@endforeach
<style>
.ws-song .preview-list #studio-next-title{position:static;clip-path:none;clip:auto;width:auto;height:auto;overflow:visible;white-space:normal;margin-block:1rem .25rem}
.preview-panel details,.preview-panel summary{scroll-margin-block:6rem}
.preview-panel [data-increment]{display:flex;gap:.5rem;flex-wrap:wrap}
.preview-panel [aria-pressed=true]{border-color:var(--sh-orange);color:var(--sh-orange)}

.preview-list,.preview-list .song-improvements,.preview-panel,.preview-panel form,.preview-panel label,.preview-panel details[open]{display:grid;gap:.8rem;min-width:0;grid-template-columns:minmax(0,1fr)}
.preview-list,.preview-panel{scroll-margin-block:5rem;margin-block:1rem;overflow-wrap:anywhere}
.preview-panel[hidden]{display:none}
.preview-list h2{font-size:1.1rem;margin:.7rem 0 0}
.preview-list button,.preview-panel .sh-btn,.preview-panel summary{white-space:normal;height:auto;min-height:44px;overflow-wrap:anywhere;max-width:100%}
.preview-panel .sh-input{width:100%;min-width:0}
.preview-panel summary{scroll-margin-block:100px;cursor:pointer;list-style:none}
.preview-panel details[open]>summary,.preview-panel details[open]>details{margin-bottom:.75rem}
.preview-list .song-studio-change-card{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:.55rem;text-align:start;width:100%;padding:.8rem}
.preview-list .song-studio-change-card__copy{display:grid;white-space:normal;line-height:1.5}
.preview-list .song-studio-change-card__price{max-width:6em;font-size:.85rem}
.preview-list .song-studio-change-card__copy>span{font-weight:400;font-size:.9rem}
.preview-panel [lang=ps],html[lang=ps] [data-compact] :is(input,textarea,summary,button,select,h2,p){font-family:Vazirmatn,sans-serif}
@media(min-width:760px){.preview-list .song-improvements{grid-template-columns:repeat(2,minmax(0,1fr))}.preview-list :is(h2,p){grid-column:1/-1}}
</style>
