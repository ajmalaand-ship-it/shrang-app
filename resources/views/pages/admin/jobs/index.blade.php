@extends('layouts.admin')
@section('title', 'Generation Jobs')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
<div class="sh-card" style="margin-bottom:1.5rem;"><div class="sh-card__body">
    <form method="GET" action="{{ route('admin.jobs.index') }}" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:end;">
        <div class="sh-field" style="margin:0;"><label class="sh-label" for="jobs-status">Status</label><select id="jobs-status" name="status" class="sh-input"><option value="">All statuses</option>@foreach(['pending','running','done','failed','cancelled'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status === 'done' ? 'Completed' : ucfirst($status) }}</option>@endforeach</select></div>
        <div class="sh-field" style="margin:0;"><label class="sh-label" for="jobs-provider">Provider</label><select id="jobs-provider" name="provider" class="sh-input"><option value="">All providers</option>@foreach($providers as $provider)<option value="{{ $provider }}" @selected(($filters['provider'] ?? '') === $provider)>{{ ucfirst($provider) }}</option>@endforeach</select></div>
        <div class="sh-field" style="margin:0;"><label class="sh-label" for="jobs-type">Job type</label><select id="jobs-type" name="type" class="sh-input"><option value="">All types</option>@foreach($jobTypes as $key => $class)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ ucfirst($key) }}</option>@endforeach</select></div>
        <div class="sh-field" style="margin:0;min-width:240px;"><label class="sh-label" for="jobs-search">Job ID / Clip</label><input id="jobs-search" name="search" class="sh-input" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Job ID or clip title"></div>
        <button class="sh-btn sh-btn--primary" type="submit">Filter</button><a href="{{ route('admin.jobs.index') }}" class="sh-btn sh-btn--ghost">Clear</a>
    </form>
