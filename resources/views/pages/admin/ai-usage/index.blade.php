@extends('layouts.admin')
@section('title', 'AI Usage — Admin')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
<x-admin.model-page section="usage">
<div class="admin-page">
    <header class="sh-section"><h1 class="sh-heading">AI Usage</h1></header>
    <div class="admin-stats" style="margin-bottom:1.5rem;">
        @foreach([
            ['Total AI Calls', number_format($stats['total_calls']), 'All time'],
            ['Real job errors', number_format($stats['total_errors']), 'All time'],
            ['Provider Cost Data', $stats['cost_records'] ? '$'.number_format($stats['total_cost_usd'], 2) : 'Not recorded', $stats['cost_records'] ? $stats['cost_records'].' recorded calls' : null],
            ['Average Provider Response Time', number_format($stats['avg_latency_ms']).'ms', null],
            ["Today's Usage", number_format($stats['today_calls']).' AI calls', 'Cost: '.($stats['today_cost_records'] ? '$'.number_format($stats['today_cost_usd'], 2) : 'Not recorded')],
            ["This Week's Usage", number_format($stats['week_calls']).' AI calls', 'Cost: '.($stats['week_cost_records'] ? '$'.number_format($stats['week_cost_usd'], 2) : 'Not recorded')],
        ] as [$label, $value, $note])
            <div class="sh-card admin-stat" data-admin-stat="{{ Str::slug($label) }}"><div class="sh-card__body"><p class="admin-stat__label">{{ $label }}</p><p class="admin-stat__number">{{ $value }}</p>@if($note)<p class="sh-text-muted" style="font-size:0.75rem;">{{ $note }}</p>@endif</div></div>
        @endforeach
    </div>
    <div class="sh-card" style="margin-bottom:1.5rem;"><div class="sh-card__body">
        <small>{{ __('admin_sections.usage_help') }}</small>
        <form method="GET" action="{{ route('admin.ai-usage.index') }}" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:end;">
            <div class="sh-field" style="margin:0;"><label class="sh-label" for="usage-provider">Provider</label><select id="usage-provider" name="provider" class="sh-input"><option value="">All</option>@foreach($providers as $provider)<option value="{{ $provider }}" @selected(($filters['provider'] ?? '') === $provider)>{{ ucfirst($provider) }}</option>@endforeach</select></div>
            <div class="sh-field" style="margin:0;"><label class="sh-label" for="usage-capability">Capability</label><select id="usage-capability" name="capability" class="sh-input"><option value="">All</option>@foreach(['song','bed','voice','cover','transcribe','lyrics'] as $capability)<option value="{{ $capability }}" @selected(($filters['capability'] ?? '') === $capability)>{{ ucfirst($capability) }}</option>@endforeach</select></div>
            <div class="sh-field" style="margin:0;"><label class="sh-label" for="usage-status">Status</label><select id="usage-status" name="status" class="sh-input"><option value="">All</option>@foreach(['success','error','timeout'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
            <div class="sh-field" style="margin:0;"><label class="sh-label" for="usage-from">From</label><input id="usage-from" type="date" name="date_from" class="sh-input" value="{{ $filters['date_from'] ?? '' }}"></div><div class="sh-field" style="margin:0;"><label class="sh-label" for="usage-to">To</label><input id="usage-to" type="date" name="date_to" class="sh-input" value="{{ $filters['date_to'] ?? '' }}"></div>
            <label><input type="hidden" name="exclude_admin_test" value="0"><input type="checkbox" name="exclude_admin_test" value="1" @checked($exclude)> Exclude admin/test accounts</label>
            <button class="sh-btn sh-btn--primary" type="submit">Filter</button><a href="{{ route('admin.ai-usage.index') }}" class="sh-btn sh-btn--ghost">Clear</a>
        </form>
    </div></div>
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">Song refusals · Last 7 days</div>
        <div class="sh-card__body">
            <p>Recovered by retry · Same prompt {{ $recovered['same'] }} · Shortened lyrics {{ $recovered['shortened'] }}</p>
            <table class="admin-page__table">
                <thead><tr><th>Length</th><th>Model</th><th>Provider rejections</th></tr></thead>
                <tbody>
                @forelse($refusals as $length => $models)
                    @foreach($models as $model => $count)
                        <tr><td>{{ is_numeric($length) ? $length.'s' : $length }}</td><td>{{ $model }}</td><td>{{ $count }}</td></tr>
                    @endforeach
                @empty
                    <tr><td colspan="3">No song refusals in this period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="sh-card">
        <div class="sh-card__header">Real job errors <span class="sh-badge">{{ $outcomes->total() }}</span></div>
        <div class="sh-card__body" style="overflow-x:auto">
            <table class="admin-page__table">
                <thead><tr><th>Job</th><th>Provider</th><th>Reason</th><th>Date / Time (UTC)</th></tr></thead>
                <tbody>
                @forelse($outcomes as $job)
                    <tr>
                        <td><a href="{{ route('admin.jobs.index', ['search' => $job->id]) }}">{{ class_basename($job->job_class) }}</a></td>
                        <td>{{ $job->ai_provider ?: '—' }}</td>
                        <td>{{ \App\Services\GenerationOutcome::message(\App\Services\GenerationOutcome::code($job)) }}</td>
                        <td>{{ ($job->completed_at ?? $job->started_at ?? $job->created_at)?->format('Y-m-d H:i:s') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">No real job errors match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $outcomes->links() }}
        </div>
    </div>
    <div class="sh-card"><div class="sh-card__header">Successful usage records <span class="sh-badge">{{ $usage->total() }}</span></div><div class="sh-card__body" style="padding:0;overflow-x:auto;">
        <table class="admin-page__table"><thead><tr><th>Provider / Capability</th><th>Status</th><th>Response Time / Output Length</th><th>Cost</th><th>Failure Reason</th><th>Date / Time</th><th>Links</th></tr></thead><tbody>
            @forelse($usage as $log)<tr>
                <td>{{ $log->provider }}<div class="sh-text-muted" style="font-size:0.75rem;">{{ ($log->capability === 'lyrics' && $log->generation_job_id) ? ($log->generationJob?->job_class === \App\Jobs\GenerateSongJob::class ? 'Lyrics' : 'Reel lyric timing') : ucfirst($log->capability) }}</div></td><td><span class="sh-badge sh-badge--status">{{ ucfirst($log->status) }}</span></td>
                <td>{{ $log->latency_ms === null ? '—' : number_format($log->latency_ms).'ms' }}<div class="sh-text-muted" style="font-size:0.75rem;">Output length: {{ $log->duration_seconds === null ? '—' : $log->duration_seconds.'s' }}</div></td>
                <td>{{ $log->provider_cost_usd === null ? 'Not recorded' : '$'.number_format((float) $log->provider_cost_usd, 4) }}</td><td>{{ $log->operational_reason }}</td><td style="white-space:nowrap;">{{ $log->created_at?->format('Y-m-d H:i:s T') ?? '—' }}</td>
                <td><div style="display:flex;gap:0.35rem;flex-wrap:wrap;">@if($log->user)<a href="{{ route('admin.users.show', $log->user) }}" class="sh-btn sh-btn--sm sh-btn--ghost">User</a>@endif @if($log->generationJob)<a href="{{ route('admin.jobs.index', ['search' => $log->generationJob->id]) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Job</a>@endif @if($log->generationJob?->clip) @can('view', $log->generationJob->clip)<a href="{{ route('studio.show', $log->generationJob->clip) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Studio</a>@endcan @endif</div></td>
            </tr>@empty<tr><td colspan="7" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No usage records match these filters.</td></tr>@endforelse
        </tbody></table><div style="padding:1rem;">{{ $usage->links() }}</div>
    </div></div>
</div>
</x-admin.model-page>
@endsection
