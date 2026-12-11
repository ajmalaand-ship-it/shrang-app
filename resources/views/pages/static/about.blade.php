@extends('layouts.public')
@section('title', __('pages.about.about_title'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow sh-content-page">
    <header class="sh-section sh-content-page__intro">
        <h1 class="sh-heading">{{ __('pages.about.about_title') }}</h1>
        <p>{{ __('pages.about.about_lead') }}</p>
        <p class="sh-text-muted">{{ __('pages.about.about_intro') }}</p>
    </header>

    <div class="sh-stack sh-stack--lg">
        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('pages.about.about_does') }}</h2>
                <p class="sh-text-muted">{{ __('pages.about.about_does_body') }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('pages.about.about_languages') }}</h2>
                <p class="sh-text-muted">{{ __('pages.about.about_languages_body', [
                    'afghan' => __('ui.progress.languages.fa_af'),
                    'iranian' => __('ui.progress.languages.fa_ir'),
                ]) }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('pages.about.about_name') }}</h2>
                <p class="sh-text-muted">{{ __('pages.about.about_name_body') }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('pages.about.about_belief') }}</h2>
                <ul class="sh-text-muted">
                    @foreach(['rights', 'privacy', 'ai', 'prices'] as $belief)
                        <li>{{ __('pages.about.about_'.$belief) }}</li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('pages.about.about_who') }}</h2>
                <p class="sh-text-muted">{{ __('pages.about.about_who_body') }}</p>
            </div>
        </section>

        <section class="sh-card">
            <div class="sh-card__body">
                <h2 class="sh-heading--sm">{{ __('pages.about.about_contact') }}</h2>
                <p class="sh-text-muted">{!! __('pages.about.about_contact_body', [
                    'email' => '<a href="mailto:support@shrang.com">support@shrang.com</a>',
                    'help' => '<a href="'.e(\App\Services\InterfaceLinks::route('help.index')).'">'.e(__('pages.about.about_help')).'</a>',
                ]) !!}</p>
                <a href="{{ \App\Services\InterfaceLinks::route('create') }}" class="sh-btn sh-btn--primary">{{ __('ui.product.create_song') }}</a>
            </div>
        </section>
    </div>
</div>
@endsection
