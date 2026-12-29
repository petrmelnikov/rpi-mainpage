<?php

namespace App;

use App\Support\CatalogStorage;

class FileIndexManager
{
    private string $configPath;

    public function __construct()
    {
        $appRoot = App::getInstance()->appRoot;
        $this->configPath = rtrim($appRoot, '/') . '/config/file_index.json';
    }

    public function getCatalogPath(): string
    {
        $config = $this->getConfig();
        return $config['catalogPath'] ?? '/home/pi/Documents';
    }

    public function setCatalogPath(string $path): bool
    {
        $config = $this->getConfig();
        $config['catalogPath'] = $path;
        
        return $this->saveConfig($config);
    }

    public function validatePath(string $path): array
    {
        $errors = [];
        
        if (empty($path)) {
            $errors[] = 'Укажите путь к папке.';
            return $errors;
        }
        
        if (CatalogStorage::requiredMount($path) !== null && !CatalogStorage::available($path)) {
            $errors[] = CatalogStorage::UNAVAILABLE;
        } elseif (!file_exists($path)) {
            $errors[] = 'Папка не найдена. Проверьте путь на сервере.';
        } elseif (!is_dir($path)) {
            $errors[] = 'Укажите путь к папке, а не к файлу.';
        } elseif (!is_readable($path) || !is_executable($path)) {
            $errors[] = 'У сервера нет прав на чтение этой папки.';
        }
        
        return $errors;
    }

    public function getPinnedDirectories(): array
    {
        $config = $this->getConfig();
        return $config['pinnedDirectories'] ?? [];
    }

    public function addPinnedDirectory(string $path, string $name): bool
    {
        $config = $this->getConfig();
        $pinnedDirs = $config['pinnedDirectories'] ?? [];
        
        // Check if already pinned
        foreach ($pinnedDirs as $dir) {
            if ($dir['path'] === $path) {
                return false; // Already pinned
            }
        }
        
        $pinnedDirs[] = [
            'path' => $path,
            'name' => $name
        ];
        
        $config['pinnedDirectories'] = $pinnedDirs;
        return $this->saveConfig($config);
    }

    public function removePinnedDirectory(string $path): bool
    {
        return $this->removePinnedDirectories([$path]);
    }

    private function removePinnedDirectories(array $paths): bool
    {
        $config = $this->getConfig();
        $pinnedDirs = $config['pinnedDirectories'] ?? [];
        $removed = array_fill_keys($paths, true);
        $remaining = array_filter($pinnedDirs, static fn($dir) => !isset($removed[$dir['path']]));
        if (count($remaining) === count($pinnedDirs)) {
            return true;
        }

        $config['pinnedDirectories'] = array_values($remaining);
        return $this->saveConfig($config);
    }

    /**
     * @param list<array{path: string, isDir: bool}> $items
     * @return array{deleted: int, errors: list<array{path: string, error: string}>}
     */
    public function deleteItems(array $items): array
    {
        if (!$items || !array_is_list($items)) {
            throw new \InvalidArgumentException('Выберите хотя бы один объект.');
        }

        // Validate the entire selection before deleting anything. Never rewrite a
        // malformed path into the name of a different file.
        $selection = [];
        foreach ($items as $item) {
            $path = $item['path'] ?? null;
            $isDir = $item['isDir'] ?? null;
            if (!is_string($path) || !is_bool($isDir) || str_contains($path, "\0")
                || str_contains($path, '\\') || array_intersect(explode('/', $path), ['', '.', '..'])
                || isset($selection[$path])) {
                throw new \InvalidArgumentException('В списке есть неверные или повторяющиеся пути.');
            }
            $selection[$path] = $isDir;
        }

        $catalog = $this->getCatalogPath();
        $root = CatalogStorage::available($catalog) ? realpath($catalog) : false;
        if ($root === false || !is_dir($root)) {
            throw new \RuntimeException('Каталог недоступен.');
        }

        $errors = [];
        $deletedDirs = [];
        foreach ($selection as $path => $isDir) {
            $path = (string)$path;
            $error = $this->deleteEntry($root, $path, $isDir);
            if ($error !== null) {
                $errors[] = ['path' => $path, 'error' => $error];
            } elseif ($isDir) {
                $deletedDirs[] = $path;
            }
        }
        if ($deletedDirs) {
            $this->removePinnedDirectories($deletedDirs);
        }

        return ['deleted' => count($selection) - count($errors), 'errors' => $errors];
    }

    private function deleteEntry(string $root, string $path, bool $isDir): ?string
    {
        // Resolve the parent only. unlink() must remove a file symlink itself.
        $segments = explode('/', $path);
        $name = array_pop($segments);
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $parent = realpath($prefix . implode('/', $segments));
        if ($parent === false || !str_starts_with($parent . DIRECTORY_SEPARATOR, $prefix)) {
            return 'Родительская папка недоступна или находится за пределами каталога.';
        }

        $target = $parent . DIRECTORY_SEPARATOR . $name;
        if ($isDir) {
            if (!is_dir($target) || is_link($target)) {
                return 'Папка не найдена или является символической ссылкой.';
            }
            return @rmdir($target) ? null : 'Не удалось удалить папку. Проверьте, что она пуста и у вас есть права на запись в родительскую папку.';
        }
        if (is_dir($target) || (!is_file($target) && !is_link($target))) {
            return 'Файл не найден или его тип изменился.';
        }
        return @unlink($target) ? null : 'Не удалось удалить файл. Проверьте права на запись в папку.';
    }

    public function updatePinnedDirectory(string $oldPath, string $newPath, string $newName): bool
    {
        $oldPath = trim($oldPath);
        $newPath = trim($newPath);
        $newName = trim($newName);

        if ($oldPath === '' || $newPath === '' || $newName === '') {
            return false;
        }

        $config = $this->getConfig();
        $pinnedDirs = $config['pinnedDirectories'] ?? [];

        $changed = false;
        $newPathAlreadyPinnedIndex = null;
        foreach ($pinnedDirs as $idx => $dir) {
            if (($dir['path'] ?? '') === $newPath) {
                $newPathAlreadyPinnedIndex = $idx;
                break;
            }
        }

        foreach ($pinnedDirs as $idx => $dir) {
            if (($dir['path'] ?? '') !== $oldPath) {
                continue;
            }

            // If target already pinned, just drop old pin to avoid duplicates.
            if ($newPathAlreadyPinnedIndex !== null && $newPathAlreadyPinnedIndex !== $idx) {
                unset($pinnedDirs[$idx]);
                $changed = true;
                continue;
            }

            $pinnedDirs[$idx]['path'] = $newPath;
            $pinnedDirs[$idx]['name'] = $newName;
            $changed = true;
        }

        if (!$changed) {
            return false;
        }

        $config['pinnedDirectories'] = array_values($pinnedDirs);
        return $this->saveConfig($config);
    }

    public function isDirectoryPinned(string $path): bool
    {
        $pinnedDirs = $this->getPinnedDirectories();
        foreach ($pinnedDirs as $dir) {
            if ($dir['path'] === $path) {
                return true;
            }
        }
        return false;
    }

    private function getConfig(): array
    {
        if (!file_exists($this->configPath)) {
            return ['catalogPath' => '/home/pi/Documents'];
        }

        $json = file_get_contents($this->configPath);
        $config = json_decode($json, true);
        
        return $config ?: ['catalogPath' => '/home/pi/Documents'];
    }

    private function saveConfig(array $config): bool
    {
        $json = json_encode($config, JSON_PRETTY_PRINT);
        return file_put_contents($this->configPath, $json, LOCK_EX) !== false;
    }
}
