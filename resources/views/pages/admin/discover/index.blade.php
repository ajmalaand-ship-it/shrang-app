@extends('layouts.admin')
@section('title', __('showcase.title'))
@section('content')
@php
    $homepageTab = $tab === 'homepage';
    $pageParams = $homepageTab ? ['tab' => $tab, 'homepage' => $scope] : [];
    $sourceLabels = ['shrang' => __('showcase.shrang'), 'users' => __('showcase.users')];
@endphp

<div class="sh-stack" data-showcase
     data-reorder="{{ route('admin.discover.reorder') }}"
     data-homepage="{{ route('admin.discover.homepage') }}"
     data-scope="{{ $scope }}" data-saved="{{ __('showcase.saved') }}" data-error="{{ __('showcase.save_error') }}">
    <nav class="showcase-actions" aria-label="{{ __('showcase.title') }}">
        <a class="sh-btn {{ $homepageTab ? 'sh-btn--ghost' : 'sh-btn--primary' }}" href="{{ route('admin.discover.index') }}"
           @unless($homepageTab) aria-current="page" @endunless>{{ __('showcase.discover') }}</a>
        <a class="sh-btn {{ $homepageTab ? 'sh-btn--primary' : 'sh-btn--ghost' }}" href="{{ route('admin.discover.index', ['tab' => 'homepage']) }}"
           @if($homepageTab) aria-current="page" @endif>{{ __('showcase.homepage') }}</a>
        <span class="sh-text-muted" role="status" data-showcase-status>{{ session('success') }}</span>
    </nav>

    <div class="showcase-columns">
        <section class="sh-card">
            <h2 class="sh-card__header">{{ __('showcase.picker') }}</h2>
            <div class="sh-card__body sh-stack">
                <nav class="showcase-actions" aria-label="{{ __('showcase.source') }}">
                    @foreach($sourceLabels as $key => $label)
                        <a href="{{ route('admin.discover.index', $pageParams + ['source' => $key] + Arr::only($filters, ['language', 'search'])) }}"
                           class="sh-btn sh-btn--sm {{ $source === $key ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
                           @if($source === $key) aria-current="page" @endif>{{ __('showcase.source_count', ['source' => $label, 'count' => $counts[$key]]) }}</a>
                    @endforeach
                </nav>
                <form method="GET" action="{{ route('admin.discover.index') }}" class="showcase-actions">
                    @foreach($pageParams + ['source' => $source] as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label class="sh-label">{{ __('showcase.language') }}
                        <select name="language" class="sh-select">
                            <option value="">{{ __('showcase.all_languages') }}</option>
                            @foreach(Arr::except($scopes, ['world']) as $code => $label)
                                <option value="{{ $code }}" @selected(($filters['language'] ?? null) === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="sh-label">{{ __('showcase.search') }}
                        <input class="sh-input" type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}">
                    </label>
                    <button class="sh-btn sh-btn--ghost">{{ __('showcase.filter') }}</button>
                </form>

                <div class="showcase-grid">
                    @forelse($available as $clip)
                        @php
                            $audio = $clip->mediaAssets->firstWhere('type', 'song_audio');
                            $cover = $clip->mediaAssets->firstWhere('type', 'cover_image');
                            $onDiscover = $clip->visibility === 'public' && $clip->feature && !$clip->feature->is_blocked;
                        @endphp
                        <article class="sh-card showcase-song">
                            <div class="showcase-cover">
                                @if($cover)
                                    <img loading="lazy" src="{{ route('admin.discover.preview', $cover) }}" alt="">
                                @else
                                    <img loading="lazy" src="/favicons/shrang-mark-flat.png" class="showcase-cover-placeholder" alt="">
                                @endif
                                <button type="button" class="sh-btn sh-btn--sm sh-btn--primary" data-preview="{{ route('admin.discover.preview', $audio) }}"
                                        data-preview-title="{{ $clip->display_title }}"
                                        aria-label="{{ __('showcase.preview_title', ['title' => $clip->display_title]) }}">▶</button>
                            </div>
                            <div class="sh-card__body sh-stack sh-stack--sm">
                                <h3 class="sh-heading--sm" dir="auto">{{ $clip->display_title }}</h3>
                                <p class="sh-text-muted">{{ $scopes[$clip->language === 'fa' ? 'fa_af' : $clip->language] ?? strtoupper($clip->language) }}
                                    · {{ $audio->duration_seconds !== null ? __('showcase.duration', ['seconds' => $audio->duration_seconds]) : __('showcase.unknown_duration') }}
                                    · {{ in_array($clip->user->role, \App\Models\User::SHOWCASE_TEAM_ROLES, true) ? __('showcase.shrang_source') : $clip->user->name }}</p>
                                @if($homepageTab)
                                    <button type="button" class="sh-btn sh-btn--sm sh-btn--primary" data-place="{{ $clip->id }}"
                                            data-hero="{{ $clip->mediaAssets->contains('type', 'reel_video') ? '1' : '0' }}">{{ __('showcase.place') }}</button>
                                @else
                                    <form method="POST" action="{{ route('admin.discover.feature', $clip) }}" data-autosave>
                                        @csrf
                                        <button class="sh-btn sh-btn--sm {{ $onDiscover ? 'sh-btn--ghost' : 'sh-btn--primary' }}" @disabled($onDiscover)>
                                            {{ __($onDiscover ? 'showcase.on_discover' : 'showcase.add_discover') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @empty
                        <p class="sh-text-muted">{{ __('showcase.empty_picker') }}</p>
                    @endforelse
                </div>
                {{ $available->links() }}
            </div>
        </section>

        @if($homepageTab)
            <section class="sh-card">
                <h2 class="sh-card__header">{{ __('showcase.homepage') }}</h2>
                <div class="sh-card__body sh-stack">
                    <form method="GET" action="{{ route('admin.discover.index') }}" class="sh-stack sh-stack--sm">
                        <input type="hidden" name="tab" value="homepage">
                        <label class="sh-label">{{ __('showcase.page') }}
                            <select name="homepage" class="sh-select" data-homepage-scope>
                                @foreach($scopes as $code => $label)
                                    <option value="{{ $code }}" @selected($scope === $code)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </form>
                    <p class="sh-text-muted">{{ __('showcase.slot_hint') }}</p>
                    @foreach(['hero', 0, 1, 2, 3] as $position)
                        @php
                            $hero = $position === 'hero';
                            $slot = $slots->get($hero ? $selection['hero'] : ($selection['songs'][$position] ?? null));
                        @endphp
                        <div class="showcase-slot sh-stack sh-stack--sm" data-slot="{{ $position }}" data-song="{{ $slot?->id }}">
                            <label class="sh-label">
                                <input type="radio" name="showcase-slot" value="{{ $position }}" @checked($hero)>
                                {{ $hero ? __('showcase.hero') : __('showcase.slot', ['number' => $position + 1]) }}
                            </label>
                            <span dir="auto">{{ $slot?->display_title ?? __('showcase.fallback') }}</span>
                            @if($slot)
                                <button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" data-clear-slot="{{ $position }}">{{ __('showcase.remove') }}</button>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @else
            <section class="sh-card">
                <h2 class="sh-card__header">{{ __('showcase.live_list') }}</h2>
                <div class="sh-card__body sh-stack sh-stack--sm" data-showcase-order>
                    @forelse($featured as $feature)
                        <div class="showcase-slot showcase-order-row" data-order-id="{{ $feature->clip_id }}" draggable="true">
                            <span aria-hidden="true">⠿</span>
                            <span dir="auto">{{ $feature->clip->display_title }}</span>
                            <div class="showcase-actions">
                                <button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" data-move="up" aria-label="{{ __('showcase.move_up') }}" @disabled($loop->first)>↑</button>
                                <button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" data-move="down" aria-label="{{ __('showcase.move_down') }}" @disabled($loop->last)>↓</button>
                                <form method="POST" action="{{ route('admin.discover.unfeature', $feature->clip) }}" data-autosave>
                                    @csrf @method('DELETE')
                                    <button class="sh-btn sh-btn--sm sh-btn--ghost">{{ __('showcase.remove') }}</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="sh-text-muted">{{ __('showcase.empty_discover') }}</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>

    <div class="sh-card showcase-player" data-preview-panel hidden>
        <div class="sh-card__body showcase-actions">
            <strong data-playing-title dir="auto"></strong>
            <audio controls preload="none" data-showcase-audio aria-label="{{ __('showcase.preview') }}"></audio>
            <button class="sh-btn sh-btn--sm sh-btn--ghost" type="button" data-preview-close>{{ __('showcase.close') }}</button>
        </div>
    </div>
</div>
<script src="{{ asset('js/admin-showcase.js') }}?v={{ filemtime(public_path('js/admin-showcase.js')) }}" defer></script>
@endsection
