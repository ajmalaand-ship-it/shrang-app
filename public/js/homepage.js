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

const showcaseMedia = Array.from(document.querySelectorAll('[data-showcase-media]'));
const pauseShowcase = (except) => {
    showcaseMedia.forEach((media) => {
        if (media !== except && !media.paused) media.pause();
    });
};

heroReel?.addEventListener('play', () => pauseShowcase());

showcaseMedia.forEach((media) => {
    const card = media.closest('[data-showcase-card]');
    const button = card.querySelector('[data-showcase-play]');
    const icon = button.querySelector('[data-showcase-icon]');
    const label = button.querySelector('[data-showcase-label]');
    const progress = card.querySelector('[data-showcase-progress]');

    const updateButton = () => {
        const playing = !media.paused && !media.ended;
        const action = playing ? button.dataset.pause : button.dataset.play;
        button.setAttribute('aria-pressed', String(playing));
        button.setAttribute('aria-label', action);
        label.textContent = action;
        icon.textContent = playing ? 'Ⅱ' : '▶';
    };

    const updateProgress = () => {
        const duration = Number.isFinite(media.duration) && media.duration > 0 ? media.duration : 1;
        progress.max = duration;
        progress.value = Math.min(media.currentTime, duration);
    };

    button.addEventListener('click', () => {
        if (!media.paused && !media.ended) {
            media.pause();
            return;
        }

        pauseShowcase(media);
        heroReel?.pause();
        if (!media.hasAttribute('src')) media.src = media.dataset.src;
        media.play().catch(updateButton);
    });

    for (const event of ['play', 'pause', 'ended', 'error']) {
        media.addEventListener(event, updateButton);
    }
    for (const event of ['loadedmetadata', 'durationchange', 'timeupdate', 'ended', 'emptied']) {
        media.addEventListener(event, updateProgress);
    }
});
