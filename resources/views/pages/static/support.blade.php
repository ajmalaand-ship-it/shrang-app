@extends('layouts.public')
@section('title', 'Support — Shrang')
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">Support</h1>
    </div>
    
<p class="sh-text-muted" style="font-size:1.1rem;max-width:640px;margin-bottom:2rem;">Need help? We are here for you. We usually reply within 1–2 days.</p>

<div class="sh-grid" style="grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:2rem;">
<div class="sh-card"><div class="sh-card__body" style="text-align:center;">
<div style="font-size:2rem;margin-bottom:0.75rem;">📖</div>
<h3 class="sh-heading--sm" style="margin-bottom:0.5rem;">{{ __('help.title') }}</h3>
<p class="sh-text-muted" style="margin-bottom:1rem;font-size:0.875rem;">Find answers to common questions.</p>
<a href="{{ route('help.index') }}" class="sh-btn sh-btn--ghost sh-btn--sm">{{ __('help.find_answers') }}</a>
</div></div>

<div class="sh-card"><div class="sh-card__body" style="text-align:center;">
<div style="font-size:2rem;margin-bottom:0.75rem;">📧</div>
<h3 class="sh-heading--sm" style="margin-bottom:0.5rem;">Email Support</h3>
<p class="sh-text-muted" style="margin-bottom:1rem;font-size:0.875rem;">Contact our team directly.</p>
<a href="mailto:support@shrang.com" class="sh-btn sh-btn--ghost sh-btn--sm">Email Us</a>
</div></div>
</div>

<div class="sh-card">
<div class="sh-card__header">Send a Message</div>
<div class="sh-card__body">
@if(session('support_sent'))
<div class="sh-notice sh-notice--success">We received your message.</div>
@else
<form method="POST" action="{{ route('support.store') }}">
    @csrf
    <div class="sh-field">
        <label class="sh-label" for="support-name">Your name</label>
        <input id="support-name" type="text" name="name" maxlength="100" class="sh-input" value="{{ old('name', auth()->user()?->name) }}" autocomplete="name" required>
        @error('name')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-email">Email address</label>
        <input id="support-email" type="email" name="email" maxlength="254" class="sh-input" value="{{ old('email', auth()->user()?->email) }}" autocomplete="email" required>
        @error('email')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-subject">Subject</label>
        <select id="support-subject" data-shrang-select hidden tabindex="-1" aria-hidden="true" name="subject" class="sh-select">
            @foreach(\App\Models\SupportMessage::SUBJECTS as $subject)
                <option value="{{ $subject }}" @selected(old('subject', session()->has('helper_prefill') ? 'Other' : null) === $subject)>{{ $subject }}</option>
            @endforeach
        </select>
        @error('subject')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-song-link">Song link (optional)</label>
        <input id="support-song-link" type="url" name="song_link" maxlength="2048" class="sh-input" value="{{ old('song_link') }}">
        @error('song_link')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <label class="sh-label" for="support-message">Message</label>
        <textarea id="support-message" data-ph-sensitive name="message" class="sh-textarea" minlength="10" maxlength="2000" rows="5" required>{{ old('message', session('helper_prefill')) }}</textarea>
        @error('message')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sh-field">
        <div class="cf-turnstile" data-sitekey="{{ config('turnstile.site_key') }}" data-action="{{ \App\Services\SupportInbox::TURNSTILE_ACTION }}" data-size="flexible"></div>
        @error('cf-turnstile-response')<p class="sh-field-error">{{ $message }}</p>@enderror
    </div>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <button type="submit" class="sh-btn sh-btn--primary">Send Message</button>
</form>
@endif
</div></div>

</div>
@endsection
