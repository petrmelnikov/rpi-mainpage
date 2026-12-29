(() => {
    'use strict';

    // Only the two GET pages (catalog and queue) include this script.
    const card = document.querySelector('[data-catalog-availability="offline"]');
    const initiallyAvailable = !card;
    const status = card?.querySelector('[data-catalog-availability-status]');
    const button = card?.querySelector('[data-catalog-availability-check]');
    let checking = false;
    let timer;

    function schedule() {
        clearTimeout(timer);
        if (!document.hidden) timer = setTimeout(check, 5000);
    }

    async function check(manual = false) {
        if (checking || document.hidden) return;
        checking = true;
        clearTimeout(timer);
        if (button) button.disabled = true;
        if (manual) status.textContent = 'Проверяем…';

        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 8000);
        try {
            const response = await fetch('/file-index/availability', {
                cache: 'no-store', signal: controller.signal,
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (data.ok !== true || typeof data.available !== 'boolean') throw new Error();
            if (data.available !== initiallyAvailable) {
                // Keep folder, search, sort and hash. Never retry a file operation.
                window.location.reload();
                return;
            }
            if (manual) status.textContent = 'Каталог пока недоступен. Продолжаем проверять.';
        } catch {
            if (manual) status.textContent = 'Не удалось проверить подключение. Повторим автоматически.';
        } finally {
            clearTimeout(timeout);
            checking = false;
            if (button) button.disabled = false;
        }
        schedule();
    }

    card?.querySelector('form').addEventListener('submit', event => {
        event.preventDefault();
        check(true);
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearTimeout(timer);
        else check();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) check();
    });
    schedule();
})();
