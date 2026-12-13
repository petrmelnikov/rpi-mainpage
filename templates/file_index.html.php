<?php
$buildFileIndexUrl = static function (string $path = '', array $overrides = []) use ($searchQuery, $sortBy, $sortOrder): string {
    $params = [
        'path' => $path !== '' ? $path : null,
        'q' => $searchQuery !== '' ? $searchQuery : null,
        'sort' => $sortBy,
        'order' => $sortOrder,
    ];
    $params = array_merge($params, $overrides);
    $params = array_filter($params, static fn ($value): bool => $value !== null && $value !== '');

    return '/file-index' . ($params ? '?' . http_build_query($params) : '');
};
$nextNameSortOrder = $sortBy === 'name' && $sortOrder === 'asc' ? 'desc' : 'asc';
$nextDateSortOrder = $sortBy === 'date' && $sortOrder === 'asc' ? 'desc' : 'asc';
?>
<div class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2>File Index</h2>
            <div>
                <a href="/file-index/download?path=<?= urlencode($currentPath ?? '') ?>" 
                   class="btn btn-outline-success btn-sm me-2 download-btn"
                   onclick="showDownloadProgress(this)">
                    📦 Download Current Directory
                </a>
                <a href="<?= htmlspecialchars($buildFileIndexUrl($currentPath ?? '')) ?>"
                   class="btn btn-outline-primary btn-sm">
                    🔄 Refresh
                </a>
            </div>
        </div>
        
        <!-- Breadcrumb Navigation -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb">
                <?php foreach ($breadcrumbs as $index => $crumb): ?>
                    <?php if ($index === count($breadcrumbs) - 1): ?>
                        <li class="breadcrumb-item active" aria-current="page">
                            <?= htmlspecialchars($crumb['name']) ?>
                        </li>
                    <?php else: ?>
                        <li class="breadcrumb-item">
                            <a href="<?= htmlspecialchars($buildFileIndexUrl($crumb['path'])) ?>">
                                <?= htmlspecialchars($crumb['name']) ?>
                            </a>
                        </li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ol>
        </nav>
        
        <?php if (!empty($currentPath)): ?>
            <div class="mb-3">
                <?php
                // Calculate parent path
                $pathParts = explode('/', $currentPath);
                array_pop($pathParts);
                $parentPath = implode('/', $pathParts);
                ?>
                <a href="<?= htmlspecialchars($buildFileIndexUrl($parentPath)) ?>"
                   class="btn btn-outline-secondary btn-sm">
                    ⬆️ Parent Directory
                </a>
            </div>
        <?php endif; ?>
        
        <p class="text-muted">
            Current Path: <code class="file-name-wrap"><?= htmlspecialchars($currentFullPath ?? $catalogPath) ?></code>
        </p>

        <form action="/file-index" method="GET" class="card card-body mb-3">
            <?php if (!empty($currentPath)): ?>
                <input type="hidden" name="path" value="<?= htmlspecialchars($currentPath) ?>">
            <?php endif; ?>
            <div class="row g-2 align-items-end">
                <div class="col-12 col-lg-9">
                    <label for="fileSearchQuery" class="form-label mb-1">Search files by name</label>
                    <input type="search"
                           class="form-control"
                           id="fileSearchQuery"
                           name="q"
                           value="<?= htmlspecialchars($searchQuery) ?>"
                           placeholder="Search in this directory and subdirectories"
                           autocomplete="off">
                </div>
                <input type="hidden" name="sort" value="<?= htmlspecialchars($sortBy) ?>">
                <input type="hidden" name="order" value="<?= htmlspecialchars($sortOrder) ?>">
                <div class="col-12 col-lg-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">🔎 Search</button>
                    <?php if ($isSearchActive): ?>
                        <a href="<?= htmlspecialchars($buildFileIndexUrl($currentPath ?? '', ['q' => null])) ?>"
                           class="btn btn-outline-secondary"
                           aria-label="Clear search"
                           title="Clear search">✕</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($isSearchActive): ?>
                <div class="form-text mt-2">
                    Searching recursively from the current directory for <strong><?= htmlspecialchars($searchQuery) ?></strong>.
                </div>
            <?php endif; ?>
        </form>

        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-2 align-items-start">
                    <div class="col-12 col-lg-6">
                        <form action="/file-index/dir/create" method="POST" class="row g-2">
                            <div class="col-12">
                                <label class="form-label mb-1">Create directory</label>
                            </div>
                            <div class="col-8">
                                <input type="text" class="form-control" name="dirName" placeholder="New folder name" autocomplete="off" required>
                                <input type="hidden" name="parentPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                                <input type="hidden" name="returnPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                            </div>
                            <div class="col-4">
                                <button type="submit" class="btn btn-primary w-100">📁 Create</button>
                            </div>
                        </form>
                    </div>

                    <div class="col-12 col-lg-6">
                        <form action="/file-index/upload" method="POST" enctype="multipart/form-data" class="row g-2">
                            <div class="col-12">
                                <label class="form-label mb-1">Upload file</label>
                            </div>
                            <div class="col-8">
                                <input type="file" class="form-control" name="file" id="chunkUploadFile" multiple required>
                                <input type="hidden" name="targetPath" id="chunkUploadTargetPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                                <input type="hidden" name="returnPath" id="chunkUploadReturnPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                            </div>
                            <div class="col-4">
                                <button type="submit" class="btn btn-success w-100" id="chunkUploadBtn">⬆️ Upload</button>
                            </div>

                            <div class="col-12">
                                <div class="alert alert-danger d-none mb-2" id="chunkUploadError"></div>
                                <div class="small text-muted d-none" id="chunkUploadStatus"></div>
                                <div class="progress d-none" style="height: 10px;" id="chunkUploadProgressWrap">
                                    <div class="progress-bar" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" id="chunkUploadProgressBar"></div>
                                </div>
                                <div class="small text-muted d-none" id="chunkUploadHint">Chunked upload with resume is enabled.</div>
                            </div>
                        </form>
                    </div>

                    <div class="col-12">
                        <form action="/file-index/download-url" method="POST" class="row g-2">
                            <div class="col-12">
                                <label class="form-label mb-1">Download from URL (aria2c, fallback wget)</label>
                            </div>
                            <div class="col-12 col-lg-10">
                                <input type="url" class="form-control" name="url" placeholder="https://example.com/file.zip" autocomplete="off" required>
                                <input type="hidden" name="targetPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                                <input type="hidden" name="returnPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                            </div>
                            <div class="col-12 col-lg-2">
                                <button type="submit" class="btn btn-outline-success w-100">⬇️ Download</button>
                            </div>
                            <div class="col-12 col-lg-2">
                                <a href="/file-index/download-jobs" class="btn btn-outline-secondary w-100">📋 Queue</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        
        <?php if (!empty($pinnedDirectories)): ?>
            <div class="card mb-3 border-warning">
                <div class="card-header bg-warning bg-opacity-25">
                    <strong>📌 Pinned Directories</strong>
                </div>
                <div class="card-body p-2">
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($pinnedDirectories as $pinnedDir): ?>
                            <div class="btn-group" role="group">
                                <a href="<?= htmlspecialchars($buildFileIndexUrl($pinnedDir['path'], ['q' => null])) ?>"
                                   class="btn btn-outline-warning btn-sm">
                                    📁 <?= htmlspecialchars($pinnedDir['name']) ?>
                                </a>
                                <form action="/file-index/unpin" method="POST" class="d-inline">
                                    <input type="hidden" name="path" value="<?= htmlspecialchars($pinnedDir['path']) ?>">
                                    <input type="hidden" name="returnPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Unpin directory">
                                        ✕
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <h5>Errors:</h5>
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($files)): ?>
            <div class="sticky-top d-flex flex-wrap gap-2 align-items-center bg-body border border-bottom-0 rounded-top px-2 py-2">
                <?php if (!$isSearchActive): ?>
                    <span class="badge bg-primary"><?= $totalDirs ?> directories</span>
                <?php endif; ?>
                <span class="badge bg-secondary"><?= $totalFiles ?> files</span>
                <div class="ms-auto d-flex gap-2 align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="clearSelection" hidden>Clear</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="deleteSelected"
                            data-bs-toggle="modal" data-bs-target="#deleteSelectedModal" disabled>
                        Delete selected (<span id="selectedCount" aria-live="polite">0</span>)
                    </button>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-striped table-hover file-table">
                    <thead class="table-dark">
                        <tr>
                            <th scope="col" class="text-center">
                                <input class="form-check-input" type="checkbox" id="selectAllFiles" autocomplete="off"
                                       aria-label="Select all listed items" title="Select all listed items">
                            </th>
                            <th class="d-none d-sm-table-cell">Type</th>
                            <th>
                                <a href="<?= htmlspecialchars($buildFileIndexUrl($currentPath ?? '', ['sort' => 'name', 'order' => $nextNameSortOrder])) ?>"
                                   class="text-white text-decoration-none d-inline-flex align-items-center gap-1"
                                   aria-label="Sort by name <?= $nextNameSortOrder === 'asc' ? 'ascending' : 'descending' ?>"
                                   title="Sort by name <?= $nextNameSortOrder === 'asc' ? 'ascending' : 'descending' ?>">
                                    Name
                                    <span aria-hidden="true"><?= $sortBy === 'name' ? ($sortOrder === 'asc' ? '↑' : '↓') : '↕' ?></span>
                                </a>
                            </th>
                            <th class="d-none d-sm-table-cell">Size</th>
                            <th>
                                <a href="<?= htmlspecialchars($buildFileIndexUrl($currentPath ?? '', ['sort' => 'date', 'order' => $nextDateSortOrder])) ?>"
                                   class="text-white text-decoration-none d-inline-flex align-items-center gap-1"
                                   aria-label="Sort by modified date <?= $nextDateSortOrder === 'asc' ? 'ascending' : 'descending' ?>"
                                   title="Sort by modified date <?= $nextDateSortOrder === 'asc' ? 'ascending' : 'descending' ?>">
                                    Modified
                                    <span aria-hidden="true"><?= $sortBy === 'date' ? ($sortOrder === 'asc' ? '↑' : '↓') : '↕' ?></span>
                                </a>
                            </th>
                            <th class="d-none d-sm-table-cell">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($files as $file): ?>
                            <tr>
                                <td class="text-center file-select-cell">
                                    <input class="form-check-input file-select" type="checkbox" autocomplete="off"
                                           value="<?= str_replace("\r", '&#13;', htmlspecialchars($file['path'], ENT_QUOTES)) ?>"
                                           data-is-dir="<?= $file['isDir'] ? '1' : '0' ?>"
                                           aria-label="Select <?= htmlspecialchars($file['path']) ?>">
                                </td>
                                <td class="file-type-cell">
                                    <?php if ($file['isDir']): ?>
                                        <i class="text-warning">📁</i> 
                                        <span class="badge bg-warning text-dark">
                                            <?= $file['isNavigable'] ? 'DIR' : 'DIR (restricted)' ?>
                                        </span>
                                    <?php else: ?>
                                        <?php
                                        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                                        $icon = match($file['mediaType'] ?? null) {
                                            'audio' => '🎵',
                                            'video' => '🎬',
                                            default => match($extension) {
                                                'txt', 'md', 'readme' => '📄',
                                                'jpg', 'jpeg', 'png', 'gif', 'bmp' => '🖼️',
                                                'pdf' => '📕',
                                                'doc', 'docx' => '📘',
                                                'xls', 'xlsx' => '📗',
                                                'ppt', 'pptx' => '📙',
                                                'zip', 'rar', '7z', 'tar', 'gz' => '📦',
                                                'php', 'js', 'html', 'css', 'py', 'java', 'cpp', 'c' => '💻',
                                                default => '📄'
                                            }
                                        };
                                        ?>
                                        <i><?= $icon ?></i> <span class="badge bg-info text-dark"><?= htmlspecialchars(strtoupper($extension ?: 'FILE')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="file-name-cell">
                                    <span class="fw-medium file-name-wrap">
                                        <?php if ($file['isDir'] && $file['isNavigable']): ?>
                                            <a href="<?= htmlspecialchars($buildFileIndexUrl($file['path'], ['q' => null])) ?>"
                                               class="text-decoration-none">
                                                <?= htmlspecialchars($file['name']) ?>
                                            </a>
                                        <?php else: ?>
                                            <?= htmlspecialchars($file['name']) ?>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($isSearchActive): ?>
                                        <?php
                                        $resultDirPath = $file['isDir'] ? $file['path'] : dirname($file['path']);
                                        if ($resultDirPath === '.' || $resultDirPath === '/') {
                                            $resultDirPath = '';
                                        }
                                        $resultDirectory = $resultDirPath === '' ? 'Root' : $resultDirPath;
                                        ?>
                                        <div class="small text-muted text-break">📂 <a href="<?= htmlspecialchars($buildFileIndexUrl($resultDirPath, ['q' => null])) ?>" class="text-muted" title="Open directory"><?= htmlspecialchars($resultDirectory) ?></a></div>
                                    <?php endif; ?>
                                    <?php if (!$file['isDir']): ?>
                                        <?php
                                        $nameExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                                        $isMediaFileForProgress = in_array(($file['mediaType'] ?? null), ['video', 'audio'], true);
                                        ?>
                                        <?php if ($isMediaFileForProgress): ?>
                                            <div class="small text-muted file-media-progress d-none" data-media-progress-path="<?= htmlspecialchars($file['path']) ?>">▶ Progress: <span class="file-media-progress-percent">0%</span></div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="file-size-cell">
                                    <?php if (!$file['isDir'] && $file['size'] > 0): ?>
                                        <?php
                                        $size = $file['size'];
                                        $units = ['B', 'KB', 'MB', 'GB'];
                                        $unitIndex = 0;
                                        while ($size >= 1024 && $unitIndex < count($units) - 1) {
                                            $size /= 1024;
                                            $unitIndex++;
                                        }
                                        echo number_format($size, 1) . ' ' . $units[$unitIndex];
                                        ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small file-date-cell">
                                    <?= date('Y-m-d H:i:s', $file['modified']) ?>
                                </td>
                                <td class="file-actions-cell">
                                    <div class="d-inline-flex align-items-center flex-wrap gap-1 file-actions">
                                    <?php if ($file['isDir']): ?>
                                        <?php $isPinned = isset($pinnedPaths[$file['path']]); ?>
                                        <?php if ($file['isNavigable']): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary btn-icon btn-override-media-info"
                                                    data-media-path="<?= htmlspecialchars($file['path']) ?>"
                                                    data-media-name="<?= htmlspecialchars($file['name']) ?>"
                                                    data-media-is-dir="1"
                                                    aria-label="Override media info"
                                                    title="Override media info">
                                                📝
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($isPinned): ?>
                                            <form action="/file-index/unpin" method="POST" class="d-inline">
                                                <input type="hidden" name="path" value="<?= htmlspecialchars($file['path']) ?>">
                                                <input type="hidden" name="returnPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                                                <button type="submit" class="btn btn-sm btn-warning btn-icon" aria-label="Unpin directory" title="Unpin directory">
                                                    📌
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form action="/file-index/pin" method="POST" class="d-inline">
                                                <input type="hidden" name="path" value="<?= htmlspecialchars($file['path']) ?>">
                                                <input type="hidden" name="name" value="<?= htmlspecialchars($file['name']) ?>">
                                                <input type="hidden" name="returnPath" value="<?= htmlspecialchars($currentPath ?? '') ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning btn-icon" aria-label="Pin directory" title="Pin directory">
                                                    📌
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <a href="/file-index/download?path=<?= urlencode($file['path']) ?>" 
                                           class="btn btn-sm btn-outline-primary btn-icon download-btn" 
                                           aria-label="Download directory as .tar.gz archive"
                                           title="Download directory as .tar.gz archive"
                                           onclick="showDownloadProgress(this)">
                                            📦
                                        </a>

                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary btn-icon btn-rename-dir"
                                                data-dir-path="<?= htmlspecialchars($file['path']) ?>"
                                                data-dir-name="<?= htmlspecialchars($file['name']) ?>"
                                                data-return-path="<?= htmlspecialchars($currentPath ?? '') ?>"
                                                aria-label="Rename directory"
                                                title="Rename directory">
                                            ✏️
                                        </button>

                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger btn-icon btn-delete-dir"
                                                data-dir-path="<?= htmlspecialchars($file['path']) ?>"
                                                data-dir-name="<?= htmlspecialchars($file['name']) ?>"
                                                data-return-path="<?= htmlspecialchars($currentPath ?? '') ?>"
                                                aria-label="Delete directory (must be empty)"
                                                title="Delete directory (must be empty)">
                                            🗑
                                        </button>
                                    <?php else: ?>
                                        <?php
                                        $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                                        $mediaType = (string)($file['mediaType'] ?? '');
                                        $isPlayableVideo = $mediaType === 'video';
                                        $isPlayableAudio = $mediaType === 'audio';
                                        $isPlayableMedia = $isPlayableVideo || $isPlayableAudio;
                                        $isNfoFile = ($fileExt === 'nfo');
                                        ?>
                                        <?php if (!$isNfoFile && $isPlayableVideo): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary btn-icon btn-override-media-info"
                                                    data-media-path="<?= htmlspecialchars($file['path']) ?>"
                                                    data-media-name="<?= htmlspecialchars($file['name']) ?>"
                                                    data-media-is-dir="0"
                                                    aria-label="Override media info"
                                                    title="Override media info">
                                                📝
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($isPlayableVideo): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary btn-icon btn-video-info"
                                                    data-video-path="<?= htmlspecialchars($file['path']) ?>"
                                                    data-video-name="<?= htmlspecialchars($file['name']) ?>"
                                                    aria-label="Video info"
                                                    title="Video info (resolution, codecs)">
                                                ℹ️
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($isPlayableMedia): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-success btn-icon btn-play-media"
                                                    data-media-path="<?= htmlspecialchars($file['path']) ?>"
                                                    data-media-name="<?= htmlspecialchars($file['name']) ?>"
                                                    data-media-type="<?= htmlspecialchars($mediaType) ?>"
                                                    aria-label="Play <?= htmlspecialchars($mediaType) ?>"
                                                    title="Play <?= htmlspecialchars($mediaType) ?>">
                                                ▶️
                                            </button>
                                        <?php endif; ?>
                                        <a href="/file-index/download/file?path=<?= urlencode($file['path']) ?>" 
                                           class="btn btn-sm btn-outline-success btn-icon download-btn" 
                                           aria-label="Download file"
                                           title="Download file"
                                           download>
                                            💾
                                        </a>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger btn-icon btn-delete-file"
                                                data-file-path="<?= htmlspecialchars($file['path']) ?>"
                                                data-file-name="<?= htmlspecialchars($file['name']) ?>"
                                                data-return-path="<?= htmlspecialchars($currentPath ?? '') ?>"
                                                aria-label="Delete file"
                                                title="Delete file">
                                            🗑
                                        </button>
                                    <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="alert alert-info">
                <?php if ($isSearchActive): ?>
                    No files matching <strong><?= htmlspecialchars($searchQuery) ?></strong> were found in this directory or its subdirectories.
                <?php else: ?>
                    No files found in the catalog directory.
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function showDownloadProgress(button) {
    const originalText = button.innerHTML;
    const originalClass = button.className;
    
    // Show loading state
    button.innerHTML = '⏳';
    button.className = button.className.replace('btn-outline-', 'btn-');
    button.disabled = true;
    
    // Reset button after a delay (in case download starts immediately)
    setTimeout(function() {
        button.innerHTML = originalText;
        button.className = originalClass;
        button.disabled = false;
    }, 3000);
}
</script>

<!-- Delete selected items -->
<div class="modal fade" id="deleteSelectedModal" tabindex="-1" aria-labelledby="deleteSelectedTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteSelectedTitle">Delete selected items</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="deleteSelectedMessage" role="status"></p>
                <ul class="mb-0 file-name-wrap" id="deleteSelectedList"></ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="cancelDeleteSelected">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteSelected">Delete</button>
            </div>
        </div>
    </div>
</div>
<script src="/web/js/file-selection.js" defer></script>

<!-- Delete File Confirmation Modal -->
<div class="modal fade" id="deleteFileModal" tabindex="-1" aria-labelledby="deleteFileModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteFileModalLabel">Confirm deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="/file-index/delete" method="POST">
                <div class="modal-body">
                    <p class="mb-2">Delete file:</p>
                    <p class="mb-0"><strong id="deleteFileName" class="file-name-wrap"></strong></p>
                    <p class="text-muted small mb-0">This action cannot be undone.</p>

                    <input type="hidden" name="path" id="deleteFilePath" value="">
                    <input type="hidden" name="returnPath" id="deleteReturnPath" value="">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Directory Confirmation Modal -->
<div class="modal fade" id="deleteDirModal" tabindex="-1" aria-labelledby="deleteDirModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteDirModalLabel">Confirm directory deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="/file-index/dir/delete" method="POST">
                <div class="modal-body">
                    <p class="mb-2">Delete directory (must be empty):</p>
                    <p class="mb-0"><strong id="deleteDirName" class="file-name-wrap"></strong></p>
                    <p class="text-muted small mb-0">This action cannot be undone.</p>

                    <input type="hidden" name="path" id="deleteDirPath" value="">
                    <input type="hidden" name="returnPath" id="deleteDirReturnPath" value="">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Rename Directory Modal -->
<div class="modal fade" id="renameDirModal" tabindex="-1" aria-labelledby="renameDirModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="renameDirModalLabel">Rename directory</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="/file-index/dir/rename" method="POST">
                <div class="modal-body">
                    <div class="mb-2">
                        <div class="small text-muted">Current name:</div>
                        <div class="fw-semibold file-name-wrap" id="renameDirCurrentName"></div>
                    </div>

                    <label class="form-label" for="renameDirNewName">New name</label>
                    <input type="text" class="form-control" name="newName" id="renameDirNewName" autocomplete="off" required>

                    <input type="hidden" name="path" id="renameDirPath" value="">
                    <input type="hidden" name="returnPath" id="renameDirReturnPath" value="">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Rename</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Override Media Info Modal -->
<div class="modal fade" id="overrideMediaInfoModal" tabindex="-1" aria-labelledby="overrideMediaInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="overrideMediaInfoModalLabel">Override Media Info</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <div class="small text-muted">Target:</div>
                    <div class="fw-semibold file-name-wrap" id="overrideMediaInfoTargetName"></div>
                </div>

                <div class="alert alert-danger d-none" id="overrideMediaInfoError"></div>
                <div class="alert alert-success d-none" id="overrideMediaInfoSuccess"></div>

                <input type="hidden" id="overrideMediaInfoPath" value="">

                <div class="mb-3">
                    <label for="overrideMediaInfoTitle" class="form-label">Title</label>
                    <input type="text" class="form-control" id="overrideMediaInfoTitle" autocomplete="off">
                </div>
                <div class="mb-0">
                    <label for="overrideMediaInfoYear" class="form-label">Year</label>
                    <input type="number" class="form-control" id="overrideMediaInfoYear" inputmode="numeric" min="1000" max="9999" placeholder="Optional">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="overrideMediaInfoSaveBtn">Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Video Info Modal -->
<div class="modal fade" id="videoInfoModal" tabindex="-1" aria-labelledby="videoInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="videoInfoModalLabel">Video Info</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted text-break mb-1 file-name-wrap" id="videoInfoFileName"></div>
                <div id="videoInfoBody"></div>
            </div>
        </div>
    </div>
</div>

<!-- Local Media Player Modal -->
<div class="modal fade media-modal" id="mediaPlayerModal" tabindex="-1" aria-labelledby="mediaPlayerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-dark">
            <div class="modal-header border-0 py-2">
                <div class="d-flex flex-wrap align-items-center gap-2 file-name-wrap">
                    <h6 class="modal-title text-white file-name-wrap" id="mediaPlayerModalLabel">Media Player</h6>
                    <span id="mediaPlaybackMode" class="badge" role="status" hidden></span>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="media-container">
                    <video id="mediaPlayer" playsinline controls>
                        Your browser does not support HTML5 media.
                    </video>
                </div>
                <div class="alert alert-danger d-none mt-2 mb-0" id="mediaPlaybackError" role="alert"></div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let player = null;
    let gesturesInitialized = false;
    let currentMediaPath = null;
    let currentMediaType = 'video';
    let timeUpdateTimeout = null;
    let isMediaReadyForSave = false; // Prevent saving 0.00s before progress has been restored
    let currentMediaProgressRequest = null;
    let currentMediaName = '';
    let currentPlaybackMode = 'idle';
    let playbackModeTimer = null;
    let activeTranscodeSessionId = null;
    let hlsInstance = null;
    let playbackRequestId = 0;
    let directFallbackAttempted = false;
    let playbackAbortController = null;
    let seekSequence = 0;
    let seekNotifyTimer = null;
    let holdSpeedRestoreValue = 1;
    let holdSpeedTimeout = null;
    let holdToSpeedActive = false;
    let holdSpeedIndicatorEl = null;
    let gesturePointerId = null;
    let gestureStartX = 0;
    let gestureStartY = 0;
    let gestureMoved = false;
    let suppressNextClick = false;
    let pendingToggleTimeout = null;
    let pressOutlivedTapWindow = false;

    const mediaModalElement = document.getElementById('mediaPlayerModal');
    const mediaElement = document.getElementById('mediaPlayer');
    const modalTitle = document.getElementById('mediaPlayerModalLabel');
    const mediaPlaybackError = document.getElementById('mediaPlaybackError');
    const playbackBadge = document.getElementById('mediaPlaybackMode');
    
    // Initialize Bootstrap modal only after DOM is ready and Bootstrap is loaded
    let mediaModal = null;
    if (typeof bootstrap !== 'undefined') {
        mediaModal = new bootstrap.Modal(mediaModalElement);
    } else {
        console.error('Bootstrap is not loaded');
        return;
    }
    
    const SEEK_TIME = 10; // seconds
    const SAVE_INTERVAL = 5000; // 5 seconds
    const HOLD_TO_SPEED_RATE = 2;
    const HOLD_TO_SPEED_DELAY = 250;
    const DOUBLE_TAP_DELAY = 300;
    const SIDE_ZONE_RATIO = 0.35; // must match .seek-zone width in custom.css
    const MOVE_CANCEL_THRESHOLD = 12; // px of drift before a press stops counting as hold/tap
    const HLS_MIME_TYPE = 'application/vnd.apple.mpegurl';

    // Browser media MIME types mapping
    const mimeTypes = {
        'mp4': 'video/mp4', 'm4v': 'video/mp4', 'webm': 'video/webm',
        'mov': 'video/quicktime', 'mkv': 'video/x-matroska', 'avi': 'video/x-msvideo',
        'mp3': 'audio/mpeg', 'm4a': 'audio/mp4', 'm4b': 'audio/mp4', 'aac': 'audio/aac',
        'wav': 'audio/wav', 'flac': 'audio/flac', 'oga': 'audio/ogg', 'opus': 'audio/ogg',
        'weba': 'audio/webm'
    };

    function guessMimeType(mediaName, mediaType) {
        const ext = String(mediaName || '').split('.').pop().toLowerCase();
        if (ext === 'ogg') {
            return mediaType === 'audio' ? 'audio/ogg' : 'video/ogg';
        }
        return mimeTypes[ext] || (mediaType === 'audio' ? 'audio/mpeg' : 'video/mp4');
    }

    function mimeTypeWithCodecs(mimeType, codecs) {
        let codecList = '';
        if (Array.isArray(codecs)) {
            codecList = codecs.join(',');
        } else if (codecs && typeof codecs === 'object') {
            codecList = Object.values(codecs).filter(Boolean).join(',');
        } else {
            codecList = String(codecs || '').trim();
        }
        if (!codecList || /;\s*codecs\s*=/i.test(mimeType)) {
            return mimeType;
        }
        return mimeType + '; codecs="' + codecList.replace(/["\\]/g, '') + '"';
    }

    function browserPlaybackCapabilities() {
        const nativeHls = mediaElement.canPlayType(HLS_MIME_TYPE) !== ''
            || mediaElement.canPlayType('application/x-mpegURL') !== '';
        const hevcTypes = [
            'video/mp4; codecs="hvc1"',
            'video/mp4; codecs="hev1"',
            'video/mp4; codecs="hvc1.1.6.L93.B0"'
        ];
        const hevc = hevcTypes.some((type) => mediaElement.canPlayType(type) !== '')
            || (typeof MediaSource !== 'undefined'
                && typeof MediaSource.isTypeSupported === 'function'
                && hevcTypes.some((type) => MediaSource.isTypeSupported(type)));
        const hdr = hevc && nativeHls && typeof window.matchMedia === 'function'
            && (window.matchMedia('(dynamic-range: high)').matches
                || window.matchMedia('(video-dynamic-range: high)').matches);

        return { hevc, hdr, nativeHls };
    }

    function destroyHlsInstance() {
        if (!hlsInstance) return;
        hlsInstance.destroy();
        hlsInstance = null;
    }

    function showPlaybackError(message = '', severity = 'danger') {
        if (!mediaPlaybackError) return;
        mediaPlaybackError.textContent = message;
        mediaPlaybackError.classList.toggle('d-none', !message);
        mediaPlaybackError.classList.toggle('alert-warning', Boolean(message) && severity === 'warning');
        mediaPlaybackError.classList.toggle('alert-danger', !message || severity !== 'warning');
    }

    function stopTranscodeSession(sessionId, useBeacon = false) {
        if (!sessionId) return Promise.resolve();

        const payload = JSON.stringify({ sessionId });
        if (useBeacon && navigator.sendBeacon) {
            const body = new Blob([payload], { type: 'application/json' });
            if (navigator.sendBeacon('/file-index/transcode/stop', body)) {
                return Promise.resolve();
            }
        }

        return fetch('/file-index/transcode/stop', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: payload,
            keepalive: true
        }).then(() => undefined).catch((error) => {
            console.warn('Failed to stop transcode session', error);
        });
    }

    function setPlaybackMode(mode, session = {}) {
        clearTimeout(playbackModeTimer);
        currentPlaybackMode = mode;
        const hlsMode = session.hardwareFailed ? 'software-transcode' : session.actualMode || session.mode;
        const awaitingWorker = hlsMode === 'hardware-transcode' && !session.actualMode;
        const labels = {
            'checking': ['Checking media…', 'secondary'],
            'direct': ['Native playback', 'success'],
            'loading-hls': ['Starting HLS…', 'secondary'],
            'hls': ['HLS', 'info'],
            'remux': ['HLS · Remux', 'info'],
            'audio-transcode': ['HLS · Audio transcoding · Soft (AAC)', 'info'],
            'hardware-transcode': awaitingWorker
                ? ['HLS · Checking hardware…', 'secondary']
                : ['HLS · Transcoding · Hardware (RKMPP)', 'success'],
            'hybrid-transcode': ['HLS · Transcoding · Soft decode / Hardware encode', 'info'],
            'software-transcode': ['HLS · Transcoding · Soft (libx264)', 'warning'],
            'error': ['Playback failed', 'danger'],
            'idle': ['', 'secondary']
        };
        const [label, color] = mode === 'hls' ? labels[hlsMode] || labels.hls : labels[mode];
        playbackBadge.textContent = label;
        playbackBadge.className = 'badge text-wrap text-bg-' + color;
        playbackBadge.hidden = !label;

        if (mode === 'hls' && (hlsMode === 'hardware-transcode' || hlsMode === 'hybrid-transcode')) {
            playbackModeTimer = setTimeout(checkHardwareMode, 750, activeTranscodeSessionId, session.actualMode);
        }
    }

    async function checkHardwareMode(sessionId, previousMode) {
        if (!sessionId || sessionId !== activeTranscodeSessionId) return;
        try {
            const response = await fetch('/file-index/transcode/status?modeOnly=1&sessionId=' + encodeURIComponent(sessionId), {
                signal: playbackAbortController?.signal
            });
            if (response.status === 404) return;
            const { session } = await response.json();
            if (sessionId !== activeTranscodeSessionId) return;
            if (session?.hardwareFailed || (session?.actualMode && session.actualMode !== previousMode)) {
                setPlaybackMode('hls', session);
                return;
            }
        } catch (error) {
            // A missed status update must not interrupt playback.
        }
        if (sessionId === activeTranscodeSessionId) {
            playbackModeTimer = setTimeout(checkHardwareMode, previousMode ? 5000 : 1000, sessionId, previousMode);
        }
    }

    function failPlayback(message) {
        const sessionId = activeTranscodeSessionId;
        activeTranscodeSessionId = null;
        setPlaybackMode('error');
        destroyHlsInstance();
        void stopTranscodeSession(sessionId);
        showPlaybackError(message);
    }

    function releaseCurrentPlayback(useBeacon = false) {
        playbackRequestId++;
        if (playbackAbortController) playbackAbortController.abort();
        playbackAbortController = null;
        clearTimeout(seekNotifyTimer);
        setPlaybackMode('idle');
        destroyHlsInstance();

        const sessionId = activeTranscodeSessionId;
        activeTranscodeSessionId = null;
        return stopTranscodeSession(sessionId, useBeacon);
    }

    async function getPlaybackPlan(path) {
        const response = await fetch('/file-index/playback-plan?path=' + encodeURIComponent(path), {
            method: 'GET',
            signal: playbackAbortController ? playbackAbortController.signal : undefined,
            headers: { 'Accept': 'application/json' }
        });
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload || payload.ok === false) {
            throw new Error(payload && payload.error
                ? String(payload.error)
                : 'Failed to inspect media (' + response.status + ')');
        }
        return payload.plan || payload;
    }

    function setDirectSource(path, mediaName, mediaType, mimeType) {
        setPlaybackMode('direct');
        destroyHlsInstance();
        player.source = {
            type: mediaType,
            title: mediaName,
            sources: [{
                src: '/file-index/stream?path=' + encodeURIComponent(path),
                type: mimeType,
            }],
        };
    }

    async function startHlsPlayback(path, mediaName, requestId) {
        const capabilities = browserPlaybackCapabilities();
        if (!capabilities.nativeHls
            && (typeof Hls === 'undefined' || typeof Hls.isSupported !== 'function' || !Hls.isSupported())) {
            throw new Error('This browser cannot play HLS streams.');
        }

        setPlaybackMode('loading-hls');
        destroyHlsInstance();
        const previousSessionId = activeTranscodeSessionId;
        activeTranscodeSessionId = null;
        void stopTranscodeSession(previousSessionId);
        const savedTime = await (currentMediaProgressRequest || getSavedMediaTime(path));
        if (requestId !== playbackRequestId || currentMediaPath !== path) return;
        const startTime = Number.isFinite(savedTime) ? Math.max(0, savedTime) : 0;

        const response = await fetch('/file-index/transcode/start', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                path,
                client: capabilities,
                startTime
            })
        });
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload || payload.ok === false) {
            throw new Error(payload && payload.error
                ? String(payload.error)
                : 'Failed to start transcoding (' + response.status + ')');
        }

        const sessionId = payload.sessionId || (payload.session && payload.session.id) || '';
        const playlistUrl = payload.playlistUrl || (payload.playlist && payload.playlist.url) || '';
        if (!sessionId || !playlistUrl) {
            throw new Error('The transcoder returned an incomplete playback session.');
        }
        if (requestId !== playbackRequestId || currentMediaPath !== path) {
            void stopTranscodeSession(sessionId);
            return;
        }

        activeTranscodeSessionId = sessionId;
        seekSequence = 0;
        setPlaybackMode('hls', payload.session || payload);
        if (payload.warning) {
            showPlaybackError(String(payload.warning), 'warning');
        }

        if (capabilities.nativeHls) {
            player.source = {
                type: 'video',
                title: mediaName,
                sources: [{ src: playlistUrl, type: HLS_MIME_TYPE }],
            };
            return;
        }

        if (player.type === 'audio') {
            player.source = { type: 'video', title: mediaName, sources: [{ src: playlistUrl, type: HLS_MIME_TYPE }] };
        }
        // Plyr replaces its media node whenever player.source changes.
        const playbackMedia = player.media || mediaElement;
        playbackMedia.pause();
        playbackMedia.removeAttribute('src');
        playbackMedia.querySelectorAll('source').forEach((source) => source.remove());
        playbackMedia.load();

        const instance = new Hls({
            enableWorker: true,
            backBufferLength: 90,
            startPosition: Number(payload.startTime) || 0,
            fragLoadPolicy: {
                ...Hls.DefaultConfig.fragLoadPolicy,
                default: {
                    ...Hls.DefaultConfig.fragLoadPolicy.default,
                    maxTimeToFirstByteMs: (Number(payload.segmentWaitSeconds) || 30) * 1000 + 5000
                }
            }
        });
        hlsInstance = instance;
        instance.on(Hls.Events.ERROR, function(_event, data) {
            if (!data || !data.fatal || instance !== hlsInstance) return;
            console.error('Fatal HLS playback error', data);
            failPlayback('HLS playback failed. Please try the file again.');
        });
        instance.loadSource(playlistUrl);
        instance.attachMedia(playbackMedia);
    }

    async function selectVideoSource(path, mediaName, requestId) {
        let plan;
        try {
            plan = await getPlaybackPlan(path);
        } catch (error) {
            // Keep the old direct-stream behaviour available if probing is temporarily unavailable.
            console.warn('Playback plan unavailable; trying direct playback', error);
            if (requestId === playbackRequestId && currentMediaPath === path) {
                setDirectSource(path, mediaName, 'video', guessMimeType(mediaName, 'video'));
            }
            return;
        }

        if (requestId !== playbackRequestId || currentMediaPath !== path) return;

        const source = plan.source || {};
        const mimeType = String(source.mime || plan.mime || guessMimeType(mediaName, 'video'));
        const codecs = source.codecs !== undefined ? source.codecs : plan.codecs;
        const browserSupport = mediaElement.canPlayType(mimeTypeWithCodecs(mimeType, codecs));
        const serverAllowsDirect = plan.directSupportedHint !== false
            && source.directSupportedHint !== false;

        if (browserSupport !== '' && serverAllowsDirect) {
            setDirectSource(path, mediaName, 'video', mimeTypeWithCodecs(mimeType, codecs));
            return;
        }

        await startHlsPlayback(path, mediaName, requestId);
    }

    // --- Backend media progress helpers ---
    async function saveMediaTime(path, time, duration) {
        if (!path) return;
        // Prevent overwriting valid saved time with 0 if media hasn't started/restored properly yet
        if (!isMediaReadyForSave && time < 1) {
            return;
        }

        try {
            await fetch('/file-index/video-progress', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    path: path,
                    time: Number(time) || 0,
                    duration: Number(duration) || 0,
                }),
            });
        } catch (e) {
            console.error("Failed to save media time to backend", e);
        }
    }

    async function getSavedMediaTime(path) {
        if (!path) return 0;

        try {
            const url = '/file-index/video-progress?path=' + encodeURIComponent(path);
            const response = await fetch(url, { method: 'GET' });
            if (!response.ok) return 0;

            const payload = await response.json();
            if (!payload || !payload.ok) return 0;

            return parseFloat(payload.time || 0);
        } catch (e) {
            console.error("Failed to get media time from backend", e);
            return 0;
        }
    }

    function restoreSavedMediaTimeAsync(pathForRequest) {
        if (!pathForRequest) {
            return;
        }

        const progressRequest = currentMediaProgressRequest || getSavedMediaTime(pathForRequest);

        void progressRequest.then((savedTime) => {
            if (!player || currentMediaPath !== pathForRequest) {
                return;
            }
            if (!Number.isFinite(savedTime) || savedTime <= 0) {
                return;
            }

            const currentTime = Number(player.currentTime) || 0;
            if (currentTime > 0) {
                return;
            }

            const duration = Number(player.duration) || 0;
            const boundedTime = duration > 0
                ? Math.max(0, Math.min(duration, savedTime))
                : Math.max(0, savedTime);
            player.currentTime = boundedTime;
        });
    }

    async function loadMediaProgressForFileList() {
        const progressRows = Array.from(document.querySelectorAll('[data-media-progress-path]'));
        if (!progressRows.length) return;

        const paths = progressRows
            .map((row) => row.dataset.mediaProgressPath || '')
            .filter((value) => value);

        if (!paths.length) return;

        try {
            const params = new URLSearchParams();
            for (const path of paths) {
                params.append('paths[]', path);
            }

            const response = await fetch('/file-index/video-progress/list?' + params.toString(), {
                method: 'GET',
            });
            if (!response.ok) return;

            const payload = await response.json();
            if (!payload || !payload.ok || !payload.progress) return;

            for (const row of progressRows) {
                const path = row.dataset.mediaProgressPath || '';
                const progress = payload.progress[path];
                if (!progress) continue;

                const percent = Math.max(0, Math.min(100, Number(progress.percent) || 0));
                if (percent <= 0) continue;

                const percentEl = row.querySelector('.file-media-progress-percent');
                if (percentEl) {
                    percentEl.textContent = percent.toFixed(0) + '%';
                }
                row.classList.remove('d-none');
            }
        } catch (e) {
            console.error('Failed to load file list media progress', e);
        }
    }

    // Create gesture overlay HTML (visual only, pointer-events: none)
    function createGestureOverlayHTML() {
        return `
            <div class="seek-zone seek-zone-left" id="seekZoneLeft">
                <div class="seek-indicator" id="seekIndicatorLeft">
                    <svg viewBox="0 0 24 24"><path d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/></svg>
                    <span>10s</span>
                </div>
            </div>
            <div class="seek-zone seek-zone-right" id="seekZoneRight">
                <div class="seek-indicator" id="seekIndicatorRight">
                    <svg viewBox="0 0 24 24"><path d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z" transform="scale(-1 1) translate(-24 0)"/></svg>
                    <span>10s</span>
                </div>
            </div>
            <div class="hold-speed-indicator" id="holdSpeedIndicator">
                <span>2x</span>
                <svg viewBox="0 0 24 24"><path d="M4 5v14l8-7-8-7zm9 0v14l8-7-8-7z"/></svg>
            </div>
        `;
    }

    // Show ripple effect
    function showRipple(element, e) {
        const ripple = document.createElement('div');
        ripple.className = 'seek-ripple';
        const rect = element.getBoundingClientRect();
        const x = (e.clientX || (e.changedTouches && e.changedTouches[0].clientX) || rect.width / 2) - rect.left;
        const y = (e.clientY || (e.changedTouches && e.changedTouches[0].clientY) || rect.height / 2) - rect.top;
        ripple.style.left = x + 'px';
        ripple.style.top = y + 'px';
        ripple.style.width = '50px';
        ripple.style.height = '50px';
        ripple.style.marginLeft = '-25px';
        ripple.style.marginTop = '-25px';
        element.appendChild(ripple);
        setTimeout(() => ripple.remove(), 400);
    }

    // Show seek indicator
    function showSeekIndicator(indicator) {
        indicator.classList.remove('show');
        void indicator.offsetWidth; // Trigger reflow
        indicator.classList.add('show');
        setTimeout(() => indicator.classList.remove('show'), 500);
    }

    function seekTo(time) {
        player.currentTime = time;
        // A second touch can change the target while Safari is already seeking.
        notifyHlsSeek(time);
    }

    function seekVideo(seconds) {
        if (player) {
            const newTime = player.currentTime + seconds;
            seekTo(Math.max(0, Math.min(player.duration || Infinity, newTime)));
        }
    }

    function startHoldToSpeed() {
        if (!player || holdToSpeedActive) return;
        holdSpeedRestoreValue = player.speed || 1;
        player.speed = HOLD_TO_SPEED_RATE;
        holdToSpeedActive = true;
        if (holdSpeedIndicatorEl) {
            holdSpeedIndicatorEl.classList.add('active');
        }
    }

    function stopHoldToSpeed() {
        if (!player || !holdToSpeedActive) return;
        player.speed = holdSpeedRestoreValue;
        holdToSpeedActive = false;
        if (holdSpeedIndicatorEl) {
            holdSpeedIndicatorEl.classList.remove('active');
        }
    }

    function clearHoldToSpeedTimeout() {
        if (holdSpeedTimeout) {
            clearTimeout(holdSpeedTimeout);
            holdSpeedTimeout = null;
        }
    }

    function clearPendingToggle() {
        if (pendingToggleTimeout) {
            clearTimeout(pendingToggleTimeout);
            pendingToggleTimeout = null;
        }
    }

    function togglePlayPause() {
        if (!player) return;
        if (typeof player.togglePlay === 'function') {
            player.togglePlay();
            return;
        }
        if (player.paused) {
            player.play();
        } else {
            player.pause();
        }
    }

    function cancelActiveGesture() {
        clearHoldToSpeedTimeout();
        clearPendingToggle();
        stopHoldToSpeed();
        gesturePointerId = null;
        suppressNextClick = false;
    }

    // Unified gesture layer: one pointer-events surface over video only.
    // Press-and-hold (mouse or touch) anywhere -> 2x while held.
    // Double tap/click on the left/right third -> seek -+10s.
    // Single tap/click anywhere -> play/pause. In the side zones the toggle waits
    // out the double-tap window so it never fires on the way to a seek.
    function setupVideoGestures() {
        const plyrContainer = player && player.elements && player.elements.container
            ? player.elements.container
            : document.querySelector('.plyr');

        if (!plyrContainer || gesturesInitialized) return;

        plyrContainer.insertAdjacentHTML('beforeend', createGestureOverlayHTML());
        gesturesInitialized = true;

        const seekZoneLeft = document.getElementById('seekZoneLeft');
        const seekZoneRight = document.getElementById('seekZoneRight');
        const seekIndicatorLeft = document.getElementById('seekIndicatorLeft');
        const seekIndicatorRight = document.getElementById('seekIndicatorRight');
        holdSpeedIndicatorEl = document.getElementById('holdSpeedIndicator');

        let lastTapTime = 0;
        let lastTapZone = null;

        function isGestureTarget(target) {
            if (currentMediaType !== 'video') return false;
            if (!target || !target.closest) return false;
            if (target.closest('.plyr__controls') || target.closest('.plyr__control') || target.closest('.plyr__menu')) return false;
            return true;
        }

        function getTapZone(clientX) {
            const rect = plyrContainer.getBoundingClientRect();
            if (!rect.width) return 'middle';
            const ratio = (clientX - rect.left) / rect.width;
            if (ratio < SIDE_ZONE_RATIO) return 'left';
            if (ratio > 1 - SIDE_ZONE_RATIO) return 'right';
            return 'middle';
        }

        plyrContainer.addEventListener('pointerdown', function (e) {
            if (e.button !== 0) return;
            if (gesturePointerId !== null) {
                // Second finger down: this is a multi-touch gesture, not a hold
                cancelActiveGesture();
                return;
            }
            if (!isGestureTarget(e.target)) return;
            if (plyrContainer.classList.contains('plyr--settings-active')) return;

            gesturePointerId = e.pointerId;
            gestureStartX = e.clientX;
            gestureStartY = e.clientY;
            gestureMoved = false;
            suppressNextClick = false;
            pressOutlivedTapWindow = false;

            // A new press supersedes a toggle still waiting out the double-tap window,
            // so a second tap (seek) or a hold (2x) never gets a stray play/pause first.
            clearPendingToggle();

            clearHoldToSpeedTimeout();
            holdSpeedTimeout = setTimeout(() => {
                holdSpeedTimeout = null;
                // Past this point the press is a hold, never a tap — even when 2x stays
                // off because the video is paused, releasing must not toggle playback.
                pressOutlivedTapWindow = true;
                if (player && !player.paused) {
                    startHoldToSpeed();
                }
            }, HOLD_TO_SPEED_DELAY);
        });

        window.addEventListener('pointermove', function (e) {
            if (e.pointerId !== gesturePointerId || gestureMoved) return;
            if (Math.abs(e.clientX - gestureStartX) > MOVE_CANCEL_THRESHOLD
                || Math.abs(e.clientY - gestureStartY) > MOVE_CANCEL_THRESHOLD) {
                gestureMoved = true;
                if (!holdToSpeedActive) {
                    // Drifted before the hold kicked in: treat as drag/scroll, not a gesture
                    clearHoldToSpeedTimeout();
                }
            }
        });

        window.addEventListener('pointerup', function (e) {
            if (e.pointerId !== gesturePointerId) return;
            gesturePointerId = null;
            clearHoldToSpeedTimeout();
            const wasHold = holdToSpeedActive || pressOutlivedTapWindow;
            stopHoldToSpeed();
            // The browser still fires a click after a hold or a drag; only a short,
            // stationary press counts as a tap and is allowed to reach play/pause.
            if (wasHold || gestureMoved) {
                suppressNextClick = true;
            }
            pressOutlivedTapWindow = false;
        });

        window.addEventListener('pointercancel', function (e) {
            if (e.pointerId !== gesturePointerId) return;
            cancelActiveGesture();
        });

        // Long-press on Android fires contextmenu; keep it from interrupting the hold.
        // Right-click (button 2) never starts a gesture, so the normal menu still works.
        plyrContainer.addEventListener('contextmenu', function (e) {
            if (holdToSpeedActive || holdSpeedTimeout) {
                e.preventDefault();
            }
        });

        plyrContainer.addEventListener('click', function (e) {
            if (!isGestureTarget(e.target)) return;
            if (plyrContainer.classList.contains('plyr--settings-active')) return;

            // We own play/pause across the whole surface (Plyr's clickToPlay is off),
            // so every click below is consumed here.
            e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();

            if (suppressNextClick) {
                suppressNextClick = false;
                return;
            }

            const zone = getTapZone(e.clientX);

            // Middle has no double-tap action, so toggling right away keeps it snappy.
            if (zone === 'middle') {
                lastTapZone = null;
                togglePlayPause();
                return;
            }

            const now = Date.now();
            if (lastTapZone === zone && now - lastTapTime < DOUBLE_TAP_DELAY) {
                clearPendingToggle();
                seekVideo(zone === 'left' ? -SEEK_TIME : SEEK_TIME);
                const zoneEl = zone === 'left' ? seekZoneLeft : seekZoneRight;
                const indicator = zone === 'left' ? seekIndicatorLeft : seekIndicatorRight;
                if (zoneEl) showRipple(zoneEl, e);
                if (indicator) showSeekIndicator(indicator);
                lastTapTime = now; // keep the window open so extra taps chain more seeks
                return;
            }

            lastTapTime = now;
            lastTapZone = zone;
            // Lone tap in a seek zone: toggle, but only once the double-tap window
            // closes without a second tap turning this into a seek.
            clearPendingToggle();
            pendingToggleTimeout = setTimeout(function () {
                pendingToggleTimeout = null;
                togglePlayPause();
            }, DOUBLE_TAP_DELAY);
        }, true);

        plyrContainer.addEventListener('dblclick', function (e) {
            if (!isGestureTarget(e.target)) return;
            e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();
        }, true);
    }
    
    // RangeTouch (inside Plyr) seeks on touchstart, before a system swipe can
    // cancel the touch. Own timeline touches and commit only on a valid release.
    function setupProgressTouchGestures() {
        let gesture = null;
        const touchOptions = { capture: true, passive: false };

        function seekInput(target) {
            return target && target.closest ? target.closest('input[data-plyr="seek"]') : null;
        }

        function blockTouch(e) {
            if (e.cancelable) e.preventDefault();
            e.stopImmediatePropagation();
        }

        function updatePreview(input, fraction) {
            input.value = String(fraction * 100);
            input.style.setProperty('--value', (fraction * 100) + '%');
        }

        function cancelTouchSeek() {
            if (gesture && gesture.input.isConnected && player && player.duration > 0) {
                updatePreview(gesture.input, player.currentTime / player.duration);
            }
            gesture = null;
        }

        function movedVertically(touch) {
            const dx = Math.abs(touch.clientX - gesture.startX);
            const dy = Math.abs(touch.clientY - gesture.startY);
            return dy > MOVE_CANCEL_THRESHOLD && dy >= dx;
        }

        function seekFraction(input, clientX) {
            const rect = input.getBoundingClientRect();
            return rect.width > 0 ? Math.max(0, Math.min(1, (clientX - rect.left) / rect.width)) : null;
        }

        // Delegate from the modal because changing source recreates Plyr's controls.
        mediaModalElement.addEventListener('touchstart', function (e) {
            const input = seekInput(e.target);
            if (!input) return;
            blockTouch(e);
            cancelTouchSeek();
            if (e.touches.length !== 1 || input.disabled || !player) return;
            const touch = e.changedTouches[0];
            gesture = {
                id: touch.identifier, input, media: player.media,
                startX: touch.clientX, startY: touch.clientY
            };
        }, touchOptions);

        mediaModalElement.addEventListener('touchmove', function (e) {
            if (!seekInput(e.target)) return;
            // Also block orphaned events after blur/cancel so RangeTouch cannot seek.
            blockTouch(e);
            if (!gesture) return;
            const touch = Array.from(e.changedTouches).find(t => t.identifier === gesture.id);
            if (!touch) return;
            if (e.touches.length !== 1 || movedVertically(touch)) {
                cancelTouchSeek();
                return;
            }
            if (Math.abs(touch.clientX - gesture.startX) > MOVE_CANCEL_THRESHOLD) {
                const fraction = seekFraction(gesture.input, touch.clientX);
                if (fraction !== null) updatePreview(gesture.input, fraction);
            }
        }, touchOptions);

        mediaModalElement.addEventListener('touchend', function (e) {
            if (!seekInput(e.target)) return;
            blockTouch(e);
            if (!gesture) return;
            const touch = Array.from(e.changedTouches).find(t => t.identifier === gesture.id);
            if (!touch) return;
            const input = gesture.input;
            const valid = e.touches.length === 0 && !movedVertically(touch)
                && input.isConnected && !input.disabled && player
                && player.media === gesture.media && player.elements.inputs.seek === input;
            cancelTouchSeek();
            if (!valid || !Number.isFinite(player.duration) || player.duration <= 0) return;
            const fraction = seekFraction(input, touch.clientX);
            if (fraction === null) return;
            seekTo(fraction * player.duration);
            updatePreview(input, fraction);
        }, touchOptions);

        mediaModalElement.addEventListener('touchcancel', function (e) {
            if (seekInput(e.target)) blockTouch(e);
            cancelTouchSeek();
        }, touchOptions);
        mediaModalElement.addEventListener('pointerdown', function (e) {
            // Stop the native range default as well as RangeTouch's touch handlers.
            if (e.pointerType === 'touch' && seekInput(e.target) && e.cancelable) e.preventDefault();
        }, true);
        document.addEventListener('touchstart', function (e) {
            // The second finger may land outside the player entirely.
            if (e.touches.length > 1) cancelTouchSeek();
        }, true);
        window.addEventListener('pointercancel', function (e) {
            if (e.pointerType === 'touch') cancelTouchSeek();
        }, true);
        window.addEventListener('blur', cancelTouchSeek);
        window.addEventListener('pagehide', cancelTouchSeek);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) cancelTouchSeek();
        });
        mediaModalElement.addEventListener('hidden.bs.modal', cancelTouchSeek);
        mediaModalElement.addEventListener('emptied', cancelTouchSeek, true);
        mediaModalElement.addEventListener('loadstart', cancelTouchSeek, true);
    }

    // Initialize Plyr ONCE
    function initPlyr() {
        if (player || typeof Plyr === 'undefined') return;
        
        player = new Plyr(mediaElement, {
            controls: [
                'play-large', 'play', 'progress', 'current-time', 'duration', 'mute', 
                'volume', 'settings', 'pip', 'fullscreen'
            ],
            settings: ['quality', 'speed'],
            speed: { selected: 1, options: [0.5, 0.75, 1, 1.25, 1.5, 2] },
            keyboard: { focused: true, global: true },
            seekTime: SEEK_TIME,
            clickToPlay: false, // handled by the gesture layer so taps can't double-toggle
            disableContextMenu: false
        });
        
        player.on('ready', function() {
            setupVideoGestures();
        });

        player.on('loadedmetadata', function() {
            isMediaReadyForSave = true;
            restoreSavedMediaTimeAsync(currentMediaPath);
        });

        player.on('timeupdate', function() {
            if (isMediaReadyForSave && !timeUpdateTimeout) {
                timeUpdateTimeout = setTimeout(() => {
                    void saveMediaTime(currentMediaPath, player.currentTime, player.duration);
                    timeUpdateTimeout = null;
                }, SAVE_INTERVAL);
            }
        });
    }
    
    // Initialize on load
    initPlyr();
    setupProgressTouchGestures();
    void loadMediaProgressForFileList();
        
    // Stop media and save final progress when modal closes
    mediaModalElement.addEventListener('hidden.bs.modal', function() {
        if (player) {
            cancelActiveGesture();
            clearTimeout(timeUpdateTimeout);
            timeUpdateTimeout = null;
            if (isMediaReadyForSave) {
                void saveMediaTime(currentMediaPath, player.currentTime, player.duration);
            }
            player.pause();
            void releaseCurrentPlayback(true);
            isMediaReadyForSave = false;
            currentMediaPath = null;
            currentMediaName = '';
            currentMediaType = 'video';
            currentMediaProgressRequest = null;
            directFallbackAttempted = false;
            showPlaybackError('');
        }
    });

    // canPlayType() is deliberately conservative but not infallible. If a source that
    // looked playable still fails at runtime, retry it through the transcoder once.
    mediaModalElement.addEventListener('error', function(event) {
        // Plyr supplies one <source>. A load failure can fire on that child alone.
        const failedMedia = event.target.tagName === 'SOURCE' ? event.target.parentElement : event.target;
        if (!player || failedMedia !== player.media) return;
        if (currentPlaybackMode === 'hls') {
            failPlayback('HLS playback failed. Please try the file again.');
            return;
        }
        if (currentMediaType === 'audio' && currentPlaybackMode === 'direct') {
            failPlayback('Audio playback failed. Please try the file again.');
            return;
        }
        if (currentMediaType !== 'video'
            || currentPlaybackMode !== 'direct'
            || directFallbackAttempted
            || !currentMediaPath) {
            return;
        }

        directFallbackAttempted = true;
        const path = currentMediaPath;
        const mediaName = currentMediaName;
        const requestId = playbackRequestId;
        const failedAt = player ? Number(player.currentTime) || 0 : 0;
        if (isMediaReadyForSave && player) {
            void saveMediaTime(path, player.currentTime, player.duration);
        }
        if (failedAt > 0) {
            currentMediaProgressRequest = Promise.resolve(failedAt);
        }
        void startHlsPlayback(path, mediaName, requestId).catch((error) => {
            console.error('Direct playback and HLS fallback both failed', error);
            if (requestId === playbackRequestId && currentMediaPath === path) {
                failPlayback(error && error.message ? error.message : 'Unable to play this video.');
            }
        });
    }, true);

    window.addEventListener('pagehide', function() {
        void releaseCurrentPlayback(true);
    });

    mediaModalElement.addEventListener('seeking', function(event) {
        if (!player || event.target !== player.media) return;
        notifyHlsSeek(Number(player.currentTime));
    }, true);

    function notifyHlsSeek(time) {
        if (currentPlaybackMode !== 'hls' || !activeTranscodeSessionId) return;
        if (!Number.isFinite(time) || time < 0) return;
        clearTimeout(seekNotifyTimer);
        const sessionId = activeTranscodeSessionId;
        const sequence = ++seekSequence;
        seekNotifyTimer = setTimeout(() => {
            if (sessionId !== activeTranscodeSessionId) return;
            void fetch('/file-index/transcode/seek', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ sessionId, sequence, time })
            }).catch((error) => console.warn('Unable to prioritize seek', error));
        }, 100);
    }
    
    // Handle local video and audio play button clicks
    document.addEventListener('click', function(e) {
        const playBtn = e.target.closest('.btn-play-media');
        if (!playBtn) return;

        const nextMediaPath = playBtn.dataset.mediaPath;
        const nextMediaType = playBtn.dataset.mediaType === 'audio' ? 'audio' : 'video';
        const mediaName = playBtn.dataset.mediaName;

        if (!nextMediaPath || !mediaName) return;

        if (player && currentMediaPath && isMediaReadyForSave) {
            void saveMediaTime(currentMediaPath, player.currentTime, player.duration);
        }
        if (player) {
            player.pause();
        }
        void releaseCurrentPlayback();

        currentMediaPath = nextMediaPath;
        currentMediaType = nextMediaType;
        currentMediaName = mediaName;
        directFallbackAttempted = false;
        showPlaybackError('');
        const requestId = ++playbackRequestId;
        playbackAbortController = new AbortController();

        currentMediaProgressRequest = getSavedMediaTime(currentMediaPath);

        initPlyr();
        
        isMediaReadyForSave = false;

        modalTitle.textContent = mediaName;
        mediaModalElement.classList.toggle('audio-mode', currentMediaType === 'audio');

        if (currentMediaType === 'audio') {
            setDirectSource(
                currentMediaPath,
                mediaName,
                'audio',
                guessMimeType(mediaName, 'audio')
            );
        } else {
            setPlaybackMode('checking');
            void selectVideoSource(currentMediaPath, mediaName, requestId).catch((error) => {
                if (requestId === playbackRequestId && currentMediaPath === nextMediaPath) {
                    console.error('Failed to prepare video playback', error);
                    failPlayback(error && error.message ? error.message : 'Unable to prepare this video.');
                }
            });
        }

        if (mediaModal) {
            mediaModal.show();
        }
    });

    // --- Delete file modal ---
    const deleteModalElement = document.getElementById('deleteFileModal');
    const deleteFileNameEl = document.getElementById('deleteFileName');
    const deleteFilePathInput = document.getElementById('deleteFilePath');
    const deleteReturnPathInput = document.getElementById('deleteReturnPath');

    let deleteModal = null;
    if (deleteModalElement && typeof bootstrap !== 'undefined') {
        deleteModal = new bootstrap.Modal(deleteModalElement);
    }

    document.addEventListener('click', function(e) {
        const deleteBtn = e.target.closest('.btn-delete-file');
        if (!deleteBtn || !deleteModal) return;

        const filePath = deleteBtn.dataset.filePath || '';
        const fileName = deleteBtn.dataset.fileName || '';
        const returnPath = deleteBtn.dataset.returnPath || '';

        deleteFileNameEl.textContent = fileName;
        deleteFilePathInput.value = filePath;
        deleteReturnPathInput.value = returnPath;

        deleteModal.show();
    });

    // --- Delete directory modal ---
    const deleteDirModalElement = document.getElementById('deleteDirModal');
    const deleteDirNameEl = document.getElementById('deleteDirName');
    const deleteDirPathInput = document.getElementById('deleteDirPath');
    const deleteDirReturnPathInput = document.getElementById('deleteDirReturnPath');

    let deleteDirModal = null;
    if (deleteDirModalElement && typeof bootstrap !== 'undefined') {
        deleteDirModal = new bootstrap.Modal(deleteDirModalElement);
    }

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-delete-dir');
        if (!btn || !deleteDirModal) return;

        const dirPath = btn.dataset.dirPath || '';
        const dirName = btn.dataset.dirName || '';
        const returnPath = btn.dataset.returnPath || '';

        deleteDirNameEl.textContent = dirName;
        deleteDirPathInput.value = dirPath;
        deleteDirReturnPathInput.value = returnPath;

        deleteDirModal.show();
    });

    // --- Rename directory modal ---
    const renameDirModalElement = document.getElementById('renameDirModal');
    const renameDirCurrentNameEl = document.getElementById('renameDirCurrentName');
    const renameDirNewNameInput = document.getElementById('renameDirNewName');
    const renameDirPathInput = document.getElementById('renameDirPath');
    const renameDirReturnPathInput = document.getElementById('renameDirReturnPath');

    let renameDirModal = null;
    if (renameDirModalElement && typeof bootstrap !== 'undefined') {
        renameDirModal = new bootstrap.Modal(renameDirModalElement);
    }

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-rename-dir');
        if (!btn || !renameDirModal) return;

        const dirPath = btn.dataset.dirPath || '';
        const dirName = btn.dataset.dirName || '';
        const returnPath = btn.dataset.returnPath || '';

        renameDirCurrentNameEl.textContent = dirName;
        renameDirNewNameInput.value = dirName;
        renameDirPathInput.value = dirPath;
        renameDirReturnPathInput.value = returnPath;

        renameDirModal.show();
        setTimeout(() => renameDirNewNameInput && renameDirNewNameInput.focus(), 50);
    });

    // --- Override media info modal ---
    const overrideModalElement = document.getElementById('overrideMediaInfoModal');
    const overrideTargetNameEl = document.getElementById('overrideMediaInfoTargetName');
    const overridePathInput = document.getElementById('overrideMediaInfoPath');
    const overrideTitleInput = document.getElementById('overrideMediaInfoTitle');
    const overrideYearInput = document.getElementById('overrideMediaInfoYear');
    const overrideSaveBtn = document.getElementById('overrideMediaInfoSaveBtn');
    const overrideErrorEl = document.getElementById('overrideMediaInfoError');
    const overrideSuccessEl = document.getElementById('overrideMediaInfoSuccess');

    let overrideModal = null;
    if (overrideModalElement && typeof bootstrap !== 'undefined') {
        overrideModal = new bootstrap.Modal(overrideModalElement);
    }

    function setOverrideError(msg) {
        if (!overrideErrorEl) return;
        if (!msg) {
            overrideErrorEl.classList.add('d-none');
            overrideErrorEl.textContent = '';
            return;
        }
        overrideErrorEl.textContent = msg;
        overrideErrorEl.classList.remove('d-none');
    }

    function setOverrideSuccess(msg) {
        if (!overrideSuccessEl) return;
        if (!msg) {
            overrideSuccessEl.classList.add('d-none');
            overrideSuccessEl.textContent = '';
            return;
        }
        overrideSuccessEl.textContent = msg;
        overrideSuccessEl.classList.remove('d-none');
    }

    async function loadExistingNfo(path) {
        const url = '/file-index/nfo?path=' + encodeURIComponent(path);
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const data = await res.json().catch(() => null);
        if (!res.ok || !data || !data.ok) {
            let err = (data && data.error) ? data.error : '';
            if (!err) {
                const text = await res.text().catch(() => '');
                err = text ? text.slice(0, 300) : 'Failed to load existing NFO';
            }
            throw new Error(err);
        }
        return data;
    }

    async function saveNfo(path, title, year) {
        const body = new URLSearchParams();
        body.set('path', path);
        body.set('title', title);
        body.set('year', year);

        const res = await fetch('/file-index/nfo', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'Accept': 'application/json'
            },
            body
        });
        const data = await res.json().catch(() => null);
        if (!res.ok || !data || !data.ok) {
            let err = (data && data.error) ? data.error : '';
            if (!err) {
                const text = await res.text().catch(() => '');
                err = text ? text.slice(0, 300) : 'Failed to save NFO';
            }
            throw new Error(err);
        }
        return data;
    }

    document.addEventListener('click', async function(e) {
        const btn = e.target.closest('.btn-override-media-info');
        if (!btn || !overrideModal) return;

        const mediaPath = btn.dataset.mediaPath || '';
        const mediaName = btn.dataset.mediaName || '';
        if (!mediaPath) return;

        setOverrideError('');
        setOverrideSuccess('');
        overrideTargetNameEl.textContent = mediaName;
        overridePathInput.value = mediaPath;
        overrideTitleInput.value = '';
        overrideYearInput.value = '';
        overrideSaveBtn.disabled = true;

        overrideModal.show();

        try {
            const data = await loadExistingNfo(mediaPath);
            overrideTitleInput.value = data.title || '';
            overrideYearInput.value = data.year || '';
            overrideSaveBtn.disabled = false;
        } catch (err) {
            setOverrideError(err && err.message ? err.message : 'Failed to load existing NFO');
            overrideSaveBtn.disabled = false;
        }
    });

    if (overrideSaveBtn) {
        overrideSaveBtn.addEventListener('click', async function() {
            const path = overridePathInput.value || '';
            const title = (overrideTitleInput.value || '').trim();
            const year = (overrideYearInput.value || '').trim();

            setOverrideError('');
            setOverrideSuccess('');

            if (!path) {
                setOverrideError('Missing target path');
                return;
            }
            if (!title) {
                setOverrideError('Title is required');
                return;
            }

            overrideSaveBtn.disabled = true;
            try {
                await saveNfo(path, title, year);
                setOverrideSuccess('Saved');
                // Refresh page so the created .nfo shows up in listing
                window.location.reload();
            } catch (err) {
                setOverrideError(err && err.message ? err.message : 'Failed to save NFO');
                overrideSaveBtn.disabled = false;
            }
        });
    }

    // --- Video info modal ---
    const videoInfoModalElement = document.getElementById('videoInfoModal');
    const videoInfoBodyEl = document.getElementById('videoInfoBody');
    const videoInfoFileNameEl = document.getElementById('videoInfoFileName');

    let videoInfoModal = null;
    if (videoInfoModalElement && typeof bootstrap !== 'undefined') {
        videoInfoModal = new bootstrap.Modal(videoInfoModalElement);
    }

    function renderVideoInfoSections(sections) {
        videoInfoBodyEl.innerHTML = '';

        sections.forEach(function(section, sectionIndex) {
            if (!section || !Array.isArray(section.rows) || !section.rows.length) return;

            const heading = document.createElement('h6');
            heading.className = 'mb-2' + (sectionIndex > 0 ? ' mt-3' : '');
            heading.textContent = section.title || '';

            const table = document.createElement('table');
            table.className = 'table table-sm mb-0';
            const tbody = document.createElement('tbody');

            section.rows.forEach(function(row) {
                if (!Array.isArray(row) || row.length < 2) return;
                const tr = document.createElement('tr');
                const th = document.createElement('th');
                th.scope = 'row';
                th.className = 'text-muted fw-normal';
                th.style.width = '40%';
                th.textContent = String(row[0]);
                const td = document.createElement('td');
                td.textContent = String(row[1]);
                tr.appendChild(th);
                tr.appendChild(td);
                tbody.appendChild(tr);
            });

            table.appendChild(tbody);
            videoInfoBodyEl.appendChild(heading);
            videoInfoBodyEl.appendChild(table);
        });

        if (!videoInfoBodyEl.children.length) {
            videoInfoBodyEl.innerHTML = '<div class="alert alert-warning mb-0">No media information available.</div>';
        }
    }

    function showVideoInfoError(message) {
        const div = document.createElement('div');
        div.className = 'alert alert-danger mb-0';
        div.textContent = message;
        videoInfoBodyEl.innerHTML = '';
        videoInfoBodyEl.appendChild(div);
    }

    document.addEventListener('click', async function(e) {
        const btn = e.target.closest('.btn-video-info');
        if (!btn || !videoInfoModal) return;

        const path = btn.dataset.videoPath || '';
        videoInfoFileNameEl.textContent = btn.dataset.videoName || '';
        videoInfoBodyEl.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-secondary" role="status"><span class="visually-hidden">Loading…</span></div></div>';
        videoInfoModal.show();

        if (!path) {
            showVideoInfoError('Missing file path.');
            return;
        }

        try {
            const res = await fetch('/file-index/video-info?path=' + encodeURIComponent(path), {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json().catch(() => null);
            if (!res.ok || !data || !data.ok) {
                throw new Error((data && data.error) ? data.error : ('Request failed (' + res.status + ')'));
            }
            renderVideoInfoSections(Array.isArray(data.sections) ? data.sections : []);
        } catch (err) {
            showVideoInfoError(err && err.message ? err.message : 'Failed to load video info');
        }
    });

    // --- Chunked upload ---
    const uploadFileInput = document.getElementById('chunkUploadFile');
    const uploadTargetPathInput = document.getElementById('chunkUploadTargetPath');
    const uploadReturnPathInput = document.getElementById('chunkUploadReturnPath');
    const uploadBtn = document.getElementById('chunkUploadBtn');
    const uploadErrorEl = document.getElementById('chunkUploadError');
    const uploadStatusEl = document.getElementById('chunkUploadStatus');
    const uploadProgressWrap = document.getElementById('chunkUploadProgressWrap');
    const uploadProgressBar = document.getElementById('chunkUploadProgressBar');
    const uploadHintEl = document.getElementById('chunkUploadHint');

    function setUploadError(msg) {
        if (!uploadErrorEl) return;
        if (!msg) {
            uploadErrorEl.classList.add('d-none');
            uploadErrorEl.textContent = '';
            return;
        }
        uploadErrorEl.textContent = msg;
        uploadErrorEl.classList.remove('d-none');
    }

    function setUploadStatus(msg) {
        if (!uploadStatusEl) return;
        if (!msg) {
            uploadStatusEl.classList.add('d-none');
            uploadStatusEl.textContent = '';
            return;
        }
        uploadStatusEl.textContent = msg;
        uploadStatusEl.classList.remove('d-none');
    }

    function setUploadProgress(pct) {
        if (!uploadProgressWrap || !uploadProgressBar) return;
        uploadProgressWrap.classList.remove('d-none');
        const v = Math.max(0, Math.min(100, pct));
        uploadProgressBar.style.width = v.toFixed(1) + '%';
        uploadProgressBar.setAttribute('aria-valuenow', String(v));
        uploadProgressBar.textContent = v >= 12 ? (v.toFixed(0) + '%') : '';
    }

    async function postForm(url, params) {
        const body = new URLSearchParams();
        for (const [k, v] of Object.entries(params)) {
            body.set(k, String(v));
        }
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'Accept': 'application/json'
            },
            body
        });
        const data = await res.json().catch(() => null);
        if (!res.ok || !data || !data.ok) {
            const err = (data && data.error) ? String(data.error) : ('Request failed: ' + res.status);
            throw new Error(err);
        }
        return data;
    }

    async function uploadChunk(uploadId, chunkIndex, blob, fileName, attempt = 1) {
        const fd = new FormData();
        fd.set('uploadId', uploadId);
        fd.set('chunkIndex', String(chunkIndex));
        fd.set('chunk', blob, fileName);

        const res = await fetch('/file-index/upload/chunk', {
            method: 'POST',
            body: fd,
            headers: { 'Accept': 'application/json' }
        });
        const data = await res.json().catch(() => null);
        if (!res.ok || !data || !data.ok) {
            const err = (data && data.error) ? String(data.error) : ('Chunk upload failed: ' + res.status);
            if (attempt < 3) {
                await new Promise(r => setTimeout(r, 300 * attempt));
                return uploadChunk(uploadId, chunkIndex, blob, fileName, attempt + 1);
            }
            throw new Error(err);
        }
        return data;
    }

    async function runChunkedUpload(file, targetPath, returnPath, shouldRedirect = true) {
        const CHUNK_SIZE = 16 * 1024 * 1024; // 16MB
        const MAX_PARALLEL_CHUNKS = 3;

        setUploadError('');
        if (uploadHintEl) uploadHintEl.classList.remove('d-none');
        setUploadStatus('Initializing upload…');
        setUploadProgress(0);

        const init = await postForm('/file-index/upload/init', {
            targetPath,
            fileName: file.name,
            fileSize: file.size,
            lastModified: file.lastModified || 0,
            chunkSize: CHUNK_SIZE,
        });

        const uploadId = init.uploadId;
        const chunkSize = init.chunkSize;
        const totalChunks = init.totalChunks;
        const received = Array.isArray(init.received) ? init.received : [];
        const receivedSet = new Set(received.map(n => Number(n)));

        let done = receivedSet.size;
        setUploadStatus(`Uploading ${file.name} (${done}/${totalChunks} chunks ready)…`);
        setUploadProgress((done / totalChunks) * 100);

        const pendingChunks = [];
        for (let i = 0; i < totalChunks; i++) {
            if (!receivedSet.has(i)) {
                pendingChunks.push(i);
            }
        }

        let queuePos = 0;
        const workerCount = Math.min(MAX_PARALLEL_CHUNKS, pendingChunks.length || 1);

        const uploadWorker = async () => {
            while (true) {
                const idx = queuePos;
                queuePos++;
                if (idx >= pendingChunks.length) {
                    return;
                }

                const i = pendingChunks[idx];
                const start = i * chunkSize;
                const end = Math.min(file.size, start + chunkSize);
                const blob = file.slice(start, end);

                setUploadStatus(`Uploading ${file.name} (${done}/${totalChunks})…`);
                await uploadChunk(uploadId, i, blob, file.name);

                receivedSet.add(i);
                done++;
                setUploadProgress((done / totalChunks) * 100);
            }
        };

        await Promise.all(Array.from({ length: workerCount }, () => uploadWorker()));

        setUploadStatus('Finalizing…');
        await postForm('/file-index/upload/finish', { uploadId });

        if (shouldRedirect) {
            // Refresh directory view
            const url = '/file-index' + (returnPath ? ('?path=' + encodeURIComponent(returnPath)) : '');
            window.location.href = url;
        }
    }

    // Intercept upload form submit for resumable chunked upload.
    if (uploadFileInput && uploadBtn && uploadTargetPathInput && uploadReturnPathInput) {
        const uploadForm = uploadBtn.closest('form');
        if (uploadForm) {
            uploadForm.addEventListener('submit', async function(e) {
                // If browser doesn't support required APIs, fall back to normal upload.
                if (!window.fetch || !window.FormData || !uploadFileInput.files || uploadFileInput.files.length === 0) {
                    return;
                }
                e.preventDefault();

                const files = Array.from(uploadFileInput.files || []);
                const targetPath = uploadTargetPathInput.value || '';
                const returnPath = uploadReturnPathInput.value || '';

                uploadBtn.disabled = true;
                uploadFileInput.disabled = true;

                try {
                    for (let i = 0; i < files.length; i++) {
                        const file = files[i];
                        setUploadStatus(`File ${i + 1}/${files.length}: ${file.name}`);
                        await runChunkedUpload(file, targetPath, returnPath, false);
                    }

                    const url = '/file-index' + (returnPath ? ('?path=' + encodeURIComponent(returnPath)) : '');
                    window.location.href = url;
                } catch (err) {
                    setUploadError(err && err.message ? err.message : 'Upload failed');
                    setUploadStatus('');
                    // Keep progress visible for debugging
                    uploadBtn.disabled = false;
                    uploadFileInput.disabled = false;
                }
            });
        }
    }
});
</script>
