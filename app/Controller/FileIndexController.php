<?php

namespace App\Controller;

use App\App;
use App\DownloadQueueManager;
use App\FileIndexManager;
use App\Router;
use App\ShellCommandExecutor;
use App\Media\MediaToolchain;
use App\Support\CatalogStorage;
use App\Support\PathGuard;

class FileIndexController
{
    private const VIDEO_MIME_TYPES = [
        'mp4' => 'video/mp4',
        'm4v' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
        'mkv' => 'video/x-matroska',
        'avi' => 'video/x-msvideo',
    ];

    private const AUDIO_MIME_TYPES = [
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'm4b' => 'audio/mp4',
        'aac' => 'audio/aac',
        'wav' => 'audio/wav',
        'flac' => 'audio/flac',
        'oga' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'weba' => 'audio/webm',
    ];

    private string $appRoot = '';

    private static function mediaTypeForPath(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // OGG is a container for both audio and video. Prefer libmagic's result
        // when available and fall back to audio, which is the common track format.
        if ($extension === 'ogg') {
            $detectedMimeType = @mime_content_type($path);
            if (is_string($detectedMimeType) && str_starts_with($detectedMimeType, 'video/')) {
                return 'video';
            }

            return 'audio';
        }

        if (array_key_exists($extension, self::VIDEO_MIME_TYPES)) {
            return 'video';
        }
        if (array_key_exists($extension, self::AUDIO_MIME_TYPES)) {
            return 'audio';
        }

        return null;
    }

