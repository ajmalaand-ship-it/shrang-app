@extends('layouts.admin')
@section('title', 'Feature-permission emails — Shrang')
@section('content')
<x-admin.side-menu :sections="['homepages', 'permissions']" section="permissions" route="admin.discover.index"
    :targets="['homepages' => 'admin.discover.index', 'permissions' => 'admin.discover.permission-emails']">
<div class="sh-stack">
    <h1 class="sh-heading">Feature-permission emails</h1>
    @if(session('success'))<p class="sh-notice">{{ session('success') }}</p>@endif
    <p>{{ $recipients }} {{ Str::plural('recipient', $recipients) }}</p>
    <p>{{ $deadline ? 'Grace period ends '.$deadline->toDateString().' UTC.' : 'The 30-day grace period starts when New legal pages live is turned on.' }}</p>
    @if($recipients)
        <div class="sh-card sh-card__body">
            <h2>Can we keep featuring your song on Shrang?</h2>
            <p>Reply to support@shrang.com</p>
            @include('emails.feature-permission-copy')
        </div>
        <form method="POST" action="{{ route('admin.discover.permission-emails.send') }}">
            @csrf
            <label><input type="checkbox" name="confirm_send" value="1" required> Confirm sending one email per eligible owner</label>
            <button type="submit" class="sh-btn sh-btn--primary">Send feature-permission emails</button>
        </form>
    @endif
</div>
</x-admin.side-menu>
@endsection
