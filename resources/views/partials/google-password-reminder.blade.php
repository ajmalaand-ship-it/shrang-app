<section class="sh-card" data-google-password-reminder style="margin-bottom:1.5rem;" aria-label="Optional password setup">
    <div class="sh-card__body">
        <p>Set a password so you can also log in with your email (optional)</p>
        <div style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:center;">
            <a class="sh-btn sh-btn--ghost" href="{{ route('account') }}#password-settings">Set a password</a>
            @if($dismissible ?? false)
                <form method="POST" action="{{ route('studio.password-reminder.dismiss', $clip) }}" data-password-reminder-dismiss>
                    @csrf
                    <button type="submit" class="sh-btn sh-btn--ghost">Dismiss</button>
                </form>
            @endif
        </div>
        <p role="alert" data-password-reminder-error hidden>Could not dismiss this reminder. Please try again.</p>
    </div>
</section>
@if($dismissible ?? false)
    @once
        <script src="{{ asset('js/google-password-reminder.js') }}?v={{ filemtime(public_path('js/google-password-reminder.js')) }}" defer></script>
    @endonce
@endif
