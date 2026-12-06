@extends('layouts.public')
@section('title', __('copy.about_title'))
@section('content')
@php($count = count(app(\App\Services\LanguageService::class)->generationLanguages()))
<div class="sh-page-wrap sh-page-wrap--narrow sh-content-page">
    <header class="sh-section sh-content-page__intro">
        <h1 class="sh-heading">{{ __('copy.about_title') }}</h1>
        <p>{{ __('copy.about_lead') }}</p>
        <p class="sh-text-muted">{{ __('copy.about_intro') }}</p>
    </header>

    <div class="sh-stack sh-stack--lg">
        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('copy.about_does') }}</h2>
                <p class="sh-text-muted">{{ __('copy.about_does_body') }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('copy.about_languages') }}</h2>
                <p class="sh-text-muted">{{ __('copy.about_languages_body', ['count' => $count]) }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('copy.about_name') }}</h2>
                <p class="sh-text-muted">{{ __('copy.about_name_body') }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('copy.about_belief') }}</h2>
                <ul class="sh-text-muted">
                    @foreach(['rights', 'privacy', 'ai', 'prices'] as $belief)
                        <li>{{ __('copy.about_'.$belief) }}</li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('copy.about_who') }}</h2>
                <p class="sh-text-muted">{{ __('copy.about_who_body') }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('copy.about_contact') }}</h2>
                <p class="sh-text-muted">{!! __('copy.about_contact_body', [
                    'email' => '<a href="mailto:support@shrang.com">support@shrang.com</a>',
                    'help' => '<a href="'.e(route('help.index')).'">'.e(__('copy.about_help')).'</a>',
                ]) !!}</p>
                <a href="{{ route('create') }}" class="sh-btn sh-btn--primary">{{ __('copy.create_song') }}</a>
            </div>
        </section>
    </div>
</div>
@endsection
