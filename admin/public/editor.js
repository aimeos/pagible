/**
 * Allow editing content by admins in preview
 */

if (window.self !== window.top) {
    let trustedOrigin

    // Handle messages from parent window
    window.addEventListener('message', msg => {
        if(trustedOrigin && trustedOrigin !== msg.origin) return

        switch(msg.data) {
            case 'init': trustedOrigin = msg.origin; break
            case 'reload': location.reload(); break
        }
    });


    // Forward the save/publish shortcuts to the admin instead of opening the browser's "Save page" dialog
    // and Esc unless it's typed in a form field or closes an open dialog of the page
    window.addEventListener('keydown', e => {
        if((e.ctrlKey || e.metaKey) && !e.altKey && e.key?.toLowerCase() === 's') {
            e.preventDefault();
            e.repeat || window.parent.postMessage(e.shiftKey ? 'publish' : 'save', trustedOrigin || '*');
        } else if(e.key === 'Escape' && !e.repeat && !e.ctrlKey && !e.metaKey && !e.altKey && !e.shiftKey
            && !e.target.closest?.('input, select, textarea, [contenteditable]') && !document.querySelector('dialog[open]')) {
            window.parent.postMessage('back', trustedOrigin || '*');
        }
    }, true);


    /**
     * Messages:
     * -1: not allowed
     * -2: not cms content
     * 'save': save shortcut pressed
     * 'publish': publish shortcut pressed
     * 'back': Esc pressed
     */
    document.addEventListener('DOMContentLoaded', () => {

        // Show actions menu
        document.querySelectorAll('.cms-content').forEach(el => {
            const section = el.dataset.section || 'main'

            if(!el.children.length) {
                el.classList.add('admin', 'placeholder')
            }

            el.addEventListener('dblclick', ev => {
                ev.stopPropagation();
                const id = ev.target?.closest('[id]')?.id || -1; // -1: add element
                console.debug('cms edit', ev, ev.target?.closest('[id]'), id, section);
                window.parent.postMessage({id: id, section: section}, trustedOrigin || '*');
            });
        });


        // Not CMS content
        document.body.addEventListener('dblclick', () => {
            window.parent.postMessage(-2, trustedOrigin || '*');
        });


        // Prevent off-page link actions in preview mode
        document.body.addEventListener('click', (e) => {
            const link = e.target.closest('a')?.href;

            if(link) {
                const current = window.location;
                const target = new URL(link, current);

                if(target.origin !== current.origin || target.pathname !== current.pathname) {
                    window.parent.postMessage(-1, trustedOrigin || '*');
                    e.stopPropagation();
                    e.preventDefault();
                }
            }
        });

        // Prevent native form submissions in preview mode
        document.body.addEventListener('submit', (e) => {
            window.parent.postMessage(-1, trustedOrigin || '*');
            e.stopPropagation();
            e.preventDefault();
        });
    });
}
