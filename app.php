<?php
require_once __DIR__ . '/vendor/autoload.php';

use App\Router;
use App\TemplateRenderer;
use App\MenuBuilder;
use App\App;
use App\Controller\FileIndexController;
use App\Controller\MediaTranscodeController;
use App\Controller\SettingsController;
use App\Controller\SystemController;
use App\Controller\ToolsController;
use App\FileIndexManager;
use App\Support\CatalogStorage;

$app = App::getInstance();
$app->appRoot = __DIR__;

$topMainMenu = (new MenuBuilder())->buildMenuArray();

$router = new Router();

(new SystemController())->registerRoutes($router, $app->appRoot);
(new ToolsController())->registerRoutes($router, $app->appRoot);
(new FileIndexController())->registerRoutes($router, $app->appRoot);
(new MediaTranscodeController())->registerRoutes($router);
(new SettingsController())->registerRoutes($router, $app->appRoot);

$routeDataDto = $router->parse($_SERVER);
$handler = $routeDataDto->handler;

$navigation = [
    '/' => 'Обзор',
    '/top' => 'Процессы',
    '/file-index' => 'Файлы',
    '/tools' => 'Инструменты',
    '/settings' => 'Настройки',
];
$path = '/' . trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$section = '/' . explode('/', ltrim($path, '/'))[0];
$catalogPage = $section === '/file-index' && !empty($routeDataDto->templatePath);
$offline = false;
if ($section === '/file-index' && $path !== '/file-index/availability') {
    // Both file and HLS routes must pass the same check, including direct POSTs.
    $offline = !CatalogStorage::available((new FileIndexManager())->getCatalogPath());
    if ($catalogPage || $offline) {
        header('Cache-Control: no-store');
    }
    if ($offline && !$catalogPage) {
        // A form can be submitted between two browser checks. Land on the GET
        // page so recovery cannot resubmit a destructive request.
        if (($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate') {
            header('Location: /file-index', true, 303);
            exit;
        }
        http_response_code(503);
        header('Retry-After: 5');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'code' => 'catalog_unavailable', 'error' => CatalogStorage::UNAVAILABLE], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
$pageTitle = $path === '/file-index/download-jobs' ? 'Очередь загрузок' : ($navigation[$section] ?? 'Страница');
$content = TemplateRenderer::render($app->appRoot . '/templates/top_main_menu.html.php', compact('topMainMenu', 'navigation', 'section'));
if ($offline) {
    $content .= TemplateRenderer::render($app->appRoot . '/templates/catalog_unavailable.html.php', []);
} elseif (!empty($routeDataDto->templatePath)){
    $content .= TemplateRenderer::render($routeDataDto->templatePath, $handler());
} else {
    $content .= $handler();
}
echo TemplateRenderer::render($app->appRoot . '/web/index.html.php', [
    'body' => $content,
    'pageTitle' => $pageTitle,
    'withPlayer' => $path === '/file-index' && !$offline,
    'catalogPage' => $catalogPage,
]);
