(() => {
    'use strict';

    const copyStatus = document.getElementById('copyStatus');
    document.getElementById('copyPath').addEventListener('click', async () => {
        const path = document.getElementById('fullPath').textContent;
        copyStatus.hidden = false;
        try {
            await navigator.clipboard.writeText(path);
            copyStatus.textContent = 'Путь скопирован';
        } catch {
            // The clipboard API can be unavailable on the local network over HTTP.
            copyStatus.textContent = path;
            const range = document.createRange();
            range.selectNodeContents(copyStatus);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            if (document.execCommand('copy')) copyStatus.textContent = 'Путь скопирован';
        }
    });

    const panel = document.getElementById('addPanel');
    if (!panel) return;

    function showPanel(id) {
        for (const form of panel.querySelectorAll('form')) form.hidden = form.id !== id;
        panel.hidden = false;
        panel.querySelector('form:not([hidden]) input:not([type=hidden])').focus();
    }

    function closePanel() {
        panel.hidden = true;
        document.getElementById('addEntry').focus();
        if (location.hash === '#download-url') history.replaceState(null, '', location.pathname + location.search);
    }

    for (const button of document.querySelectorAll('[data-panel]')) {
        button.addEventListener('click', () => showPanel(button.dataset.panel));
    }
    document.getElementById('closePanel').addEventListener('click', closePanel);
    panel.addEventListener('keydown', event => {
        if (event.key === 'Escape') closePanel();
    });
    if (location.hash === '#download-url') showPanel('download-url');
})();
