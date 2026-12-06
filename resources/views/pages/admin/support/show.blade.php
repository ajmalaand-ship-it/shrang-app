@extends('layouts.admin')
@section('title', 'Support message')
@section('content')
<div class="sh-card">
    <div class="sh-card__header">{{ $message->subject }}</div>
    <div class="sh-card__body">
        <p><a href="{{ route('admin.support.messages.index') }}">Back to messages</a></p>
        @if(session('success'))<p class="sh-notice">{{ session('success') }}</p>@endif
        <p>{{ $message->name }} · {{ $message->email }} · {{ $message->created_at->utc()->format('Y-m-d H:i') }} UTC</p>
        <p style="white-space:pre-wrap;overflow-wrap:anywhere;">{{ $message->message }}</p>
        @if($message->song_link)<p style="overflow-wrap:anywhere;">Song link · <a href="{{ $message->song_link }}" target="_blank" rel="noopener noreferrer">{{ $message->song_link }}</a></p>@endif
        @if($message->account_context)
            <p>User {{ $message->user_id ?? 'account deleted' }} · {{ $message->account_context['plan'] }} · {{ $message->account_context['credits'] }} available credits</p>
            @if($message->account_context['job_ids'])
                <p>Recent jobs · {{ implode(', ', $message->account_context['job_ids']) }}</p>
            @endif
        @endif
        <p>Support email · {{ $message->owner_mail_id ?: 'No Resend receipt recorded' }}</p>
        <p>Confirmation · {{ $message->confirmation_mail_id ?: 'No Resend receipt recorded' }}</p>
        <a class="sh-btn sh-btn--ghost" href="mailto:{{ rawurlencode($message->email) }}">Reply</a>
        <form method="POST" action="{{ route('admin.support.messages.update', $message) }}">
            @csrf
            @method('PATCH')
            <div class="sh-field">
                <label class="sh-label" for="support-status">Status</label>
                <select id="support-status" name="status" class="sh-select">
                    @foreach(\App\Models\SupportMessage::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(old('status', $message->status) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')<p class="sh-field-error">{{ $message }}</p>@enderror
            </div>
            <div class="sh-field">
                <label class="sh-label" for="support-note">Private note</label>
                <textarea id="support-note" name="admin_note" maxlength="5000" rows="4" class="sh-textarea">{{ old('admin_note', $message->admin_note) }}</textarea>
                @error('admin_note')<p class="sh-field-error">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="sh-btn sh-btn--primary">Save</button>
        </form>
    </div>
</div>
@endsection
