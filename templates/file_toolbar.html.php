<?php
$queueUrl = $buildFileIndexUrl($currentPath, [], '/file-index/download-jobs');
$parent = count($breadcrumbs) > 1 ? $breadcrumbs[count($breadcrumbs) - 2]['path'] : null;
?>
<div class="catalog-header">
    <h1>Файлы</h1>
    <?php if (!$readError): ?>
        <div class="dropdown catalog-add">
            <button type="button" class="btn btn-primary" id="addEntry" data-bs-toggle="dropdown" aria-expanded="false">
                <?= $icon('plus') ?> Добавить
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <button class="dropdown-item" data-panel="create-folder">Создать папку</button>
                <button class="dropdown-item" data-panel="upload-files">Загрузить файлы</button>
                <button class="dropdown-item" data-panel="download-url">Скачать по ссылке</button>
            </div>
        </div>
        <form action="/file-index" method="get" class="catalog-search" role="search">
            <input type="hidden" name="path" value="<?= $escape($currentPath) ?>">
            <input type="hidden" name="sort" value="<?= $sortBy ?>">
            <input type="hidden" name="order" value="<?= $sortOrder ?>">
            <input id="fileSearchQuery" name="q" type="search" class="form-control" value="<?= $escape($searchQuery) ?>"
                   placeholder="Поиск в папке и подпапках" aria-label="Поиск в папке и подпапках" autocomplete="off">
            <button type="submit" class="btn icon-button" aria-label="Найти"><?= $icon('search') ?></button>
            <?php if ($isSearchActive): ?>
                <a class="btn icon-button" href="<?= $escape($buildFileIndexUrl($currentPath, ['q' => null])) ?>" aria-label="Сбросить поиск"><?= $icon('close') ?></a>
            <?php endif; ?>
        </form>
    <?php endif; ?>
    <nav class="catalog-path" aria-label="Текущая папка">
        <?= $icon('folder') ?>
        <?php foreach ($breadcrumbs as $i => $crumb): ?>
            <?php if ($i): ?><span class="text-secondary">/</span><?php endif; ?>
            <?php if ($i === count($breadcrumbs) - 1): ?>
                <strong class="file-name-wrap" aria-current="location"><?= $escape($crumb['name']) ?></strong>
            <?php else: ?>
                <a class="file-name-wrap" href="<?= $escape($buildFileIndexUrl($crumb['path'])) ?>"><?= $escape($crumb['name']) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="dropdown">
            <button type="button" class="btn icon-button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Действия с папкой"><?= $icon('more') ?></button>
            <div class="dropdown-menu">
                <div class="small px-3 py-1 file-name-wrap text-secondary" id="fullPath"><?= $escape($currentFullPath) ?></div>
                <button class="dropdown-item" id="copyPath" type="button">Скопировать путь</button>
                <a class="dropdown-item" href="<?= $escape($currentUrl) ?>">Обновить</a>
                <?php if (!$readError): ?>
                    <a class="dropdown-item" href="/file-index/download?path=<?= urlencode($currentPath) ?>">Скачать архив папки</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    <a class="queue-link btn" href="<?= $escape($queueUrl) ?>"><?= $icon('queue') ?> Очередь</a>
</div>
<div role="status" id="copyStatus" class="file-name-wrap small mb-2" hidden></div>

<?php if ($readError): ?>
    <div class="alert alert-danger" role="alert">
        <p><?= $escape($readError) ?> <span class="file-name-wrap"><?= $escape($currentFullPath) ?></span></p>
        <div class="d-flex gap-2 flex-wrap">
            <?php if ($parent !== null): ?>
                <a class="btn btn-outline-dark" href="<?= $escape($buildFileIndexUrl($parent, ['q' => null])) ?>">На уровень выше</a>
            <?php endif; ?>
            <a class="btn btn-outline-dark" href="/settings?tab=catalog">Настроить каталог</a>
        </div>
    </div>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
    <div class="alert alert-danger file-name-wrap" role="alert"><?= $escape($error) ?></div>
<?php endforeach; ?>

<?php if (!$readError): ?>
    <div class="card card-body mb-3" id="addPanel" hidden>
        <button type="button" class="btn icon-button" id="closePanel" aria-label="Закрыть форму"><?= $icon('close') ?></button>
        <form id="create-folder" method="post" action="/file-index/dir/create" hidden>
            <label for="dirName" class="form-label">Название новой папки</label>
            <input type="hidden" name="parentPath" value="<?= $escape($currentPath) ?>">
            <input type="hidden" name="returnPath" value="<?= $escape($currentPath) ?>">
            <div class="panel-fields">
                <input type="text" name="dirName" id="dirName" class="form-control" autocomplete="off" required>
                <button class="btn btn-primary" type="submit">Создать</button>
            </div>
        </form>
        <form id="upload-files" method="post" action="/file-index/upload" enctype="multipart/form-data" hidden>
            <label for="chunkUploadFile" class="form-label">Файлы с устройства</label>
            <input type="hidden" name="targetPath" id="chunkUploadTargetPath" value="<?= $escape($currentPath) ?>">
            <input type="hidden" name="returnPath" id="chunkUploadReturnPath" value="<?= $escape($currentPath) ?>">
            <div class="panel-fields">
                <input type="file" name="file" id="chunkUploadFile" class="form-control" multiple required>
                <button class="btn btn-primary" type="submit" id="chunkUploadBtn">Загрузить</button>
            </div>
        </form>
        <form id="download-url" method="post" action="/file-index/download-url" hidden>
            <label for="downloadUrl" class="form-label">Скачать в текущую папку</label>
            <input type="hidden" name="targetPath" value="<?= $escape($currentPath) ?>">
            <input type="hidden" name="returnPath" value="<?= $escape($currentPath) ?>">
            <input type="hidden" name="q" value="<?= $escape($searchQuery) ?>">
            <input type="hidden" name="sort" value="<?= $sortBy ?>">
            <input type="hidden" name="order" value="<?= $sortOrder ?>">
            <div class="panel-fields">
                <input type="url" name="url" id="downloadUrl" class="form-control" placeholder="https://example.com/file.zip" required>
                <button class="btn btn-primary" type="submit">Скачать</button>
            </div>
        </form>
    </div>
    <div class="alert alert-danger d-none" id="chunkUploadError" role="alert"></div>
    <div class="small mb-1 d-none file-name-wrap" id="chunkUploadStatus" role="status"></div>
    <div class="progress d-none mb-1" id="chunkUploadProgressWrap">
        <div class="progress-bar" role="progressbar" aria-label="Загрузка файлов" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" id="chunkUploadProgressBar"></div>
    </div>
    <p class="small text-secondary d-none" id="chunkUploadHint">Если загрузка прервётся, выберите тот же файл, чтобы продолжить.</p>
<?php endif; ?>
<?php if ($pinnedDirectories): ?>
    <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
        <?= $icon('pin') ?>
        <?php foreach ($pinnedDirectories as $pin): ?>
            <div class="input-group w-auto">
                <a class="btn btn-outline-primary file-name-wrap" href="<?= $escape($buildFileIndexUrl($pin['path'], ['q' => null])) ?>"><?= $escape($pin['name']) ?></a>
                <form action="/file-index/unpin" method="post">
                    <input type="hidden" name="path" value="<?= $escape($pin['path']) ?>">
                    <input type="hidden" name="returnPath" value="<?= $escape($currentPath) ?>">
                    <button class="btn icon-button" aria-label="Открепить <?= $escape($pin['name']) ?>"><?= $icon('close') ?></button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<script src="/web/js/file-toolbar.js" defer></script>
