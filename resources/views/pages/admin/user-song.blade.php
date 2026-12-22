@extends('layouts.admin')
@section('title', __('user_songs.title'))
@section('content')
@include('pages.admin.partials.song-styles')
<style>
.song-review{overflow-wrap:anywhere}
.song-review .song-summary{display:grid;grid-template-columns:minmax(180px,28%) minmax(0,1fr);gap:24px;align-items:start}
.song-summary .song-art{border-radius:14px}
.song-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(135px,100%),1fr));gap:16px;margin:0}
.song-facts dt{color:var(--sh-text-muted);font-size:.82rem}
.song-facts dd{margin:5px 0 0}
.song-texts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:start}
.song-review pre{font:inherit;line-height:1.9;margin:0;white-space:pre-wrap;overflow-wrap:anywhere}
.song-review .showcase-player{position:static}
@media(max-width:780px){.song-review .song-summary,.song-texts{grid-template-columns:minmax(0,1fr)}}
</style>
@php
    $scope = $internal ? ['internal' => 1] : [];
    $unknown = __('user_songs.unknown');
    $facts = ['language' => $card['language'], 'style' => $style, 'voice' => $voice, 'length' => $card['duration'],
        'model' => $model, 'credits' => $job->credits_charged];
@endphp
<div class="song-review sh-stack" data-admin-media-preview>
    <div class="showcase-actions">
        <a class="sh-btn sh-btn--ghost" href="{{ route('admin.user-songs.index', $scope) }}">← {{ __('user_songs.title') }}</a>
        <a href="{{ route('admin.users.show', $job->user_id) }}"><bdi>{{ $card['owner'] }}</bdi></a>
        <a href="{{ route('admin.jobs.index', ['search' => $job->id]) }}#job-{{ $job->id }}">{{ __('user_songs.job_details') }}</a>
    </div>
    <section class="sh-card">
        <div class="sh-card__body song-summary">
            @include('pages.admin.partials.song-cover')
            <div class="sh-stack">
                <h1 class="sh-heading" dir="auto">{{ $card['title'] }}</h1>
                <div class="song-tags">
                    <span class="sh-badge">{{ __('user_songs.types.'.$card['type']) }}</span>
                    <span class="sh-badge">{{ __('user_songs.statuses.'.$card['status']) }}</span>
                    @if($card['visibility'])<span class="sh-badge">{{ __('ui.clip_visibility.'.$card['visibility']) }}</span>@endif
                    <span class="sh-badge">{{ __('user_songs.'.$indexState) }}</span>
                    <time class="sh-text-muted">{{ $job->created_at?->format('Y-m-d H:i') }}</time>
                </div>
                @if($card['status'] === 'failed')
                    <p class="sh-notice sh-notice--danger">{{ $card['reason'] }} {{ \App\Services\GenerationErrorCatalog::admin(\App\Services\GenerationOutcome::code($job)) }}</p>
                @endif
                <dl class="song-facts">
                    @foreach($facts as $key => $value)
                        <div><dt>{{ __('user_songs.'.$key) }}</dt><dd>{{ $value ?? $unknown }}</dd></div>
                    @endforeach
                </dl>
                <div><strong>{{ __('user_songs.sound') }}</strong><pre dir="auto">{{ $input['creative_direction'] ?? $meta['creative_direction'] ?? $input['description'] ?? $unknown }}</pre></div>
            </div>
        </div>
    </section>
    @include('pages.admin.partials.media-preview', ['tracks' => collect($card['play'] ? [$card] : [])])
    @if($card['type'] === 'song')
        <section class="sh-card">
            <div class="sh-card__body sh-stack">
                <h2 class="sh-heading--sm">{{ __('user_songs.source') }}</h2>
                <div>{{ __('user_songs.'.$source) }}</div>
                @if(filled($writer['idea'] ?? null))
                    <strong>{{ __('user_songs.idea') }}</strong><pre dir="auto"><span>{{ $writer['idea'] }}</span></pre>
                @endif
                @if($source === 'mixed')
                    <details><summary>{{ __('user_songs.draft') }}</summary><pre dir="auto">{{ $draft }}</pre></details>
                @endif
            </div>
        </section>
        <div class="song-texts">
            <section class="sh-card">
                <h2 class="sh-card__header">{{ __('user_songs.submitted') }}</h2>
                <div class="sh-card__body"><pre dir="auto"><span>{{ $original ?? $unknown }}</span></pre></div>
            </section>
            <section class="sh-card">
                <h2 class="sh-card__header">{{ __('user_songs.singing') }}</h2>
                <div class="sh-card__body sh-stack">
                    <div class="sh-text-muted">
                        {{ __('user_songs.marking') }} · {{ isset($marking['completeness']) ? $marking['completeness'].'%' : $unknown }}
                        @if($meta['pashto_skipped_for_language'] ?? false)<p>{{ __('create_smart.skipped') }}</p>@endif
                        @if($marking['status'] ?? null)<p>{{ str_replace('_', ' ', $marking['status']) }}</p>@endif
                        @if($meta['pronunciation']['conversion'] ?? false)<p>{{ __('admin_pronunciation.converted') }}</p>@endif
                        @if($meta['pronunciation']['issues'] ?? [])
                            <p>{{ __('admin_pronunciation.partial') }}</p>
                            <ul>
                                @foreach($meta['pronunciation']['issues'] as $issue)
                                    <li>{{ $issue }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @foreach($marking['two_meanings'] ?? [] as $choice)
                            @include('pages.admin.partials.meaning-choice')
                        @endforeach
                    </div>
                    <pre dir="auto"><span>{{ $sent ?? $unknown }}</span></pre>
                </div>
            </section>
        </div>
    @endif
    <div class="song-texts">
        @foreach(['reels' => $reels, 'versions' => $versions] as $label => $items)
            <section class="sh-card">
                <h2 class="sh-card__header">{{ __('user_songs.'.$label) }}</h2>
                <div class="sh-card__body sh-stack">
                    @forelse($items as $item)
                        <a href="{{ route('admin.user-songs.show', ['job' => $item->id] + $scope) }}">
                            {{ __('user_songs.types.'.array_search($item->job_class, \App\Services\UserSongFeed::TYPES, true)) }}
                            · {{ $item->created_at?->format('Y-m-d H:i') }} · {{ __('user_songs.statuses.'.$item->status) }}
                        </a>
                    @empty
                        {{ __('user_songs.none') }}
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
    <section class="sh-card">
        <div class="sh-card__body sh-stack">
            <div class="showcase-actions">
                <strong>{{ __('user_songs.reports') }} ({{ $reports->count() }})</strong>
                @if($reports->isNotEmpty())
                    <a href="{{ route('admin.moderation.reports', ['search' => $job->clip_id]) }}">{{ __('user_songs.manage_reports') }}</a>
                @endif
            </div>
            @foreach($reports as $report)
                <div>{{ str_replace('_', ' ', ucfirst($report->reason)) }} · {{ str_replace('_', ' ', ucfirst($report->status)) }} · {{ $report->created_at?->format('Y-m-d') }}</div>
            @endforeach
            @if($card['publication'] && ($card['hidden'] || $card['visibility'] === 'public'))
                <form method="POST" action="{{ route('admin.user-songs.publication', $card['publication']) }}" class="showcase-actions">
                    @csrf
                    @foreach([$card['hidden'] ? 'unhide' : 'hide', $card['blocked'] ? 'allow' : 'block'] as $action)
                        <button class="sh-btn sh-btn--ghost" name="action" value="{{ $action }}">{{ __('publication.'.$action) }}</button>
                    @endforeach
                </form>
            @endif
        </div>
    </section>
</div>
@endsection
