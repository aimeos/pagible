/**
 * Shutter Theme - Crossfading photo showcase with frame counter and pause button
 * @license MIT, https://opensource.org/license/MIT
 */

document.querySelectorAll('.shutter-showcase').forEach(el => {
    const slides = Array.from(el.querySelectorAll('.showcase-slide'));
    const btn = el.querySelector('.showcase-toggle');
    const counter = el.querySelector('.showcase-count .current');
    const progress = el.querySelector('.showcase-progress');

    if(slides.length < 2 || !btn) {
        return;
    }

    const delay = (parseInt(el.querySelector('.showcase-slides').dataset.interval, 10) || 6) * 1000;
    let current = 0;
    let timer = null;

    const show = idx => {
        slides[current].classList.remove('active');
        slides[current].setAttribute('aria-hidden', 'true');
        current = idx % slides.length;
        slides[current].classList.add('active');
        slides[current].removeAttribute('aria-hidden');
        counter.textContent = String(current + 1).padStart(2, '0');
        restart();
    };

    const restart = () => {
        progress.style.animationName = 'none';
        progress.offsetWidth;
        progress.style.animationName = '';
    };

    const update = () => {
        el.classList.toggle('paused', !timer);
        btn.setAttribute('aria-label', timer ? btn.dataset.pause : btn.dataset.play);
    };

    const play = () => {
        progress.style.animationDuration = delay + 'ms';
        timer = setInterval(() => show(current + 1), delay);
        restart();
        update();
    };

    const pause = () => {
        clearInterval(timer);
        timer = null;
        update();
    };

    btn.addEventListener('click', () => timer ? pause() : play());

    window.matchMedia('(prefers-reduced-motion: reduce)').matches ? update() : play();
});
