<footer class="pub-footer">
    <div class="pub-footer__inner">
        <div class="pub-footer__brand">
            <a href="/" class="pub-footer__logo">
                <img src="/favicons/shrang-mark-flat.png" alt="" width="32" height="32">
                <span>{{ __('ui.home.brand') }}</span>
            </a>
            <p class="pub-footer__tagline">{{ __('ui.home.footer_tagline') }}</p>
            <div class="pub-footer__langs">
                @foreach(['ps'=>'پښتو','fa'=>'دری','ur'=>'اردو','ar'=>'عربي','hi'=>'हि','en'=>'EN'] as $code=>$label)
                    <a href="{{ route('lang.switch', $code) }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="pub-footer__cols">
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.product') }}</h4>
                <a href="{{ route('create') }}">{{ __('copy.create_song') }}</a>
                <a href="{{ route('discover') }}">{{ __('ui.footer.discover') }}</a>
                <a href="{{ route('pricing') }}">{{ __('ui.footer.pricing') }}</a>
                <a href="/#how">{{ __('ui.footer.how_it_works') }}</a>
            </div>
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.support') }}</h4>
                <a href="{{ route('help.index') }}">{{ __('help.title') }}</a>
                <a href="{{ route('support') }}">{{ __('ui.footer.contact') }}</a>
                <a href="{{ route('about') }}">{{ __('ui.footer.public_about') }}</a>
            </div>
            <div class="pub-footer__col">
                <h4>{{ __('ui.footer.legal') }}</h4>
                <a href="{{ route('terms') }}">{{ __('ui.footer.terms') }}</a>
                <a href="{{ route('privacy') }}">{{ __('ui.footer.privacy') }}</a>
            </div>
        </div>
    </div>
    <div class="pub-footer__bottom">
        <span>{!! __('ui.footer.copyright', ['year' => date('Y')]) !!}</span>
    </div>
</footer>
