@extends('layouts.public')
@section('title', __('seo.auth_labels.verify_email'))
@section('content')
<main class="sh-page-wrap">
    <section class="sh-card" style="max-width:640px;margin:4rem auto;">
        <div class="sh-card__body">
            <h1 class="sh-heading">{{ __('ui.auth_labels.verify_your_email') }}</h1>
            @unless($undeliverable)
            <p class="sh-text">{{ app(\App\Services\SignupBonusService::class)->message('pending', auth()->user()) }}</p>
            <p class="sh-text">{{ __('reminders.open_inbox') }}</p>

            @if (session('warning'))
                <div role="alert" class="sh-notice sh-notice--warning">{{ session('warning') }}</div>
            @endif
            @if (session('success'))
                <div class="sh-notice sh-notice--success">{{ session('success') }}</div>
            @endif
            @endunless
            @if (session('error'))
                <div class="sh-notice sh-notice--error">{{ session('error') }}</div>
            @endif

            <div style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-top:1.5rem;">
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    @if($undeliverable)
                        @include('auth.correct-email')
                    @endif
                    <button class="sh-btn sh-btn--primary" type="submit">{{ __('ui.auth_labels.resend_verification_email') }}</button>
                </form>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="sh-btn" type="submit">{{ __('ui.nav.logout') }}</button>
                </form>
            </div>
        </div>
    </section>
</main>
@endsection
