/**
 * Vista Theme - Photo and video rows in their natural shapes and a full screen lightbox with slideshow and swipe
 * @license MIT, https://opensource.org/license/MIT
 */

document.querySelectorAll('.photos-list').forEach(list => {

    // rows keep the shapes of the photos and videos as soon as their size is known
    if(list.classList.contains('layout-rows')) {
        list.querySelectorAll('.photos-item img').forEach(img => {
            const ratio = () => img.naturalWidth && img.closest('.photos-item').style.setProperty('--ratio', (img.naturalWidth / img.naturalHeight).toFixed(3));
            img.complete ? ratio() : img.addEventListener('load', ratio, {once: true});
        });
        list.querySelectorAll('.photos-item video').forEach(video => {
            const ratio = () => video.videoWidth && video.closest('.photos-item').style.setProperty('--ratio', (video.videoWidth / video.videoHeight).toFixed(3));
            video.readyState ? ratio() : video.addEventListener('loadedmetadata', ratio, {once: true});
        });
    }

    const dialog = list.nextElementSibling;

    if(!dialog || !dialog.matches('dialog.photos-dialog') || typeof dialog.showModal !== 'function') {
        return;
    }

    const links = Array.from(list.querySelectorAll('a.photos-open'));
    const view = dialog.querySelector('.photos-view');
    const media = dialog.querySelector('.photos-media');
    const caption = dialog.querySelector('.photos-caption');
    const count = dialog.querySelector('.photos-count');
    const play = dialog.querySelector('.photos-play');
    const full = dialog.querySelector('.photos-full');
    let current = 0;
    let playing = false;
    let timer = null;
    let startX = null;

    const image = link => {
        const thumb = link.querySelector('img');

        // videos play with controls, the photo shown in the list is their poster
        if(link.hasAttribute('data-video')) {
            const el = document.createElement('video');
            el.src = link.href;
            el.controls = true;
            el.playsInline = true;
            el.poster = thumb?.currentSrc || '';
            el.setAttribute('aria-label', link.getAttribute('aria-label') || '');
            return el;
        }

        const el = document.createElement('img');

        // the browser picks the best preview for the screen, the original file otherwise
        if(thumb?.srcset) {
            el.srcset = thumb.srcset;
            el.sizes = '100vw';
        }
        el.src = link.href;
        el.alt = thumb?.alt || '';
        return el;
    };

    const show = idx => {
        current = (idx + links.length) % links.length;

        const link = links[current];
        const el = image(link);
        const next = links[(current + 1) % links.length];

        media.replaceChildren(el);
        caption.textContent = link.closest('figure')?.querySelector('figcaption')?.textContent.trim() || '';
        count.textContent = links.length > 1 ? (current + 1) + ' / ' + links.length : '';

        // browsers may only play videos with sound after a click, muted otherwise
        if(el.tagName === 'VIDEO') el.play()?.catch(() => { el.muted = true; el.play()?.catch(() => {}); });

        // load the next photo in advance, so it appears without delay
        if(links.length > 1 && !next.hasAttribute('data-video')) image(next);

        if(playing) schedule();
    };

    // the slideshow shows photos for some seconds and plays videos to their end
    const schedule = () => {
        const video = media.querySelector('video');

        clearTimeout(timer);

        if(video) {
            video.onended = () => playing && show(current + 1);
        } else {
            timer = setTimeout(() => show(current + 1), 4500);
        }
    };

    const stop = () => {
        clearTimeout(timer);
        playing = false;
        dialog.classList.remove('playing');
        play.setAttribute('aria-label', play.dataset.play);
    };

    const toggle = () => {
        if(playing) return stop();

        playing = true;
        schedule();
        dialog.classList.add('playing');
        play.setAttribute('aria-label', play.dataset.pause);
    };

    links.forEach((link, idx) => {
        link.addEventListener('click', ev => {
            ev.preventDefault();
            show(idx);
            dialog.showModal();
        });
    });

    dialog.classList.toggle('single', links.length < 2);
    full.hidden = !document.fullscreenEnabled;

    dialog.querySelector('.photos-prev').addEventListener('click', () => { stop(); show(current - 1); });
    dialog.querySelector('.photos-next').addEventListener('click', () => { stop(); show(current + 1); });
    dialog.querySelector('.photos-close').addEventListener('click', () => dialog.close());
    play.addEventListener('click', toggle);

    full.addEventListener('click', () => {
        document.fullscreenElement ? document.exitFullscreen() : view.requestFullscreen?.().catch(() => {});
    });

    // clicks next to the photo close the lightbox
    dialog.addEventListener('click', ev => {
        if(ev.target === dialog || ev.target === view || ev.target === media || ev.target.matches('.photos-stage')) dialog.close();
    });

    dialog.addEventListener('keydown', ev => {
        const rtl = document.documentElement.dir === 'rtl';

        if(ev.key === 'ArrowLeft') { stop(); show(current + (rtl ? 1 : -1)); }
        if(ev.key === 'ArrowRight') { stop(); show(current + (rtl ? -1 : 1)); }
        if(ev.key === ' ' && !ev.target.matches('button, video')) { ev.preventDefault(); toggle(); }
    });

    // swipe left and right on touch screens
    dialog.addEventListener('touchstart', ev => { startX = ev.touches.length === 1 ? ev.touches[0].clientX : null; }, {passive: true});
    dialog.addEventListener('touchend', ev => {
        const diff = startX === null ? 0 : ev.changedTouches[0].clientX - startX;
        const rtl = document.documentElement.dir === 'rtl';

        if(Math.abs(diff) > 50) {
            stop();
            show(current + ((diff < 0) !== rtl ? 1 : -1));
        }
        startX = null;
    });

    dialog.addEventListener('close', () => {
        stop();
        if(document.fullscreenElement) document.exitFullscreen();
        media.replaceChildren();
        links[current]?.focus();
    });
});
