<?php

declare(strict_types=1);

namespace App\Support;

/** Check the PHP process's own mount namespace, including in long-lived workers. */
final class CatalogStorage
{
    public const UNAVAILABLE = 'Каталог недоступен. Проверьте подключение диска и путь к папке.';

    public static function requiredMount(string $path): ?string
    {
        $setting = trim((string)getenv('FILE_INDEX_MOUNT'));
        if ($setting === 'none') {
            return null;
        }
        if ($setting !== '' && $setting !== 'auto') {
            return rtrim($setting, '/');
        }

        // /media itself is a permanent Docker bind, even with no SSD attached.
        if (PHP_OS_FAMILY === 'Linux' && preg_match('~^/media(?:/([^/]+))?(?:/|$)~', $path, $match)) {
            return isset($match[1]) ? '/media/' . $match[1] : '/media';
        }
        return null;
    }

    public static function available(string $directory): bool
    {
        clearstatcache(true);
        $mount = self::requiredMount($directory);
        if ($mount !== null) {
            if (!str_starts_with($mount, '/') || $mount === '/media'
                || !str_starts_with($directory . '/', $mount . '/')
                || !self::mounted($mount)) {
                return false;
            }
            $resolved = realpath($directory);
            if ($resolved === false || !str_starts_with($resolved . '/', $mount . '/')) {
                return false;
            }
        }
        return is_dir($directory) && is_readable($directory) && is_executable($directory);
    }

    private static function mounted(string $mount): bool
    {
        // An ordinary directory (even a writable one), an autofs placeholder or
        // a similarly named sibling must never stand in for the mounted volume.
        $table = @file('/proc/self/mountinfo', FILE_IGNORE_NEW_LINES);
        if ($table === false) {
            return false;
        }
        foreach (array_reverse($table) as $line) {
            $fields = explode(' ', $line);
            if (!isset($fields[5]) || stripcslashes($fields[4]) !== $mount) {
                continue;
            }
            $separator = array_search('-', $fields, true);
            if ($separator === false || !isset($fields[$separator + 3])
                || $fields[$separator + 1] === 'autofs'
                || !in_array('rw', explode(',', $fields[5]), true)
                || !in_array('rw', explode(',', $fields[$separator + 3]), true)) {
                return false;
            }
            // A removed block device can leave a stale mount behind.
            $device = $fields[2];
            return str_starts_with($device, '0:') || is_dir('/sys/dev/block/' . $device);
        }
        return false;
    }
}
