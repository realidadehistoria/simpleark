/* Copyright (c) 2026 Ismael Cáceres-Correa. AGPL-3.0-only. */
(() => {
    'use strict';
    const init = () => {
        document.querySelectorAll('.simpleark-public-help').forEach((block) => {
            const opener = block.querySelector('.sa-help-open');
            const dialog = block.querySelector('.sa-help-dialog');
            if (!opener || !dialog || opener.dataset.saHelpReady || typeof dialog.showModal !== 'function') return;
            const title = dialog.querySelector('.sa-help-title');
            const close = dialog.querySelector('.sa-help-close');
            const scroll = dialog.querySelector('.sa-help-scroll');
            if (!title || !close || !scroll) return;
            opener.dataset.saHelpReady = 'true';
            // Remove theme-specific sidebar layout and clipping; retain language and direction.
            dialog.dir = getComputedStyle(dialog).direction;
            const lang = block.closest('[lang]');
            if (lang) dialog.lang = lang.lang;
            document.body.appendChild(dialog);
            opener.addEventListener('click', () => {
                if (dialog.open) return;
                dialog.showModal();
                document.documentElement.classList.add('sa-help-modal-open');
                opener.setAttribute('aria-expanded', 'true');
                scroll.scrollTop = 0;
                title.focus({ preventScroll: true });
            });
            close.addEventListener('click', () => dialog.close());
            // Only close for a click that begins and ends on the backdrop.
            const outside = (event) => {
                const rect = dialog.getBoundingClientRect();
                return event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom);
            };
            let backdropDown = false;
            dialog.addEventListener('pointerdown', (event) => { backdropDown = outside(event); });
            dialog.addEventListener('click', (event) => {
                if (backdropDown && outside(event)) dialog.close();
                backdropDown = false;
            });
            dialog.addEventListener('close', () => {
                document.documentElement.classList.remove('sa-help-modal-open');
                opener.setAttribute('aria-expanded', 'false');
                opener.focus({ preventScroll: true });
            });
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
