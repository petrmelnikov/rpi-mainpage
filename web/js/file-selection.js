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
        remove.disabled = clear.hidden = selected === 0;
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

        message.textContent = 'This cannot be undone.'
            + (items.some(item => item.isDir) ? ' Only empty directories can be deleted.' : '');
        confirm.textContent = 'Delete (' + items.length + ')';
        showItems(items);
    });

    modal.addEventListener('hide.bs.modal', event => {
        if (deleting) event.preventDefault();
    });

    confirm.addEventListener('click', async () => {
        if (deleting || !items.length) return;
        deleting = true;
        confirm.textContent = 'Deleting…';
        const buttons = modal.querySelectorAll('button');
        buttons.forEach(button => button.disabled = true);
        try {
            const response = await fetch('/file-index/delete-selected', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ items })
            });
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.error || 'Deletion failed.');
            if (!result.errors.length) {
                window.location.reload();
                return;
            }
            message.textContent = 'Deleted ' + result.deleted + ' of ' + items.length + '. Could not delete the following items.';
            showItems(result.errors);
        } catch (error) {
            message.textContent = 'Could not confirm deletion. Close to refresh the list. ' + error.message;
        }

        deleting = false;
        buttons.forEach(button => button.disabled = false);
        confirm.hidden = true;
        cancel.textContent = 'Close';
        message.classList.add('text-danger');
        message.parentElement.scrollTop = 0;
        cancel.focus();
        modal.addEventListener('hidden.bs.modal', () => window.location.reload(), { once: true });
    });
})();
