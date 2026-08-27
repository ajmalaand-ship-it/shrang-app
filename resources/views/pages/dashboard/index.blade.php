@extends('layouts.app')
@section('title', 'My Clips')
@section('content')
<div class="sh-page-wrap sh-page-wrap--wide">

    <div class="dashboard-header">
        <div class="dashboard-header__text">
            <h1 class="sh-heading">{{ __('ui.dashboard.heading') }}</h1>
            <p class="sh-text-muted">{{ $clips->total() }} clip{{ $clips->total() !== 1 ? 's' : '' }}</p>
        </div>
        <a href="{{ route('create') }}" class="sh-btn sh-btn--primary">{{ __('ui.dashboard.create_new') }}</a>
    </div>

    <x-notice class="dashboard-notice" />

    {{-- Filter tabs --}}
    <div class="dashboard-filters">
        <a href="{{ route('dashboard', ['filter' => 'all']) }}" class="dashboard-filters__tab {{ $filter === 'all' ? 'dashboard-filters__tab--active' : '' }}">{{ __('ui.dashboard.filter_all') }} <span class="dashboard-filters__count">{{ $counts['all'] }}</span></a>
        <a href="{{ route('dashboard', ['filter' => 'ready']) }}" class="dashboard-filters__tab {{ $filter === 'ready' ? 'dashboard-filters__tab--active' : '' }}">{{ __('ui.dashboard.filter_ready') }} <span class="dashboard-filters__count">{{ $counts['ready'] }}</span></a>
        <a href="{{ route('dashboard', ['filter' => 'failed']) }}" class="dashboard-filters__tab {{ $filter === 'failed' ? 'dashboard-filters__tab--active' : '' }}">{{ __('ui.dashboard.filter_failed') }} <span class="dashboard-filters__count">{{ $counts['failed'] }}</span></a>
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
                    <a href="{{ route('create') }}" class="sh-btn sh-btn--primary">{{ __('ui.dashboard.empty_cta') }}</a>
                @endif
            </div>
        </div>
    @else
        <div class="dashboard-grid">
            @foreach($clips as $clip)
            @php
                $assets    = $clip->mediaAssets->keyBy('type');
                $cover     = $assets->get('cover_image');
                $audio     = $assets->get('song_audio') ?? $assets->get('bed_audio') ?? $assets->get('uploaded_audio');
                $reel      = $assets->get('reel_video');
                $langLabel = $langNames[$clip->language] ?? strtoupper($clip->language);
                $typeLabel = 'Song';
                if ($audio?->type === 'bed_audio')          $typeLabel = 'Bed Music';
                elseif ($audio?->type === 'uploaded_audio') $typeLabel = 'Uploaded';
            @endphp
            <div class="sh-card dashboard-clip">

                {{-- Cover preview --}}
                <a href="{{ route('studio.show', $clip) }}" class="dashboard-clip__cover-link">
                    @if($cover)
                        <img src="{{ $cover->delivery_url }}" alt="{{ $clip->display_title }}" class="dashboard-clip__cover-img">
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
                    <span class="dashboard-clip__hover-cta" aria-hidden="true">{{ __('ui.dashboard.open_studio') }} &rarr;</span>
                    <span class="dashboard-clip__title-overlay" dir="auto">{{ $clip->display_title }}</span>
                    <span class="dashboard-clip__dots-overlay" aria-hidden="true">
                        <span class="dashboard-dot {{ $audio ? 'dashboard-dot--on' : '' }}">{{ __('ui.dashboard.chip_audio') }}</span>
                        <span class="dashboard-dot {{ $cover ? 'dashboard-dot--on' : '' }}">{{ __('ui.dashboard.chip_cover') }}</span>
                        <span class="dashboard-dot {{ $reel ? 'dashboard-dot--on' : '' }}">{{ __('ui.dashboard.chip_reel') }}</span>
                    </span>
                </a>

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
                        <span class="sh-badge dashboard-clip__vis-badge dashboard-clip__vis-badge--{{ $clip->visibility }}">{{ ucfirst($clip->visibility) }}</span>
                    </div>
                    @if($clip->status === 'failed' && isset($failurePresentations[$clip->id]))
                        <p class="sh-text-muted">{{ __($failurePresentations[$clip->id]['reason_key']) }}</p>
                    @endif

                    {{-- Actions --}}

                </div>
            </div>
            @endforeach
        </div>
        <div class="dashboard-pagination">{{ $clips->links() }}</div>
    @endif

</div>
@endsection
