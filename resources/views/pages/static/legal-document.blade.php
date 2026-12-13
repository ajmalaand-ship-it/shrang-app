@php
    [$title, $updated, $body] = explode("\n", __('pages.legal.'.$document, ['staff_creation_access' => __('pages.legal.staff_creation_access'), 'measurement_policy' => \App\Services\GoogleMeasurement::enabled() ? __('measurement.policy') : __('pages.privacy_labels.we_use_essential_cookies_for_authentication_and')]), 3);
    $sections = preg_split('/(?=^\d+\. )/m', trim($body));
    $intro = trim(array_shift($sections));
@endphp
<article class="sh-page-wrap sh-page-wrap--narrow sh-content-page" lang="{{ \App\Services\LanguageService::usesTranslatedInterface() ? app()->getLocale() : 'en' }}" dir="{{ \App\Services\LanguageService::interfaceProfile()['legal_direction'] ?? \App\Services\LanguageService::interfaceProfile()['direction'] }}">
    <header class="sh-section sh-content-page__intro">
        <h1 class="sh-heading">{{ $regionalHeading ?? $title }}</h1>
        @if(\App\Services\LanguageService::usesTranslatedInterface())
            <p class="sh-text-muted">{{ __('legal.translation_notice') }}</p>
        @endif
        <p class="sh-text-muted">{{ $updated }}</p>
        @foreach(explode("\n", $intro) as $line)
            @if($line !== '')
                <p class="sh-text-muted">{{ $line }}</p>
            @endif
        @endforeach
        @if($document === 'privacy')
            <p class="sh-text-muted">{{ __('legal.country_language') }}</p>
        @endif
    </header>

    <div class="sh-stack sh-stack--lg">
        @foreach($sections as $section)
            @php([$heading, $text] = explode("\n", trim($section), 2))
            @php($lines = explode("\n", $text))
            <section class="sh-card">
                <div class="sh-card__body">
                    <h2 class="sh-heading--sm">{{ $heading }}</h2>
                    @foreach($lines as $line)
                        @php($isBullet = str_starts_with($line, '- '))
                        @if($isBullet && !str_starts_with($lines[$loop->index - 1] ?? '', '- '))
                            <ul class="sh-text-muted">
                        @endif

                        @if($isBullet)
                            <li>{{ substr($line, 2) }}</li>
                        @elseif($line !== '')
                            <p class="sh-text-muted">@foreach(explode('support@shrang.com', $line) as $part)@unless($loop->first)<a href="mailto:support@shrang.com">support@shrang.com</a>@endunless{{ $part }}@endforeach</p>
                        @endif

                        @if($isBullet && !str_starts_with($lines[$loop->index + 1] ?? '', '- '))
                            </ul>
                        @endif
                    @endforeach
                    @if($document === 'terms' && str_starts_with($heading, '4.'))
                        <p class="sh-text-muted">{{ __('gifts.terms') }}</p>
                    @endif
                    @if($document === 'privacy' && str_starts_with($heading, '6.') && \App\Services\GoogleMeasurement::enabled())
                        <button type="button" class="sh-btn sh-btn--ghost" data-measurement-settings>{{ __('measurement.settings') }}</button>
                    @endif
                </div>
            </section>
        @endforeach
        @if(in_array($document, ['terms', 'privacy'], true))
            @include('partials.mailing-address')
        @endif
    </div>
</article>
