const heroReel = document.getElementById('hero-reel');
if (heroReel) {
    const waveform = document.querySelector('.home-hero__waveform');
    const sound = document.getElementById('hero-sound');
    heroReel.addEventListener('playing', () => waveform.classList.add('is-playing'));
    for (const event of ['pause', 'waiting', 'ended', 'error', 'emptied']) {
        heroReel.addEventListener(event, () => waveform.classList.remove('is-playing'));
    }
    if (!heroReel.paused && heroReel.readyState >= HTMLMediaElement.HAVE_FUTURE_DATA) {
        waveform.classList.add('is-playing');
    }
    sound.addEventListener('click', () => {
        heroReel.muted = !heroReel.muted;
        sound.textContent = heroReel.muted ? '🔇' : '🔊';
        sound.setAttribute('aria-pressed', String(!heroReel.muted));
        if (!heroReel.muted) heroReel.play().catch(() => {});
    });
}

const suggestion = document.querySelector('[data-home-suggestion]');
if (suggestion) {
    const translations = JSON.parse(suggestion.dataset.homeSuggestion);
    const preferred = navigator.language.toLowerCase();
    const code = [preferred, preferred.split('-')[0]]
        .find(language => language !== 'en' && !language.startsWith('en-') && Object.hasOwn(translations, language));
    if (code) {
        const key = 'shrang.homeLanguageDismissed.' + code;
        let dismissed = false;
        try { dismissed = localStorage.getItem(key) === '1'; } catch { /* Optional storage. */ }
        if (!dismissed) {
            suggestion.querySelector('[data-home-suggestion-message]').textContent = translations[code].message;
            suggestion.querySelector('[data-home-suggestion-switch]').href = translations[code].url;
            suggestion.hidden = false;
            suggestion.querySelector('[data-home-suggestion-close]').addEventListener('click', () => {
                suggestion.hidden = true;
                try { localStorage.setItem(key, '1'); } catch { /* Optional storage. */ }
            });
        }
    }
}
