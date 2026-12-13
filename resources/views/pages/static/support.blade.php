@extends('layouts.public')
@php $regionalHeading = \Illuminate\Support\Facades\Lang::get('seo.headings', fallback: false)['support'] ?? null; @endphp
@section('title', __('seo.support_labels.title'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ $regionalHeading ?? __('pages.support_labels.support') }}</h1>
    </div>
    
<p class="sh-text-muted" style="font-size:1.1rem;max-width:640px;margin-bottom:2rem;">{{ __('pages.support_labels.need_help_we_are_here_for_you') }}</p>

<div class="sh-grid" style="grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:2rem;">
<div class="sh-card"><div class="sh-card__body" style="text-align:center;">
<div style="font-size:2rem;margin-bottom:0.75rem;">📖</div>
<h3 class="sh-heading--sm" style="margin-bottom:0.5rem;">{{ __('ui.help.title') }}</h3>
<p class="sh-text-muted" style="margin-bottom:1rem;font-size:0.875rem;">{{ __('pages.support_labels.find_answers_to_common_questions') }}</p>
<a href="{{ \App\Services\InterfaceLinks::route('help.index') }}" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('ui.help.find_answers') }}</a>
</div></div>

<div class="sh-card"><div class="sh-card__body" style="text-align:center;">
<div style="font-size:2rem;margin-bottom:0.75rem;">📧</div>
<h3 class="sh-heading--sm" style="margin-bottom:0.5rem;">{{ __('pages.support_labels.email_support') }}</h3>
<p class="sh-text-muted" style="margin-bottom:1rem;font-size:0.875rem;">{{ __('pages.support_labels.contact_our_team_directly') }}</p>
<a href="mailto:support@shrang.com" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('pages.support_labels.email_us') }}</a>
</div></div>
</div>

@include('partials.mailing-address')

<div class="sh-card">
<div class="sh-card__header">{{ __('pages.support_labels.send_a_message') }}</div>
<div class="sh-card__body">
@if(session('support_sent'))
<div class="sh-notice sh-notice--success">{{ __('pages.support_labels.we_received_your_message') }}</div>
@else
<form method="POST" action="{{ \App\Services\InterfaceLinks::route('support.store') }}">
    @csrf
    <div class="sh-field">
        <label class="sh-label" for="support-name">{{ __('pages.support_labels.your_name') }}</label>
        <input id="support-name" type="text" name="name" maxlength="100" class="sh-input" value="{{ old('name', auth()->user()?->name) }}" autocomplete="name" required>
        @error('name')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-email">{{ __('pages.support_labels.email_address') }}</label>
        <input id="support-email" type="email" name="email" maxlength="254" class="sh-input" value="{{ old('email', auth()->user()?->email) }}" autocomplete="email" required>
        @error('email')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-subject">{{ __('pages.support_labels.subject') }}</label>
        <select id="support-subject" data-shrang-select hidden tabindex="-1" aria-hidden="true" name="subject" class="sh-select">
            @foreach(array_combine(\App\Models\SupportMessage::SUBJECTS, ['general', 'credits', 'quality', 'account', 'broken', 'other']) as $subject => $label)
                <option value="{{ $subject }}" @selected(old('subject', session()->has('helper_prefill') ? 'Other' : null) === $subject)>{{ __('ui.support_subjects.'.$label) }}</option>
            @endforeach
        </select>
        @error('subject')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-song-link">{{ __('pages.support_labels.song_link_optional') }}</label>
        <input id="support-song-link" type="url" name="song_link" maxlength="2048" class="sh-input" value="{{ old('song_link') }}">
        @error('song_link')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-message">{{ __('pages.support_labels.message') }}</label>
        <textarea id="support-message" data-ph-sensitive name="message" class="sh-textarea" minlength="10" maxlength="2000" rows="5" required>{{ old('message', session('helper_prefill')) }}</textarea>
        @error('message')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <div class="cf-turnstile" data-sitekey="{{ config('turnstile.site_key') }}" data-action="{{ \App\Services\SupportInbox::TURNSTILE_ACTION }}" data-size="flexible"></div>
        @error('cf-turnstile-response')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <button type="submit" class="sh-btn sh-btn--primary">{{ __('pages.support_labels.send_message') }}</button>
</form>
@endif
</div></div>

</div>
@endsection
