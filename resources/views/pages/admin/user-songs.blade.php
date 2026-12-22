@extends('layouts.admin')
@section('title', __('user_songs.title'))
@section('content')
@include('pages.admin.partials.song-styles')
<div class="sh-stack" data-admin-media-preview>
    <div class="showcase-actions">
        <a class="sh-btn sh-btn--ghost" href="{{ route('admin.user-songs.index', $internal ? [] : ['internal' => 1]) }}">
            {{ $internal ? __('user_songs.title') : __('internal_songs.title') }}
        </a>
        @if($internal)<strong>{{ __('internal_songs.title') }}</strong>@endif
    </div>
    <div class="showcase-actions">
        @php
            $params = \Illuminate\Support\Arr::only($filters, ['language', 'type', 'search', 'internal']);
        @endphp
        @foreach(['public','private','indexed'] as $filter)
            <a href="{{ route('admin.user-songs.index', $params + ['publication' => $filter]) }}" class="sh-btn {{ ($filters['publication'] ?? null) === $filter ? 'sh-btn--primary' : 'sh-btn--ghost' }}">{{ __('publication.'.$filter) }}</a>
        @endforeach
        @foreach(['' => __('user_songs.all'), 'done' => __('user_songs.statuses.done'), 'failed' => __('user_songs.statuses.failed')] as $status => $label)
            @php
                $selected = ($filters['status'] ?? '') === $status && empty($filters['reported']) && empty($filters['publication']);
            @endphp
            <a href="{{ route('admin.user-songs.index', $params + ['status' => $status]) }}"
               class="sh-btn {{ $selected ? 'sh-btn--primary' : 'sh-btn--ghost' }}"
               @if($selected) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <a href="{{ route('admin.user-songs.index', $params + ['reported' => 1]) }}"
           class="sh-btn {{ empty($filters['reported']) ? 'sh-btn--ghost' : 'sh-btn--primary' }}"
           @if(!empty($filters['reported'])) aria-current="page" @endif>{{ __('user_songs.reported', ['count' => $reportCount]) }}</a>
        <a class="sh-btn sh-btn--ghost" href="{{ route('admin.moderation.reports') }}">{{ __('user_songs.manage_reports') }}</a>
    </div>
    <form method="GET" action="{{ route('admin.user-songs.index') }}" class="showcase-actions">
        @foreach(\Illuminate\Support\Arr::only($filters, ['status', 'reported', 'internal', 'publication']) as $name => $value)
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
    @if($internal)
        <form id="internal-actions" method="POST" action="{{ route('admin.user-songs.bulk') }}" class="showcase-actions">
            @csrf
            <label><input type="checkbox" onchange="document.querySelectorAll('[data-internal-song]').forEach(el => el.checked = this.checked)"> {{ __('internal_songs.all') }}</label>
            @foreach(['public', 'private', 'delete'] as $action)
                <button type="submit" class="sh-btn sh-btn--ghost" name="action" value="{{ $action }}"
                    @if($action === 'delete') onclick="if (!window.confirm(this.dataset.warning)) return false; this.form.elements.confirm.value='1'" data-warning="{{ __('internal_songs.confirm') }}" @endif>{{ __('internal_songs.'.$action) }}</button>
            @endforeach
            <input type="hidden" name="confirm" value="0">
        </form>
    @endif
    <div class="showcase-grid user-song-grid">
        @forelse($cards as $card)
            @php
                $status = $card['status'];
                $badge = match ($status) { 'done' => 'ready', 'failed' => 'failed', default => 'processing' };
                $detail = route('admin.user-songs.show', ['job' => $card['id']] + ($internal ? ['internal' => 1] : []));
            @endphp
            <article class="sh-card showcase-song user-song-card" data-user-song="{{ $card['id'] }}">
                @include('pages.admin.partials.song-cover')
                <div class="sh-card__body sh-stack sh-stack--sm">
                    <h2 class="song-title" dir="auto"><a class="user-song-job-link" href="{{ $detail }}">{{ $card['title'] }}</a></h2>
                    <div class="song-info">{{ $card['language'] }} · {{ $card['duration'] }}</div>
                    <div class="song-info sh-text-muted"><bdi>{{ $card['owner'] }}</bdi> · {{ $card['created'] }}</div>
                    <div class="song-tags">
                        <span class="sh-badge sh-badge--status-{{ $badge }}">{{ __('user_songs.statuses.'.$status) }}</span>
                        @if($card['visibility'])
                            <span class="sh-badge">{{ __('ui.clip_visibility.'.$card['visibility']) }}</span>
                        @endif
                        @if($card['managed'])
                            <label><input data-internal-song form="internal-actions" type="checkbox" name="clips[]" value="{{ $card['managed'] }}" aria-label="{{ $card['title'] }}"></label>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <p class="sh-text-muted">{{ __('user_songs.empty') }}</p>
        @endforelse
    </div>
    {{ $cards->links() }}
    @include('pages.admin.partials.media-preview', ['tracks' => collect($cards->items())->whereNotNull('play')])
</div>
@endsection
