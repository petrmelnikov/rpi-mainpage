<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="referrer" content="no-referrer"/>
        <title><?= htmlspecialchars($pageTitle) ?> — Orange Pi</title>
        <link rel="icon" type="image/png" sizes="16x16" href="/web/favicon/favicon-16.png">
        <link rel="icon" type="image/png" sizes="32x32" href="/web/favicon/favicon-32.png">
        <link rel="icon" type="image/png" sizes="512x512" href="/web/favicon/favicon-512.png">
        <link rel="stylesheet" href="/vendor/twbs/bootstrap/dist/css/bootstrap.css">
        <?php if ($withPlayer): ?>
        <link rel="stylesheet" href="https://cdn.plyr.io/3.7.8/plyr.css" />
        <?php endif; ?>
        <link rel="stylesheet" href="/web/css/custom.css">
    </head>
    <body class="page-shell">
        <div class="container pb-4">
            <?php
                /** @var string $body */
                echo $body
            ?>
        </div>
        <script src="/vendor/twbs/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
        <?php if ($catalogPage): ?>
            <script src="/web/js/catalog-availability.js" defer></script>
        <?php endif; ?>
        <?php if ($withPlayer): ?>
            <script src="https://cdn.jsdelivr.net/npm/hls.js@1.6.13/dist/hls.min.js"></script>
            <script src="https://cdn.plyr.io/3.7.8/plyr.polyfilled.js"></script>
        <?php endif; ?>
    </body>
</html>
