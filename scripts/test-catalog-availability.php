#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace App\Support;

use App\DownloadQueueManager;

if (PHP_SAPI !== 'cli') exit;
$project = dirname(__DIR__);
require_once $project . '/vendor/autoload.php';

// Override only the Linux mount table in this test process and its test children.
// The directory remains readable and writable throughout the simulated unplug.
function file(string $path, int $flags = 0): array|false
{
    return \file($path === '/proc/self/mountinfo' ? getenv('TEST_MOUNTINFO') : $path, $flags);
}

if (($argv[1] ?? '') === 'request') {
    $_SERVER['REQUEST_METHOD'] = $argv[2];
    $_SERVER['REQUEST_URI'] = $argv[3];
    $_SERVER['HTTP_SEC_FETCH_MODE'] = $argv[5];
    parse_str(parse_url($argv[3], PHP_URL_QUERY) ?? '', $_GET);
    $_POST = ['path' => 'sentinel.txt', 'dirName' => 'created'];
    register_shutdown_function(static fn() => fwrite(STDERR, (string)(http_response_code() ?: 200)));
    require $argv[4] . '/app.php';
    exit;
}
if (($argv[1] ?? '') === 'worker') {
    require $argv[2] . '/scripts/process-download-queue.php';
    exit;
}

function check(bool $ok, string $reason): void
{
    if (!$ok) throw new \RuntimeException($reason);
}

function request(string $method, string $url, int $expected = 200, string $mode = 'cors'): string
{
    global $root;
    $process = proc_open([PHP_BINARY, __FILE__, 'request', $method, $url, $root, $mode],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $body = stream_get_contents($pipes[1]);
    $code = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    check(proc_close($process) === 0 && $code === (string)$expected, "$method $url expected $expected, got $code");
    return $body;
}

$root = realpath(sys_get_temp_dir()) . '/rpi-catalog-' . bin2hex(random_bytes(6));
$mount = $root . '/test disk';
$catalog = $mount . '/downloads';
$table = $root . '/mountinfo';
$record = '31 21 0:32 / ' . str_replace(' ', '\\040', $mount) . " rw,relatime shared:3 - tmpfs tmpfs rw\n";
mkdir($catalog, 0700, true);
try {
    foreach (['vendor', 'templates', 'web'] as $name) symlink("$project/$name", "$root/$name");
    foreach (['scripts', 'config', 'bin'] as $name) mkdir("$root/$name");
    foreach (['app.php', 'scripts/process-download-queue.php'] as $name) copy("$project/$name", "$root/$name");
    file_put_contents("$root/config/file_index.json", json_encode(['catalogPath' => $catalog]));
    file_put_contents("$catalog/sentinel.txt", 'untouched');
    putenv('FILE_INDEX_MOUNT=auto');
    check(CatalogStorage::available($catalog), 'Ordinary local catalogs must still work');
    if (PHP_OS_FAMILY === 'Linux') {
        check(CatalogStorage::requiredMount('/media/usb_ssd/downloads') === '/media/usb_ssd', 'Automatic mount selection');
        check(!CatalogStorage::available('/media'), 'The parent bind alone does not identify a disk');
    }
    putenv("FILE_INDEX_MOUNT=$mount");
    putenv("TEST_MOUNTINFO=$table");
    putenv("TMPDIR=$root");
    putenv("DOWNLOAD_QUEUE_FILE=$root/queue.json");
    putenv('SHELL_OVER_SSH=0');

    foreach (['', str_replace('disk ', 'disk2 ', $record), str_replace('rw,', 'ro,', $record),
        str_replace('tmpfs tmpfs rw', 'tmpfs tmpfs ro', $record), str_replace('tmpfs', 'autofs', $record),
        str_replace('0:32', '9999:9999', $record)] as $invalid) {
        file_put_contents($table, $invalid);
        check(!CatalogStorage::available($catalog), 'Accepted missing, wrong, read-only or stale mount');
    }
    file_put_contents($table, $record);
    check(CatalogStorage::available($catalog), 'Mounted volume should be available');
    check(!CatalogStorage::available($mount . '/missing'), 'Missing catalog must be unavailable');
    symlink($root . '/config', $mount . '/outside');
    check(!CatalogStorage::available($mount . '/outside'), 'Catalog symlink must not escape the mounted disk');

    file_put_contents($table, '');
    check(!json_decode(request('GET', '/file-index/availability'), true)['available'], 'Status while offline');
    foreach (['/', '/tools', '/settings', '/settings?tab=catalog'] as $url) {
        check(!str_contains(request('GET', $url), 'catalog-availability.js'), "Dashboard blocked: $url");
    }
    foreach (['/file-index?path=Films', '/file-index/download-jobs'] as $url) {
        $body = request('GET', $url);
        check(str_contains($body, 'data-catalog-availability="offline"') && str_contains($body, 'catalog-availability.js')
            && !str_contains($body, 'sentinel.txt'), "Offline screen missing: $url");
    }
    foreach (['GET' => ['stream', 'download', 'download/file', 'nfo', 'playback-plan', 'transcode/segment', 'download-jobs/status'],
        'POST' => ['dir/create', 'delete', 'delete-selected', 'dir/rename', 'upload', 'upload/init', 'upload/chunk', 'upload/finish',
            'download-url', 'pin', 'nfo', 'transcode/start', 'video-progress']] as $method => $operations) {
        foreach ($operations as $operation) {
            $result = json_decode(request($method, '/file-index/' . $operation . '?path=sentinel.txt', 503), true);
            check($result['code'] === 'catalog_unavailable', "Missing rejection: $operation");
        }
    }
    request('POST', '/file-index/delete', 303, 'navigate');
    check(file_get_contents("$catalog/sentinel.txt") === 'untouched' && !file_exists("$catalog/created"), 'Offline writes');

    // No network access: only a local fake downloader is on PATH.
    file_put_contents("$root/bin/aria2c", "#!/bin/sh\npwd > target.txt\n");
    chmod("$root/bin/aria2c", 0700);
    putenv("PATH=$root/bin");
    $queue = new DownloadQueueManager();
    $queue->enqueue('https://example.invalid/test', $catalog, '');
    $worker = proc_open([PHP_BINARY, __FILE__, 'worker', $root], [], $pipes);
    usleep(300000);
    check(proc_get_status($worker)['running'] && $queue->listJobs()[0]['status'] === 'queued'
        && !file_exists("$catalog/target.txt"), 'Worker must wait without claiming the job');

    file_put_contents($table, $record);
    check(json_decode(request('GET', '/file-index/availability'), true)['available'], 'Status after remount');
    $body = request('GET', '/file-index');
    check(str_contains($body, 'sentinel.txt') && str_contains($body, 'catalog-availability.js'), 'Files did not return');
    request('POST', '/file-index/dir/create', 302);
    check(is_dir("$catalog/created"), 'Writes did not return');
    $deadline = microtime(true) + 8;
    while (proc_get_status($worker)['running'] && microtime(true) < $deadline) usleep(100000);
    check($queue->listJobs()[0]['status'] === 'done' && trim(file_get_contents("$catalog/target.txt")) === $catalog, 'Worker did not resume');
    echo "Catalog availability and queue tests: OK\n";
} finally {
    if (isset($worker) && is_resource($worker)) {
        if (proc_get_status($worker)['running']) proc_terminate($worker);
        proc_close($worker);
    }
    $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        if ($entry->isLink() || !$entry->isDir()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($root);
}
