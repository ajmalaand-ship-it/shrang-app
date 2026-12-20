@extends('layouts.admin')
@section('title', 'Dashboard')
@section('content')
<p class="sh-text-muted">{{ __('admin_pronunciation.skipped_today', ['count' => $stats['pronunciation_skipped']]) }} · {{ __('admin_pronunciation.low_harakat', ['count' => $stats['low_harakat']]) }}</p>


<x-admin.side-menu :sections="$sections" :section="$section" :accounts="$accounts" route="admin.dashboard">
@if($section === 'summary')
    @include('pages.admin.partials.dashboard-summary')
@elseif($section === 'activity')
<div class="admin-stats">
    <div class="sh-card admin-stat"><div class="sh-card__body"><div class="admin-stat__label">Bonus blocked · last 24 hours</div><div class="admin-stat__number">{{ number_format($stats['bonus_blocked']) }}</div></div></div>
    <div class="sh-card admin-stat">
        <div class="sh-card__body">
            <div class="admin-stat__label">Total Users</div>
            <div class="admin-stat__number">{{ number_format($stats['total_users']) }}</div>
        </div>
    </div>
    <div class="sh-card admin-stat">
        <div class="sh-card__body">
            <div class="admin-stat__label">Total Clips</div>
            <div class="admin-stat__number">{{ number_format($stats['total_clips']) }}</div>
        </div>
    </div>
    <div class="sh-card admin-stat">
        <div class="sh-card__body">
            <div class="admin-stat__label">Pending Jobs</div>
            <div class="admin-stat__number">{{ $stats['pending_jobs'] }}</div>
        </div>
    </div>
    <div class="sh-card admin-stat">
        <div class="sh-card__body">
            <div class="admin-stat__label">Failed Jobs</div>
            <div class="admin-stat__number" style="color:var(--sh-danger);">{{ $stats['failed_jobs'] }}</div>
        </div>
    </div>
    <div class="sh-card admin-stat">
        <div class="sh-card__body">
            <div class="admin-stat__label">Content-filter failures today</div>
            <div class="admin-stat__number" style="color:var(--sh-warning);">{{ $stats['content_filter_today'] }}</div>
        </div>
    </div>
    <div class="sh-card admin-stat">
        <div class="sh-card__body">
            <div class="admin-stat__label">Real errors today</div>
            <div class="admin-stat__number" style="color:var(--sh-danger);">{{ $stats['real_errors_today'] }}</div>
        </div>
    </div>
</div>

<section class="sh-card sh-section" aria-labelledby="admin-experiments-heading">
    <div class="sh-card__header" id="admin-experiments-heading">Admin tests and experiments</div>
    <div class="sh-card__body">
        <p><a href="{{ route('admin.jobs.index', ['source' => 'admin_experiment']) }}">{{ $stats['experiment_jobs_today'] }} tagged test jobs today</a></p>
    </div>
</section>

<section class="sh-section" aria-labelledby="owner-attention-heading">
    <h2 id="owner-attention-heading" class="admin-section-title">Owner attention</h2>

    <div class="admin-stats admin-attention-stats">
        <div class="sh-card admin-stat">
            <div class="sh-card__body">
                <div class="admin-stat__label">Ready Clips</div>
                <div class="admin-stat__number">{{ number_format($stats['ready_clips']) }}</div>
            </div>
        </div>
        <div class="sh-card admin-stat">
            <div class="sh-card__body">
                <div class="admin-stat__label">Failed Clips</div>
                <div class="admin-stat__number" style="color:var(--sh-danger);">{{ number_format($stats['failed_clips']) }}</div>
            </div>
        </div>
        <div class="sh-card admin-stat">
            <div class="sh-card__body">
                <div class="admin-stat__label">Processing Clips</div>
                <div class="admin-stat__number">{{ number_format($stats['processing_clips']) }}</div>
            </div>
        </div>
    </div>

