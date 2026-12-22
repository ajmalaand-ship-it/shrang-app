@extends('layouts.app')
@section('title', __('seo.account_text_labels.title'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">

    <div class="account-header" style="margin-bottom:1.5rem;">
        <h1 class="sh-heading">{{ __('ui.account.heading') }}</h1>
        <p class="sh-text-muted">{{ __('ui.account.sub') }}</p>
    </div>

    <x-notice />
    @if($user->needsGooglePasswordSetup())
        @include('partials.google-password-reminder', ['dismissible' => false])
    @endif

    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">{{ __('ui.product.google_sign_in') }}</div>
        <div class="sh-card__body">
            @error('google')<div class="sh-notice sh-notice--danger">{{ $message }}</div>@enderror
            @if($googleConnected)
                <p>{{ __('ui.product.google_linked') }}</p>
            @else
                <p>{{ __('ui.product.google_link_prompt') }}</p>
                <form method="POST" action="{{ route('account.google.connect') }}">
                    @csrf
                    <div class="sh-field">
                        <label class="sh-label" for="google-current-password">{{ __('ui.account.current_pass_label') }}</label>
                        <input class="sh-input" id="google-current-password" name="current_password" type="password" autocomplete="current-password" required>
                        @error('current_password')<span class="sh-field-error">{{ $message }}</span>@enderror
                    </div>
                    <button class="sh-btn sh-btn--primary" type="submit">{{ __('ui.product.google_add') }}</button>
                </form>
                <p>{{ __('pages.account.don_t_know_your_shrang_password_sign') }}</p>
            @endif
        </div>
    </div>

    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__body" style="display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap;">
            <div style="width:64px;height:64px;border-radius:50%;background:var(--sh-orange);display:flex;align-items:center;justify-content:center;font-size:1.5rem;font-weight:700;color:#fff;flex-shrink:0;">{{ strtoupper(substr($user->name, 0, 1)) }}</div>
            <div style="flex:1;">
                <div style="font-size:1.1rem;font-weight:600;">{{ $user->name }}</div>
                <div class="sh-text-muted">{{ $user->email }}</div>
                <div style="display:flex;gap:0.5rem;margin-top:0.5rem;flex-wrap:wrap;">
                    <span class="sh-badge">{{ __('ui.account_role.'.$user->role) }}</span>
                    @php
                        $preference = $user->preferred_language;
                        $languageLabel = match (true) {
                            $preference === 'fa-ir' => config('interface.locales.fa-ir.name'),
                            in_array($preference, ['fa', 'fa_af', 'fa_ir'], true) => config('interface.locales.fa.name'),
                            \App\Services\LanguageService::usesTranslatedInterface() => app(\App\Services\LanguageService::class)->generationLanguages()[$preference]['english']
                                ?? \App\Services\LanguageService::interfaceProfile($preference)['name'],
                            default => strtoupper($preference),
                        };
                    @endphp
                    <span class="sh-badge sh-badge--lang">{{ $languageLabel }}</span>
                    @php
                        $membershipDate = \App\Services\InterfaceFormat::date($user->created_at, 'M Y');
                    @endphp
                    <span class="sh-badge">
                        {{ \Illuminate\Support\Facades\Lang::hasForLocale('dates.member_since', app()->getLocale())
                            ? __('dates.member_since', ['date' => $membershipDate])
                            : __('ui.account.member_since').' '.$membershipDate }}</span>
                </div>
            </div>
            <div style="text-align:center;">
                <div style="font-size:1.5rem;font-weight:700;color:var(--sh-orange);">{{ \App\Services\InterfaceFormat::number($user->credit_balance ?? 0) }}</div>
                <div class="sh-text-muted" style="font-size:0.8rem;">{{ __('ui.create.credits_unit') }}</div>
                <a href="{{ route('credits') }}" class="sh-btn sh-btn--primary sh-btn--sm" style="margin-top:0.5rem;">{{ __('ui.account.buy_credits_btn') }}</a>
            </div>
        </div>
    </div>

    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">{{ __('ui.account.profile_heading') }}</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('account.profile') }}">
                @csrf
                @method('PATCH')
                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.account.name_label') }}</label>
                    <input type="text" name="name" class="sh-input @error('name') sh-input--error @enderror" value="{{ old('name', $user->name) }}">
                    @error('name')<span class="sh-field-error">{{ $message }}</span>@enderror
                </div>
                <div class="sh-field">
                    <label class="sh-label" for="account-email">{{ __('ui.account.email_label') }}</label>
                    <input id="account-email" type="email" name="email" class="sh-input @error('email') sh-input--error @enderror" value="{{ old('email', $user->email) }}">
                    @error('email')<span class="sh-field-error">{{ $message }}</span>@enderror
                </div>
                <button type="submit" class="sh-btn sh-btn--primary">{{ __('ui.account.save_profile_btn') }}</button>
            </form>
        </div>
    </div>

    @php $interfaceLanguages = app(\App\Services\LanguageService::class)->interfaceLocales(); @endphp
    <div class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">{{ __('ui.account.prefs_heading') }}</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('account.preferences') }}">
                @csrf
                @method('PATCH')
                @if(count($interfaceLanguages) > 1)
                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.account_text_labels.app_language') }}</label>
                    <select data-shrang-select hidden tabindex="-1" aria-hidden="true" name="preferred_language" class="sh-select">
                        @foreach(app(\App\Services\LanguageService::class)->interfaceLocales() as $code => $language)
                            <option value="{{ $code }}" @selected($code === $user->preferred_language || ($code === 'fa' && in_array($user->preferred_language, ['fa_af', 'fa_ir'], true)))>{{ $language['account_name'] ?? $language['name'] }}</option>
                        @endforeach
                    </select>
                    <span class="sh-field-help">{{ __('pages.account.the_language_used_for_the_shrang_interface') }}</span>
                </div>
                @endif
                @include('pages.account.song-select', ['selected' => $user->song_language])
                <button type="submit" class="sh-btn sh-btn--primary">{{ __('ui.account.save_prefs_btn') }}</button>
            </form>
        </div>
    </div>

    <div id="password-settings" class="sh-card" style="margin-bottom:1.5rem;">
        <div class="sh-card__header">{{ __('ui.account.password_heading') }}</div>
        <div class="sh-card__body">
            @if($googleConnected)
                <p>{{ __('ui.product.google_no_password') }}</p>
                <form method="POST" action="{{ route('account.password.setup') }}" style="margin-bottom:1rem;">
                    @csrf
                    <button type="submit" class="sh-btn sh-btn--ghost">{{ __('ui.partials_labels.set_a_password') }}</button>
                </form>
                <p>{{ __('pages.account.after_requesting_the_link_sign_out_before') }}</p>
            @endif

            <form method="POST" action="{{ route('account.password') }}">
                @csrf
                @method('PATCH')
                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.account.current_pass_label') }}</label>
                    <input type="password" name="current_password" class="sh-input @error('current_password') sh-input--error @enderror">
                    @error('current_password')<span class="sh-field-error">{{ $message }}</span>@enderror
                </div>
                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.account.new_pass_label') }}</label>
                    <input type="password" name="password" class="sh-input @error('password') sh-input--error @enderror">
                    @error('password')<span class="sh-field-error">{{ $message }}</span>@enderror
                </div>
                <div class="sh-field">
                    <label class="sh-label">{{ __('ui.account.confirm_pass_label') }}</label>
                    <input type="password" name="password_confirmation" class="sh-input">
                </div>
                <button type="submit" class="sh-btn sh-btn--primary">{{ __('ui.account.change_pass_btn') }}</button>
            </form>
        </div>
    </div>

    <div id="delete-account" class="sh-card" style="border-color:rgba(224,92,92,0.3);margin-bottom:1.5rem;">
        <div class="sh-card__header" style="color:var(--sh-danger);">{{ __('ui.account.delete_heading') }}</div>
        <div class="sh-card__body">
            <p class="sh-text-muted" style="margin-bottom:1rem;">{{ __('pages.account.permanently_delete_your_account_and_clips_this') }}</p>
            @if(session('deletion_error'))
                <div id="account-delete-error" class="sh-notice sh-notice--danger" role="alert" tabindex="-1">{{ session('deletion_error') }}</div>
            @elseif($errors->has('account'))
                <div id="account-delete-error" class="sh-notice sh-notice--danger" role="alert" tabindex="-1">{{ $errors->first('account') }}</div>
            @endif
            @if($googleConnected && $errors->has('google'))
                <div class="sh-notice sh-notice--danger" role="alert">{{ $errors->first('google') }}</div>
            @endif
            @if($googleConnected)
                @if($googleDeletionVerified)
                    <p role="status">{{ __('ui.product.google_verified') }}</p>
                @endif
                <form method="POST" action="{{ route('account.google.verify-deletion') }}">
                    @csrf
                    <button type="submit" class="sh-btn sh-btn--ghost">{{ __('ui.product.google_verify') }}</button>
                </form>
            @endif
            <form id="account-delete-form" method="POST" action="{{ route('account.destroy') }}">
                @csrf
                @method('DELETE')
                @if($googleConnected)
                    <details id="account-delete-password-option">
                        <summary>{{ __('ui.account_text_labels.use_password_instead') }}</summary>
                @endif
                <div class="sh-field">
                    <label class="sh-label" for="account-delete-password">{{ __('ui.account.current_pass_label') }}</label>
                    <input type="password" name="password" id="account-delete-password" autocomplete="current-password" @if($googleConnected)disabled @else required @endif class="sh-input">
                </div>
                @if($googleConnected)
                    </details>
                @endif
                <button type="submit" id="account-delete-open" class="sh-btn sh-btn--danger" aria-haspopup="dialog" aria-controls="account-delete-dialog" disabled>{{ __('ui.account.delete_btn') }}</button>
            </form>
        </div>
    </div>

    <div id="account-delete-backdrop" class="studio-dialog-backdrop" hidden>
        <section id="account-delete-dialog" class="studio-dialog" role="dialog" aria-modal="true" aria-labelledby="account-delete-title" aria-describedby="account-delete-description" tabindex="-1">
            <h2 id="account-delete-title" class="studio-dialog__title">{{ __('ui.account_text_labels.delete_your_account') }}</h2>
            <p id="account-delete-description" class="studio-dialog__text">{{ __('ui.account_text_labels.this_cannot_be_undone') }}</p>
            <div class="studio-dialog__actions">
                <button id="account-delete-cancel" type="button" class="sh-btn sh-btn--ghost">{{ __('ui.common.cancel') }}</button>
                <button id="account-delete-confirm" type="button" class="sh-btn sh-btn--danger">{{ __('ui.account.delete_btn') }}</button>
            </div>
        </section>
    </div>
</div>
@endsection

@section('page_js')
<script>
(function () {
    const form = document.getElementById('account-delete-form');
    const openButton = document.getElementById('account-delete-open');
    const backdrop = document.getElementById('account-delete-backdrop');
    const dialog = document.getElementById('account-delete-dialog');
    const cancelButton = document.getElementById('account-delete-cancel');
    const confirmButton = document.getElementById('account-delete-confirm');
    let submitting = false;
    const passwordOption = document.getElementById('account-delete-password-option');
    const passwordInput = document.getElementById('account-delete-password');
    if (passwordOption) passwordOption.addEventListener('toggle', function () {
        passwordInput.disabled = !passwordOption.open;
        passwordInput.required = passwordOption.open;
        if (!passwordOption.open) passwordInput.value = '';
    });
    const deletionError = document.getElementById('account-delete-error');
    if (deletionError) deletionError.focus();

    function closeDialog() {
        if (submitting) return;
        backdrop.hidden = true;
        document.body.classList.remove('studio-dialog-open');
        openButton.focus();
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (submitting || !backdrop.hidden || !form.reportValidity()) return;
        backdrop.hidden = false;
        document.body.classList.add('studio-dialog-open');
        cancelButton.focus();
    });
    cancelButton.addEventListener('click', closeDialog);
    backdrop.addEventListener('pointerdown', function (event) {
        if (event.target === backdrop) event.preventDefault();
    });
    document.addEventListener('keydown', function (event) {
        if (backdrop.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDialog();
        } else if (event.key === 'Tab') {
            event.preventDefault();
            if (submitting) dialog.focus();
            else if (document.activeElement === cancelButton) confirmButton.focus();
            else cancelButton.focus();
        }
    });
    document.addEventListener('focusin', function (event) {
        if (!backdrop.hidden && !dialog.contains(event.target)) {
            (submitting ? dialog : cancelButton).focus();
        }
    });
    confirmButton.addEventListener('click', function () {
        if (submitting || backdrop.hidden) return;
        if (!form.checkValidity()) {
            closeDialog();
            form.reportValidity();
            return;
        }
        submitting = true;
        openButton.disabled = true;
        cancelButton.disabled = true;
        confirmButton.disabled = true;
        dialog.setAttribute('aria-busy', 'true');
        dialog.focus();
        // Keep the existing action, CSRF token, DELETE override and password.
        HTMLFormElement.prototype.submit.call(form);
    });
    // No destructive submission is available before the confirmation handler is ready.
    openButton.disabled = false;
})();
</script>
@endsection
