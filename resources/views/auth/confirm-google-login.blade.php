@extends('layouts.auth')
@section('title', __('seo.auth_labels.confirm_google_login'))
@section('content')
<h1 class="sh-auth-title">{{ __('ui.auth_labels.confirm_your_shrang_account') }}</h1>
<p class="sh-auth-sub">{{ __('ui.product.google_confirm_page') }}</p>
<p>{{ __('pages.auth.the_code_expires_10_minutes_after_your') }}</p>
@if(session('success'))<div class="sh-notice sh-notice--success">{{ session('success') }}</div>@endif
@error('confirmation')<div class="sh-notice sh-notice--danger">{{ $message }}</div>@enderror
<form method="POST" action="{{ route('auth.google.confirm.verify') }}">
    @csrf
    <div class="sh-field">
        <label class="sh-label" for="code">{{ __('ui.auth_labels.confirmation_code') }}</label>
        <input class="sh-input" id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
    </div>
    <button class="sh-btn sh-btn--primary" type="submit">{{ __('ui.auth_labels.confirm_your_shrang_account') }}</button>
</form>
<form method="POST" action="{{ route('auth.google.confirm.resend') }}">
    @csrf
    <button class="sh-btn" type="submit">{{ __('ui.auth_labels.resend_code') }}</button>
</form>
<p>{{ __('pages.auth.wait_at_least_60_seconds_between_resends') }}</p>
<p><a href="{{ route('auth.google') }}">{{ __('ui.product.google_restart') }}</a> · <a href="{{ \App\Services\InterfaceLinks::route('password.request') }}">{{ __('ui.auth_labels.password_recovery') }}</a></p>
@endsection
