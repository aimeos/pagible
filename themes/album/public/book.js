/**
 * Album Theme - Page turning, page counter, keyboard and full screen mode of the photo book
 * @license MIT, https://opensource.org/license/MIT
 */

document.querySelectorAll('.book-viewer').forEach(viewer => {
    const track = viewer.querySelector('.book-track');
    const controls = viewer.querySelector('.book-controls');
    const pages = Array.from(track?.querySelectorAll(':scope > .book-page') || []);

    if(!track || !controls || !pages.length) {
        return;
    }

    const count = controls.querySelector('.book-count');
    const bar = controls.querySelector('.book-progress span');
    const prev = controls.querySelector('.book-prev');
    const next = controls.querySelector('.book-next');
    const full = controls.querySelector('.book-full');
    const visible = new Set();
    let current = 0;

    const rtl = () => getComputedStyle(viewer).direction === 'rtl';
    const perView = () => Math.max(1, Math.round(track.clientWidth / (pages[0].offsetWidth || 1)));

    const update = () => {
        const last = Math.min(current + perView(), pages.length);
        const text = last > current + 1 ? viewer.dataset.pages : viewer.dataset.page;

        count.textContent = (text || '')
            .replace(':page', current + 1)
            .replace(':from', current + 1)
            .replace(':to', last)
            .replace(':total', pages.length);

        bar.style.transform = 'scaleX(' + (last / pages.length) + ')';
        prev.disabled = current === 0;
        next.disabled = last >= pages.length;
    };

    const go = idx => {
        const per = perView();
        current = Math.min(Math.max(idx - idx % per, 0), pages.length - 1);
        const pad = parseFloat(getComputedStyle(track).paddingInlineStart) || 0;
        const page = pages[current].getBoundingClientRect();
        const box = track.getBoundingClientRect();

        track.scrollBy({left: rtl() ? page.right - box.right + pad : page.left - box.left - pad});
        update();
    };

    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => entry.isIntersecting ? visible.add(entry.target) : visible.delete(entry.target));

        const first = pages.findIndex(page => visible.has(page));

        if(first >= 0) {
            current = first;
            update();
        }
    }, {root: track, threshold: 0.6});

    pages.forEach(page => observer.observe(page));

    prev.addEventListener('click', () => go(current - perView()));
    next.addEventListener('click', () => go(current + perView()));

    track.addEventListener('keydown', ev => {
        const keys = {
            ArrowLeft: rtl() ? 1 : -1,
            ArrowRight: rtl() ? -1 : 1,
            PageUp: -1,
            PageDown: 1
        };

        if(ev.key === 'Home' || ev.key === 'End') {
            ev.preventDefault();
            go(ev.key === 'Home' ? 0 : pages.length - 1);
        } else if(keys[ev.key]) {
            ev.preventDefault();
            go(current + keys[ev.key] * perView());
        }
    });

    if(document.fullscreenEnabled && viewer.requestFullscreen) {
        full.addEventListener('click', () => {
            document.fullscreenElement === viewer ? document.exitFullscreen() : viewer.requestFullscreen();
        });

        viewer.addEventListener('fullscreenchange', () => {
            full.setAttribute('aria-pressed', document.fullscreenElement === viewer ? 'true' : 'false');
            requestAnimationFrame(() => go(current));
            track.focus();
        });
    } else {
        full.hidden = true;
    }

    window.addEventListener('resize', update);
    controls.hidden = false;
    update();
});
