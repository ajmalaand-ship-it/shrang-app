const heroReel = document.getElementById('hero-reel');
if (heroReel) {
    const sound = document.getElementById('hero-sound');
    sound.addEventListener('click', () => {
        heroReel.muted = !heroReel.muted;
        sound.textContent = heroReel.muted ? '🔇' : '🔊';
        sound.setAttribute('aria-pressed', String(!heroReel.muted));
        if (!heroReel.muted) heroReel.play().catch(() => {});
    });
}
