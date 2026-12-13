(() => {
    'use strict';

    const selectAll = document.getElementById('selectAllFiles');
    if (!selectAll) return;

    const boxes = Array.from(document.querySelectorAll('.file-select'));
    const count = document.getElementById('selectedCount');
    const clear = document.getElementById('clearSelection');
    const remove = document.getElementById('deleteSelected');
    const modal = document.getElementById('deleteSelectedModal');
    const message = document.getElementById('deleteSelectedMessage');
    const list = document.getElementById('deleteSelectedList');
    const cancel = document.getElementById('cancelDeleteSelected');
    const confirm = document.getElementById('confirmDeleteSelected');
    let items = [];
    let deleting = false;

    function updateSelection() {
        const selected = boxes.filter(box => box.checked).length;
        count.textContent = selected;
        remove.disabled = selected === 0;
        document.getElementById('selectionActions').hidden = selected === 0;
        document.getElementById('fileTotals').hidden = selected > 0;
        selectAll.checked = selected === boxes.length;
        selectAll.indeterminate = selected > 0 && !selectAll.checked;
    }

    function selectRows(checked) {
        for (const box of boxes) box.checked = checked;
        updateSelection();
    }

    for (const box of boxes) box.addEventListener('change', updateSelection);
    selectAll.addEventListener('change', () => selectRows(selectAll.checked));
    clear.addEventListener('click', () => selectRows(false));
    window.addEventListener('pageshow', updateSelection);
    updateSelection();

    function showItems(entries) {
        list.replaceChildren();
        for (const entry of entries) {
            const row = document.createElement('li');
            row.textContent = entry.path + (entry.isDir ? '/' : '') + (entry.error ? ' — ' + entry.error : '');
            list.appendChild(row);
        }
    }

    modal.addEventListener('show.bs.modal', event => {
        // Submit exactly the paths and types shown in this confirmation.
        items = boxes.filter(box => box.checked).map(box => ({
            path: box.value,
            isDir: box.dataset.isDir === '1'
        }));
        if (!items.length) return event.preventDefault();

        message.textContent = 'Отменить удаление будет невозможно.'
            + (items.some(item => item.isDir) ? ' Удалить можно только пустые папки.' : '');
        confirm.textContent = 'Удалить (' + items.length + ')';
        showItems(items);
    });

    modal.addEventListener('hide.bs.modal', event => {
        if (deleting) event.preventDefault();
    });

    confirm.addEventListener('click', async () => {
        if (deleting || !items.length) return;
        deleting = true;
        confirm.textContent = 'Удаление…';
        const buttons = modal.querySelectorAll('button');
        buttons.forEach(button => button.disabled = true);
        try {
            const response = await fetch('/file-index/delete-selected', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ items })
            });
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.error || 'Не удалось удалить выбранные объекты.');
            if (!result.errors.length) {
                window.location.reload();
                return;
            }
            message.textContent = 'Удалено ' + result.deleted + ' из ' + items.length + '. Не удалось удалить следующие объекты.';
            showItems(result.errors);
        } catch (error) {
            message.textContent = 'Не удалось подтвердить удаление. Закройте окно, чтобы обновить список. ' + error.message;
        }

        deleting = false;
        buttons.forEach(button => button.disabled = false);
        confirm.hidden = true;
        cancel.textContent = 'Закрыть';
        message.classList.add('text-danger');
        message.parentElement.scrollTop = 0;
        cancel.focus();
        modal.addEventListener('hidden.bs.modal', () => window.location.reload(), { once: true });
    });
})();
