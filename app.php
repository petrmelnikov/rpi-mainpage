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
use App\Controller\YouTubePlayerController;

$app = App::getInstance();
$app->appRoot = __DIR__;

$topMainMenu = (new MenuBuilder())->buildMenuArray();

$router = new Router();

(new SystemController())->registerRoutes($router, $app->appRoot);
(new ToolsController())->registerRoutes($router, $app->appRoot);
(new FileIndexController())->registerRoutes($router, $app->appRoot);
(new MediaTranscodeController())->registerRoutes($router);
(new SettingsController())->registerRoutes($router, $app->appRoot);
(new YouTubePlayerController())->registerRoutes($router, $app->appRoot);

$routeDataDto = $router->parse($_SERVER);
$handler = $routeDataDto->handler;

$navigation = [
    '/' => 'Обзор',
    '/top' => 'Процессы',
    '/file-index' => 'Файлы',
    '/tools' => 'Инструменты',
    '/youtube-player' => 'YouTube',
    '/settings' => 'Настройки',
];
$path = '/' . trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$section = '/' . explode('/', ltrim($path, '/'))[0];
$pageTitle = $path === '/file-index/download-jobs' ? 'Очередь загрузок' : ($navigation[$section] ?? 'Страница');
$content = TemplateRenderer::render($app->appRoot . '/templates/top_main_menu.html.php', compact('topMainMenu', 'navigation', 'section'));
if (!empty($routeDataDto->templatePath)){
    $content .= TemplateRenderer::render($routeDataDto->templatePath, $handler());
} else {
    $content .= $handler();
}
echo TemplateRenderer::render($app->appRoot . '/web/index.html.php', [
    'body' => $content,
    'pageTitle' => $pageTitle,
    'withPlayer' => $path === '/file-index',
]);
