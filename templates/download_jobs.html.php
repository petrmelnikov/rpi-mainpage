<div class="page-heading">
    <h1>Очередь загрузок</h1>
    <a class="btn btn-outline-primary" href="<?= htmlspecialchars($backUrl) ?>">К файлам</a>
</div>
<div class="d-flex align-items-center gap-3 mb-3">
    <button class="btn btn-outline-secondary" type="button" id="refreshJobsBtn">Обновить</button>
    <small id="queueStatus" class="text-secondary"></small>
</div>
<p class="text-danger" role="alert" id="queueError" hidden>Не удалось обновить очередь. Показаны последние полученные данные.</p>
<div id="emptyQueue" class="card card-body align-items-start" hidden>
    <p>Загрузок пока нет.</p>
    <a class="btn btn-primary" href="<?= htmlspecialchars($backUrl) ?>#download-url">Скачать по ссылке</a>
</div>
<div id="queueList" class="list-group"></div>
<template id="jobRow">
    <div class="list-group-item py-3">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
            <span class="badge"></span>
            <time class="small text-secondary"></time>
            <small class="ms-auto text-secondary"></small>
        </div>
        <div class="job-url file-name-wrap"></div>
        <code class="file-name-wrap"></code>
        <div class="text-danger file-name-wrap"></div>
    </div>
</template>
<script>
(() => {
    const labels = {
        queued: ['В очереди', 'secondary'],
        running: ['Загрузка', 'primary'],
        done: ['Завершено', 'success'],
        failed: ['Ошибка', 'danger']
    };
    const list = document.getElementById('queueList');
    const template = document.getElementById('jobRow');
    const refresh = document.getElementById('refreshJobsBtn');
    const error = document.getElementById('queueError');
    const status = document.getElementById('queueStatus');

    function renderJobs(jobs) {
        const rows = document.createDocumentFragment();
        for (const job of jobs) {
            const row = template.content.cloneNode(true);
            const [label, color] = labels[job.status] || ['Неизвестно', 'secondary'];
            const badge = row.querySelector('.badge');
            badge.textContent = label;
            badge.classList.add('bg-' + color);
            row.querySelector('time').textContent = new Date(job.createdAt * 1000).toLocaleString('ru-RU');
            row.querySelector('small').textContent = [job.tool, job.mode].filter(Boolean).join(' · ');
            row.querySelector('.job-url').textContent = job.url;
            row.querySelector('code').textContent = job.targetPath || 'Корневая папка';
            row.querySelector('.text-danger').textContent = job.error || '';
            rows.appendChild(row);
        }
        list.replaceChildren(rows);
        document.getElementById('emptyQueue').hidden = jobs.length > 0;
        status.textContent = 'Обновлено в ' + new Date().toLocaleTimeString('ru-RU');
        error.hidden = true;
        refresh.textContent = 'Обновить';
    }

    async function refreshJobs() {
        if (refresh.disabled) return;
        refresh.disabled = true;
        try {
            const response = await fetch('/file-index/download-jobs/status', {cache: 'no-store'});
            const data = await response.json();
            if (!response.ok || !data.ok || !Array.isArray(data.jobs)) throw new Error();
            renderJobs(data.jobs);
        } catch {
            error.hidden = false;
            refresh.textContent = 'Повторить';
        } finally {
            refresh.disabled = false;
        }
    }

    renderJobs(<?= json_encode(array_values($jobs), JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>);
    refresh.addEventListener('click', refreshJobs);
    setInterval(refreshJobs, 3000);
})();
</script>
