@extends('layouts.admin')
@section('title', 'User: ' . $user->name)
@section('content')
@push('head')
<style>
.user-desk{min-width:0;overflow-wrap:anywhere}
.user-desk .sh-card{min-width:0;margin-bottom:16px}
.user-desk .sh-card__header,.user-desk .admin-table-row,.user-desk .user-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.user-desk .admin-table-row{padding:12px 0;border-bottom:1px solid var(--sh-border)}
.user-desk .admin-table-row:last-child{border:0}
.user-desk .sh-label{margin:0}
.user-desk .sh-card__header{white-space:normal}
.user-desk .admin-table{min-width:100%;white-space:nowrap;overflow-wrap:normal}
.user-desk .admin-table :is(td,th){padding:13px;text-align:start}
.user-desk .admin-table td{border-top:1px solid var(--sh-border)}
.user-desk :is(.sh-input,.sh-btn){min-height:42px;max-width:100%}
.user-desk .sh-btn{white-space:normal}
.user-desk .user-heading{margin-bottom:18px}
.user-desk .user-heading bdi{font-size:14px;color:var(--sh-text-muted)}
.user-desk .action-note{font-size:14px;margin:0 0 16px;color:var(--sh-text-muted)}
.user-desk [data-user-confirm]{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
@media(max-width:620px){
    .user-desk .sh-card__body,.user-desk .sh-card__header{padding:14px}
    .user-desk .admin-table-row{gap:6px}
    .user-desk .admin-table-row .sh-label{flex:1 0 100%}
}
</style>
@endpush
@php
    $links = ['overview' => route('admin.users.show', $user)];
    foreach (['credits', 'songs', 'payments', 'emails', 'activity', 'actions'] as $key) {
        $links[$key] = route('admin.users.show', ['user' => $user, 'section' => $key]);
    }
    $section = request()->query('section', request()->has('clips_page') ? 'songs' : 'overview');
    $section = is_string($section) && isset($links[$section]) ? $section : 'overview';
@endphp
<div class="user-desk" data-user-desk>
    <div class="user-heading" @if($section !== 'overview') data-added @endif>
    <a href="{{ route('admin.users.index') }}" class="sh-btn sh-btn--ghost sh-btn--sm">← Back to Users</a>
        <bdi data-added>{{ $user->email }}</bdi>
        <a class="sh-btn sh-btn--sm" href="{{ route('admin.users.write', $user) }}">{{ __('admin_email.write') }}</a>
    </div>
    <nav class="admin-tabs" aria-label="{{ __('admin_reports.sections') }}">
        @foreach($links as $key => $url)
            <a href="{{ $url }}" data-section="{{ $key }}" @if($key === $section) aria-current="page" @endif>{{ __($key === 'emails' ? 'admin_users.emails' : 'admin_sections.'.$key) }}</a>
        @endforeach
    </nav>
    @if(isset($errors) && $errors->any())
        <ul class="sh-notice sh-notice--danger" role="alert">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @switch($section)
    @case('overview')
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
            <div class="admin-table-row" data-added>
                <span class="sh-label">{{ __('admin_users.billing') }}</span>
                <span class="sh-badge">{{ __('admin_users.'.($paid ? 'paid' : 'free')) }}</span>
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
        @break
    @case('credits')
        <div class="sh-card" data-added><div class="sh-card__body">
            <div class="admin-table-row">
                <span class="sh-label">Credit Balance</span>
                <span style="font-weight:600;color:var(--sh-orange);">{{ number_format($user->credit_balance) }}</span>
            </div>
            <div class="admin-table-row">
                <span class="sh-label">Spendable Balance</span>
                <span>{{ number_format($balance) }}</span>
            </div>
        </div></div>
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
        @break
    @case('songs')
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
        @break
    @case('payments')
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
        @break
    @case('emails')
        <div class="sh-card">
            <div class="sh-card__body">
                <p class="sh-text-muted">{{ __('admin_users.history_note') }}</p>
                @foreach($messages as $message)
                    @php($entry = $message->after)
                    <article style="overflow-wrap:anywhere">
                        <strong dir="auto">{{ $entry['subject'] }}</strong>
                        <p>{{ __('admin_email.'.(in_array($entry['send_id'], $bouncedMessages, true) ? 'bounced' : $entry['status'])) }} · {{ $message->created_at }} UTC</p>
                        <p>{{ __('admin_email.sender', ['name'=>$message->actor?->name ?? $message->actor_id]) }}</p>
                        <p dir="auto" style="white-space:pre-wrap;text-align:start">{{ $entry['body'] }}</p>
                        @if(!empty($entry['amount']))
                            <p>{{ __('admin_email.added', ['amount'=>$entry['amount']]) }} · <bdi>{{ $entry['reason'] }}</bdi></p>
                        @endif
                    </article>
                @endforeach
                {{ $messages->links() }}
                @forelse($emails as $email)
                    <div class="admin-table-row">
                        <strong>{{ __('email_admin.'.$email->type) }}</strong>
                        <span>{{ __('admin_users.sent') }} {{ $email->sent_at }} UTC</span>
                    </div>
                @empty
                    @if($messages->isEmpty())<p>{{ __('admin_users.no_records') }}</p>@endif
                @endforelse
            </div>
        </div>
        {{ $emails->links() }}
        @break
    @case('activity')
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
        @break
    @case('actions')
    {{-- Actions --}}
    <div style="display:flex;flex-direction:column;gap:1rem;">

        <div class="sh-card">
            <div class="sh-card__body">
                <p class="action-note">{{ __('admin_users.test') }}</p>
                <form method="POST" action="{{ route('admin.users.test-account', $user) }}"
                      data-mark="{{ __('admin_users.mark', ['email' => $user->email]) }}"
                      data-user-confirm="{{ __('admin_users.unmark', ['email' => $user->email]) }}">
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
                <form method="POST" action="{{ route('admin.users.ban', $user) }}"
                      data-user-confirm="{{ __('admin_users.'.($user->is_active ? 'ban' : 'restore'), ['email' => $user->email]) }}">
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
                <p class="action-note">{{ __('admin_users.adjust') }}</p>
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
<script>
function confirmCreditAdjustment(form) {
    const action = form.querySelector('[name="action"]').value === 'deduct' ? 'Deduct' : 'Add';
    const amount = form.querySelector('[name="amount"]').value;
    const reason = form.querySelector('[name="reason"]').value.trim();
    return ShrangDialog.confirmForm(form, `${action} ${amount} credits ${action === 'Add' ? 'to' : 'from'} this user?\nReason: ${reason}`);
}
</script>
<script type="text/javascript">
document.querySelectorAll('[data-user-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        const message = form.querySelector('[type=checkbox]')?.checked
            ? form.dataset.mark : form.dataset.userConfirm;
        if (!window.ShrangDialog || !ShrangDialog.confirmForm(form, message)) event.preventDefault();
    });
});
</script>
        @break
    @endswitch
</div>
@endsection
