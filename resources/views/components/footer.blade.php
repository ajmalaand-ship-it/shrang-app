<footer class="pub-footer">
    <div class="pub-footer__inner">
        <div class="pub-footer__brand">
            <a href="{{ \App\Services\InterfaceLinks::route('home', absolute: false) }}" class="pub-footer__logo">
                <img src="/favicons/shrang-mark-flat.png" alt="" width="32" height="32">
                <span>{{ __('ui.home.brand') }}</span>
            </a>
            <p class="pub-footer__tagline">{{ __('pages.home.footer_tagline') }}</p>
            @php $interfaceLanguages = app(\App\Services\LanguageService::class)->interfaceLocales(); @endphp
            @if(count($interfaceLanguages) > 1)
                <div class="pub-footer__langs">
                    @foreach($interfaceLanguages as $code => $language)
                        <a @if(request()->routeIs('login', 'interface.*.login', 'register', 'interface.*.register', 'password.*', 'interface.*.password.*')) rel="nofollow" @endif href="{{ \App\Services\InterfaceLinks::switchUrl(request(), $code) }}">{{ $language['name'] }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="pub-footer__cols">
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.product') }}</h4>
                <a rel="nofollow" href="{{ \App\Services\InterfaceLinks::route($homeCreateRoute ?? 'create') }}">{{ __('ui.product.create_song') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('styles.index') }}">{{ __('styles.title') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('discover') }}">{{ __('ui.footer.discover') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('pricing') }}">{{ __('ui.footer.pricing') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('home', absolute: false) }}#how">{{ __('ui.footer.how_it_works') }}</a>
            </div>
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.support') }}</h4>
                <a href="{{ \App\Services\InterfaceLinks::route('help.index') }}">{{ __('ui.help.title') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('support') }}">{{ __('ui.footer.contact') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('help.article', ['getting-started', 'what-is-shrang']) }}">{{ __('questions.0.0') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('about') }}">{{ __('ui.footer.public_about') }}</a>
            </div>
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.legal') }}</h4>
                <a href="{{ \App\Services\InterfaceLinks::route('terms') }}">{{ __('ui.footer.terms') }}</a>
                <a href="{{ \App\Services\InterfaceLinks::route('privacy') }}">{{ __('ui.footer.privacy') }}</a>
            </div>
        </div>
    </div>
    <div class="pub-footer__bottom">
        <span>{!! __('ui.footer.copyright', ['year' => date('Y')]) !!}</span>
        <div>@include('partials.ip-attribution')</div>
    </div>
</footer>
