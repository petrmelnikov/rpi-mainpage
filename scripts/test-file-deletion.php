#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\App;
use App\FileIndexManager;

require_once dirname(__DIR__) . '/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function entry(string $path, bool $isDir = false): array
{
    return compact('path', 'isDir');
}

$root = sys_get_temp_dir() . '/rpi-file-deletion-' . bin2hex(random_bytes(6));
$catalog = $root . '/catalog';
mkdir($root . '/config', 0700, true);
App::getInstance()->appRoot = $root;

try {
    $files = new FileIndexManager();
    mkdir($catalog . '/empty', 0700, true);
    mkdir($catalog . '/nested');
    mkdir($root . '/catalog-other');
    $files->setCatalogPath($catalog);
    $files->addPinnedDirectory('empty', 'Empty');
    $files->addPinnedDirectory('nested', 'Nested');
    foreach (['0', 'same.txt', 'nested/same.txt', 'nested/keep', ' текст & фото '] as $name) {
        touch($catalog . '/' . $name);
    }

    foreach ([[], [entry('')], [entry('/')], [entry('.')], [entry('nested/..', true)],
        [entry('/same.txt')], [entry('../same.txt')], [entry("same\0.txt")],
        [entry('nested\\same.txt')], [entry('same.txt'), entry('same.txt')],
        [entry('same.txt'), ['path' => 'nested', 'isDir' => 'false']]] as $invalid) {
        try {
            $files->deleteItems($invalid);
            throw new RuntimeException('Invalid selection was accepted');
        } catch (InvalidArgumentException) {
            check(is_file($catalog . '/same.txt'), 'Invalid selection caused a partial deletion');
        }
    }

    $result = $files->deleteItems([
        entry('nested', true), entry('empty', true), entry('missing'), entry('0'),
        entry('nested/same.txt'), entry('same.txt', true), entry(' текст & фото '),
    ]);
    check($result['deleted'] === 4, 'Unexpected deletion count');
    check(array_column($result['errors'], 'path') === ['nested', 'missing', 'same.txt'], 'Expected per-item failures');
    check(!file_exists($catalog . '/nested/same.txt') && is_file($catalog . '/same.txt'), 'Respect full search paths and item types');
    check(is_file($catalog . '/nested/keep') && !is_dir($catalog . '/empty'), 'Only empty directories may be removed');
    check(array_column($files->getPinnedDirectories(), 'path') === ['nested'], 'Only unpin deleted directories');

    if (DIRECTORY_SEPARATOR === '/') {
        touch($root . '/catalog-other/keep');
        symlink($root . '/catalog-other', $catalog . '/outside');
        symlink($root . '/catalog-other/keep', $catalog . '/link');
        $result = $files->deleteItems([entry('outside/keep'), entry('outside', true), entry('link')]);
        check($result['deleted'] === 1 && !is_link($catalog . '/link'), 'Unlink only the selected file symlink');
        check(is_file($root . '/catalog-other/keep') && is_link($catalog . '/outside'), 'Never follow directory links outside catalog');
    }
    echo "file deletion tests: OK\n";
} finally {
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $file) {
        if ($file->isLink() || !$file->isDir()) unlink($file->getPathname());
        else rmdir($file->getPathname());
    }
    rmdir($root);
}
