@extends('layouts.auth')
@section('title', 'Confirm your Shrang account')
@section('content')
<h1 class="sh-auth-title">Confirm your Shrang account</h1>
<p class="sh-auth-sub">We sent a 6-digit code to your Shrang email. Enter it to finish Google Login.</p>
<p>The code expires 10 minutes after your request. You have up to 5 attempts.</p>
@if(session('success'))<div class="sh-notice sh-notice--success">{{ session('success') }}</div>@endif
@error('confirmation')<div class="sh-notice sh-notice--danger">{{ $message }}</div>@enderror
<form method="POST" action="{{ route('auth.google.confirm.verify') }}">
    @csrf
    <div class="sh-field">
        <label class="sh-label" for="code">Confirmation code</label>
        <input class="sh-input" id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
    </div>
    <button class="sh-btn sh-btn--primary" type="submit">Confirm your Shrang account</button>
</form>
<form method="POST" action="{{ route('auth.google.confirm.resend') }}">
    @csrf
    <button class="sh-btn" type="submit">Resend code</button>
</form>
<p>Wait at least 60 seconds between resends. Up to 3 resends; a new code replaces the old one.</p>
<p><a href="{{ route('auth.google') }}">Restart Google Login</a> · <a href="{{ route('password.request') }}">Password recovery</a></p>
@endsection
