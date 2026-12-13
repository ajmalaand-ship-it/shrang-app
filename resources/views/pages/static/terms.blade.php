@extends('layouts.public')
@php $regionalHeading = \Illuminate\Support\Facades\Lang::get('seo.headings', fallback: false)['terms'] ?? null; @endphp
@section('title', __('seo.terms_labels.title'))
@section('content')
@if(app(\App\Services\LegalSettings::class)->enabled())
    @include('pages.static.legal-document', ['document' => 'terms'])
@else
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ $regionalHeading ?? __('pages.terms_labels.terms_of_service') }}</h1>
    </div>
    @if(\App\Services\LanguageService::usesTranslatedInterface())
        <p class="sh-text-muted">{{ __('legal.translation_notice') }}</p>
    @endif

<p class="sh-text-muted" style="margin-bottom:1.5rem;">{{ __('pages.privacy_labels.last_updated_may_2026') }}</p>

<div class="sh-stack">
<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.terms_labels.1_acceptance_of_terms') }}</h3>
<p class="sh-text-muted">{{ __('pages.terms_labels.by_creating_an_account_or_using_shrang') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.terms_labels.2_use_of_the_service') }}</h3>
<p class="sh-text-muted">{{ __('pages.terms_labels.you_may_use_shrang_to_create_ai') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.terms_labels.3_credits_and_payments') }}</h3>
<p class="sh-text-muted">{{ __('pages.terms_labels.credits_are_non_refundable_except_where_required') }}</p>
<p class="sh-text-muted">{{ __('gifts.terms') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.terms_labels.4_intellectual_property') }}</h3>
<p class="sh-text-muted">{{ __('pages.terms_labels.you_retain_ownership_of_the_lyrics_and') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.terms_labels.5_account_termination') }}</h3>
<p class="sh-text-muted">{{ __('pages.terms_labels.we_reserve_the_right_to_suspend_or') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.terms_labels.6_limitation_of_liability') }}</h3>
<p class="sh-text-muted">{{ __('pages.terms_labels.shrang_is_provided_as_is_we_are') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.terms_labels.7_contact') }}</h3>
<p class="sh-text-muted">{!! __('pages.terms_labels.support_link', ['support' => '<a href="' . e(\App\Services\InterfaceLinks::route('support')) . '">' . e(__('ui.support_labels.support_page')) . '</a>']) !!}</p>
@include('partials.mailing-address')
</div></div>
</div>

</div>
@endif
@endsection
