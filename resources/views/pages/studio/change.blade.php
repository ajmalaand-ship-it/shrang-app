@extends('layouts.app')
@section('title', __('studio_change.ready'))
@section('head_extra')
<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v={{ filemtime(public_path('css/studio.css')) }}">
<script src="{{ asset('js/song-studio.js') }}?v={{ filemtime(public_path('js/song-studio.js')) }}" defer></script>
@endsection
@section('content')
@php
    $action = $data['action'];
    $audit=$job->request_metadata['studio_audit']??[];
    $separate=!empty($job->request_metadata['studio_preview']) && \App\Services\StudioChange::both($action);
    $label = match($action) {
        'passage'=>__('changes.part'),
        'start_voice','fade','prepend','extend_ending','isolate'=>__('preview.'.$action),
        'another' => __('song_edit.another'),
        'cover' => __('ui.covers.new_cover'),
        default => __('changes.'.$action),
    };
@endphp
<main class="version-choice studio-wrap song-studio" data-song-page data-private>
    <a class="song-back" href="{{ route('studio.show',$clip) }}">‹ {{ __('workspace.back') }}</a>
    <h1>{{ $label }}</h1>
    @if(!empty($job->retry_request['input']['detail']))
        <p class="sh-song-text" lang="{{ str_replace('_','-',$clip->language) }}" data-song-copy dir="auto">{{ $job->retry_request['input']['detail'] }}</p>
    @endif
    <p class="sh-song-text" lang="{{ str_replace('_','-',$clip->language) }}" data-song-copy dir="auto">{{ $clip->display_title }}</p>
    @if(auth()->user()->isAdmin() && $action==='fix')
        @foreach($data['skipped'] ?? [] as $line=>$why)
            <p role="alert">{{ ($why==='unchanged' ? $line.' · '.__('changes.unchanged') : __('changes.cannot',['line'=>$line])) }} @if($why==='place'){{ __('changes.mark') }}@endif</p>
        @endforeach
        @foreach($data['ranges'] ?? [] as $line=>$times)
            <button type="button" class="sh-btn sh-btn--ghost" data-listen-change="{{ max(0,$times[0]-5) }}">{{ __('changes.hear') }} · {{ $line }}</button>
        @endforeach
    @endif
    @if(($job->request_metadata['carried_lines']??true)===false)<p role="alert">{{ __('changes.lose') }}</p>@endif
    @if($job->request_metadata['studio_check']['small']??false)<p role="alert">{{ __('preview.small') }}</p>@endif
    @if($audit['local']??false)
        @include('pages.studio.partials.local-warning')
    @endif
    @if($audit['outside']??false)<p role="alert">{{ __(in_array($action,['lines','omitted','extend_ending','prepend'])?'preview.changed':'preview.outside') }}</p>@endif
    @if($action!=='cover' && !$separate && $action!=='fix')
        <button type="button" class="sh-btn sh-btn--ghost" data-listen-change="{{ max(0,($audit['at']??0)-1) }}" data-finish="{{ ($audit['end']??(($audit['at']??0)+10))+1 }}">{{ __('preview.hear') }}</button>
    @endif
    <div class="versions @if($action === 'cover') pictures @endif">
    @foreach(['old'=>$old,'new'=>$new] as $key=>$asset)
        <section class="sh-card sh-card__body">
            <h2>{{ __('song_edit.'.$key) }}</h2>
            @if(!$asset)
                <p>{{ __('ui.studio.no_cover_yet') }}</p>
            @elseif($action === 'cover')
                <img src="{{ route('studio.cover.preview',[$clip,$asset]) }}" alt="{{ __('song_edit.'.$key) }}">
            @else
                @include('pages.studio.partials.version-player',['recording'=>$asset])
            @endif
        </section>
    @endforeach
    </div>
    @if($action!=='cover')
        <script>
        document.querySelectorAll('[data-listen-change]').forEach(button=>button.addEventListener('click',()=>{
            const players=document.querySelectorAll('[data-version-audio]');
            for(const player of players){
                player.pause();
                player.currentTime=Number(button.dataset.listenChange);
            }
            if (button.dataset.finish) {
                const old=players[0], next=players[1];
                let switched=false;
                const playNext=()=>{
                    if(switched) return;
                    switched=true;
                    old.ontimeupdate=old.onended=null;
                    old.pause();
                    next.play().catch(()=>{});
                };
                old.onended=playNext;
                old.ontimeupdate=()=>{if(old.currentTime>=Number(button.dataset.finish))playNext()};
                next.ontimeupdate=()=>{if(next.currentTime>=Number(button.dataset.finish)){next.pause(); next.ontimeupdate=null}};
            }
            players[0].play().catch(()=>{});
        }));
        </script>
    @endif
    @if($data['lines'])
        <details open><summary class="sh-btn sh-btn--ghost">{{ __('studio_change.changes') }}</summary>
        @foreach($data['lines'] as $row)
            <p class="sh-song-text edit-difference" lang="{{ str_replace('_','-',$clip->language) }}" data-song-copy>{{ $row['index']+1 }} · @if($row['old'] === $row['new']){{ __('studio_change.pronounce') }} · @else<bdi>{{ $row['old'] }}</bdi> → @endif <strong dir="auto">{{ $row['new'] }}</strong></p>
        @endforeach
        </details>
    @endif
    <form method="post" action="{{ route('studio.change',$job) }}">@csrf
        @if($separate)
            <button class="sh-btn sh-btn--primary" name="choice" value="both">{{ __('preview.keep') }}</button>
            <button class="sh-btn sh-btn--ghost" name="choice" value="old">{{ __('preview.discard') }}</button>
        @else
        <button class="sh-btn sh-btn--primary" name="choice"  value="new">{{ __('song_edit.keep_new') }}</button>
        <button class="sh-btn sh-btn--ghost" name="choice" value="old">{{ __('song_edit.keep_old') }}</button>
        @if(\App\Services\StudioChange::both($action))
            <button class="sh-btn sh-btn--ghost" name="choice" value="both">{{ __('studio_change.both') }}</button>
        @endif
        @endif
    </form>
</main>
<style>
.version-choice{max-width:780px;margin:auto;padding:16px;overflow-wrap:anywhere}
.version-choice .versions,.version-choice form{display:grid;gap:12px;margin:16px 0}
.version-choice .pictures{grid-template-columns:repeat(2,minmax(0,1fr))}
.version-choice .pictures img{max-height:48dvh;object-fit:contain}
.version-choice section{min-width:0;padding:14px}
.version-choice h2{font-size:1rem;margin:0 0 12px}
.version-choice img{width:100%;display:block}
.version-choice form button{min-height:48px;white-space:normal}
@media(min-width:650px){.version-choice .versions{grid-template-columns:1fr 1fr}}
</style>

@endsection
