@extends('layouts.public')
@section('title', __('seo.auth_labels.verify_email'))
@section('content')
<main class="sh-page-wrap">
    <section class="sh-card" style="max-width:640px;margin:clamp(1rem,5vw,4rem) auto">
        <div class="sh-card__body">
            <h1 class="sh-heading">{{ __('ui.auth_labels.verify_your_email') }}</h1>
            <bdi dir="ltr" style="display:block;font-size:1.25rem;font-weight:700;overflow-wrap:anywhere;margin-block:1rem">{{ auth()->user()->email }}</bdi>
            @unless($undeliverable)
                @if(session('confirmation_sent'))
                    <p class="sh-notice sh-notice--success" role="status">{{ session('success') }}</p>
                @endif
                <p class="sh-text">{{ __('confirmation.inbox') }}</p>
                <p class="sh-text">{{ app(\App\Services\SignupBonusService::class)->message('pending', auth()->user()) }}</p>
                @if(session('warning'))
                    <div role="alert" class="sh-notice sh-notice--warning">{{ session('warning') }}</div>
                @endif
            @endunless
            @if(session('error'))
                <div role="alert" class="sh-notice sh-notice--error">{{ session('error') }}</div>
            @endif
            @if($undeliverable)
                <div role="alert" class="sh-notice sh-notice--danger">{{ __($hardBounce ? 'confirmation.missing' : 'reminders.undeliverable') }}</div>
            @else
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button class="sh-btn sh-btn--primary" type="submit">{{ __('confirmation.resend') }}</button>
                </form>
            @endif
            <details style="margin-block:1rem" @if($undeliverable || $errors->has('corrected_email')) open @endif>
                <summary class="sh-btn sh-btn--ghost" style="cursor:pointer;white-space:normal;color:inherit;border-color:currentColor">{{ __('confirmation.change') }}</summary>
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <input type="hidden" name="change_address" value="1">
                    @include('auth.correct-email', ['hideWarning' => true])
                    <button class="sh-btn sh-btn--primary" type="submit">{{ __('confirmation.resend') }}</button>
                </form>
            </details>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="sh-btn" type="submit">{{ __('ui.nav.logout') }}</button>
            </form>
        </div>
    </section>
</main>
@unless($undeliverable)
<script>
(() => {
    // The bounce webhook can arrive after the first page load. Never discard a correction.
    const editing = () => document.querySelector('main details').open;
    async function checkDelivery() {
        if (editing() || document.hidden) return;
        try {
            const response = await fetch(location.pathname, {
                headers: {'X-Confirmation-Status': '1'}, cache: 'no-store', redirect: 'error'
            });
            if (response.ok && response.headers.get('X-Correct-Address') === '1' && !editing()) location.reload();
        } catch {}
    }
    setTimeout(checkDelivery, 5000);
    setTimeout(checkDelivery, 20000);
    window.addEventListener('focus', checkDelivery);
})();
</script>
@endunless
@endsection
