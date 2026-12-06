@extends('layouts.admin')
@section('title', 'Support messages')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
<div class="sh-card">
    <div class="sh-card__header">Support messages</div>
    <div class="sh-card__body">
        <form class="sh-field sh-field--row" method="GET" action="{{ route('admin.support.messages.index') }}">
            <label class="sh-label">Status
                <select name="status" class="sh-select">
                    <option value="">All</option>
                    @foreach(\App\Models\SupportMessage::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="sh-btn sh-btn--ghost">Filter</button>
        </form>
        <div style="overflow-x:auto;">
            <table class="admin-table">
                <thead><tr><th>Subject</th><th>Name</th><th>Status</th><th>Received (UTC)</th></tr></thead>
                <tbody>
                    @forelse($messages as $message)
                        <tr>
                            <td><a href="{{ route('admin.support.messages.show', $message) }}">{{ $message->subject }}</a></td>
                            <td>{{ $message->name }}</td>
                            <td>{{ \App\Models\SupportMessage::STATUSES[$message->status] }}</td>
                            <td>{{ $message->created_at->utc()->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No support messages found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $messages->links() }}
    </div>
</div>
@endsection
