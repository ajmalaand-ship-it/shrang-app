<dialog id="help-helper" class="help-helper" aria-labelledby="help-helper-title"
        data-ask-url="{{ \App\Services\InterfaceLinks::route('help.helper.ask') }}"
        data-feedback-url="{{ \App\Services\InterfaceLinks::route('help.helper.feedback', '00000000-0000-0000-0000-000000000000') }}"
        data-site-key="{{ auth()->guest() && !session('help_helper_verified') ? config('turnstile.site_key') : '' }}"
        data-needs-verification="{{ auth()->guest() && !session('help_helper_verified') ? '1' : '0' }}"
        data-turnstile-action="{{ \App\Services\HelpHelper::TURNSTILE_ACTION }}"
        data-label-colon="{{ \App\Services\InterfaceFormat::labelColon() }}"
        data-labels="{{ json_encode(array_replace_recursive(trans('ui.helper', [], 'en'), trans('ui.helper'))) }}">
    <div class="help-helper__sheet">
        <header class="help-helper__header">
            <h2 id="help-helper-title" class="sh-heading--sm">{{ __('ui.helper.title') }}</h2>
            <form method="dialog"><button type="submit" class="sh-btn sh-btn--ghost" aria-label="{{ __('ui.helper.close') }}">✕</button></form>
        </header>
        <div class="help-helper__messages" role="log" aria-live="polite" data-ph-sensitive></div>
        <p class="help-helper__status" role="status" hidden></p>
        <form class="help-helper__ask">
            @csrf
            <div data-helper-turnstile hidden></div>
            <div class="help-helper__input">
                <input type="text" class="sh-input" name="question" maxlength="500" dir="auto" required
                       aria-label="{{ __('ui.helper.placeholder') }}" placeholder="{{ __('ui.helper.placeholder') }}" data-ph-sensitive>
                <button type="submit" class="sh-btn sh-btn--primary">{{ __('ui.helper.send') }}</button>
            </div>
        </form>
        <footer>
            <span class="sh-text-muted">{{ __('ui.helper.notice') }}</span>
            <a href="{{ \App\Services\InterfaceLinks::route('support') }}" data-helper-contact>{{ __('ui.helper.contact') }}</a>
        </footer>
        <form method="post" action="{{ \App\Services\InterfaceLinks::route('help.helper.contact') }}" class="help-helper__contact" hidden>
            @csrf
            <input type="hidden" name="conversation">
            <input type="hidden" name="question" data-ph-sensitive>
            <input type="hidden" name="status">
        </form>
    </div>
</dialog>
<script src="{{ asset('js/help-helper.js') }}?v={{ filemtime(public_path('js/help-helper.js')) }}" defer></script>
