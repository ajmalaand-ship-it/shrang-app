@extends('layouts.auth')
@section('title', __('seo.auth_labels.forgot_password'))
@section('content')
<h1 class="sh-auth-title">{{ __('ui.auth.forgot_title') }}</h1>
<p class="sh-auth-sub">{{ __('ui.auth.forgot_sub') }}</p>

@if(session('success'))
    <div class="sh-notice sh-notice--success">{{ session('success') }}</div>
@endif
@if($errors->has('email'))
    <div class="sh-notice sh-notice--danger">{{ $errors->first('email') }}</div>
@endif

<form method="POST" action="{{ \App\Services\InterfaceLinks::route('password.email') }}">
    @csrf
    <div class="sh-field">
        <label class="sh-label" for="email">{{ __('ui.auth.email_label') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}"
               class="sh-input @error('email') sh-input--error @enderror" required autofocus>
        @error('email')<span class="sh-field-error">{{ $message }}</span>@enderror
    </div>
    <button type="submit" class="sh-btn sh-btn--primary sh-btn--full">{{ __('ui.auth.send_reset_btn') }}</button>
</form>
<p class="sh-auth-footer"><a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route('login') }}">{{ __('ui.auth.back_to_login') }}</a></p>
@endsection
