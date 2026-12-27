@extends('layouts.app')
@section('title', __('seo.dashboard_text_labels.title'))
@if($newStudio ?? false)
@section('head_extra')
@include('pages.studio.partials.actions-assets')
@include('pages.studio.partials.workspace-assets')
@endsection
@endif
@section('content')
<div class="sh-page-wrap sh-page-wrap--wide">

    @if($newStudio ?? false)
    <div class="ws-library">
        @include('pages.dashboard.tabs',['active'=>'songs'])
        <form class="ws-search" method="get">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <input class="sh-input" name="q" type="search" aria-label="{{ __('workspace.search') }}" placeholder="{{ __('workspace.search') }}" maxlength="120" value="{{ is_string(request('q'))?request('q'):'' }}">
            <a class="sh-btn sh-btn--primary" href="{{ \App\Services\InterfaceLinks::route('create') }}">{{ __('ui.dashboard.create_new') }}</a>
        </form>
    @else
    <div class="dashboard-header">
        <div class="dashboard-header__text">
            <h1 class="sh-heading">{{ __('ui.dashboard.heading') }}</h1>
            <p class="sh-text-muted">{{ \App\Services\ArabicCount::choice('ui.dashboard_text_labels.clip_count', $clips->total()) }}</p>
        </div>
        <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-btn sh-btn--primary">{{ __('ui.dashboard.create_new') }}</a>
    </div>

    @endif
    <x-notice class="dashboard-notice" />

    {{-- Filter tabs --}}
    <div class="dashboard-filters">
        <a href="{{ \App\Services\InterfaceLinks::route('dashboard', ['filter' => 'all']) }}" class="dashboard-filters__tab {{ $filter === 'all' ? 'dashboard-filters__tab--active' : '' }}">{{ __('ui.dashboard.filter_all') }} <span class="dashboard-filters__count">{{ $counts['all'] }}</span></a>
        <a href="{{ \App\Services\InterfaceLinks::route('dashboard', ['filter' => 'ready']) }}" class="dashboard-filters__tab {{ $filter === 'ready' ? 'dashboard-filters__tab--active' : '' }}">{{ __('ui.dashboard.filter_ready') }} <span class="dashboard-filters__count">{{ $counts['ready'] }}</span></a>
        <a href="{{ \App\Services\InterfaceLinks::route('dashboard', ['filter' => 'failed']) }}" class="dashboard-filters__tab {{ $filter === 'failed' ? 'dashboard-filters__tab--active' : '' }}">{{ __('ui.dashboard.filter_failed') }} <span class="dashboard-filters__count">{{ $counts['failed'] }}</span></a>
    </div>

    @if($clips->isEmpty())
        <div class="sh-card">
            <div class="sh-card__body dashboard-empty">
                <svg class="dashboard-empty__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                <p class="sh-heading--sm dashboard-empty__title">
                    @if($filter === 'ready') {{ __('ui.dashboard.empty_ready') }}
                    @elseif($filter === 'failed') {{ __('ui.dashboard.empty_failed') }}
                    @else {{ __('ui.dashboard.empty_all') }}
                    @endif
                </p>
                <p class="sh-text-muted dashboard-empty__sub">
                    @if($filter === 'ready') {{ __('ui.dashboard.empty_ready_sub') }}
                    @elseif($filter === 'failed') {{ __('ui.dashboard.empty_failed_sub') }}
                    @else {{ __('ui.dashboard.empty_all_sub') }}
                    @endif
                </p>
                @if($filter === 'all')
                    <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-btn sh-btn--primary">{{ __('ui.dashboard.empty_cta') }}</a>
                @endif
            </div>
        </div>
    @else
        <div class="{{ ($newStudio ?? false) ? 'ws-list' : 'dashboard-grid' }}">
            @foreach($clips as $clip)
            @php
                $assets    = $clip->filesUnavailable() ? collect() : $clip->mediaAssets->keyBy('type');
                $cover     = $assets->get('cover_image');
                $audio     = $assets->get('song_audio') ?? $assets->get('bed_audio') ?? $assets->get('uploaded_audio');
                $reel      = $assets->get('reel_video');
                $langLabel = $langNames[$clip->language] ?? (\App\Services\LanguageService::usesTranslatedInterface()
                    ? \App\Services\InterfaceFormat::named('ui.progress.languages.'.$clip->language, strtoupper($clip->language))
                    : strtoupper($clip->language));
                $typeLabel = $clip->isNarration() ? __('narration.name') : __('ui.media_display.song');
                if ($audio?->type === 'bed_audio')          $typeLabel = __('ui.product.background_music');
                elseif ($audio?->type === 'uploaded_audio') $typeLabel = __('ui.media_display.uploaded');
            @endphp
            @if($newStudio ?? false)
                @include('pages.dashboard.row')
                @continue
            @endif
            <div class="sh-card dashboard-clip">

                {{-- Cover preview --}}
                <a href="{{ \App\Services\InterfaceLinks::route('studio.show', $clip) }}" class="dashboard-clip__cover-link">
                    @if($cover)
                        <x-card-cover :cover="$cover" :eager="$loop->index < 2" :alt="$clip->display_title"
                            sizes="(max-width: 640px) 44vw, 300px" class="dashboard-clip__cover-img" />
                    @else
                        <div class="dashboard-clip__cover-placeholder">
                            <svg class="dashboard-clip__cover-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                        </div>
                    @endif
                    @if($clip->status === 'processing')
                        <div class="dashboard-clip__overlay">
                            <div class="sh-waveform">
                                @for($i=0;$i<5;$i++)<div class="sh-waveform__bar" style="animation-delay:{{ $i*0.15 }}s;height:{{ rand(30,90) }}%"></div>@endfor
                            </div>
                            <span class="dashboard-clip__overlay-label">{{ __('ui.dashboard.overlay_gen') }}</span>
                        </div>
                    @elseif($clip->status === 'failed')
                        <div class="dashboard-clip__overlay dashboard-clip__overlay--failed">
                            <span class="dashboard-clip__overlay-label">{{ __('ui.dashboard.overlay_failed') }}</span>
                        </div>
                    @endif
                    @if($clip->status === 'ready')
                        <span class="dashboard-clip__play" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="M8 5v14l11-7z"/></svg>
                        </span>
                    @endif
                    <span class="dashboard-clip__hover-cta" aria-hidden="true">{{ __('ui.dashboard.open_studio') }} {{ \App\Services\InterfaceFormat::navigationLabel('ui.dashboard_text_labels.rarr', true) }}</span>
                    <span class="dashboard-clip__title-overlay{{ ($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true)) ? ' sh-song-text' : '' }}"@if(($clip->language !== 'en' || in_array(app()->getLocale(), ['ur', 'fa', 'fa-ir', 'ar'], true))) lang="{{ str_replace('_', '-', $clip->language) }}"@endif dir="auto">{{ $clip->display_title }}</span>
                    @include('pages.studio.partials.version-label')
                    <span class="dashboard-clip__dots-overlay" aria-hidden="true">
                        <span class="dashboard-dot {{ $audio ? 'dashboard-dot--on' : '' }}">{{ __('ui.dashboard.chip_audio') }}</span>
                        <span class="dashboard-dot {{ $cover ? 'dashboard-dot--on' : '' }}">{{ __('ui.dashboard.chip_cover') }}</span>
                        <span class="dashboard-dot {{ $reel ? 'dashboard-dot--on' : '' }}">{{ __('ui.dashboard.chip_reel') }}</span>
                    </span>
                </a>
                @if(isset($clip->ai_metadata['owner_pronounce']) && \App\Services\OwnerSongs::enabled(auth()->user()))
                    <small class="sh-song-text">{{ __('song_edit.'.($clip->ai_metadata['owner_pronounce'] ? 'on' : 'off')) }}</small>
                @endif


                <div class="dashboard-clip__body">

                    {{-- Badges --}}
                    <div class="dashboard-clip__badges">
                        <span class="sh-badge sh-badge--lang">{{ $langLabel }}</span>
                        <span class="sh-badge">{{ $typeLabel }}</span>
                        @if($clip->status === 'processing')
                            <span class="sh-badge sh-badge--processing">{{ __('ui.dashboard.badge_processing') }}</span>
                        @elseif($clip->status === 'failed')
                            <span class="sh-badge sh-badge--failed">{{ __('ui.dashboard.badge_failed') }}</span>
                        @endif
                        @if(in_array($clip->id, $managed, true))
                        <span class="sh-badge dashboard-clip__vis-badge dashboard-clip__vis-badge--{{ $clip->visibility }}">{{ __('ui.clip_visibility.'.$clip->visibility) }}</span>
                        @endif
                    </div>

                    @if($clip->status === 'failed')
                        <p class="dashboard-clip__reason" dir="auto">{{ $failureReasons[$clip->id] ?? \App\Services\GenerationErrorCatalog::user('unexpected_error') }}</p>
                    @endif

                    <x-clip-file-expiry :clip="$clip" />
                    @if(in_array($clip->id, $managed, true))
                        @include('components.internal-visibility')
                    @endif

                </div>
            </div>
            @endforeach
        </div>
        <div class="dashboard-pagination">{{ $clips->links() }}</div>
    @endif

@if($newStudio ?? false)</div>@endif
</div>
@endsection
