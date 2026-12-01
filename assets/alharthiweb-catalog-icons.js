(() => {
    'use strict';
    document.querySelectorAll('.alharthiweb-catalog-official').forEach((icon) => {
        const show = () => {
            if (icon.naturalWidth > 0) icon.classList.add('is-loaded');
        };
        icon.addEventListener('load', show);
        icon.addEventListener('error', () => icon.classList.remove('is-loaded'));
        if (icon.complete) show();
    });
})();
