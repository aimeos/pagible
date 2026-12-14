/**
 * Wander Theme - Pause and play button of cover videos
 * @license MIT, https://opensource.org/license/MIT
 */

document.querySelectorAll('.wander-cover .video-toggle').forEach(btn => {
    const video = btn.parentElement.querySelector('video.motion');

    if(!video) {
        return btn.remove();
    }

    const update = () => {
        btn.classList.toggle('paused', video.paused);
        btn.setAttribute('aria-label', video.paused ? btn.dataset.play : btn.dataset.pause);
    };

    if(window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        video.pause();
    }

    btn.addEventListener('click', () => {
        video.paused ? video.play() : video.pause();
    });

    video.addEventListener('play', update);
    video.addEventListener('pause', update);
    update();
});
