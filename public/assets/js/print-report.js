(() => {
    'use strict';

    const button = document.querySelector('[data-print-report]');

    if (!button) {
        return;
    }

    button.addEventListener('click', () => {
        window.print();
    });
})();
