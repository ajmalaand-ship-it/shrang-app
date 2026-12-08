@php
    [$title, $updated, $body] = explode("\n", __('pages.legal.'.$document, ['staff_creation_access' => __('pages.legal.staff_creation_access')]), 3);
    $sections = preg_split('/(?=^\d+\. )/m', trim($body));
    $intro = trim(array_shift($sections));
@endphp
<article class="sh-page-wrap sh-page-wrap--narrow sh-content-page" lang="{{ \App\Services\LanguageService::usesTranslatedInterface() ? app()->getLocale() : 'en' }}" dir="{{ \App\Services\LanguageService::interfaceProfile()['legal_direction'] ?? \App\Services\LanguageService::interfaceProfile()['direction'] }}">
    <header class="sh-section sh-content-page__intro">
        <h1 class="sh-heading">{{ $title }}</h1>
        @if(\App\Services\LanguageService::usesTranslatedInterface())
            <p class="sh-text-muted">{{ __('legal.translation_notice') }}</p>
        @endif
        <p class="sh-text-muted">{{ $updated }}</p>
        @foreach(explode("\n", $intro) as $line)
            @if($line !== '')
                <p class="sh-text-muted">{{ $line }}</p>
            @endif
        @endforeach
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
                </div>
            </section>
        @endforeach
    </div>
</article>
