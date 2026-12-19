@extends('layouts.auth')
@section('title', __('seo.auth_labels.reset_password'))
@section('content')
<h1 class="sh-auth-title">{{ __('ui.auth.reset_title') }}</h1>
<p class="sh-auth-sub">{{ __('ui.auth.reset_sub') }}</p>

@if($errors->any())
    <div class="sh-notice sh-notice--danger">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ \App\Services\InterfaceLinks::route('password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="sh-field">
        <label class="sh-label" for="email">{{ __('ui.auth.email_label') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email ?? '') }}"
               class="sh-input @error('email') sh-input--error @enderror" required autofocus>
        @error('email')<span class="sh-field-error">{{ $message }}</span>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="password">{{ __('ui.auth.new_pass_label') }}</label>
        <input id="password" type="password" name="password"
               class="sh-input @error('password') sh-input--error @enderror" required>
        @error('password')<span class="sh-field-error">{{ $message }}</span>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="password_confirmation">{{ __('ui.auth.confirm_new_pass') }}</label>
        <input id="password_confirmation" type="password" name="password_confirmation"
               class="sh-input" required>
    </div>
    <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">{{ __('ui.auth.reset_btn') }}</button>
</form>
<p class="sh-auth-footer"><a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('login') }}">{{ __('ui.auth.back_to_login') }}</a></p>
@endsection
