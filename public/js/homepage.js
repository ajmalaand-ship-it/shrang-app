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
    const progress = card.querySelector('[data-showcase-progress]');

    const updateButton = () => {
        const playing = !media.muted && !media.paused && !media.ended;
        const action = playing ? button.dataset.pause : button.dataset.play;
        button.setAttribute('aria-pressed', String(playing));
        button.setAttribute('aria-label', action);
    };

    const updateProgress = () => {
        const duration = Number.isFinite(media.duration) && media.duration > 0 ? media.duration : 1;
        progress.max = duration;
        progress.value = Math.min(media.currentTime, duration);
    };

    button.addEventListener('click', () => {
        if (!media.muted && !media.paused && !media.ended) {
            media.pause();
            return;
        }

        pauseShowcase(media);
        heroReel?.pause();
        // A muted Discover preview becomes user-controlled on the first tap.
        if (media.muted) {
            media.muted = false;
            media.loop = false;
            media.currentTime = 0;
            card.classList.add('is-reel-visible');
        }
        if (!media.hasAttribute('src')) media.src = media.dataset.src;
        media.play().catch(updateButton);
        updateButton();
    });

    for (const event of ['play', 'pause', 'ended', 'error']) {
        media.addEventListener(event, updateButton);
    }
    if (!progress) return;
    for (const event of ['loadedmetadata', 'durationchange', 'timeupdate', 'ended', 'emptied']) {
        media.addEventListener(event, updateProgress);
    }
});

// Discover previews stay silent and never interrupt a listener's selection.
const previewReel = (video, visible) => {
    if (!video.muted) return;
    const card = video.closest('[data-showcase-card]');
    if (visible) {
        if (showcaseMedia.some(item => !item.muted && !item.paused)) return;
        if (!video.hasAttribute('src')) video.src = video.dataset.src;
        pauseShowcase(video);
        card.classList.add('is-reel-visible');
        video.play().catch(() => {});
    } else {
        card.classList.remove('is-reel-visible');
        video.pause();
        video.currentTime = 0;
    }
};

const reels = document.querySelectorAll('.discover-card__cover-reel');
reels.forEach(video => {
    const card = video.closest('[data-showcase-card]');
    card.addEventListener('mouseenter', () => previewReel(video, true));
    card.addEventListener('mouseleave', () => previewReel(video, false));
});

if (reels.length && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) {
                previewReel(entry.target, entry.isIntersecting);
            }
        });
    }, {threshold: 0.65});
    reels.forEach(video => observer.observe(video));
}
