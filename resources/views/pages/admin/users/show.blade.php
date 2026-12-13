@extends('layouts.admin')
@section('title', 'User: ' . $user->name)
@section('content')

<div style="margin-bottom:1rem;">
    <a href="{{ route('admin.users.index') }}" class="sh-btn sh-btn--ghost sh-btn--sm">← Back to Users</a>
</div>

<div class="sh-grid" style="grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem;">

    {{-- User info --}}
    <div class="sh-card">
        <div class="sh-card__header">Account Info</div>
        <div class="sh-card__body">
            <div class="admin-table-row">
                <span class="sh-label">Name</span>
                <span>{{ $user->name }}</span>
            </div>
            <div class="admin-table-row">
                <span class="sh-label">Email</span>
                <span>{{ $user->email }}</span>
            </div>
            <div class="admin-table-row">
                <span class="sh-label">Email Verification</span>
                <span class="sh-badge {{ $user->email_verified_at ? 'sh-badge--status-ready' : 'sh-badge--status-processing' }}">
                    {{ $user->email_verified_at ? 'Verified' : 'Unverified' }}
                </span>
            </div>
            @foreach($regions as $label => $value)
                <div class="admin-table-row">
                    <span class="sh-label">{{ __('admin_regions.'.$label) }}</span>
                    <span>{{ $value ?? __('admin_regions.unknown') }}</span>
                </div>
            @endforeach
            <div class="admin-table-row">
                <span class="sh-label">Role</span>
                <span class="sh-badge">{{ ucfirst($user->role) }}</span>
            </div>
            <div class="admin-table-row">
                <span class="sh-label">Status</span>
                <span class="sh-badge {{ $user->is_active ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">
                    {{ $user->is_active ? 'Active' : 'Banned' }}
                </span>
            </div>
            <div class="admin-table-row">
                <span class="sh-label">Language</span>
                <span class="sh-badge sh-badge--lang">{{ strtoupper($user->preferred_language) }}</span>
            </div>
            @if($user->first_campaign)
                <div class="admin-table-row">
                    <span class="sh-label">{{ __('measurement.first_campaign') }}</span>
                    <dl>
                        @foreach($user->first_campaign as $parameter => $value)
                            <dt><bdi>{{ $parameter }}</bdi></dt>
                            <dd><bdi>{{ $value }}</bdi></dd>
                        @endforeach
                    </dl>
                </div>
            @endif
            <div class="admin-table-row">
                <span class="sh-label">Joined</span>
                <span>{{ $user->created_at->format('d M Y') }}</span>
            </div>
            <div class="admin-table-row">
                <span class="sh-label">Credit Balance</span>
                <span style="font-weight:600;color:var(--sh-orange);">{{ number_format($user->credit_balance) }}</span>
            </div>
            <div class="admin-table-row">
                <span class="sh-label">Spendable Balance</span>
                <span>{{ number_format($balance) }}</span>
            </div>
        </div>
    </div>

    {{-- Actions --}}
    <div style="display:flex;flex-direction:column;gap:1rem;">

        <div class="sh-card">
            <div class="sh-card__body">
                <form method="POST" action="{{ route('admin.users.test-account', $user) }}">
                    @csrf
                    <input type="hidden" name="is_test" value="0">
                    <label><input type="checkbox" name="is_test" value="1" @checked($user->is_test)> Test account</label>
                    <button type="submit" class="sh-btn sh-btn--ghost sh-btn--sm">Save</button>
                </form>
            </div>
        </div>

        {{-- Ban / Unban --}}
        <div class="sh-card">
            <div class="sh-card__header">{{ $user->is_active ? 'Ban User' : 'Unban User' }}</div>
            <div class="sh-card__body">
                <p class="sh-text-muted" style="margin-bottom:1rem;font-size:0.875rem;">
                    {{ $user->is_active ? 'Banning will block this user from logging in.' : 'Unbanning will restore access.' }}
                </p>
                <form method="POST" action="{{ route('admin.users.ban', $user) }}">
                    @csrf
                    <button type="submit" class="sh-btn {{ $user->is_active ? 'sh-btn--danger' : 'sh-btn--primary' }}">
                        {{ $user->is_active ? 'Ban This User' : 'Restore Access' }}
                    </button>
                </form>
            </div>
        </div>

        {{-- Adjust credits --}}
        <div class="sh-card">
            <div class="sh-card__header">Adjust Credits</div>
            <div class="sh-card__body">
                <form method="POST" action="{{ route('admin.users.credits', $user) }}" onsubmit="return !!window.ShrangDialog && confirmCreditAdjustment(this);">
                    @csrf
                    <input type="hidden" name="adjustment_id" value="{{ $creditAdjustmentId }}">
                    <div class="sh-field">
                        <label class="sh-label">Action</label>
                        <select name="action" class="sh-input" required>
                            <option value="add">Add credits</option>
                            <option value="deduct">Deduct credits</option>
                        </select>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Amount</label>
                        <input type="number" name="amount" class="sh-input" min="1" max="10000" placeholder="e.g. 20" required>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Reason</label>
                        <input type="text" name="reason" class="sh-input" minlength="5" maxlength="200" placeholder="e.g. Owner-approved correction" required>
                    </div>
                    <button type="submit" class="sh-btn sh-btn--primary">Apply Credit Adjustment</button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- User clips --}}
