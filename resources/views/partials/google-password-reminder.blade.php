<section class="sh-card" data-google-password-reminder style="margin-bottom:1.5rem;" aria-label="{{ __('ui.partials_labels.optional_password_setup') }}">
    <div class="sh-card__body">
        <p>{{ __('ui.partials_labels.set_a_password_so_you_can_also') }}</p>
        <div style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:center;">
            <a class="sh-btn sh-btn--ghost" href="{{ \App\Services\InterfaceLinks::route('account') }}#password-settings">{{ __('ui.partials_labels.set_a_password') }}</a>
            @if($dismissible ?? false)
                <form method="POST" action="{{ route('studio.password-reminder.dismiss', $clip) }}" data-password-reminder-dismiss>
                    @csrf
                    <button type="submit" class="sh-btn sh-btn--ghost">{{ __('ui.partials_labels.dismiss') }}</button>
                </form>
            @endif
        </div>
        <p role="alert" data-password-reminder-error hidden>{{ __('ui.partials_labels.could_not_dismiss_this_reminder_please_try') }}</p>
    </div>
</section>
@if($dismissible ?? false)
    @once
        <script src="{{ asset('js/google-password-reminder.js') }}?v={{ filemtime(public_path('js/google-password-reminder.js')) }}" defer></script>
    @endonce
@endif