</section>
@elseif($section === 'failures')
<section class="sh-section">
    <div class="admin-attention-grid">
        <div class="sh-card">
            <div class="sh-card__header">
                Generation attention
                <a href="{{ route('admin.jobs.index', ['status' => 'failed']) }}" class="sh-btn sh-btn--sm sh-btn--ghost">View failed jobs</a>
            </div>
            <div class="sh-card__body">
                <p class="sh-text-muted admin-attention-summary">
                    Pending: {{ number_format($stats['pending_jobs']) }} · Running: {{ number_format($stats['running_jobs']) }}
                </p>
                @forelse($attention['recent_failed_jobs'] as $job)
                    <div class="admin-attention-row">
                        <span>{{ class_basename($job->job_class) }}</span>
                        <time datetime="{{ $job->created_at?->toAtomString() }}">{{ $job->created_at?->diffForHumans() }}</time>
                    </div>
                @empty
                    <p class="sh-text-muted admin-attention-empty">No failed jobs recorded.</p>
                @endforelse
            </div>
        </div>

        <div class="sh-card">
            <div class="sh-card__header">
                Provider attention
                <a href="{{ route('admin.ai-usage.index') }}" class="sh-btn sh-btn--sm sh-btn--ghost">View AI Usage</a>
            </div>
            <div class="sh-card__body">
                <div class="admin-attention-row">
                    <span>Last Lyria success</span>
                    <span>{{ $attention['last_lyria_success_at']?->diffForHumans() ?? 'No success recorded' }}</span>
                </div>
                <div class="admin-attention-row">
                    <span>Real job errors, 7 days</span>
                    <span>{{ number_format($attention['recent_provider_errors']) }}</span>
                </div>

            </div>
        </div>

        <div class="sh-card">
            <div class="sh-card__header">
                Payment attention
                <a href="{{ route('admin.payments.index') }}" class="sh-btn sh-btn--sm sh-btn--ghost">View Payments</a>
            </div>
            <div class="sh-card__body">
                <div class="admin-attention-row">
                    <span>Flagged for review</span>
                    <span>{{ number_format($attention['payments_needing_review']) }}</span>
                </div>
                <p class="sh-text-muted admin-attention-empty">Counts only explicit manual-review and disputed payment states.</p>
            </div>
        </div>
    </div>
</section>

@else
<div class="sh-grid" style="gap:1rem;">
    <a href="{{ route('admin.users.index') }}" class="sh-card" style="text-decoration:none;padding:1.5rem;display:block;">
        <div style="font-size:2rem;margin-bottom:0.5rem;">👥</div>
        <div style="font-weight:600;margin-bottom:0.25rem;">Users</div>
        <div class="sh-text-muted" style="font-size:0.85rem;">Manage accounts, credits, bans</div>
    </a>
    <a href="{{ route('admin.jobs.index') }}" class="sh-card" style="text-decoration:none;padding:1.5rem;display:block;">
        <div style="font-size:2rem;margin-bottom:0.5rem;">⚙️</div>
        <div style="font-weight:600;margin-bottom:0.25rem;">Jobs</div>
        <div class="sh-text-muted" style="font-size:0.85rem;">Monitor generation status and failures</div>
    </a>
    <a href="{{ route('admin.ai-usage.index') }}" class="sh-card" style="text-decoration:none;padding:1.5rem;display:block;">
        <div style="font-size:2rem;margin-bottom:0.5rem;">🤖</div>
        <div style="font-weight:600;margin-bottom:0.25rem;">AI Usage</div>
        <div class="sh-text-muted" style="font-size:0.85rem;">Cost, errors, and latency</div>
    </a>
    <a href="{{ route('admin.settings.index') }}" class="sh-card" style="text-decoration:none;padding:1.5rem;display:block;">
        <div style="font-size:2rem;margin-bottom:0.5rem;">🔧</div>
        <div style="font-weight:600;margin-bottom:0.25rem;">Settings</div>
        <div class="sh-text-muted" style="font-size:0.85rem;">Credit costs, limits, features</div>
    </a>
    <a href="{{ route('admin.audit-log.index') }}" class="sh-card" style="text-decoration:none;padding:1.5rem;display:block;">
        <div style="font-size:2rem;margin-bottom:0.5rem;">📋</div>
        <div style="font-weight:600;margin-bottom:0.25rem;">Audit Log</div>
        <div class="sh-text-muted" style="font-size:0.85rem;">All admin actions recorded</div>
    </a>
</div>

@endif
</x-admin.side-menu>
@endsection
