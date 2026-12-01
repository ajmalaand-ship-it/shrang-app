@extends('layouts.public')
@section('title', 'Verify Email — Shrang')
@section('content')
<main class="sh-page-wrap">
    <section class="sh-card" style="max-width:640px;margin:4rem auto;">
        <div class="sh-card__body">
            <h1 class="sh-heading">Verify your email</h1>
            <p class="sh-text">{{ app(\App\Services\SignupBonusService::class)->message('pending') }}</p>
            <p class="sh-text">Your account is ready, but your email address must be verified before you can use Shrang.</p>

            @if (session('success'))
                <div class="sh-notice sh-notice--success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="sh-notice sh-notice--error">{{ session('error') }}</div>
            @endif

            <div style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-top:1.5rem;">
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button class="sh-btn sh-btn--primary" type="submit">Resend verification email</button>
                </form>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="sh-btn" type="submit">Log out</button>
                </form>
            </div>
        </div>
    </section>
</main>
@endsection
