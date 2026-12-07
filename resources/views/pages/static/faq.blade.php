@extends('layouts.public')
@section('title', __('seo.faq_labels.title'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ __('pages.faq.heading') }}</h1>
    </div>

<div class="sh-card"><div class="sh-card__body">@include('partials.pricing-costs')</div></div>
<div class="sh-stack">
<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.faq.q_languages') }}</h3>
<p class="sh-text-muted">{{ __('pages.faq.a_languages') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.faq.q_how_long') }}</h3>
<p class="sh-text-muted">{{ __('pages.faq.a_how_long') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.faq.q_own_music') }}</h3>
<p class="sh-text-muted">{{ __('pages.faq.a_own_music') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.faq.q_credits_fail') }}</h3>
<p class="sh-text-muted">{{ __('pages.faq.a_credits_fail') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.faq.q_download') }}</h3>
<p class="sh-text-muted">{{ __('pages.faq.a_download') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.faq.q_more_credits') }}</h3>
<p class="sh-text-muted">{{ __('pages.faq.a_more_credits') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.faq.q_payment_secure') }}</h3>
<p class="sh-text-muted">{{ __('pages.faq.a_payment_secure') }}</p>
</div></div>
</div>

<div style="text-align:center;margin-top:2rem;">
<p class="sh-text-muted" style="margin-bottom:1rem;">{{ __('pages.faq.still_questions') }}</p>
<a href="{{ \App\Services\InterfaceLinks::route('support') }}" class="sh-btn sh-btn--ghost">{{ __('pages.faq.contact_support') }}</a>
</div>

</div>
@endsection
