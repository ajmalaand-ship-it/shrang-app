@extends('layouts.admin')
@section('title', 'Moderation')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
<div class="sh-page-wrap admin-page">
    <header class="sh-section">
        <h1 class="sh-heading">Moderation</h1>
        <form method="GET" action="{{ route('admin.moderation.reports') }}" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:end;margin-top:1rem;">
            <div class="sh-field" style="margin:0"><label class="sh-label" for="mod-status">Status</label><select id="mod-status" name="status" class="sh-input"><option value="">All</option>@foreach(['pending'=>'Pending','in_review'=>'In review','resolved'=>'Resolved','dismissed'=>'Dismissed'] as $v=>$l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div class="sh-field" style="margin:0"><label class="sh-label" for="mod-reason">Reason</label><select id="mod-reason" name="reason" class="sh-input"><option value="">All</option>@foreach(['spam'=>'Spam','abuse_harmful'=>__('publication.offensive'),'personal_information'=>__('publication.personal'),'copyright_ownership'=>'Copyright or ownership','other'=>'Other'] as $v=>$l)<option value="{{ $v }}" @selected(($filters['reason'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div class="sh-field" style="margin:0"><label class="sh-label" for="mod-search">Clip title or reference</label><input id="mod-search" type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" class="sh-input"></div>
            <button class="sh-btn sh-btn--primary">Filter</button><a class="sh-btn sh-btn--ghost" href="{{ route('admin.moderation.reports') }}">Clear</a>
        </form>
    </header>
    <div class="sh-card"><div class="sh-card__header">Reports <span class="sh-badge">{{ $reports->total() }}</span></div><div class="sh-card__body" style="padding:0;overflow-x:auto"><table class="admin-table">
        <thead><tr><th>Report</th><th>Clip</th><th>Reporter</th><th>Reason / details</th><th>Status</th><th>Evidence</th><th>Actions</th></tr></thead>
        <tbody>@forelse($reports as $report)<tr>
            <td><strong>{{ substr($report->id,0,8) }}…</strong><div class="sh-text-muted">{{ $report->created_at?->format('d M Y H:i') }}</div></td>
            <td>@if($report->clip)<strong>{{ $report->clip->title ?: 'Untitled Clip' }}</strong><div class="sh-text-muted">{{ substr($report->reported_clip_id,0,8) }}… · {{ ucfirst($report->clip->visibility) }} · moderation {{ ucfirst($report->clip->moderation_status) }}</div>@else<span class="sh-text-muted">Content unavailable</span><div class="sh-text-muted">{{ substr($report->reported_clip_id,0,8) }}…</div>@endif</td>
            <td>@if($report->reporter)<a href="{{ route('admin.users.show',$report->reporter) }}">{{ $report->reporter->name }}</a><div class="sh-text-muted">{{ $report->reporter->email }}</div>@else<span class="sh-text-muted">User unavailable</span>@endif</td>
            <td><strong>{{ str_replace('_',' ',ucfirst($report->reason)) }}</strong>@if($report->details)<div style="max-width:360px;white-space:pre-wrap;overflow-wrap:anywhere">{{ $report->details }}</div>@endif</td>
            <td><span class="sh-badge">{{ str_replace('_',' ',ucfirst($report->status)) }}</span>@if($report->decision)<div>{{ ucfirst($report->decision) }}</div>@endif</td>
            <td>@if($report->reviewed_at)<div>Reviewed {{ $report->reviewed_at->format('d M Y H:i') }}{{ $report->reviewer ? ' by '.$report->reviewer->name : '' }}</div>@endif @if($report->resolved_at)<div>Resolved {{ $report->resolved_at->format('d M Y H:i') }}{{ $report->resolver ? ' by '.$report->resolver->name : '' }}</div>@endif @if($report->restored_at)<div>Restored {{ $report->restored_at->format('d M Y H:i') }}{{ $report->restorer ? ' by '.$report->restorer->name : '' }}</div>@endif</td>
            <td style="min-width:240px">
                @if($report->status === 'pending')<form method="POST" action="{{ route('admin.moderation.review',$report) }}">@csrf<button class="sh-btn sh-btn--sm sh-btn--ghost">Start review</button></form>@endif
                @if(in_array($report->status,['pending','in_review'],true))
                    <form method="POST" action="{{ route('admin.moderation.resolve', $report) }}">@csrf
                        <button class="sh-btn sh-btn--sm sh-btn--ghost">{{ __('publication.resolve') }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.moderation.dismiss',$report) }}" style="margin-top:.5rem">@csrf<input class="sh-input" name="moderator_note" maxlength="1000" minlength="5" required placeholder="Dismissal reason"><button class="sh-btn sh-btn--sm sh-btn--ghost" style="margin-top:.25rem">Dismiss</button></form>
                    @if($report->clip)<form method="POST" action="{{ route('admin.moderation.hide',$report) }}" style="margin-top:.5rem" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, 'Resolve this report and hide the clip from public access?')">@csrf<input class="sh-input" name="moderator_note" maxlength="1000" minlength="5" required placeholder="Moderation reason"><button class="sh-btn sh-btn--sm sh-btn--danger" style="margin-top:.25rem">Resolve and hide</button></form>@endif
                @elseif($report->decision === 'hidden' && $report->clip && $report->clip->moderation_status === 'hidden' && $report->clip->moderation_report_id === $report->id)
                    <form method="POST" action="{{ route('admin.moderation.restore',$report) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, 'Remove this moderation restriction?')">@csrf<input class="sh-input" name="restore_reason" maxlength="1000" minlength="5" required placeholder="Restore reason"><button class="sh-btn sh-btn--sm sh-btn--ghost" style="margin-top:.25rem">Restore</button></form>
                @endif
            </td>
        </tr>@empty<tr><td colspan="7" style="text-align:center;padding:2rem">No reports match these filters.</td></tr>@endforelse</tbody>
    </table></div>@if($reports->hasPages())<div style="padding:1rem">{{ $reports->links() }}</div>@endif</div>
</div>
@endsection
