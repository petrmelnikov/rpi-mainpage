<nav class="navbar navbar-expand-lg app-nav" aria-label="Основное меню">
    <button class="btn icon-button d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainSections"
            aria-controls="mainSections" aria-expanded="false" aria-label="Разделы">
        <svg class="icon" aria-hidden="true"><use href="/web/icons.svg#menu"/></svg>
    </button>
    <a href="/" class="navbar-brand me-auto">
        <svg class="icon" aria-hidden="true"><use href="/web/icons.svg#server"/></svg>
        Orange Pi
    </a>
    <?php if ($topMainMenu): ?>
        <div class="dropdown order-lg-last">
            <button type="button" class="btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">Ссылки</button>
            <div class="dropdown-menu dropdown-menu-end">
                <?php foreach ($topMainMenu as $item): ?>
                    <a class="dropdown-item text-wrap text-break" href="<?= htmlspecialchars($item->url) ?>"><?= htmlspecialchars($item->name) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    <div class="collapse navbar-collapse" id="mainSections">
        <div class="navbar-nav">
            <?php foreach ($navigation as $url => $label): ?>
                <a class="nav-link" href="<?= $url ?>" <?= $section === $url ? 'aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</nav>
