<header class="app-nav">
    <nav class="navbar navbar-expand-lg p-0" aria-label="Основное меню">
        <button class="btn icon-button d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainSections"
                aria-controls="mainSections" aria-expanded="false" aria-label="Разделы">
            <svg class="icon" aria-hidden="true"><use href="/web/icons.svg#menu"/></svg>
        </button>
        <a href="/" class="navbar-brand me-auto">
            <svg class="icon" aria-hidden="true"><use href="/web/icons.svg#server"/></svg>
            Orange Pi
        </a>
        <div class="collapse navbar-collapse" id="mainSections">
            <div class="navbar-nav">
                <?php foreach ($navigation as $url => $label): ?>
                    <a class="nav-link" href="<?= $url ?>" <?= $section === $url ? 'aria-current="page"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </nav>
    <?php if ($topMainMenu): ?>
        <nav class="quick-links" aria-label="Быстрые ссылки">
            <?php foreach ($topMainMenu as $item): ?>
                <a class="btn btn-sm" href="<?= htmlspecialchars($item->url) ?>"><?= htmlspecialchars($item->name) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</header>
