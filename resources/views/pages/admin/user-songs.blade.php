@extends('layouts.admin')
@section('title', __('user_songs.title'))
@section('content')
<div class="sh-stack" data-admin-media-preview>
    <div class="showcase-actions">
        @php
            $params = \Illuminate\Support\Arr::only($filters, ['language', 'type', 'search']);
        @endphp
        @foreach(['' => __('user_songs.all'), 'done' => __('user_songs.statuses.done'), 'failed' => __('user_songs.statuses.failed')] as $status => $label)
            @php
                $selected = ($filters['status'] ?? '') === $status && empty($filters['reported']);
            @endphp
            <a href="{{ route('admin.user-songs.index', $params + ['status' => $status]) }}"
               class="sh-btn {{ $selected ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
               @if($selected) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        @if($reportCount)
            <a href="{{ route('admin.user-songs.index', $params + ['reported' => 1]) }}"
               class="sh-btn {{ empty($filters['reported']) ? 'sh-btn--ghost' : 'sh-btn--primary' }}"
               @if(!empty($filters['reported'])) aria-current="page" @endif>{{ __('user_songs.reported', ['count' => $reportCount]) }}</a>
            @if(!empty($filters['reported']))
                <a class="sh-btn sh-btn--ghost" href="{{ route('admin.moderation.reports') }}">{{ __('user_songs.manage_reports') }}</a>
            @endif
        @endif
    </div>
    <form method="GET" action="{{ route('admin.user-songs.index') }}" class="showcase-actions">
        @foreach(\Illuminate\Support\Arr::only($filters, ['status', 'reported']) as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <label class="sh-label">{{ __('user_songs.language') }}
            <select name="language" class="sh-select">
                <option value="">{{ __('user_songs.all_languages') }}</option>
                @foreach($languages as $code => $language)
                    <option value="{{ $code }}" @selected(($filters['language'] ?? null) === $code)>{{ $language['english'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="sh-label">{{ __('user_songs.type') }}
            <select name="type" class="sh-select">
                <option value="">{{ __('user_songs.all_types') }}</option>
                @foreach($types as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? null) === $type)>{{ __('user_songs.types.'.$type) }}</option>
                @endforeach
            </select>
        </label>
        <label class="sh-label">{{ __('user_songs.search') }}
            <input class="sh-input" type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}">
        </label>
        <button class="sh-btn sh-btn--ghost">{{ __('user_songs.filter') }}</button>
    </form>
    <div class="showcase-grid user-song-grid">
        @forelse($cards as $card)
            @php
                $status = $card['status'];
                $badge = match ($status) { 'done' => 'ready', 'failed' => 'failed', default => 'processing' };
                $label = $card['line'] !== '' ? $card['line'] : __('user_songs.no_lyrics');
                $seconds = $card['seconds'];
                $length = $seconds === null ? __('user_songs.unavailable') : ($seconds >= 60 && $seconds % 60 === 0
                    ? __('user_songs.minutes', ['count' => $seconds / 60]) : __('user_songs.seconds', ['count' => $seconds]));
            @endphp
            <article class="sh-card showcase-song user-song-card" data-user-song="{{ $card['id'] }}">
                <div class="showcase-cover">
                    @if($card['cover'])<img loading="lazy" src="{{ $card['cover'] }}" alt="">@endif
                    @if($card['play'])
                        <button type="button" class="sh-btn sh-btn--sm sh-btn--primary" data-preview="{{ $card['play'] }}"
                                data-preview-title="{{ $label }}" data-preview-video="{{ $card['video'] ? '1' : '0' }}"
                                aria-label="{{ __('user_songs.play') }}">▶</button>
                    @endif
                </div>
                <div class="sh-card__body sh-stack sh-stack--sm">
                    <span class="sh-badge sh-badge--status-{{ $badge }}">{{ __('user_songs.statuses.'.$status) }}</span>
                    <h2 class="sh-heading--sm" dir="auto">
                        <a class="user-song-job-link" title="{{ __('user_songs.job_details') }}" href="{{ route('admin.jobs.index', ['search' => $card['id']]) }}#job-{{ $card['id'] }}">{{ $label }}</a>
                    </h2>
                    <p class="sh-text-muted">{{ $card['language'] }} · {{ $length }} · {{ __('user_songs.types.'.$card['type']) }}
                        · <bdi>{{ $card['owner'] }}</bdi> · {{ $card['created'] }}</p>
                    @if($card['writer_source'])<p class="sh-text-muted">{{ __('create_smart.writer_chain') }}</p>@endif
                    @if($status === 'failed')<p class="sh-text-muted">{{ $card['reason'] }}</p>@endif
                </div>
            </article>
        @empty
            <p class="sh-text-muted">{{ __('user_songs.empty') }}</p>
        @endforelse
    </div>
    {{ $cards->links() }}
    @include('pages.admin.partials.media-preview', ['withVideo' => true])
</div>
@endsection