<div class="sh-card">
    <div class="sh-card__header">
        Clips by {{ $user->name }}
        <div style="display:flex;align-items:center;gap:0.75rem;">
            <span class="sh-badge">{{ $clipCount }}</span>
            <a href="{{ route('admin.clips.index', ['user' => $user->email]) }}" class="sh-btn sh-btn--sm sh-btn--ghost">All in Clips</a>
        </div>
    </div>
    <div class="sh-card__body" style="padding:0;overflow-x:auto;">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Language</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Visibility</th>
                    <th>Created</th>
                    <th>Open</th>
                </tr>
            </thead>
            <tbody>
                @forelse($clips as $clip)
                <tr>
                    <td>{{ $clip->title ?: 'Untitled Clip' }}</td>
                    <td><span class="sh-badge sh-badge--lang">{{ strtoupper($clip->language) }}</span></td>
                    <td><span class="sh-badge">{{ str_ends_with($clip->audio_job_class ?? '', 'GenerateBedMusicJob') ? 'Bed' : ($clip->audio_job_class ? 'Song' : '—') }}</span></td>
                    <td><span class="sh-badge sh-badge--status-{{ $clip->status }}">{{ ucfirst($clip->status) }}</span></td>
                    <td><span class="sh-badge">{{ ucfirst($clip->visibility) }}</span></td>
                    <td>{{ $clip->created_at->format('d M Y') }}</td>
                    <td>
                        @can('view', $clip)
                            <a href="{{ route('studio.show', $clip) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Studio</a>
                        @endcan
                        @if($clip->visibility === 'public' && $clip->status === 'ready' && $clip->moderation_status === 'active' && $clip->slug)
                            <a href="{{ route('player.show', $clip->slug) }}" class="sh-btn sh-btn--sm sh-btn--ghost" target="_blank" rel="noopener">Player</a>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;color:var(--sh-text-muted);padding:1rem;">No clips yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($clips->hasPages())
        <div style="padding:1rem;">{{ $clips->links() }}</div>
    @endif
</div>

