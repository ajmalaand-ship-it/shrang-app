@extends('layouts.admin')
@section('title', 'Clips')
@section('admin-content-class', 'admin-content--table-list')
@section('content')

<div class="sh-page-wrap admin-page">
    <header class="sh-section">
        <h1 class="sh-heading">Clips</h1>
        <form method="GET" action="{{ route('admin.clips.index') }}" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:end;margin-top:1rem;">
            <div class="sh-field" style="margin:0;min-width:180px;">
                <label class="sh-label" for="clip-title">Clip title</label>
                <input id="clip-title" type="search" name="title" class="sh-input" value="{{ $filters['title'] ?? '' }}" maxlength="200">
            </div>
            <div class="sh-field" style="margin:0;min-width:200px;">
                <label class="sh-label" for="clip-user">User or email</label>
                <input id="clip-user" type="search" name="user" class="sh-input" value="{{ $filters['user'] ?? '' }}" maxlength="200">
            </div>
            <div class="sh-field" style="margin:0;min-width:130px;">
                <label class="sh-label" for="clip-status">Status</label>
                <select id="clip-status" name="status" class="sh-input">
                    <option value="">All</option>
                    @foreach(['ready' => 'Ready', 'failed' => 'Failed', 'processing' => 'Processing'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sh-field" style="margin:0;min-width:130px;">
                <label class="sh-label" for="clip-visibility">Visibility</label>
                <select id="clip-visibility" name="visibility" class="sh-input">
                    <option value="">All</option>
                    @foreach(['public' => 'Public', 'private' => 'Private'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['visibility'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sh-field" style="margin:0;min-width:110px;">
                <label class="sh-label" for="clip-type">Type</label>
                <select id="clip-type" name="type" class="sh-input">
                    <option value="">All</option>
                    <option value="song" @selected(($filters['type'] ?? '') === 'song')>Song</option>
                    <option value="bed" @selected(($filters['type'] ?? '') === 'bed')>Bed</option>
                </select>
            </div>
            <button type="submit" class="sh-btn sh-btn--primary">Filter</button>
            <a href="{{ route('admin.clips.index') }}" class="sh-btn sh-btn--ghost">Clear</a>
        </form>
    </header>

    <div class="sh-card">
        <div class="sh-card__header">Clips <span class="sh-badge">{{ $clips->total() }}</span></div>
        <div class="sh-card__body" style="padding:0;overflow-x:auto;">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Clip</th>
                        <th>User</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Visibility</th>
                        <th>Audio</th>
                        <th>Cover</th>
                        <th>Reel</th>
                        <th>Latest Job</th>
                        <th>Created</th>
                        <th>Open</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($clips as $clip)
                        @php
                            $assetTypes = $clip->mediaAssets->pluck('type');
                            $audioReady = $assetTypes->intersect(['song_audio', 'bed_audio', 'uploaded_audio'])->isNotEmpty();
                            $coverReady = $assetTypes->contains('cover_image');
                            $reelReady = $assetTypes->contains('reel_video');
                            $audioType = $assetTypes->contains('bed_audio')
                                || str_ends_with($clip->audio_job_class ?? '', 'GenerateBedMusicJob')
                                ? 'Bed'
                                : ($audioReady || $clip->audio_job_class ? 'Song' : '—');
                        @endphp
                        <tr>
                            <td>
                                <div style="font-weight:500;max-width:220px;overflow:hidden;text-overflow:ellipsis;">{{ $clip->title ?: 'Untitled Clip' }}</div>
                                <div class="sh-text-muted" style="font-size:0.75rem;">{{ substr($clip->id, 0, 8) }}…</div>
                            </td>
                            <td>
                                @if($clip->user)
                                    <a href="{{ route('admin.users.show', $clip->user) }}">{{ $clip->user->name }}</a>
                                    <div class="sh-text-muted" style="font-size:0.75rem;">{{ $clip->user->email }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td><span class="sh-badge">{{ $audioType }}</span></td>
                            <td><span class="sh-badge sh-badge--status-{{ $clip->status }}">{{ ucfirst($clip->status) }}</span></td>
                            <td><span class="sh-badge">{{ ucfirst($clip->visibility) }}</span></td>
                            <td><span class="sh-badge {{ $audioReady ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">{{ $audioReady ? 'Ready' : 'Missing' }}</span></td>
                            <td><span class="sh-badge {{ $coverReady ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">{{ $coverReady ? 'Ready' : 'Missing' }}</span></td>
                            <td><span class="sh-badge {{ $reelReady ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">{{ $reelReady ? 'Ready' : 'Missing' }}</span></td>
                            <td>
                                @if($clip->latestGenerationJob)
                                    <a href="{{ route('admin.jobs.index', ['status' => $clip->latestGenerationJob->status]) }}" title="Open {{ ucfirst($clip->latestGenerationJob->status) }} jobs">
                                        {{ class_basename($clip->latestGenerationJob->job_class) }}
                                    </a>
                                    <div class="sh-text-muted" style="font-size:0.75rem;">{{ substr($clip->latestGenerationJob->id, 0, 8) }}… · {{ ucfirst($clip->latestGenerationJob->status) }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $clip->created_at?->format('d M Y') }}</td>
                            <td>
                                @if($clip->visibility === 'public' || ($clip->status === 'ready' && $clip->moderation_status === 'active'))
                                    @if($clip->visibility !== 'public' && !app(\App\Services\LegalSettings::class)->canFeature($clip))
                                        <span class="sh-text-muted">{{ __('legal.no_permission') }}</span>
                                    @else
                                    <form method="POST" action="{{ route($clip->visibility === 'public' ? 'admin.clips.unpublish' : 'admin.clips.publish', $clip) }}">
                                        @csrf
                                        <button type="submit" class="sh-btn sh-btn--sm sh-btn--ghost">{{ $clip->visibility === 'public' ? 'Unpublish' : 'Publish' }}</button>
                                    </form>
                                    @endif
                                @endif
                                @can('view', $clip)
                                    <a href="{{ route('studio.show', $clip) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Studio</a>
                                @endcan
                                @if($clip->visibility === 'public' && $clip->status === 'ready' && $clip->moderation_status === 'active' && $clip->slug)
                                    <a href="{{ route('player.show', $clip->slug) }}" class="sh-btn sh-btn--sm sh-btn--ghost" target="_blank" rel="noopener">Player</a>
                                @elseif(auth()->user()?->cannot('view', $clip))
                                    <span class="sh-text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No clips match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($clips->hasPages())
            <div style="padding:1rem;">{{ $clips->links() }}</div>
        @endif
    </div>
</div>

@endsection