    private static function mediaMimeTypeForPath(string $path, string $mediaType): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'ogg') {
            return $mediaType === 'video' ? 'video/ogg' : 'audio/ogg';
        }

        if ($mediaType === 'audio') {
            return self::AUDIO_MIME_TYPES[$extension] ?? 'audio/mpeg';
        }

        return self::VIDEO_MIME_TYPES[$extension] ?? 'video/mp4';
    }

    private static function fileEntry(\SplFileInfo $file, string $relativePath): array
    {
        $isFile = $file->isFile();

        return [
            'name' => $file->getFilename(),
            'path' => $relativePath,
            'fullPath' => $file->getPathname(),
            'isDir' => $file->isDir(),
            'isWritable' => @is_writable($file->getPathname()),
            'size' => $isFile ? $file->getSize() : 0,
            'modified' => $file->getMTime(),
            'isNavigable' => $file->isDir() && $file->isReadable(),
            'mediaType' => $isFile ? self::mediaTypeForPath($file->getPathname()) : null,
        ];
    }

    private static function filenameContains(string $filename, string $query): bool
    {
        if (function_exists('mb_stripos')) {
            return mb_stripos($filename, $query, 0, 'UTF-8') !== false;
        }

        return stripos($filename, $query) !== false;
    }

    private static function sortFileEntries(array &$files, string $sortBy, string $sortOrder): void
    {
        $direction = $sortOrder === 'desc' ? -1 : 1;

        usort($files, static function (array $a, array $b) use ($sortBy, $direction): int {
            // Keep directories together at the top, like a conventional file manager.
            if ($a['isDir'] !== $b['isDir']) {
                return $a['isDir'] ? -1 : 1;
            }

            if ($sortBy === 'date') {
                $comparison = $a['modified'] <=> $b['modified'];
            } else {
                $comparison = strcasecmp($a['name'], $b['name']);
            }

            if ($comparison === 0) {
                $comparison = strcasecmp($a['path'], $b['path']);
            }

            return $comparison * $direction;
        });
    }

    private static function catalogQuery(string $path, array $input): string
    {
        $params = ['path' => trim($path, '/')];
        foreach (['q', 'sort', 'order'] as $name) {
            if (isset($input[$name]) && is_string($input[$name])) {
                $params[$name] = $input[$name];
            }
        }
        $query = http_build_query(array_filter($params, static fn(string $value): bool => $value !== ''));
        return $query === '' ? '' : '?' . $query;
    }

    private static function buildRedirectUrl(string $returnPath): string
    {
        return '/file-index' . self::catalogQuery($returnPath, $_POST);
    }

    private static function redirectWithError(string $redirectUrl, string $error): void
    {
        $glue = (str_contains($redirectUrl, '?')) ? '&' : '?';
        header('Location: ' . $redirectUrl . $glue . 'error=' . urlencode($error));
        exit;
    }

    private static function validateSinglePathSegment(string $name, string $label): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException($label . ' не может быть пустым.');
        }
        if (str_contains($name, '/') || str_contains($name, '\\')) {
            throw new \InvalidArgumentException($label . ' не должно содержать косых черт.');
        }
        if (str_contains($name, "\0")) {
            throw new \InvalidArgumentException($label . ' содержит недопустимые символы.');
        }
        if ($name === '.' || $name === '..') {
            throw new \InvalidArgumentException($label . ' не может состоять из одной или двух точек.');
        }
        return $name;
    }

    private static function iniSizeToBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $last = strtolower(substr($value, -1));
        $num = $value;
        $mult = 1;
        if (in_array($last, ['k', 'm', 'g'], true)) {
            $num = substr($value, 0, -1);
            $mult = match ($last) {
                'k' => 1024,
                'm' => 1024 * 1024,
                'g' => 1024 * 1024 * 1024,
            };
        }
        if (!is_numeric($num)) {
            return 0;
        }
        return (int)round(((float)$num) * $mult);
    }

    private static function jsonResponse(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    private static function prepareBinaryStreamResponse(): void
    {
        // Prevent any buffered/debug output from corrupting binary payloads.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
    }

    private static function commandExists(string $command): bool
    {
        if (ShellCommandExecutor::isSshEnabled()) {
            try {
                $result = ShellCommandExecutor::execute('command -v ' . escapeshellarg($command) . ' 2>/dev/null || true');
            } catch (\RuntimeException) {
                return false;
            }

            return trim($result) !== '';
        }

        $result = @shell_exec('command -v ' . escapeshellarg($command) . ' 2>/dev/null');
        return is_string($result) && trim($result) !== '';
    }

    private static function isDirectoryWritableForOperation(string $dir): bool
    {
        if (!CatalogStorage::available($dir)) {
            return false;
        }

        // Real capability check for the CURRENT PHP process.
        // Use direct create in target directory (tempnam may fallback to /tmp).
        $probe = rtrim($dir, '/') . '/.wprobe_' . bin2hex(random_bytes(8));
        $fh = @fopen($probe, 'wb');
        if ($fh === false) {
            return false;
        }

        @fclose($fh);

        @unlink($probe);
        return true;
    }

    public static function downloadByUrlToDirectory(string $url, string $targetDir): array
    {
        $mount = CatalogStorage::requiredMount($targetDir);
        // Pin the working directory for the lifetime of the downloader. Never
        // ask wget/aria2 to recreate an absolute path after an unmount.
        $enter = 'cd ' . escapeshellarg($targetDir) . ' && ';
        $escapedUrl = escapeshellarg($url);
        $isShellOverSsh = ShellCommandExecutor::isSshEnabled();

        $commands = [
            [
                'tool' => 'aria2c',
                'cmd' => 'aria2c --allow-overwrite=false --auto-file-renaming=false --dir=. -- ' . $escapedUrl . ' 2>&1',
            ],
            [
                'tool' => 'wget',
                'cmd' => 'wget -P . -- ' . $escapedUrl . ' 2>&1',
            ],
        ];

        $modes = ['local'];
        if ($isShellOverSsh) {
            $modes[] = 'ssh';
        }

        $errors = [];
        $notFoundCount = 0;
        $attemptsCount = 0;

        foreach ($modes as $mode) {
            foreach ($commands as $item) {
                if (!CatalogStorage::available($targetDir)) {
                    return ['ok' => false, 'error' => CatalogStorage::UNAVAILABLE];
                }
                $command = $enter . $item['cmd'];
                $output = [];
                $exitCode = 1;
                $attemptsCount++;

                if ($mode === 'ssh') {
                    $marker = '__CMD_EXIT_CODE__';
                    if ($mount !== null) {
                        // The SSH host has its own mount namespace.
                        $command = 'findmnt -rn -M ' . escapeshellarg($mount)
                            . ' -O rw -t noautofs >/dev/null && ' . $command;
                    }
                    $wrapped = $command . '; printf "\\n' . $marker . '%s\\n" "$?"';
                    try {
                        $raw = ShellCommandExecutor::execute($wrapped);
                    } catch (\RuntimeException $e) {
                        $raw = $e->getMessage();
                    }

                    $output = explode("\n", (string)$raw);
                    for ($i = count($output) - 1; $i >= 0; $i--) {
                        $line = trim((string)$output[$i]);
                        if (str_starts_with($line, $marker)) {
                            $exitCode = (int)substr($line, strlen($marker));
                            unset($output[$i]);
                            break;
                        }
                    }
                    $output = array_values($output);
                } else {
                    @exec($command, $output, $exitCode);
                }

                if ($exitCode === 0) {
                    return ['ok' => true, 'tool' => $item['tool'], 'mode' => $mode];
                }

                $tail = trim((string)implode("\n", array_slice($output, -5)));
                if ($exitCode === 127 || stripos($tail, 'not found') !== false) {
                    $notFoundCount++;
                }

                $errors[] = ($mode === 'ssh' ? 'remote ' : 'local ') . $item['tool']
                    . ($tail !== '' ? (': ' . $tail) : ': failed with exit code ' . $exitCode);
            }
        }

        if ($attemptsCount > 0 && $notFoundCount === $attemptsCount) {
            return ['ok' => false, 'error' => 'Neither aria2c nor wget is available in container/remote context'];
        }

        return ['ok' => false, 'error' => implode(' | ', $errors)];
    }

    private static function getUploadBaseDir(): string
    {
        $candidates = [];

        $customBase = trim((string)getenv('UPLOAD_BASE_DIR'));
        if ($customBase !== '') {
            $candidates[] = rtrim($customBase, '/') . '/rpi-mainpage-upload';
        }

        $tmp = rtrim((string)sys_get_temp_dir(), '/');
        if ($tmp !== '') {
            $candidates[] = $tmp . '/rpi-mainpage-upload';
        }

        // Keep /dev/shm only as fallback (it is often small in Docker, e.g. 64MB).
        $candidates[] = '/dev/shm/rpi-mainpage-upload';

        foreach ($candidates as $dir) {
            if (@is_dir($dir) || @mkdir($dir, 0775, true)) {
                if (@is_writable($dir)) {
                    return $dir;
                }
            }
        }

        // Fallback to current working directory (should be writable in dev).
        $cwd = getcwd();
        $fallback = rtrim((string)$cwd, '/') . '/tmp/rpi-mainpage-upload';
        @mkdir($fallback, 0775, true);
        return $fallback;
    }

    private static function validateUploadId(string $uploadId): string
    {
        $uploadId = trim($uploadId);
        if (!preg_match('/^[a-f0-9]{40}$/', $uploadId)) {
            throw new \InvalidArgumentException('Invalid uploadId');
        }
        return $uploadId;
    }

    private static function getUploadDir(string $uploadId): string
    {
        $base = self::getUploadBaseDir();
        return rtrim($base, '/') . '/' . $uploadId;
    }

    private static function writeUploadMeta(string $uploadDir, array $meta): void
    {
        @mkdir($uploadDir, 0775, true);
        file_put_contents($uploadDir . '/meta.json', json_encode($meta, JSON_PRETTY_PRINT), LOCK_EX);
    }

    private static function readUploadMeta(string $uploadDir): array
    {
        $path = $uploadDir . '/meta.json';
        if (!is_file($path)) {
            throw new \RuntimeException('Upload not initialized');
        }
        $json = file_get_contents($path);
        $meta = json_decode((string)$json, true);
        if (!is_array($meta)) {
            throw new \RuntimeException('Upload metadata is corrupted');
        }
        return $meta;
    }

    private static function getVideoProgressStoragePath(): string
    {
        $baseDir = self::getUploadBaseDir();
        if (!is_dir($baseDir)) {
            @mkdir($baseDir, 0775, true);
        }
        return rtrim($baseDir, '/') . '/video_progress.json';
    }

    private static function loadVideoProgressMap(): array
    {
        $storagePath = self::getVideoProgressStoragePath();
        if (!is_file($storagePath)) {
            return [];
        }

        $json = @file_get_contents($storagePath);
        if ($json === false || trim($json) === '') {
            return [];
        }

        $map = json_decode($json, true);
        if (!is_array($map)) {
            return [];
        }

        return $map;
    }

    private static function saveVideoProgressMap(array $map): void
    {
        $storagePath = self::getVideoProgressStoragePath();
        $encoded = json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new \RuntimeException('Failed to encode video progress map');
        }

        $ok = @file_put_contents($storagePath, $encoded, LOCK_EX);
        if ($ok === false) {
            throw new \RuntimeException('Failed to write video progress map');
        }
    }

    private static function listReceivedChunks(string $uploadDir, int $totalChunks): array
    {
        $received = [];
        if (!is_dir($uploadDir)) {
            return $received;
        }
        for ($i = 0; $i < $totalChunks; $i++) {
            $chunkPath = $uploadDir . '/chunk_' . str_pad((string)$i, 6, '0', STR_PAD_LEFT) . '.part';
            if (is_file($chunkPath)) {
                $received[] = $i;
            }
        }
        return $received;
    }

    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function parseNfoField(string $content, string $fieldName): string
    {
        $pattern = '/<' . preg_quote($fieldName, '/') . '>\s*(.*?)\s*<\/' . preg_quote($fieldName, '/') . '>/si';
        if (!preg_match($pattern, $content, $m)) {
            return '';
        }
        $raw = (string)$m[1];
        return html_entity_decode($raw, ENT_QUOTES, 'UTF-8');
    }

    public function registerRoutes(Router $router, string $appRoot): void
    {
        $this->appRoot = $appRoot;

        $router->addRoute('GET', '/file-index', [$this, 'index'], $appRoot . '/templates/file_index.html.php');
        $router->addRoute('GET', '/file-index/availability', [$this, 'availability']);
        $router->addRoute('POST', '/file-index/delete', [$this, 'delete']);
        $router->addRoute('POST', '/file-index/delete-selected', [$this, 'deleteSelected']);
        $router->addRoute('POST', '/file-index/dir/create', [$this, 'createDirectory']);
        $router->addRoute('POST', '/file-index/dir/delete', [$this, 'deleteDirectory']);
        $router->addRoute('POST', '/file-index/dir/rename', [$this, 'renameDirectory']);
        $router->addRoute('POST', '/file-index/upload', [$this, 'uploadFile']);
        $router->addRoute('POST', '/file-index/download-url', [$this, 'downloadByUrl']);
        $router->addRoute('GET', '/file-index/download-jobs', [$this, 'downloadJobs'], $appRoot . '/templates/download_jobs.html.php');
        $router->addRoute('GET', '/file-index/download-jobs/status', [$this, 'downloadJobsStatus']);
        $router->addRoute('POST', '/file-index/upload/init', [$this, 'uploadInit']);
        $router->addRoute('POST', '/file-index/upload/status', [$this, 'uploadStatus']);
        $router->addRoute('POST', '/file-index/upload/chunk', [$this, 'uploadChunk']);
        $router->addRoute('POST', '/file-index/upload/finish', [$this, 'uploadFinish']);
        $router->addRoute('POST', '/file-index/pin', [$this, 'pin']);
        $router->addRoute('POST', '/file-index/unpin', [$this, 'unpin']);
        $router->addRoute('GET', '/file-index/download', [$this, 'downloadDirectory']);
        $router->addRoute('GET', '/file-index/stream', [$this, 'streamVideo']);
        $router->addRoute('GET', '/file-index/video-info', [$this, 'videoInfo']);
        $router->addRoute('GET', '/file-index/video-progress', [$this, 'getVideoProgress']);
        $router->addRoute('GET', '/file-index/video-progress/list', [$this, 'getVideoProgressList']);
        $router->addRoute('POST', '/file-index/video-progress', [$this, 'saveVideoProgress']);
        $router->addRoute('GET', '/file-index/download/file', [$this, 'downloadFile']);
        $router->addRoute('GET', '/file-index/nfo', [$this, 'getNfo']);
        $router->addRoute('POST', '/file-index/nfo', [$this, 'saveNfo']);
    }

    public function availability(): void
    {
        header('Cache-Control: no-store');
        self::jsonResponse([
            'ok' => true,
            'available' => CatalogStorage::available((new FileIndexManager())->getCatalogPath()),
        ]);
    }

    public function index(): array
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $searchQuery = trim((string)($_GET['q'] ?? ''));
        $sortBy = (string)($_GET['sort'] ?? 'name');
        if (!in_array($sortBy, ['name', 'date'], true)) {
            $sortBy = 'name';
        }
        $sortOrder = strtolower((string)($_GET['order'] ?? 'asc'));
        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = 'asc';
        }
        $isSearchActive = $searchQuery !== '';

        $currentPath = (string)($_GET['path'] ?? '');
        $currentPath = trim($currentPath, '/');

        $currentFullPath = $catalogPath;
        if ($currentPath !== '') {
            $currentPath = str_replace(['../', '.\\', '..\\'], '', $currentPath);
            $currentFullPath = rtrim($catalogPath, '/') . '/' . $currentPath;
        }

        $files = [];
        $errors = [];
        if (!empty($_GET['error'])) {
            $errors[] = (string)$_GET['error'];
        }
        $breadcrumbs = [];

        $breadcrumbs[] = ['name' => basename($catalogPath) ?: 'Корень', 'path' => ''];
        if ($currentPath !== '') {
            $pathParts = explode('/', $currentPath);
            $buildPath = '';
            foreach ($pathParts as $part) {
                $buildPath = $buildPath ? $buildPath . '/' . $part : $part;
                $breadcrumbs[] = ['name' => $part, 'path' => $buildPath];
            }
        }

        $readError = null;
        if (is_dir($currentFullPath)) {
            try {
                if (!is_readable($currentFullPath)) {
                    $readError = 'Нет прав на чтение папки.';
                } elseif ($isSearchActive) {
                    $iterator = new \RecursiveIteratorIterator(
                        new \RecursiveDirectoryIterator(
                            $currentFullPath,
                            \FilesystemIterator::SKIP_DOTS
                        ),
                        \RecursiveIteratorIterator::LEAVES_ONLY,
                        \RecursiveIteratorIterator::CATCH_GET_CHILD
                    );

                    foreach ($iterator as $file) {
                        try {
                            if (!$file->isFile() || !self::filenameContains($file->getFilename(), $searchQuery)) {
                                continue;
                            }

                            $pathFromSearchRoot = substr($file->getPathname(), strlen(rtrim($currentFullPath, '/')) + 1);
                            if ($pathFromSearchRoot === false || $pathFromSearchRoot === '') {
                                continue;
                            }

                            $relativePath = $currentPath !== ''
                                ? $currentPath . '/' . $pathFromSearchRoot
                                : $pathFromSearchRoot;
                            $files[] = self::fileEntry($file, $relativePath);
                        } catch (\Exception) {
                            continue;
                        }
                    }
                } else {
                    $iterator = new \DirectoryIterator($currentFullPath);

                    foreach ($iterator as $file) {
                        if ($file->isDot()) continue;

                        try {
                            $relativePath = $currentPath !== '' ? $currentPath . '/' . $file->getFilename() : $file->getFilename();
                            $files[] = self::fileEntry($file, $relativePath);
                        } catch (\Exception $e) {
                            continue;
                        }
                    }
                }

                self::sortFileEntries($files, $sortBy, $sortOrder);
            } catch (\Exception $e) {
                $readError = 'Не удалось прочитать папку. Проверьте права доступа.';
            }
        } else {
            $readError = 'Папка не найдена или недоступна.';
        }

        $pinnedDirectories = $fileIndexManager->getPinnedDirectories();

        return [
            'catalogPath' => $catalogPath,
            'currentPath' => $currentPath,
            'currentFullPath' => $currentFullPath,
            'breadcrumbs' => $breadcrumbs,
            'readError' => $readError,
            'files' => $files,
            'errors' => $errors,
            'searchQuery' => $searchQuery,
            'isSearchActive' => $isSearchActive,
            'sortBy' => $sortBy,
            'sortOrder' => $sortOrder,
            'totalFiles' => count(array_filter($files, fn($f) => !$f['isDir'])),
            'totalDirs' => count(array_filter($files, fn($f) => $f['isDir'])),
            'pinnedDirectories' => $pinnedDirectories,
            'pinnedPaths' => array_column($pinnedDirectories, null, 'path')
        ];
    }

    public function delete(): void
    {
        $this->deleteSingle(false);
    }

    public function deleteDirectory(): void
    {
        $this->deleteSingle(true);
    }

    private function deleteSingle(bool $isDir): void
    {
        $redirectUrl = self::buildRedirectUrl((string)($_POST['returnPath'] ?? ''));
        try {
            $result = (new FileIndexManager())->deleteItems([
                ['path' => $_POST['path'] ?? '', 'isDir' => $isDir],
            ]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            self::redirectWithError($redirectUrl, $e->getMessage());
        }

        if ($result['errors']) {
            self::redirectWithError($redirectUrl, $result['errors'][0]['error']);
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    public function deleteSelected(): void
    {
        $contentType = explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0];
        if (strtolower(trim($contentType)) !== 'application/json') {
            self::jsonResponse(['ok' => false, 'error' => 'Expected a JSON selection.'], 415);
        }

        $body = json_decode((string)file_get_contents('php://input'), true);
        try {
            $items = $body['items'] ?? null;
            if (!is_array($items)) {
                throw new \InvalidArgumentException('Invalid selection.');
            }
            $result = (new FileIndexManager())->deleteItems($items);
            self::jsonResponse(['ok' => true] + $result);
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function createDirectory(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $returnPath = (string)($_POST['returnPath'] ?? '');
        $redirectUrl = self::buildRedirectUrl($returnPath);

        $parentPath = (string)($_POST['parentPath'] ?? '');
        $dirName = (string)($_POST['dirName'] ?? '');

        try {
            $dirName = self::validateSinglePathSegment($dirName, 'Название папки');
            $parentSegments = PathGuard::toSegmentsAllowEmpty($parentPath);
        } catch (\InvalidArgumentException $e) {
            self::redirectWithError($redirectUrl, $e->getMessage());
        }

        $targetSegments = array_merge($parentSegments, [$dirName]);
        $targetFullPath = PathGuard::joinCatalog($catalogPath, $targetSegments);
        $parentFullPath = PathGuard::joinCatalog($catalogPath, $parentSegments);

        if (!is_dir($parentFullPath)) {
            self::redirectWithError($redirectUrl, 'Родительская папка не найдена.');
        }
        if (!self::isDirectoryWritableForOperation($parentFullPath)) {
            self::redirectWithError($redirectUrl, 'Нет прав на запись в родительскую папку.');
        }
        if (file_exists($targetFullPath)) {
            self::redirectWithError($redirectUrl, 'Папка с таким названием уже существует.');
        }

        if (!@mkdir($targetFullPath, 0775, false)) {
            $lastError = error_get_last();
            $reason = $lastError['message'] ?? 'unknown error';
            self::redirectWithError($redirectUrl, 'Не удалось создать папку. ' . $reason);
        }

        header('Location: ' . $redirectUrl);
        exit;
    }

    public function renameDirectory(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $path = (string)($_POST['path'] ?? '');
        $newName = (string)($_POST['newName'] ?? '');
        $returnPath = (string)($_POST['returnPath'] ?? '');
        $redirectUrl = self::buildRedirectUrl($returnPath);

        $path = trim($path);
        if ($path === '') {
            self::redirectWithError($redirectUrl, 'Не указан путь к папке.');
        }

        try {
            $segments = PathGuard::toSegments($path);
            $newName = self::validateSinglePathSegment($newName, 'Новое название папки');
        } catch (\InvalidArgumentException $e) {
            self::redirectWithError($redirectUrl, $e->getMessage());
        }

        if (count($segments) === 0) {
            self::redirectWithError($redirectUrl, 'Нельзя переименовать корень каталога.');
        }

        $oldRelativePath = PathGuard::segmentsToRelativePath($segments);

        $parentSegments = $segments;
        array_pop($parentSegments);
        $newSegments = array_merge($parentSegments, [$newName]);

        $oldFullPath = PathGuard::joinCatalog($catalogPath, $segments);
        $newFullPath = PathGuard::joinCatalog($catalogPath, $newSegments);

        if (!file_exists($oldFullPath)) {
            self::redirectWithError($redirectUrl, 'Папка не найдена.');
        }
        if (!is_dir($oldFullPath)) {
            self::redirectWithError($redirectUrl, 'Путь не ведёт к папке.');
        }
        if (file_exists($newFullPath)) {
            self::redirectWithError($redirectUrl, 'Это название уже занято.');
        }

        if (!@rename($oldFullPath, $newFullPath)) {
            $lastError = error_get_last();
            $reason = $lastError['message'] ?? 'unknown error';
            self::redirectWithError($redirectUrl, 'Не удалось переименовать папку. ' . $reason);
        }

        $newRelativePath = PathGuard::segmentsToRelativePath($newSegments);
        $fileIndexManager->updatePinnedDirectory($oldRelativePath, $newRelativePath, $newName);

        header('Location: ' . $redirectUrl);
        exit;
    }

    public function uploadFile(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $targetPath = (string)($_POST['targetPath'] ?? '');
        $returnPath = (string)($_POST['returnPath'] ?? '');
        $redirectUrl = self::buildRedirectUrl($returnPath);

        try {
            $dirSegments = PathGuard::toSegmentsAllowEmpty($targetPath);
        } catch (\InvalidArgumentException $e) {
            self::redirectWithError($redirectUrl, $e->getMessage());
        }

        $targetDir = PathGuard::joinCatalog($catalogPath, $dirSegments);
        if (!is_dir($targetDir)) {
            self::redirectWithError($redirectUrl, 'Папка назначения не найдена.');
        }
        if (!self::isDirectoryWritableForOperation($targetDir)) {
            self::redirectWithError($redirectUrl, 'Нет прав на запись в папку назначения.');
        }

        $fileUploadsEnabled = filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($fileUploadsEnabled === false) {
            self::redirectWithError($redirectUrl, 'Загрузка файлов отключена на сервере (file_uploads=Off).');
        }

        if (!isset($_FILES['file'])) {
            $contentType = (string)($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
            $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            $postMaxBytes = self::iniSizeToBytes((string)ini_get('post_max_size'));

            if ($postMaxBytes > 0 && $contentLength > $postMaxBytes) {
                self::redirectWithError(
                    $redirectUrl,
                    'Превышен лимит загрузки на сервере (post_max_size=' . ini_get('post_max_size') . ')'
                );
            }

            if ($contentType !== '' && !str_starts_with(strtolower($contentType), 'multipart/form-data')) {
                self::redirectWithError($redirectUrl, 'Для загрузки файла требуется multipart/form-data.');
            }

            self::redirectWithError($redirectUrl, 'Выберите файл для загрузки.');
        }

        $upload = $_FILES['file'];
        $err = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            $msg = match ($err) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Слишком большой файл.',
                UPLOAD_ERR_PARTIAL => 'Файл загружен не полностью.',
                UPLOAD_ERR_NO_FILE => 'Выберите файл для загрузки.',
                UPLOAD_ERR_NO_TMP_DIR => 'На сервере нет временной папки.',
                UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл.',
                UPLOAD_ERR_EXTENSION => 'Загрузка заблокирована расширением сервера.',
                default => 'File upload failed',
            };
            self::redirectWithError($redirectUrl, $msg);
        }

        $tmpName = (string)($upload['tmp_name'] ?? '');
        $origName = (string)($upload['name'] ?? '');
        $safeName = basename($origName);

        try {
            $safeName = self::validateSinglePathSegment($safeName, 'Имя файла');
        } catch (\InvalidArgumentException $e) {
            self::redirectWithError($redirectUrl, $e->getMessage());
        }

        $destFullPath = PathGuard::joinCatalog($catalogPath, array_merge($dirSegments, [$safeName]));
        if (file_exists($destFullPath)) {
            self::redirectWithError($redirectUrl, 'Файл с этим именем уже существует.');
        }

        if (!is_uploaded_file($tmpName)) {
            self::redirectWithError($redirectUrl, 'Не удалось проверить загруженный файл.');
        }

        if (!@move_uploaded_file($tmpName, $destFullPath)) {
            $lastError = error_get_last();
            $reason = $lastError['message'] ?? 'unknown error';
            self::redirectWithError($redirectUrl, 'Не удалось сохранить файл. ' . $reason);
        }

        header('Location: ' . $redirectUrl);
        exit;
    }

    public function downloadByUrl(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $returnPath = (string)($_POST['returnPath'] ?? '');
        $targetPath = (string)($_POST['targetPath'] ?? '');
        $url = trim((string)($_POST['url'] ?? ''));

        $redirectUrl = self::buildRedirectUrl($returnPath);

        if ($url === '') {
            self::redirectWithError($redirectUrl, 'Укажите ссылку для скачивания.');
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            self::redirectWithError($redirectUrl, 'Проверьте ссылку для скачивания.');
        }

        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            self::redirectWithError($redirectUrl, 'Поддерживаются только ссылки HTTP и HTTPS.');
        }

        try {
            $targetSegments = PathGuard::toSegmentsAllowEmpty($targetPath);
        } catch (\InvalidArgumentException $e) {
            self::redirectWithError($redirectUrl, $e->getMessage());
        }

        $targetDir = PathGuard::joinCatalog($catalogPath, $targetSegments);
        if (!is_dir($targetDir)) {
            self::redirectWithError($redirectUrl, 'Папка назначения не найдена.');
        }
        if (!self::isDirectoryWritableForOperation($targetDir)) {
            self::redirectWithError($redirectUrl, 'Нет прав на запись в папку назначения.');
        }

        $queue = new DownloadQueueManager();
        $queue->enqueue($url, $targetDir, PathGuard::segmentsToRelativePath($targetSegments));

        $this->triggerDownloadQueueProcessor();

        header('Location: /file-index/download-jobs' . self::catalogQuery($returnPath, $_POST));
        exit;
    }

    public function downloadJobs(): array
    {
        $this->triggerDownloadQueueProcessor();

        $queue = new DownloadQueueManager();
        $jobs = $queue->listJobs(300);

        return [
            'jobs' => $jobs,
            'backUrl' => '/file-index' . self::catalogQuery((string)($_GET['path'] ?? ''), $_GET),
        ];
    }

    public function downloadJobsStatus(): void
    {
        $this->triggerDownloadQueueProcessor();

        $queue = new DownloadQueueManager();
        $jobs = $queue->listJobs(300);

        self::jsonResponse([
            'ok' => true,
            'jobs' => $jobs,
        ]);
    }

    private function triggerDownloadQueueProcessor(): void
    {
        $appRoot = $this->appRoot !== '' ? $this->appRoot : (App::getInstance()->appRoot ?: getcwd());
        $scriptPath = rtrim($appRoot, '/') . '/scripts/process-download-queue.php';
        if (!is_file($scriptPath)) {
            return;
        }

        // Under PHP-FPM, PHP_BINARY may point to php-fpm, not PHP CLI.
        $phpBin = '/usr/local/bin/php';
        $logFile = rtrim((string)sys_get_temp_dir(), '/') . '/rpi-mainpage-download-queue.log';
        $run = '[ -x ' . escapeshellarg($phpBin) . ' ] || phpBin=$(command -v php 2>/dev/null) || phpBin=php; '
            . 'nohup "${phpBin:-' . $phpBin . '}" ' . escapeshellarg($scriptPath)
            . ' >> ' . escapeshellarg($logFile)
            . ' 2>&1 < /dev/null &';

        $cmd = 'sh -lc ' . escapeshellarg($run);

        @shell_exec($cmd);
    }

    /**
     * Chunked upload init: returns uploadId + received chunks for resume.
     * Expects: targetPath, fileName, fileSize, lastModified (optional), chunkSize (optional).
     */
    public function uploadInit(): void
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $targetPath = (string)($_POST['targetPath'] ?? '');
        $fileName = (string)($_POST['fileName'] ?? '');
        $fileSize = (string)($_POST['fileSize'] ?? '0');
        $lastModified = (string)($_POST['lastModified'] ?? '0');
        $chunkSize = (string)($_POST['chunkSize'] ?? '');

        try {
            $dirSegments = PathGuard::toSegmentsAllowEmpty($targetPath);
            $safeName = self::validateSinglePathSegment(basename($fileName), 'Имя файла');
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $sizeInt = (int)$fileSize;
        if ($sizeInt <= 0) {
            self::jsonResponse(['ok' => false, 'error' => 'Недопустимый размер файла.'], 400);
        }

        $chunkSizeInt = (int)$chunkSize;
        if ($chunkSizeInt <= 0) {
            $chunkSizeInt = 4 * 1024 * 1024; // 4MB default
        }

        // Keep chunks within PHP request limits to avoid UPLOAD_ERR_INI_SIZE.
        $uploadMaxBytes = self::iniSizeToBytes((string)ini_get('upload_max_filesize'));
        $postMaxBytes = self::iniSizeToBytes((string)ini_get('post_max_size'));
        $phpLimit = 0;
        if ($uploadMaxBytes > 0 && $postMaxBytes > 0) {
            $phpLimit = min($uploadMaxBytes, $postMaxBytes);
        } elseif ($uploadMaxBytes > 0) {
            $phpLimit = $uploadMaxBytes;
        } elseif ($postMaxBytes > 0) {
            $phpLimit = $postMaxBytes;
        }

        if ($phpLimit > 0) {
            // Reserve headroom for multipart/form-data overhead.
            $safePhpChunkLimit = max(256 * 1024, $phpLimit - 256 * 1024);
            $chunkSizeInt = min($chunkSizeInt, $safePhpChunkLimit);
        }

        $chunkSizeInt = max(256 * 1024, min($chunkSizeInt, 50 * 1024 * 1024));
        $totalChunks = (int)ceil($sizeInt / $chunkSizeInt);

        $targetDir = PathGuard::joinCatalog($catalogPath, $dirSegments);
        if (!is_dir($targetDir)) {
            self::jsonResponse(['ok' => false, 'error' => 'Папка назначения не найдена.'], 404);
        }
        if (!self::isDirectoryWritableForOperation($targetDir)) {
            self::jsonResponse(['ok' => false, 'error' => 'Нет прав на запись в папку назначения.'], 403);
        }

        $uploadId = sha1(
            PathGuard::segmentsToRelativePath($dirSegments) . "\n" .
            $safeName . "\n" .
            (string)$sizeInt . "\n" .
            (string)((int)$lastModified) . "\n" .
            (string)$chunkSizeInt
        );

        $uploadDir = self::getUploadDir($uploadId);
        @mkdir($uploadDir, 0775, true);

        $metaPath = $uploadDir . '/meta.json';
        if (!is_file($metaPath)) {
            $meta = [
                'uploadId' => $uploadId,
                'targetPath' => PathGuard::segmentsToRelativePath($dirSegments),
                'fileName' => $safeName,
                'fileSize' => $sizeInt,
                'lastModified' => (int)$lastModified,
                'chunkSize' => $chunkSizeInt,
                'totalChunks' => $totalChunks,
                'createdAt' => time(),
            ];
            self::writeUploadMeta($uploadDir, $meta);
        } else {
            // Validate that existing meta matches; otherwise refuse to resume.
            try {
                $meta = self::readUploadMeta($uploadDir);
            } catch (\RuntimeException $e) {
                self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
            }
            $expected = [
                'targetPath' => PathGuard::segmentsToRelativePath($dirSegments),
                'fileName' => $safeName,
                'fileSize' => $sizeInt,
                'chunkSize' => $chunkSizeInt,
                'totalChunks' => $totalChunks,
            ];
            foreach ($expected as $k => $v) {
                if (!isset($meta[$k]) || $meta[$k] !== $v) {
                    self::jsonResponse(['ok' => false, 'error' => 'Existing uploadId metadata does not match file'], 409);
                }
            }
        }

        $received = self::listReceivedChunks($uploadDir, $totalChunks);
        self::jsonResponse([
            'ok' => true,
            'uploadId' => $uploadId,
            'chunkSize' => $chunkSizeInt,
            'totalChunks' => $totalChunks,
            'received' => $received,
        ]);
    }

    public function uploadStatus(): void
    {
        $uploadId = (string)($_POST['uploadId'] ?? '');
        try {
            $uploadId = self::validateUploadId($uploadId);
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $uploadDir = self::getUploadDir($uploadId);
        try {
            $meta = self::readUploadMeta($uploadDir);
        } catch (\RuntimeException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 404);
        }

        $totalChunks = (int)($meta['totalChunks'] ?? 0);
        if ($totalChunks <= 0) {
            self::jsonResponse(['ok' => false, 'error' => 'Upload metadata invalid'], 500);
        }

        $received = self::listReceivedChunks($uploadDir, $totalChunks);
        $bytesReceived = 0;
        foreach ($received as $i) {
            $chunkPath = $uploadDir . '/chunk_' . str_pad((string)$i, 6, '0', STR_PAD_LEFT) . '.part';
            $bytesReceived += (int)@filesize($chunkPath);
        }

        self::jsonResponse([
            'ok' => true,
            'uploadId' => $uploadId,
            'meta' => $meta,
            'received' => $received,
            'bytesReceived' => $bytesReceived,
        ]);
    }

    /**
     * Receives one chunk via multipart: field name "chunk".
     * Expects: uploadId, chunkIndex.
     */
    public function uploadChunk(): void
    {
        $uploadId = (string)($_POST['uploadId'] ?? '');
        $chunkIndex = (string)($_POST['chunkIndex'] ?? '');

        try {
            $uploadId = self::validateUploadId($uploadId);
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        if (!is_numeric($chunkIndex)) {
            self::jsonResponse(['ok' => false, 'error' => 'Invalid chunkIndex'], 400);
        }
        $chunkIndexInt = (int)$chunkIndex;

        $uploadDir = self::getUploadDir($uploadId);
        try {
            $meta = self::readUploadMeta($uploadDir);
        } catch (\RuntimeException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 404);
        }

        $totalChunks = (int)($meta['totalChunks'] ?? 0);
        $chunkSize = (int)($meta['chunkSize'] ?? 0);
        $fileSize = (int)($meta['fileSize'] ?? 0);

        if ($totalChunks <= 0 || $chunkSize <= 0 || $fileSize <= 0) {
            self::jsonResponse(['ok' => false, 'error' => 'Upload metadata invalid'], 500);
        }
        if ($chunkIndexInt < 0 || $chunkIndexInt >= $totalChunks) {
            self::jsonResponse(['ok' => false, 'error' => 'chunkIndex out of range'], 400);
        }

        if (!isset($_FILES['chunk'])) {
            self::jsonResponse(['ok' => false, 'error' => 'Missing chunk file'], 400);
        }
        $upload = $_FILES['chunk'];
        $err = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            $msg = match ($err) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded chunk is too large (upload_max_filesize=' . ini_get('upload_max_filesize') . ', post_max_size=' . ini_get('post_max_size') . ')',
                UPLOAD_ERR_PARTIAL => 'Chunk upload was incomplete',
                UPLOAD_ERR_NO_FILE => 'Missing chunk file',
                UPLOAD_ERR_NO_TMP_DIR => 'На сервере нет временной папки.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write uploaded chunk',
                UPLOAD_ERR_EXTENSION => 'Chunk upload blocked by server extension',
                default => 'Chunk upload failed',
            };
            self::jsonResponse(['ok' => false, 'error' => $msg], 400);
        }

        $tmpName = (string)($upload['tmp_name'] ?? '');
        if (!is_uploaded_file($tmpName)) {
            self::jsonResponse(['ok' => false, 'error' => 'Invalid uploaded chunk'], 400);
        }

        $chunkPath = $uploadDir . '/chunk_' . str_pad((string)$chunkIndexInt, 6, '0', STR_PAD_LEFT) . '.part';

        // Validate chunk size (allow last chunk to be smaller).
        $expectedMax = $chunkSize;
        $expectedMin = 1;
        if ($chunkIndexInt === $totalChunks - 1) {
            $lastExpected = $fileSize - ($chunkSize * ($totalChunks - 1));
            $expectedMax = max(1, $lastExpected);
        }

        $actualSize = (int)@filesize($tmpName);
        if ($actualSize < $expectedMin || $actualSize > $expectedMax) {
            self::jsonResponse([
                'ok' => false,
                'error' => 'Unexpected chunk size',
                'expectedMax' => $expectedMax,
                'actual' => $actualSize,
            ], 400);
        }

        @mkdir($uploadDir, 0775, true);
        // Overwrite is allowed for retries.
        if (is_file($chunkPath)) {
            @unlink($chunkPath);
        }

        if (!@move_uploaded_file($tmpName, $chunkPath)) {
            $lastError = error_get_last();
            $reason = $lastError['message'] ?? 'unknown error';
            self::jsonResponse(['ok' => false, 'error' => 'Не удалось сохранить часть файла. ' . $reason], 500);
        }

        self::jsonResponse(['ok' => true, 'uploadId' => $uploadId, 'chunkIndex' => $chunkIndexInt]);
    }

    /**
     * Finish upload: validates all chunks exist and assembles final file.
     */
    public function uploadFinish(): void
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $uploadId = (string)($_POST['uploadId'] ?? '');
        try {
            $uploadId = self::validateUploadId($uploadId);
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $uploadDir = self::getUploadDir($uploadId);
        try {
            $meta = self::readUploadMeta($uploadDir);
        } catch (\RuntimeException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 404);
        }

        $targetPath = (string)($meta['targetPath'] ?? '');
        $fileName = (string)($meta['fileName'] ?? '');
        $fileSize = (int)($meta['fileSize'] ?? 0);
        $chunkSize = (int)($meta['chunkSize'] ?? 0);
        $totalChunks = (int)($meta['totalChunks'] ?? 0);

        if ($fileName === '' || $fileSize <= 0 || $chunkSize <= 0 || $totalChunks <= 0) {
            self::jsonResponse(['ok' => false, 'error' => 'Upload metadata invalid'], 500);
        }

        try {
            $dirSegments = PathGuard::toSegmentsAllowEmpty($targetPath);
            $safeName = self::validateSinglePathSegment($fileName, 'Имя файла');
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $targetDir = PathGuard::joinCatalog($catalogPath, $dirSegments);
        if (!is_dir($targetDir)) {
            self::jsonResponse(['ok' => false, 'error' => 'Папка назначения не найдена.'], 404);
        }
        if (!self::isDirectoryWritableForOperation($targetDir)) {
            self::jsonResponse(['ok' => false, 'error' => 'Нет прав на запись в папку назначения.'], 403);
        }

        $destPath = PathGuard::joinCatalog($catalogPath, array_merge($dirSegments, [$safeName]));
        if (file_exists($destPath)) {
            self::jsonResponse(['ok' => false, 'error' => 'Файл с этим именем уже существует.'], 409);
        }

        // Validate all chunks exist.
        $missing = [];
        for ($i = 0; $i < $totalChunks; $i++) {
            $chunkPath = $uploadDir . '/chunk_' . str_pad((string)$i, 6, '0', STR_PAD_LEFT) . '.part';
            if (!is_file($chunkPath)) {
                $missing[] = $i;
            }
        }
        if (count($missing) > 0) {
            self::jsonResponse(['ok' => false, 'error' => 'Не все части файла загружены.', 'missing' => $missing], 409);
        }

        // Chunk validation can take time. Recheck before opening the destination.
        if (!CatalogStorage::available($targetDir)) {
            self::jsonResponse(['ok' => false, 'error' => CatalogStorage::UNAVAILABLE], 503);
        }
        $out = @fopen($destPath, 'xb');
        if (!$out) {
            self::jsonResponse(['ok' => false, 'error' => 'Не удалось создать файл.'], 500);
        }

        $written = 0;
        for ($i = 0; $i < $totalChunks; $i++) {
            $chunkPath = $uploadDir . '/chunk_' . str_pad((string)$i, 6, '0', STR_PAD_LEFT) . '.part';
            $in = @fopen($chunkPath, 'rb');
            if (!$in) {
                fclose($out);
                @unlink($destPath);
                self::jsonResponse(['ok' => false, 'error' => 'Не удалось прочитать часть файла ' . $i], 500);
            }

            while (!feof($in)) {
                $buf = fread($in, 1024 * 1024);
                if ($buf === false) {
                    fclose($in);
                    fclose($out);
                    @unlink($destPath);
                    self::jsonResponse(['ok' => false, 'error' => 'Ошибка чтения части файла ' . $i], 500);
                }
                if ($buf === '') {
                    break;
                }
                $w = fwrite($out, $buf);
                if ($w === false) {
                    fclose($in);
                    fclose($out);
                    @unlink($destPath);
                    self::jsonResponse(['ok' => false, 'error' => 'Ошибка записи файла.'], 500);
                }
                $written += $w;
            }
            fclose($in);
        }

        fclose($out);

        if ($written !== $fileSize) {
            @unlink($destPath);
            self::jsonResponse(['ok' => false, 'error' => 'Размер полученного файла отличается от исходного.', 'written' => $written, 'expected' => $fileSize], 500);
        }

        // Cleanup chunks + meta.
        for ($i = 0; $i < $totalChunks; $i++) {
            $chunkPath = $uploadDir . '/chunk_' . str_pad((string)$i, 6, '0', STR_PAD_LEFT) . '.part';
            @unlink($chunkPath);
        }
        @unlink($uploadDir . '/meta.json');
        @rmdir($uploadDir);

        self::jsonResponse(['ok' => true, 'fileName' => $safeName, 'path' => PathGuard::segmentsToRelativePath(array_merge($dirSegments, [$safeName]))]);
    }

    public function pin(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $path = (string)($_POST['path'] ?? '');
        $name = (string)($_POST['name'] ?? '');
        $returnPath = (string)($_POST['returnPath'] ?? '');

        if ($path !== '' && $name !== '') {
            try {
                $segments = PathGuard::toSegments($path);
                $cleanPath = PathGuard::segmentsToRelativePath($segments);
                $fullPath = PathGuard::joinCatalog($catalogPath, $segments);

                if (is_dir($fullPath)) {
                    $fileIndexManager->addPinnedDirectory($cleanPath, $name);
                }
            } catch (\InvalidArgumentException $e) {
                // ignore invalid path
            }
        }

        $redirectUrl = '/file-index';
        if ($returnPath !== '') {
            $redirectUrl .= '?path=' . urlencode($returnPath);
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    public function unpin(): string
    {
        $fileIndexManager = new FileIndexManager();
        $path = (string)($_POST['path'] ?? '');
        $returnPath = (string)($_POST['returnPath'] ?? '');

        if ($path !== '') {
            $fileIndexManager->removePinnedDirectory($path);
        }

        $redirectUrl = '/file-index';
        if ($returnPath !== '') {
            $redirectUrl .= '?path=' . urlencode($returnPath);
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    public function downloadDirectory(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();
        $relativePath = (string)($_GET['path'] ?? '');

        try {
            $segments = PathGuard::toSegmentsAllowEmpty($relativePath);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo $e->getMessage();
            exit;
        }

        $fullPath = PathGuard::joinCatalog($catalogPath, $segments);

        if (!file_exists($fullPath)) {
            http_response_code(404);
            echo 'Папка не найдена.';
            exit;
        }

        if (!is_dir($fullPath)) {
            http_response_code(400);
            echo 'Путь не ведёт к папке.';
            exit;
        }

        if (!is_readable($fullPath)) {
            http_response_code(403);
            echo 'Directory not readable';
            exit;
        }

        $dirName = basename($fullPath);
        if ($dirName === '') {
            $dirName = 'catalog';
        }
        $archiveName = $dirName . '.tar.gz';

        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $archiveName . '"');
        header('Cache-Control: no-cache, must-revalidate');
        header('Expires: 0');
        header('X-Archive-Name: ' . $archiveName);
        header('X-Source-Path: ' . basename($fullPath));

        self::prepareBinaryStreamResponse();

        $descriptorspec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];

        $cmd = 'cd ' . escapeshellarg(dirname($fullPath)) . ' && tar -czf - ' . escapeshellarg(basename($fullPath)) . ' 2>/dev/null';
        $process = proc_open($cmd, $descriptorspec, $pipes);

        if (is_resource($process)) {
            fclose($pipes[0]);

            while (!feof($pipes[1])) {
                $chunk = fread($pipes[1], 8192);
                if ($chunk !== false && $chunk !== '') {
                    echo $chunk;
                    flush();
                }
            }

            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        } else {
            http_response_code(500);
            echo 'Failed to create archive';
        }

        exit;
    }

    public function streamVideo(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();
        $relativePath = (string)($_GET['path'] ?? '');

        try {
            $segments = PathGuard::toSegments($relativePath);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo $e->getMessage();
            exit;
        }

        $fullPath = PathGuard::joinCatalog($catalogPath, $segments);

        if (!file_exists($fullPath)) {
            http_response_code(404);
            echo 'File not found';
            exit;
        }

        if (!is_file($fullPath)) {
            http_response_code(400);
            echo 'Path is not a file';
            exit;
        }

        if (!is_readable($fullPath)) {
            http_response_code(403);
            echo 'File not readable';
            exit;
        }

        $mediaType = self::mediaTypeForPath($fullPath);
        if ($mediaType === null) {
            http_response_code(400);
            echo 'Not a supported media file';
            exit;
        }

        $fileSize = filesize($fullPath);
        if ($fileSize === false || $fileSize <= 0) {
            http_response_code(500);
            echo 'Failed to determine media file size';
            exit;
        }
        $mimeType = self::mediaMimeTypeForPath($fullPath, $mediaType);

        $start = 0;
        $end = $fileSize - 1;

        if (isset($_SERVER['HTTP_RANGE'])) {
            if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $matches)) {
                $start = $matches[1] !== '' ? intval($matches[1]) : 0;
                $end = $matches[2] !== '' ? intval($matches[2]) : $fileSize - 1;

                if ($start > $end || $start >= $fileSize) {
                    http_response_code(416);
                    header("Content-Range: bytes */$fileSize");
                    exit;
                }

                $end = min($end, $fileSize - 1);

                http_response_code(206);
                header("Content-Range: bytes $start-$end/$fileSize");
            }
        }

        $length = $end - $start + 1;

        header('Content-Type: ' . $mimeType);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $length);
        header('Cache-Control: public, max-age=3600');
        header('Content-Disposition: inline');

        self::prepareBinaryStreamResponse();

        $handle = fopen($fullPath, 'rb');
        if ($handle) {
            if ($start > 0) {
                fseek($handle, $start);
            }

            $remaining = $length;
            while (!feof($handle) && $remaining > 0) {
                $chunkSize = min(8192, $remaining);
                $chunk = fread($handle, $chunkSize);
                if ($chunk !== false) {
                    echo $chunk;
                    $remaining -= strlen($chunk);
                    flush();
                }
            }
            fclose($handle);
        } else {
            http_response_code(500);
            echo 'Failed to read file';
        }

        exit;
    }

    public function videoInfo(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();
        $relativePath = (string)($_GET['path'] ?? '');

        try {
            $segments = PathGuard::toSegments($relativePath);
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $fullPath = PathGuard::joinCatalog($catalogPath, $segments);

        if (!file_exists($fullPath) || !is_file($fullPath)) {
            self::jsonResponse(['ok' => false, 'error' => 'File not found'], 404);
        }

        if (!is_readable($fullPath)) {
            self::jsonResponse(['ok' => false, 'error' => 'File not readable'], 403);
        }

        if (self::mediaTypeForPath($fullPath) !== 'video') {
            self::jsonResponse(['ok' => false, 'error' => 'Not a supported video file'], 400);
        }

        try {
            // Video Info and HLS use the exact same pinned toolchain.
            $data = (new MediaToolchain())->probe($fullPath);
        } catch (\RuntimeException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
        }

        self::jsonResponse(['ok' => true, 'sections' => self::buildVideoInfoSections($data, $fullPath)]);
    }

    private static function buildVideoInfoSections(array $probe, string $fullPath): array
    {
        $format = is_array($probe['format'] ?? null) ? $probe['format'] : [];
        $sections = [];

        $generalRows = [];
        $container = trim((string)($format['format_long_name'] ?? ''));
        if ($container === '') {
            $container = trim((string)($format['format_name'] ?? ''));
        }
        if ($container !== '') {
            $generalRows[] = ['Container', $container];
        }
        $duration = (float)($format['duration'] ?? 0);
        if ($duration > 0) {
            $generalRows[] = ['Duration', self::formatMediaDuration($duration)];
        }
        $size = (float)($format['size'] ?? 0);
        if ($size <= 0) {
            $size = (float)(@filesize($fullPath) ?: 0);
        }
        if ($size > 0) {
            $generalRows[] = ['Size', self::formatMediaSize($size)];
        }
        $bitRate = (float)($format['bit_rate'] ?? 0);
        if ($bitRate > 0) {
            $generalRows[] = ['Overall bitrate', self::formatMediaBitrate($bitRate)];
        }
        $title = trim((string)($format['tags']['title'] ?? ''));
        if ($title !== '') {
            $generalRows[] = ['Title', $title];
        }
        $sections[] = ['title' => 'General', 'rows' => $generalRows];

        foreach ($probe['streams'] as $stream) {
            if (!is_array($stream)) {
                continue;
            }

            $type = (string)($stream['codec_type'] ?? 'unknown');
            $index = (int)($stream['index'] ?? 0);
            $tags = is_array($stream['tags'] ?? null) ? $stream['tags'] : [];
            $disposition = is_array($stream['disposition'] ?? null) ? $stream['disposition'] : [];
            $rows = [];

            $codec = self::describeCodec((string)($stream['codec_name'] ?? ''));
            $profile = trim((string)($stream['profile'] ?? ''));
            if ($profile !== '') {
                $codec .= ' (' . $profile . ')';
            }
            if ($codec !== '') {
                $rows[] = ['Codec', $codec];
            }

            if ($type === 'video') {
                $width = (int)($stream['width'] ?? 0);
                $height = (int)($stream['height'] ?? 0);
                if ($width > 0 && $height > 0) {
                    $resolution = $width . 'x' . $height;
                    $dar = trim((string)($stream['display_aspect_ratio'] ?? ''));
                    if ($dar !== '' && $dar !== 'N/A') {
                        $resolution .= ' (' . $dar . ')';
                    }
                    $rows[] = ['Resolution', $resolution];
                }

                $fps = self::parseFrameRate((string)($stream['avg_frame_rate'] ?? ''));
                if ($fps <= 0) {
                    $fps = self::parseFrameRate((string)($stream['r_frame_rate'] ?? ''));
                }
                if ($fps > 0) {
                    $rows[] = ['Frame rate', rtrim(rtrim(number_format($fps, 3, '.', ''), '0'), '.') . ' fps'];
                }

                $streamBitRate = (float)($stream['bit_rate'] ?? 0);
                if ($streamBitRate <= 0) {
                    $streamBitRate = (float)($tags['BPS'] ?? $tags['BPS-eng'] ?? 0);
                }
                if ($streamBitRate > 0) {
                    $rows[] = ['Bitrate', self::formatMediaBitrate($streamBitRate)];
                }

                $pixFmt = trim((string)($stream['pix_fmt'] ?? ''));
                if ($pixFmt !== '') {
                    $bitDepth = (int)($stream['bits_per_raw_sample'] ?? 0);
                    if ($bitDepth <= 0 && preg_match('/p(10|12|14|16)(le|be)?$/', $pixFmt, $m)) {
                        $bitDepth = (int)$m[1];
                    }
                    $rows[] = ['Pixel format', $pixFmt . ($bitDepth > 0 ? ' (' . $bitDepth . '-bit)' : '')];
                }

                $colorTransfer = trim((string)($stream['color_transfer'] ?? ''));
                if ($colorTransfer === 'smpte2084') {
                    $rows[] = ['HDR', 'HDR10 (PQ)'];
                } elseif ($colorTransfer === 'arib-std-b67') {
                    $rows[] = ['HDR', 'HLG'];
                }
            } elseif ($type === 'audio') {
                $channels = (int)($stream['channels'] ?? 0);
                if ($channels > 0) {
                    $layout = trim((string)($stream['channel_layout'] ?? ''));
                    $rows[] = ['Channels', $channels . ($layout !== '' ? ' (' . $layout . ')' : '')];
                }

                $sampleRate = (int)($stream['sample_rate'] ?? 0);
                if ($sampleRate > 0) {
                    $rows[] = ['Sample rate', rtrim(rtrim(number_format($sampleRate / 1000, 1, '.', ''), '0'), '.') . ' kHz'];
                }

                $streamBitRate = (float)($stream['bit_rate'] ?? 0);
                if ($streamBitRate <= 0) {
                    $streamBitRate = (float)($tags['BPS'] ?? $tags['BPS-eng'] ?? 0);
                }
                if ($streamBitRate > 0) {
                    $rows[] = ['Bitrate', self::formatMediaBitrate($streamBitRate)];
                }
            }

            $language = trim((string)($tags['language'] ?? ''));
            if ($language !== '' && $language !== 'und') {
                $rows[] = ['Language', $language];
            }
            $streamTitle = trim((string)($tags['title'] ?? ''));
            if ($streamTitle !== '') {
                $rows[] = ['Title', $streamTitle];
            }

            $flags = [];
            if (!empty($disposition['default'])) {
                $flags[] = 'default';
            }
            if (!empty($disposition['forced'])) {
                $flags[] = 'forced';
            }
            if ($flags) {
                $rows[] = ['Flags', implode(', ', $flags)];
            }

            if (!$rows) {
                continue;
            }

            $sections[] = [
                'title' => ucfirst($type) . ' #' . $index,
                'rows' => $rows,
            ];
        }

        return $sections;
    }

    private static function describeCodec(string $codecName): string
    {
        $codecName = strtolower(trim($codecName));
        if ($codecName === '') {
            return '';
        }

        $map = [
            'h264' => 'H.264 / AVC',
            'hevc' => 'H.265 / HEVC',
            'mpeg2video' => 'MPEG-2',
            'mpeg4' => 'MPEG-4 Part 2',
            'msmpeg4v3' => 'MS MPEG-4 v3 (DivX)',
            'vp8' => 'VP8',
            'vp9' => 'VP9',
            'av1' => 'AV1',
            'mjpeg' => 'MJPEG',
            'aac' => 'AAC',
            'ac3' => 'AC-3 (Dolby Digital)',
            'eac3' => 'E-AC-3 (Dolby Digital Plus)',
            'dts' => 'DTS',
            'truehd' => 'Dolby TrueHD',
            'mp3' => 'MP3',
            'mp2' => 'MP2',
            'opus' => 'Opus',
            'vorbis' => 'Vorbis',
            'flac' => 'FLAC',
            'pcm_s16le' => 'PCM 16-bit',
            'subrip' => 'SubRip (SRT)',
            'ass' => 'ASS',
            'ssa' => 'SSA',
            'mov_text' => 'MOV text',
            'hdmv_pgs_subtitle' => 'PGS',
            'dvd_subtitle' => 'VobSub',
            'webvtt' => 'WebVTT',
        ];

        return $map[$codecName] ?? strtoupper($codecName);
    }

    private static function parseFrameRate(string $ratio): float
    {
        $ratio = trim($ratio);
        if ($ratio === '' || $ratio === '0/0') {
            return 0.0;
        }

        if (str_contains($ratio, '/')) {
            [$num, $den] = array_pad(explode('/', $ratio, 2), 2, '0');
            $num = (float)$num;
            $den = (float)$den;
            return $den > 0 ? $num / $den : 0.0;
        }

        return max(0.0, (float)$ratio);
    }

    private static function formatMediaDuration(float $seconds): string
    {
        $seconds = (int)round($seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
        }
        return sprintf('%d:%02d', $minutes, $secs);
    }

    private static function formatMediaSize(float $bytes): string
    {
        if ($bytes >= 1024 ** 3) {
            return number_format($bytes / (1024 ** 3), 2, '.', '') . ' GB';
        }
        if ($bytes >= 1024 ** 2) {
            return number_format($bytes / (1024 ** 2), 1, '.', '') . ' MB';
        }
        return number_format($bytes / 1024, 0, '.', '') . ' KB';
    }

    private static function formatMediaBitrate(float $bitsPerSecond): string
    {
        if ($bitsPerSecond >= 1000000) {
            return number_format($bitsPerSecond / 1000000, 1, '.', '') . ' Mb/s';
        }
        return number_format($bitsPerSecond / 1000, 0, '.', '') . ' kb/s';
    }

    public function getVideoProgress(): string
    {
        $path = (string)($_GET['path'] ?? '');
        if (trim($path) === '') {
            self::jsonResponse(['ok' => false, 'error' => 'Path is required'], 400);
        }

        try {
            $normalizedPath = PathGuard::segmentsToRelativePath(PathGuard::toSegments($path));
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $progressMap = self::loadVideoProgressMap();
        $rawProgress = $progressMap[$normalizedPath] ?? 0;
        $time = is_array($rawProgress) ? (float)($rawProgress['time'] ?? 0) : (float)$rawProgress;
        self::jsonResponse(['ok' => true, 'time' => max(0, $time)]);
    }

    public function getVideoProgressList(): string
    {
        $paths = $_GET['paths'] ?? [];
        if (!is_array($paths)) {
            self::jsonResponse(['ok' => false, 'error' => 'paths must be an array'], 400);
        }

        $progressMap = self::loadVideoProgressMap();
        $result = [];

        foreach ($paths as $path) {
            $path = trim((string)$path);
            if ($path === '') {
                continue;
            }

            try {
                $normalizedPath = PathGuard::segmentsToRelativePath(PathGuard::toSegments($path));
            } catch (\InvalidArgumentException) {
                continue;
            }

            $rawProgress = $progressMap[$normalizedPath] ?? 0;
            $time = is_array($rawProgress) ? (float)($rawProgress['time'] ?? 0) : (float)$rawProgress;
            $duration = is_array($rawProgress) ? (float)($rawProgress['duration'] ?? 0) : 0.0;
            $percent = is_array($rawProgress) ? (int)($rawProgress['percent'] ?? 0) : 0;

            if ($percent <= 0 && $duration > 0) {
                $percent = (int)round((max(0, $time) / $duration) * 100);
            }

            $result[$normalizedPath] = [
                'time' => max(0, $time),
                'duration' => max(0, $duration),
                'percent' => min(100, max(0, $percent)),
            ];
        }

        self::jsonResponse(['ok' => true, 'progress' => $result]);
    }

    public function saveVideoProgress(): string
    {
        $payload = $_POST;
        if (empty($payload)) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode((string)$raw, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $path = trim((string)($payload['path'] ?? ''));
        $time = (float)($payload['time'] ?? 0);
        $duration = (float)($payload['duration'] ?? 0);

        if ($path === '') {
            self::jsonResponse(['ok' => false, 'error' => 'Path is required'], 400);
        }

        try {
            $normalizedPath = PathGuard::segmentsToRelativePath(PathGuard::toSegments($path));
        } catch (\InvalidArgumentException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $safeTime = max(0, $time);
        $safeDuration = max(0, $duration);
        $percent = 0;
        if ($safeDuration > 0) {
            $percent = (int)round(($safeTime / $safeDuration) * 100);
        }
        $safePercent = min(100, max(0, $percent));

        try {
            $progressMap = self::loadVideoProgressMap();
            $progressMap[$normalizedPath] = [
                'time' => $safeTime,
                'duration' => $safeDuration,
                'percent' => $safePercent,
            ];
            self::saveVideoProgressMap($progressMap);
        } catch (\RuntimeException $e) {
            self::jsonResponse(['ok' => false, 'error' => $e->getMessage()], 500);
        }

        self::jsonResponse([
            'ok' => true,
            'time' => $safeTime,
            'duration' => $safeDuration,
            'percent' => $safePercent,
        ]);
    }

    public function downloadFile(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();
        $relativePath = (string)($_GET['path'] ?? '');

        try {
            $segments = PathGuard::toSegments($relativePath);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo $e->getMessage();
            exit;
        }

        $fullPath = PathGuard::joinCatalog($catalogPath, $segments);

        if (!file_exists($fullPath)) {
            http_response_code(404);
            echo 'File not found';
            exit;
        }

        if (!is_file($fullPath)) {
            http_response_code(400);
            echo 'Path is not a file';
            exit;
        }

        if (!is_readable($fullPath)) {
            http_response_code(403);
            echo 'File not readable';
            exit;
        }

        $fileName = basename($fullPath);
        $fileSize = filesize($fullPath);
        $mimeType = mime_content_type($fullPath) ?: 'application/octet-stream';

        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . $fileSize);
        header('Cache-Control: no-cache, must-revalidate');
        header('Expires: 0');
        header('X-File-Name: ' . $fileName);
        header('X-File-Size: ' . $fileSize);

        self::prepareBinaryStreamResponse();

        $handle = fopen($fullPath, 'rb');
        if ($handle) {
            while (!feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk !== false) {
                    echo $chunk;
                    flush();
                }
            }
            fclose($handle);
        } else {
            http_response_code(500);
            echo 'Failed to read file';
        }

        exit;
    }

    public function getNfo(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $path = (string)($_GET['path'] ?? '');
        $path = trim($path);

        header('Content-Type: application/json; charset=utf-8');

        if ($path === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Path is required']);
            exit;
        }

        try {
            $segments = PathGuard::toSegments($path);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            exit;
        }

        $fullPath = PathGuard::joinCatalog($catalogPath, $segments);

        if (!file_exists($fullPath)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Target not found']);
            exit;
        }

        $isDir = is_dir($fullPath);
        if (!$isDir && is_file($fullPath)) {
            $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
            if ($extension === 'nfo') {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'NFO files are not supported as a target']);
                exit;
            }
        }

        if ($isDir) {
            $nfoFullPath = rtrim($fullPath, '/') . '/tvshow.nfo';
            $nfoRelativePath = PathGuard::segmentsToRelativePath(array_merge($segments, ['tvshow.nfo']));
        } else {
            $dir = dirname($fullPath);
            $base = pathinfo($fullPath, PATHINFO_FILENAME);
            $nfoFullPath = rtrim($dir, '/') . '/' . $base . '.nfo';
            $nfoRelativePath = PathGuard::segmentsToRelativePath(array_merge(array_slice($segments, 0, -1), [$base . '.nfo']));
        }

        $exists = file_exists($nfoFullPath) && is_file($nfoFullPath);
        $title = '';
        $year = '';

        if ($exists && is_readable($nfoFullPath)) {
            $content = file_get_contents($nfoFullPath);
            if ($content !== false && trim($content) !== '') {
                if (function_exists('simplexml_load_string')) {
                    libxml_use_internal_errors(true);
                    $xml = simplexml_load_string($content);
                    if ($xml !== false) {
                        $title = isset($xml->title) ? (string)$xml->title : '';
                        $year = isset($xml->year) ? (string)$xml->year : '';
                    }
                    libxml_clear_errors();
                } else {
                    $title = self::parseNfoField($content, 'title');
                    $year = self::parseNfoField($content, 'year');
                }
            }
        }

        echo json_encode([
            'ok' => true,
            'exists' => $exists,
            'title' => $title,
            'year' => $year,
            'nfoPath' => $nfoRelativePath,
            'targetIsDir' => $isDir,
        ]);
        exit;
    }

    public function saveNfo(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $path = (string)($_POST['path'] ?? '');
        $title = trim((string)($_POST['title'] ?? ''));
        $year = trim((string)($_POST['year'] ?? ''));

        header('Content-Type: application/json; charset=utf-8');

        if (trim($path) === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Path is required']);
            exit;
        }
        if ($title === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Title is required']);
            exit;
        }
        if ($year !== '' && (!ctype_digit($year) || strlen($year) !== 4)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Year must be a 4-digit number']);
            exit;
        }

        try {
            $segments = PathGuard::toSegments($path);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            exit;
        }

        $fullPath = PathGuard::joinCatalog($catalogPath, $segments);

        if (!file_exists($fullPath)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Target not found']);
            exit;
        }

        $isDir = is_dir($fullPath);
        if (!$isDir && is_file($fullPath)) {
            $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
            if ($extension === 'nfo') {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'NFO files are not supported as a target']);
                exit;
            }
        }

        if ($isDir) {
            $nfoFullPath = rtrim($fullPath, '/') . '/tvshow.nfo';
            $nfoRelativePath = PathGuard::segmentsToRelativePath(array_merge($segments, ['tvshow.nfo']));
        } else {
            $dir = dirname($fullPath);
            $base = pathinfo($fullPath, PATHINFO_FILENAME);
            $nfoFullPath = rtrim($dir, '/') . '/' . $base . '.nfo';
            $nfoRelativePath = PathGuard::segmentsToRelativePath(array_merge(array_slice($segments, 0, -1), [$base . '.nfo']));
        }

        $rootName = $isDir ? 'tvshow' : 'movie';
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= '<' . $rootName . ">\n";
        $xml .= '  <title>' . self::xmlEscape($title) . "</title>\n";
        if ($year !== '') {
            $xml .= '  <year>' . self::xmlEscape($year) . "</year>\n";
        }
        $xml .= '</' . $rootName . ">\n";

        $parentDir = dirname($nfoFullPath);
        if (!is_dir($parentDir) || !self::isDirectoryWritableForOperation($parentDir)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Нет прав на запись в папку назначения.']);
            exit;
        }

        $bytes = @file_put_contents($nfoFullPath, $xml, LOCK_EX);
        if ($bytes === false) {
            $lastError = error_get_last();
            $reason = $lastError['message'] ?? 'unknown error';
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Failed to write NFO: ' . $reason]);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'nfoPath' => $nfoRelativePath,
        ]);
        exit;
    }
}