<div class="sh-card" style="margin-top:1.5rem;">
    <div class="sh-card__header">
        Recent Generation Jobs
        <a href="{{ route('admin.jobs.index') }}" class="sh-btn sh-btn--sm sh-btn--ghost">Open Jobs</a>
    </div>
    <div class="sh-card__body" style="padding:0;overflow-x:auto;">
        <table class="admin-table">
            <thead><tr><th>Type</th><th>Status</th><th>Attempts</th><th>Created</th><th>Started</th><th>Completed</th><th>Open</th></tr></thead>
            <tbody>
                @forelse($jobs as $job)
                    <tr>
                        <td>{{ class_basename($job->job_class) }}</td>
                        <td><span class="sh-badge sh-badge--status-{{ $job->status === 'done' ? 'ready' : ($job->status === 'failed' ? 'failed' : 'processing') }}">{{ ucfirst($job->status) }}</span></td>
                        <td>{{ $job->attempts }}</td>
                        <td>{{ $job->created_at->format('d M Y H:i') }}</td>
                        <td>{{ $job->started_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td>{{ $job->completed_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td><a href="{{ route('admin.jobs.index', ['status' => $job->status]) }}" class="sh-btn sh-btn--sm sh-btn--ghost">{{ ucfirst($job->status) }} Jobs</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;color:var(--sh-text-muted);padding:1rem;">No generation jobs yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="sh-grid" style="grid-template-columns:1fr 1fr;gap:1.5rem;margin-top:1.5rem;">
    <div class="sh-card">
        <div class="sh-card__header">Recent Credit Transactions</div>
        <div class="sh-card__body" style="padding:0;overflow-x:auto;">
            <table class="admin-table">
                <thead><tr><th>Type</th><th>Amount</th><th>Reason</th><th>Balance</th><th>Acting Admin</th><th>Reference</th><th>Created</th></tr></thead>
                <tbody>
                    @forelse($creditTransactions as $transaction)
                        <tr>
                            @php($manualAudit = $transaction->manualAdjustmentAudit)
                            <td>{{ $transaction->type === 'manual_adjust' ? ($transaction->amount >= 0 ? 'Add' : 'Deduct') : ucfirst(str_replace('_', ' ', $transaction->type)) }}</td>
                            <td>{{ number_format(abs($transaction->amount)) }}</td>
                            <td>{{ $transaction->reason }}</td>
                            <td>{{ $manualAudit ? number_format($manualAudit->before['balance']).' → '.number_format($manualAudit->after['balance']) : '—' }}</td>
                            <td>{{ $manualAudit?->actor?->name ?? '—' }}</td>
                            <td>{{ $transaction->reference_id ? substr($transaction->reference_id, 0, 8).'…' : '—' }}</td>
                            <td>{{ $transaction->created_at?->format('d M Y H:i') }}</td>
                        </tr>
                    @empty
                    <tr><td colspan="7" style="text-align:center;color:var(--sh-text-muted);padding:1rem;">No credit transactions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="sh-card">
        <div class="sh-card__header">Recent Credit Reservations</div>
        <div class="sh-card__body" style="padding:0;overflow-x:auto;">
            <table class="admin-table">
                <thead><tr><th>Amount</th><th>Status</th><th>Job</th><th>Created</th><th>Resolved</th></tr></thead>
                <tbody>
                    @forelse($creditReservations as $reservation)
                        <tr>
                            <td>{{ number_format($reservation->amount) }}</td>
                            <td><span class="sh-badge">{{ ucfirst($reservation->status) }}</span>
                                @if($reservation->status === 'released' && $reservation->generationJob && \App\Services\GenerationErrorCatalog::jobEvidence($reservation->generationJob) === 'known_work')
                                    Known work refused · No charge
                                @endif</td>
                            <td>{{ substr($reservation->generation_job_id, 0, 8) }}…</td>
                            <td>{{ $reservation->created_at?->format('d M Y H:i') }}</td>
                            <td>{{ ($reservation->committed_at ?? $reservation->released_at)?->format('d M Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align:center;color:var(--sh-text-muted);padding:1rem;">No credit reservations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="sh-card" style="margin-top:1.5rem;">
    <div class="sh-card__header">
        Recent Payments
        <a href="{{ route('admin.payments.index') }}" class="sh-btn sh-btn--sm sh-btn--ghost">Open Payments</a>
    </div>
    <div class="sh-card__body" style="padding:0;overflow-x:auto;">
        <table class="admin-table">
            <thead><tr><th>Order</th><th>Amount</th><th>Status</th><th>Created</th><th>Open</th></tr></thead>
            <tbody>
                @forelse($payments as $payment)
                    <tr>
                        <td>{{ substr($payment->id, 0, 8) }}…</td>
                        <td>${{ number_format($payment->amount_cents / 100, 2) }} {{ strtoupper($payment->currency) }}</td>
                        <td>
                            <span class="sh-badge sh-badge--status-{{ $payment->status === 'paid' ? 'ready' : ($payment->status === 'failed' ? 'failed' : 'processing') }}">{{ ucfirst($payment->status) }}</span>
                            @if($payment->refund_status)
                                <span class="sh-badge sh-badge--status-failed">{{ ucfirst(str_replace('_', ' ', $payment->refund_status)) }}</span>
                            @endif
                        </td>
                        <td>{{ $payment->created_at->format('d M Y H:i') }}</td>
                        <td><a href="{{ route('admin.payments.show', $payment) }}" class="sh-btn sh-btn--sm sh-btn--ghost">View Payment</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;color:var(--sh-text-muted);padding:1rem;">No payments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
function confirmCreditAdjustment(form) {
    const action = form.querySelector('[name="action"]').value === 'deduct' ? 'Deduct' : 'Add';
    const amount = form.querySelector('[name="amount"]').value;
    const reason = form.querySelector('[name="reason"]').value.trim();
    return ShrangDialog.confirmForm(form, `${action} ${amount} credits ${action === 'Add' ? 'to' : 'from'} this user?\nReason: ${reason}`);
}
</script>
@endsection
