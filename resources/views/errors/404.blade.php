@extends('layouts.public', ['missingPage' => true])
@section('title', __('seo.error_titles.not_found'))
@section('head_extra')
<meta name="robots" content="noindex">
@endsection
@section('content')
<section class="sh-page-wrap sh-page-wrap--narrow sh-content-page" data-missing-page>
    <header class="sh-section sh-content-page__intro">
        <p class="sh-text-muted" dir="ltr">404</p>
        <h1 class="sh-heading">{{ __('ui.http_errors.not_found') }}</h1>
    </header>
    <nav class="sh-stack">
        <a class="sh-btn sh-btn--primary" href="{{ \App\Services\InterfaceLinks::route('create') }}">{{ __('seo.titles.create_title') }}</a>
        <div style="display:flex; flex-wrap:wrap; gap:.75rem; justify-content:center">
            @foreach(['styles.index' => 'ui.http_errors.styles', 'discover' => 'ui.http_errors.examples',
                      'pricing' => 'ui.footer.pricing', 'help.index' => 'ui.help.title', 'home' => 'Home'] as $destination => $label)
                <a class="sh-btn sh-btn--ghost" href="{{ \App\Services\InterfaceLinks::route($destination) }}">{{ __($label) }}</a>
            @endforeach
        </div>
    </nav>
</section>
@endsection
