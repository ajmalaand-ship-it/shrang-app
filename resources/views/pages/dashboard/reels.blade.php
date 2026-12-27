@extends('layouts.app')
@section('title',__('workspace.reels'))
@section('head_extra')
@include('pages.studio.partials.actions-assets')
@include('pages.studio.partials.workspace-assets')
@endsection
@section('content')
<div class="sh-page-wrap ws-library">
    @include('pages.dashboard.tabs',['active'=>'reels'])
    <x-notice />
    <div class="ws-grid">
        @forelse($reels as $clip)
            @php
                $media = $clip->filesUnavailable() ? collect() : $clip->mediaAssets;
                $cover = $media->firstWhere('type', 'cover_image');
                $reel = $clip->reel_state === 'ready' ? $media->firstWhere('id', $clip->reel_item) : null;
                $url = \App\Services\InterfaceLinks::route('studio.show',$clip);
            @endphp
            @if($reel)
                @include('pages.studio.partials.reel-player',['inLibrary'=>true])
            @else
                <a class="ws-tile" href="{{ in_array($clip->reel_state,['pending','running']) ? route('progress.show',$clip->reel_item) : $url }}">
                    <img loading="lazy" alt="" src="{{ $cover ? \App\Services\CardCover::url($cover,480) : asset('images/default-reel-bg.png') }}">
                    <span class="ws-state">{{ __($clip->reel_state==='failed'?'ui.errors.error_render_failed':($clip->filesUnavailable()?'ui.dashboard.open_studio':'ui.studio.creating_reel')) }}</span>
                    <strong class="sh-song-text" dir="auto">{{ $clip->display_title }}</strong>
                </a>
            @endif
        @empty
            <div class="ws-empty sh-card sh-card__body">
                <p>{{ __('workspace.empty') }}</p>
                <a class="sh-btn sh-btn--primary" href="{{ \App\Services\InterfaceLinks::route('dashboard') }}">{{ __('workspace.songs') }}</a>
            </div>
        @endforelse
    </div>
    {{ $reels->links() }}
</div>
@endsection
