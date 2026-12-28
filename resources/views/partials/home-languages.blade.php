<style>
#song-languages{margin:18px auto 12px;max-width:680px}
#song-languages h2{font-size:1rem;margin:0 0 10px}
#song-languages div{display:flex;flex-wrap:wrap;gap:7px;justify-content:center}
#song-languages a{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:4px 13px;border-radius:99px;border:1px solid #ffffff38;background:#ffffff08;color:inherit;text-decoration:none;font-size:.94rem;min-width:0;width:auto;flex:none}
#song-languages a:is(:hover,:focus-visible,[aria-current]){color:var(--sh-orange-light);border-color:var(--sh-orange);background:#e8732a18}
</style>
<nav id="song-languages" aria-labelledby="home-language-title">
    <h2 id="home-language-title">{{ __('pages.home.langs_title') }}</h2>
    <div>
        @foreach($homeLanguages as $code => $profile)
            <a class="home-lang" data-locale="{{ $code }}" lang="{{ $profile['hreflang'] ?? $code }}" dir="{{ $profile['direction'] }}"
               @if($loop->first) aria-current="page" @endif
               href="{{ \App\Services\InterfaceLinks::route('home', locale: $code) }}">{{ $profile['name'] }}</a>
        @endforeach
    </div>
    <script>
    (() => {
        if (/bot|crawler|spider|slurp|lighthouse/i.test(navigator.userAgent)) return;
        const list = document.currentScript.previousElementSibling;
        const tag = navigator.language.toLowerCase();
        const locale = tag.startsWith('fa-ir') ? 'fa-ir' : tag.split('-')[0];
        const match = Array.from(list.children).find(a => a.dataset.locale === locale);
        if (match && match !== list.firstElementChild) list.firstElementChild.after(match);
    })();
    </script>
</nav>
