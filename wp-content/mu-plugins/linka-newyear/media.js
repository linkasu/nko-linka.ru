(() => {
    'use strict';
    const root = document.querySelector('[data-newyear-media]');
    const video = root?.querySelector('[data-newyear-video]');
    if (!video) return;
    const button = root.querySelector('[data-newyear-sound]');
    const status = root.querySelector('[data-newyear-media-status]');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const sync = () => {
        button.textContent = video.muted ? 'Послушать' : 'Выключить звук';
        button.setAttribute('aria-pressed', String(!video.muted));
    };
    const fail = () => {
        video.pause();
        video.muted = true;
        video.hidden = true;
        button.hidden = true;
        status.textContent = 'Видео временно недоступно. Постер и текст записи сохранены.';
    };
    video.muted = true;
    button.hidden = false;
    sync();
    video.addEventListener('volumechange', sync);
    video.addEventListener('error', fail);
    const captions = video.querySelector('track');
    captions?.addEventListener('error', fail);
    if (!video.canPlayType('video/mp4') || video.error || captions?.readyState === 3) {
        fail();
        return;
    }
    button.addEventListener('click', () => {
        if (video.hidden) return;
        if (!video.muted) {
            video.muted = true;
            sync();
            return;
        }
        video.muted = false;
        video.currentTime = 0;
        sync();
        video.play().catch(() => {
            video.muted = true;
            sync();
            status.textContent = 'Нажмите воспроизведение в панели видео.';
        });
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) video.pause();
    });
    motion.addEventListener('change', () => {
        if (motion.matches) video.pause();
    });
    if (!motion.matches && !navigator.connection?.saveData && !document.hidden) {
        video.play().catch(() => {
            status.textContent = 'Видео можно запустить кнопкой воспроизведения.';
        });
    }
})();
