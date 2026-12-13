<?php
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<h1>Настройки</h1>
<nav class="nav nav-pills settings-tabs mb-4" aria-label="Разделы настроек">
    <?php foreach (['links' => 'Ссылки', 'catalog' => 'Каталог', 'service' => 'Обслуживание'] as $key => $title): ?>
        <a href="/settings?tab=<?= $key ?>" class="nav-link" <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= $title ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'catalog'): ?>
    <?php $error = implode(' ', $catalogFeedback['errors'] ?? []); ?>
    <div class="card card-body">
        <?php if ($catalogFeedback && !$error): ?>
            <p class="alert alert-success" role="status">Путь к каталогу сохранён.</p>
        <?php endif; ?>
        <form method="post" action="/settings/file-index/update">
            <label for="catalogPath" class="form-label fw-semibold">Путь к папке на сервере</label>
            <input id="catalogPath" name="catalogPath" class="form-control <?= $error ? 'is-invalid' : '' ?>" required
                   value="<?= $escape($catalogFeedback['path'] ?? $catalogPath) ?>"
                   <?= $error ? 'aria-invalid="true" autofocus' : '' ?> aria-describedby="pathHint pathFeedback">
            <div class="invalid-feedback" id="pathFeedback" role="alert"><?= $escape($error) ?></div>
            <div class="form-text" id="pathHint">Укажите полный путь к папке, доступной для чтения веб-сервером.</div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button class="btn btn-primary" type="submit">Сохранить</button>
                <a class="btn btn-outline-secondary" href="/file-index">Открыть файлы</a>
            </div>
        </form>
        <hr>
        <div>Текущий каталог <code class="file-name-wrap"><?= $escape($catalogPath) ?></code></div>
        <div class="<?= $pathErrors ? 'text-danger' : 'text-success' ?>"><?= $escape($pathErrors[0] ?? 'Доступен для чтения') ?></div>
    </div>
<?php elseif ($tab === 'service'): ?>
    <?php
    $operations = [
        '/update-code' => ['Обновить код', 'Сервер получит изменения из Git и запустит установку зависимостей Composer.'],
        '/rebuild-containers' => ['Пересобрать контейнеры', 'Сервер начнёт пересборку и перезапуск контейнеров. Панель может временно стать недоступна.'],
    ];
    ?>
    <?php if ($lastOperation): ?>
        <div class="card card-body mb-3">
            <h2 class="h5">Последний запуск · <?= $escape($lastOperation['time']) ?></h2>
            <p><?= $operations[$lastOperation['path']][0] ?></p>
            <pre class="console-box console-pre"><?= $escape(implode("\n", $lastOperation['lines'])) ?></pre>
        </div>
    <?php else: ?>
        <p class="text-secondary">В этом сеансе операции ещё не запускались.</p>
    <?php endif; ?>
    <?php foreach ($operations as $path => [$action, $description]): ?>
        <div class="card card-body mb-3">
            <h2 class="h5"><?= $action ?></h2>
            <p><?= $description ?></p>
            <button type="button" class="btn btn-outline-secondary align-self-start" data-bs-toggle="modal"
                    data-bs-target="#confirmMaintenance" data-path="<?= $path ?>" data-description="<?= $description ?>"><?= $action ?></button>
        </div>
    <?php endforeach; ?>
    <div class="modal fade" id="confirmMaintenance" tabindex="-1" aria-labelledby="maintenanceTitle">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post">
                <input type="hidden" name="token" value="<?= $escape($token) ?>">
                <div class="modal-header"><h2 class="modal-title fs-5" id="maintenanceTitle"></h2></div>
                <div class="modal-body"></div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Отмена</button>
                    <button class="btn btn-danger" name="confirm" type="submit">Подтвердить</button>
                </div>
            </form>
        </div>
    </div>
    <script>
    document.getElementById('confirmMaintenance').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        const form = event.target.querySelector('form');
        form.action = form.elements.confirm.value = button.dataset.path;
        form.querySelector('h2').textContent = button.textContent + '?';
        form.querySelector('.modal-body').textContent = button.dataset.description;
    });
    </script>
<?php else: ?>
    <?php if (isset($message)): ?>
        <div class="alert alert-<?= $messageType ?>" role="alert"><?= $escape($message) ?></div>
    <?php endif; ?>
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h5 mb-0">Мои ссылки</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#linkModal" data-mode="create">Добавить ссылку</button>
    </div>
    <div class="list-group">
        <?php if (!$menuItems): ?>
            <p class="list-group-item text-secondary">Добавленные ссылки появятся в верхнем меню.</p>
        <?php endif; ?>
        <?php foreach ($menuItems as $index => $item): ?>
            <div class="list-group-item d-flex gap-2 align-items-center flex-wrap py-3"
                 data-name="<?= $escape($item['name']) ?>" data-url="<?= $escape($item['url']) ?>" data-index="<?= $index ?>">
                <div class="me-auto file-name-wrap link-address">
                    <strong><?= $escape($item['name']) ?></strong>
                    <div class="small text-secondary"><?= $escape($item['url']) ?></div>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#linkModal" data-mode="edit">Изменить</button>
                    <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#linkModal" data-mode="delete">Удалить</button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="modal fade" id="linkModal" tabindex="-1" aria-labelledby="linkTitle">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="linkTitle"></h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Закрыть"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="index">
                    <p id="deletePrompt" class="file-name-wrap mb-0"></p>
                    <fieldset>
                        <label for="linkName" class="form-label">Название</label>
                        <input id="linkName" name="name" class="form-control mb-3" required>
                        <label for="linkUrl" class="form-label">Адрес</label>
                        <input id="linkUrl" name="url" type="url" class="form-control" placeholder="https://" required>
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Отмена</button>
                    <button type="submit" class="btn btn-primary">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
    <script>
    document.getElementById('linkModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        const mode = button.dataset.mode;
        const data = button.closest('[data-index]')?.dataset || {};
        const form = event.target.querySelector('form');
        const deleting = mode === 'delete';
        form.action = '/settings/top-menu/' + mode;
        form.querySelector('h2').textContent = {create: 'Добавить ссылку', edit: 'Изменить ссылку', delete: 'Удалить ссылку?'}[mode];
        form.elements.index.value = data.index || '';
        form.elements.name.value = data.name || '';
        form.elements.url.value = data.url || '';
        const fields = form.querySelector('fieldset');
        fields.disabled = fields.hidden = deleting;
        const prompt = form.querySelector('#deletePrompt');
        prompt.hidden = !deleting;
        prompt.textContent = 'Ссылка «' + data.name + '» исчезнет из меню.';
        const submit = form.querySelector('[type=submit]');
        submit.className = deleting ? 'btn btn-danger' : 'btn btn-primary';
        submit.textContent = deleting ? 'Удалить' : 'Сохранить';
    });
    </script>
<?php endif; ?>
