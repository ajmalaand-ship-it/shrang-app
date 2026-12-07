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