</div></div>
<div class="sh-card">
    <div class="sh-card__header">Jobs <span class="sh-badge">{{ $jobs->total() }}</span></div>
    <div class="sh-card__body" style="padding:0;overflow-x:auto;">
        <table class="admin-table">
            <thead><tr><th>Job / Clip</th><th>User</th><th>Generation Type</th><th>Provider</th><th>Status</th><th>Attempts</th><th>Timeline</th><th>Duration</th><th>Failure Reason</th><th>Action</th></tr></thead>
            <tbody>
                @forelse($jobs as $job)
                    @php
                        $type = array_search($job->job_class, $jobTypes, true);
                        $duration = $job->started_at && $job->completed_at && $job->completed_at->greaterThanOrEqualTo($job->started_at)
                            ? $job->started_at->diffInSeconds($job->completed_at) : null;
                    @endphp
                    <tr>
                        <td>
                            <div style="font-weight:500;font-size:0.875rem;">{{ $job->clip?->title ?? '—' }}</div><div class="sh-text-muted" style="font-size:0.75rem;">{{ substr($job->id, 0, 8) }}…</div>
                            @if($job->clip)<div style="display:flex;gap:0.35rem;flex-wrap:wrap;margin-top:0.35rem;">@can('view', $job->clip)<a href="{{ route('studio.show', $job->clip) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Studio</a>@endcan<a href="{{ route('admin.clips.index', ['title' => $job->clip->title]) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Admin Clips</a></div>@endif
                        </td>
                        <td style="font-size:0.85rem;">@if($job->user)<a href="{{ route('admin.users.show', $job->user) }}">{{ $job->user->name }}</a><div class="sh-text-muted" style="font-size:0.75rem;">{{ $job->user->email }}</div>@else—@endif</td>
                        <td><span class="sh-badge">{{ $type === 'bed' ? 'Bed Music' : ($type ? ucfirst($type) : class_basename($job->job_class)) }}</span></td><td><span class="sh-badge">{{ $job->ai_provider ?: '—' }}</span></td>
                        <td><span class="sh-badge sh-badge--status-{{ $job->status === 'done' ? 'ready' : ($job->status === 'failed' ? 'failed' : 'processing') }}">{{ $job->status === 'done' ? 'Completed' : ucfirst($job->status) }}</span>@if($job->attention_state)<div><span class="sh-badge sh-badge--status-failed" style="margin-top:0.35rem;">{{ $job->attention_state === 'stale' ? 'Stale' : 'Needs attention' }}</span></div>@endif</td>
                        <td>{{ $job->attempts }}
                            @if($marking = $job->request_metadata['pashto_harakat'] ?? null)
                                <details>
                                    @php
                                        $total = $marking['total_chunks'] ?? (($marking['status'] ?? '') === 'fallback' ? ($marking['failed_chunks'] ?? 0) : 0);
                                        $marked = $marking['marked_chunks'] ?? 0;
                                        $completeness = $marking['completeness'] ?? null;
                                        $underTarget = isset($marking['vocalized_letters'], $marking['eligible_letters'])
                                            ? $marking['vocalized_letters'] * 5 < $marking['eligible_letters'] * 4
                                            : ($completeness !== null && $completeness < 80);
                                    @endphp
                                    <summary>Pashto harakat
                                        @if($total > 0)
                                            · {{ $marked }}/{{ $total }} chunks
                                            @if($marked * 2 < $total && ($job->status === 'done' || collect($job->request_metadata['music_generation_attempts'] ?? [])->contains(fn ($attempt) => !empty($attempt['reported_model_identity']))))
                                                <strong class="sh-badge sh-badge--status-failed">Under 50% marked</strong>
                                            @endif
                                        @endif
                                        @if($completeness !== null)
                                            · {{ $completeness }}% complete
                                            @if($underTarget)
                                                <strong class="sh-badge sh-badge--status-failed">Under 80% complete</strong>
                                            @endif
                                        @endif
                                    </summary>
                                    @if(isset($marking['marks_added']))
                                        <p>{{ $marking['marks_added'] }} marks added</p>
                                        <ol>
                                            @foreach($marking['chunks'] ?? [] as $chunk)
                                                <li>{{ $chunk['model'] ?? 'Plain' }}@if(!empty($chunk['transplanted'])) · marks carried over @endif
                                                    @if(isset($chunk['completeness'])) · {{ $chunk['completeness'] }}% complete @endif
                                                </li>
                                            @endforeach
                                        </ol>
                                    @endif
                                    @if(isset($marking['text']))
                                        <div lang="ps" dir="rtl" style="white-space:pre-wrap;min-width:14rem">{{ $marking['text'] }}</div>
                                    @else
                                        <p>Continued with plain lyrics.</p>
                                    @endif
                                </details>
                            @endif
                            @if($providerText = $job->request_metadata['provider_lyrics_text'] ?? [])
                                <details>
                                    <summary>Lyria returned text</summary>
                                    @foreach($providerText as $text)
                                        <pre dir="auto" style="white-space:pre-wrap;min-width:14rem">{{ $text }}</pre>
                                    @endforeach
                                </details>
                            @endif
                        </td>
                        <td style="font-size:0.75rem;white-space:nowrap;"><div>Queued: {{ $job->created_at?->format('Y-m-d H:i:s') ?? '—' }}</div><div>Started: {{ $job->started_at?->format('Y-m-d H:i:s') ?? '—' }}</div><div>Finished: {{ $job->completed_at?->format('Y-m-d H:i:s') ?? '—' }}</div></td>
                        <td>{{ $duration === null ? '—' : $duration.'s' }}</td>
                        <td style="max-width:220px;">{{ $job->status === 'failed' ? $job->operational_reason : '—' }}</td>
                        <td style="max-width:220px;">@if($job->status === 'failed')<button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" disabled>↺ Retry not available</button><div class="sh-text-muted" style="font-size:0.75rem;margin-top:0.25rem;">This job cannot be safely retried because its original generation details are incomplete.</div>@else—@endif</td>
                    </tr>
                @empty<tr><td colspan="10" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No jobs found.</td></tr>@endforelse
            </tbody>
        </table>
        <div style="padding:1rem;">{{ $jobs->links() }}</div>
    </div>
</div>
@endsection
