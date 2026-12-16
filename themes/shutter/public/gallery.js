/**
 * Shutter Theme - Lightbox for photos and videos of the gallery
 * @license MIT, https://opensource.org/license/MIT
 */

document.querySelectorAll('.gallery-list').forEach(list => {
    const dialog = list.nextElementSibling;

    if(!dialog || !dialog.matches('dialog.gallery-dialog') || typeof dialog.showModal !== 'function') {
        return;
    }

    const links = Array.from(list.querySelectorAll('a.gallery-open'));
    const media = dialog.querySelector('.gallery-media');
    const caption = dialog.querySelector('.gallery-caption');
    const count = dialog.querySelector('.gallery-count');
    let current = 0;

    const show = idx => {
        current = (idx + links.length) % links.length;

        const link = links[current];
        const text = link.closest('figure')?.querySelector('figcaption')?.textContent.trim() || '';
        const el = document.createElement(link.dataset.type === 'video' ? 'video' : 'img');

        if(link.dataset.type === 'video') {
            const poster = link.querySelector('img');
            el.controls = true;
            el.autoplay = true;
            el.playsInline = true;
            if(poster) el.poster = poster.currentSrc || poster.src;
        } else {
            el.alt = link.querySelector('img')?.alt || text;
        }

        el.src = link.href;
        media.replaceChildren(el);
        caption.textContent = text;
        count.textContent = links.length > 1 ? (current + 1) + ' / ' + links.length : '';
        dialog.classList.toggle('single', links.length < 2);
    };

    links.forEach((link, idx) => {
        link.addEventListener('click', ev => {
            ev.preventDefault();
            show(idx);
            dialog.showModal();
        });
    });

    dialog.querySelector('.gallery-prev').addEventListener('click', () => show(current - 1));
    dialog.querySelector('.gallery-next').addEventListener('click', () => show(current + 1));
    dialog.querySelector('.gallery-close').addEventListener('click', () => dialog.close());

    dialog.addEventListener('click', ev => {
        if(ev.target === dialog) dialog.close();
    });

    dialog.addEventListener('keydown', ev => {
        const rtl = document.documentElement.dir === 'rtl';

        if(ev.key === 'ArrowLeft') show(current + (rtl ? 1 : -1));
        if(ev.key === 'ArrowRight') show(current + (rtl ? -1 : 1));
    });

    dialog.addEventListener('close', () => {
        media.replaceChildren();
        links[current]?.focus();
    });
});
