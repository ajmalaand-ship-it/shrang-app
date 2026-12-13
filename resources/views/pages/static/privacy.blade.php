@extends('layouts.public')
@php $regionalHeading = \Illuminate\Support\Facades\Lang::get('seo.headings', fallback: false)['privacy'] ?? null; @endphp
@section('title', __('seo.privacy_labels.title'))
@section('content')
@if(app(\App\Services\LegalSettings::class)->enabled())
    @include('pages.static.legal-document', ['document' => 'privacy'])
@else
<div class="sh-page-wrap sh-page-wrap--narrow">
    <div style="margin-bottom:2rem;">
        <h1 class="sh-heading">{{ $regionalHeading ?? __('pages.privacy_labels.privacy_policy') }}</h1>
    </div>
    @if(\App\Services\LanguageService::usesTranslatedInterface())
        <p class="sh-text-muted">{{ __('legal.translation_notice') }}</p>
    @endif

<p class="sh-text-muted" style="margin-bottom:1.5rem;">{{ __('pages.privacy_labels.last_updated_may_2026') }}</p>

<div class="sh-stack">
<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.privacy_labels.what_we_collect') }}</h3>
<p class="sh-text-muted">{{ __('pages.privacy_labels.we_collect_your_name_email_address_and') }}</p>
<p class="sh-text-muted">{{ __('legal.country_language') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.privacy_labels.how_we_use_your_data') }}</h3>
<p class="sh-text-muted">{{ __('pages.privacy_labels.your_data_is_used_to_provide_the') }}</p>
<p class="sh-text-muted">{{ __('pages.legal.staff_creation_access') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.privacy_labels.third_party_services') }}</h3>
<p class="sh-text-muted">{{ __('pages.privacy_labels.we_use_google_lyria_ai_oauth_stripe') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.privacy_labels.your_rights') }}</h3>
<p class="sh-text-muted">{{ __('pages.privacy_labels.you_can_delete_your_account_and_clips') }}</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.privacy_labels.cookies') }}</h3>
<p class="sh-text-muted">{{ \App\Services\GoogleMeasurement::enabled() ? __('measurement.policy') : __('pages.privacy_labels.we_use_essential_cookies_for_authentication_and') }}
@if(\App\Services\GoogleMeasurement::enabled())
    <button type="button" class="sh-btn sh-btn--ghost" data-measurement-settings>{{ __('measurement.settings') }}</button>
@endif</p>
</div></div>

<div class="sh-card"><div class="sh-card__body">
<h3 class="sh-heading--sm" style="margin-bottom:0.75rem;">{{ __('pages.privacy_labels.contact') }}</h3>
<p class="sh-text-muted">{!! __('pages.privacy_labels.support_link', ['support' => '<a href="' . e(\App\Services\InterfaceLinks::route('support')) . '">' . e(__('ui.support_labels.support_page')) . '</a>']) !!}</p>
@include('partials.mailing-address')
</div></div>
</div>

</div>
@endif
@endsection
