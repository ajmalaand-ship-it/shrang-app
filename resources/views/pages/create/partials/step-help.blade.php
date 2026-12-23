@php
    $helpUrls = [];
    foreach ([
        'getting-started' => ['create-your-first-song'],
        'creating-songs' => ['paste-your-poem', 'write-for-me', 'birthday-song', 'style-and-voice', 'song-lengths', 'background-music'],
        'languages-and-pronunciation' => ['song-languages'],
        'account-and-privacy' => ['song-privacy'],
    ] as $topic => $articles) {
        foreach ($articles as $article) {
            $helpUrls[$article] = \App\Services\InterfaceLinks::route('help.article', compact('topic', 'article'));
        }
    }
@endphp
<style>
    #create-v2 [data-step-help] { float:inline-end; color:var(--sh-orange); padding:.25rem .6rem; min-height:2rem; }
    #create-v2 .create-v2__quote {display:flow-root}
    #create-v2 [data-first-guide]:not([hidden]) {display:flex; align-items:center; gap:.25rem; padding:.25rem .4rem; margin-block:.5rem}
    #create-v2 [data-first-guide] button {padding:.5rem; height:auto; line-height:1.55}
    #create-v2 [data-first-guide] [data-read-guide] {flex:1; color:var(--sh-orange); white-space:normal; text-align:start; justify-content:start}
    #create-step-help {margin:auto; overflow:auto; border:1px solid var(--sh-border); background:var(--sh-dark-2); color:var(--sh-text); width:min(33rem,94vw); max-height:85dvh; padding:0; overscroll-behavior:contain}
    #create-step-help::backdrop {background:rgb(0 0 0 / .66)}
    #create-step-help header {display:flex; align-items:center; justify-content:space-between; padding:.65rem 1rem; background:var(--sh-dark-2); position:sticky; top:0}
    #create-step-help section {padding:0 1.25rem 1.25rem; line-height:1.65; overflow-wrap:anywhere}
    #create-step-help h2 {font-size:1.2rem; margin-bottom:.7rem}
    #create-step-help :is(ol,ul) {padding-inline-start:1.5rem; list-style:revert}
    #create-step-help :is(li,p) {margin-bottom:.55rem}
    #create-step-help [data-guide-links] {display:grid; padding:0 1.25rem 1.25rem; gap:.5rem}
    #create-step-help [data-guide-links] button {white-space:normal; height:auto; line-height:1.55}
    body:has(#create-step-help[open]) {overflow:hidden}
</style>
@if(!isset($lastSongLanguage))
    <div class="sh-card" data-first-guide="shrang.firstGuide.{{ auth()->id() }}" hidden>
        <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" data-read-guide aria-haspopup="dialog">{{ __('create_start.first_guide') }}</button>
        <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" data-dismiss-guide aria-label="{{ __('ui.helper.close') }}">×</button>
    </div>
@endif
<dialog id="create-step-help" class="sh-card" aria-labelledby="step-help-title" data-articles="{{ json_encode($helpUrls, JSON_THROW_ON_ERROR) }}">
    <header>
        <strong id="step-help-title">{{ __('ui.help.title') }}</strong>
        <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" data-close-guide autofocus>{{ __('ui.helper.close') }}</button>
    </header>
    <section aria-live="polite"></section>
    <div data-guide-links>
        @foreach(['paste-your-poem', 'birthday-song'] as $slug)
            <button type="button" class="sh-btn sh-btn--secondary sh-btn--sm" data-guide="{{ $slug }}" hidden>{{ app()->isLocale('en') ? __('purchase.'.$slug) : __('help.articles.'.$slug.'.title') }}</button>
        @endforeach
        <button type="button" class="sh-btn sh-btn--secondary sh-btn--sm" data-retry-guide hidden>{{ __('ui.progress.retry') }}</button>
    </div>
</dialog>
<script type="module">
    const root = document.getElementById('create-v2');
    const panel = root.querySelector('#create-step-help');
    const urls = JSON.parse(panel.dataset.articles);
    const card = root.querySelector('[data-first-guide]');
    const body = panel.querySelector('section');
    const retry = panel.querySelector('[data-retry-guide]');
    let request;

    if (card) {
        try { card.hidden = localStorage.getItem(card.dataset.firstGuide) === 'dismissed'; }
        catch { card.hidden = false; }
        card.querySelector('[data-dismiss-guide]').onclick = () => {
            card.hidden = true;
            try { localStorage.setItem(card.dataset.firstGuide, 'dismissed'); } catch {}
        };
        card.querySelector('[data-read-guide]').onclick = () => read('create-your-first-song');
    }
    root.querySelector('[data-step-help]').onclick = () => {
        if (!root.querySelector('#create-v2-bed').hidden) return read('background-music');
        if (!root.querySelector('[data-choice-screen]').hidden) return read('create-your-first-song');
        if (root.dataset.page === 'visibility') return read('song-privacy');
        if (root.dataset.page === 'lyrics') return read('paste-your-poem');
        const step = root.querySelector('[data-step]:not([hidden])')?.dataset.step;
        const idea = root.querySelector('#create-v2-writer')?.hidden === false;
        read({
            1: 'song-languages', 2: idea ? 'write-for-me' : 'paste-your-poem',
            3: 'style-and-voice', 4: 'style-and-voice', 5: 'song-lengths', 6: 'song-privacy',
        }[step] || 'create-your-first-song');
    };
    panel.querySelector('[data-close-guide]').onclick = () => panel.close();
    panel.onclose = () => request?.abort();

    async function read(slug) {
        request?.abort();
        request = new AbortController();
        const {signal} = request;
        if (!panel.open) panel.showModal();
        panel.scrollTop = 0;
        panel.querySelector('[data-close-guide]').focus();
        body.textContent = '…';
        retry.hidden = true;
        for (const link of panel.querySelectorAll('[data-guide]')) {
            link.hidden = !(slug === 'create-your-first-song' || (slug === 'write-for-me' && link.dataset.guide === 'birthday-song'));
            link.onclick = () => read(link.dataset.guide);
        }
        try {
            const response = await fetch(urls[slug], {signal, mode:'same-origin'});
            if (!response.ok) throw new Error();
            const article = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('.help-article article');
            if (signal.aborted) return;
            const content = article.querySelector('.help-body');
            const title = document.createElement('h2');
            title.textContent = article.querySelector('h1').textContent;
            for (const link of content.querySelectorAll('a')) {
                link.target = '_blank';
                link.rel = 'noopener';
            }
            body.replaceChildren(title, content);
        } catch {
            if (signal.aborted) return;
            body.textContent = '';
            retry.hidden = false;
            retry.onclick = () => read(slug);
        }
    }
</script>
