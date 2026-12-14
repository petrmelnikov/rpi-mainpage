#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace App;

use App\Controller\FileIndexController;
use App\Controller\SystemController;

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once dirname(__DIR__) . '/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

// ShellCommandExecutor resolves unqualified exec() in this namespace.
// Exercise the exit-status handling without reaching a real host.
function exec(string $command, array &$lines, int &$status): void
{
    global $fixtures;
    [$lines, $status] = array_shift($fixtures) ?? throw new \RuntimeException('Unexpected shell command');
}

$project = dirname(__DIR__);
$system = new SystemController();
$router = new Router();
$system->registerRoutes($router, $project);
foreach (['/update-code', '/rebuild-containers'] as $path) {
    $get = $router->parse(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path]);
    check($get->handler === [$system, 'showMaintenance'], "GET $path must only display settings");
}
$missing = $router->parse(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/missing-page']);
($missing->handler)();
check(http_response_code() === 404, 'Unregistered routes must return HTTP 404');
http_response_code(200);

putenv('SSD_SMARTCTL_DEVICE_TYPES={}');
$collect = new \ReflectionMethod(SystemController::class, 'getSystemInfo');
$fixtures = [
    [['landscape-sysinfo: not found'], 127],
    [['Filesystem Size Used Avail Use% Mounted on'], 0],
    [[], 0],
];
$info = $collect->invoke($system);
check(!$info['ok'] && !$info['sections']['system']['ok'], 'Error text is not a successful command');
check($info['sections']['disks']['ok'] && !$info['sections']['disks']['lines'], 'No mounted USB drive is valid');
check(!$info['sections']['temperature']['ok'], 'Missing temperature sensor must be reported');
$fixtures = [
    [['System load: 0.1'], 0],
    [['/dev/sda 30G 12G 18G 40% /media/usb'], 0],
    [['SMART|/dev/sda|Current Drive Temperature: 37 C'], 0],
];
check($collect->invoke($system)['ok'], 'All sections should be available');

$settings = TemplateRenderer::render($project . '/templates/settings.html.php', [
    'tab' => 'links',
    'menuItems' => [['name' => "Dad's NAS", 'url' => 'http://localhost:9000']],
]);
check(str_contains($settings, 'data-name="Dad&#039;s NAS"') && !str_contains($settings, 'onclick='), 'Quoted link names must be data');

$renderMenu = static fn(array $items) => TemplateRenderer::render($project . '/templates/top_main_menu.html.php', [
    'topMainMenu' => $items,
    'navigation' => ['/' => 'Обзор'],
    'section' => '/',
]);
$menu = $renderMenu([
    (object)['name' => 'NAS & TV', 'url' => 'http://localhost/?a=1&b=2'],
    (object)['name' => 'Router', 'url' => 'http://localhost:9000'],
]);
check(str_contains($menu, 'href="http://localhost/?a=1&amp;b=2">NAS &amp; TV</a>')
    && str_contains($menu, 'href="http://localhost:9000">Router</a>'), 'Show all configured links and escape their names and URLs');
check(str_contains($menu, '</nav>') && strpos($menu, 'NAS &amp; TV') > strpos($menu, '</nav>')
    && !str_contains($menu, 'dropdown'), 'Quick links must stay outside the collapsed sections and dropdowns');
check(!str_contains($renderMenu([]), 'quick-links'), 'Omit the quick links bar when empty');

$root = sys_get_temp_dir() . '/rpi-ui-' . bin2hex(random_bytes(6));
mkdir($root . '/config', 0700, true);
mkdir($root . '/files/Movies', 0700, true);
try {
    App::getInstance()->appRoot = $root;
    file_put_contents($root . '/config/file_index.json', json_encode(['catalogPath' => $root . '/files']));
    $catalog = new FileIndexController();
    $render = static fn() => TemplateRenderer::render($project . '/templates/file_index.html.php', $catalog->index());
    $_GET = ['path' => 'Missing'];
    $html = $render();
    check(str_contains($html, 'role="alert"') && !str_contains($html, 'Папка пуста'), 'Unavailable is distinct from empty');
    $_GET = ['path' => 'Movies'];
    check(str_contains($render(), 'Папка пуста'), 'Empty directory must have its own message');
    $_GET += ['q' => 'A & B', 'sort' => 'date', 'order' => 'desc'];
    $html = $render();
    check(str_contains($html, 'ничего не найдено'), 'No search matches is distinct from empty');
    check(str_contains($html, '/file-index/download-jobs?path=Movies&amp;q=A+%26+B&amp;sort=date&amp;order=desc'), 'Queue must retain context');
    file_put_contents($root . '/files/Movies/A & B.mp4', '');
    $html = $render();
    check(str_contains($html, 'data-media-path="Movies/A &amp; B.mp4"'), 'Keep the full path for playback');
    check(str_contains($html, 'id="selectionActions" hidden'), 'Hide actions before selection');
} finally {
    if (is_file($root . '/files/Movies/A & B.mp4')) {
        unlink($root . '/files/Movies/A & B.mp4');
    }
    unlink($root . '/config/file_index.json');
    rmdir($root . '/files/Movies');
    rmdir($root . '/files');
    rmdir($root . '/config');
    rmdir($root);
}

echo "Interface regression tests: OK\n";
