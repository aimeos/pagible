/**
 * Shutter Theme - Category filter of the portfolio series
 * @license MIT, https://opensource.org/license/MIT
 */

document.querySelectorAll('.shutter-series .series-filter').forEach(filter => {
    const items = filter.parentElement.querySelectorAll('.series-item');
    const buttons = filter.querySelectorAll('button');

    filter.hidden = false;

    buttons.forEach(btn => {
        btn.addEventListener('click', () => {
            const category = btn.dataset.category;

            buttons.forEach(item => {
                item.classList.toggle('active', item === btn);
                item.setAttribute('aria-pressed', item === btn ? 'true' : 'false');
            });

            items.forEach(item => {
                item.hidden = category !== '' && item.dataset.category !== category;
            });
        });
    });
});
