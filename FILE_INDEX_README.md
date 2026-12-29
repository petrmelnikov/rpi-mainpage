# File Index Feature

## Overview
The File Index feature provides a web-based file browser that displays files and directories from a configurable catalog path, with the ability to download directories as compressed archives.

## Features
- **Directory-by-directory navigation** like a traditional file manager
- **Recursive filename search** from the current directory through all readable subdirectories
- **Sorting by name or modified date** in ascending or descending order
- **Breadcrumb navigation** with clickable path segments
- **File type detection** with scalable icons
- **File size formatting** in human-readable units (B, KB, MB, GB)
- **Last modified timestamps**
- **Individual file downloads** as-is (original format, not compressed)
- **Directory download** as gzipped tar archives (.tar.gz)
- **Streaming downloads** without temporary files on server
- **Configurable catalog path** through the settings interface
- **Parent directory navigation** through the breadcrumb trail
- **Single and bulk deletion** of files and empty directories with confirmation
- **Error handling** for permissions and non-existent paths
- **Responsive Bootstrap UI** with resumable upload progress
- **Security protections** against directory traversal attacks
- **MIME type detection** for proper file content-type headers

## Configuration
1. Navigate to **Настройки → Каталог**.
2. Enter the full path in **Путь к папке на сервере**.
3. Click **Сохранить**. If the path fails validation, the input stays available for correction.

## Configuration File
Settings are stored in `config/file_index.json`:
```json
{
    "catalogPath": "/path/to/your/directory"
}
```

## Removable storage

On Linux, `FILE_INDEX_MOUNT=auto` treats `/media/<disk>` as the required mount for a catalog under that path. See [server setup](SERVER_SETUP_README.md#внешний-ssd) for automatic mounting and Docker configuration.

The browser and queue check `GET /file-index/availability` every five seconds while visible. This endpoint returns `{"ok":true,"available":false}` when the disk is unavailable. The dashboard and settings stay accessible. File and playback operations return HTTP 503 with code `catalog_unavailable` until the catalog is available again. Pending downloads wait for the mount. Interrupted transfers may need a manual retry.

Run `php scripts/test-catalog-availability.php` to simulate removal and reconnection without a physical disk.

## Usage
- Choose **Файлы** or open `/file-index`. Use the folder names and breadcrumbs for navigation.
- Choose **Добавить** to create a folder, upload files or download from a URL. **Очередь** opens the download queue and keeps the current directory, search and sort order for the return link.
- Enter part of a filename and press Enter to search recursively. Use the **Имя** and **Изменено** headers to sort, or open the sort menu on small screens.
- The menu beside the current path offers path copying, refresh and archive download.
- Open the **⋯** menu beside a file or directory to download or delete it. Folders also support pinning and renaming. Playable files have a separate play button.
- Check rows or use the header checkbox to select all listed items. Click **Удалить**, review the paths and confirm. Use **Снять выбор** to reset the selection.

## Deletion Notes
- Bulk deletion applies to the current listing, including recursive search results. The directory, search and sort order are preserved after deletion.
- The server requires **write permissions** on the parent directory. Directories must be empty. Deleting a pinned directory also removes its pin.
- The confirmation sends one JSON POST to `/file-index/delete-selected`. If some items cannot be removed, the dialog lists those paths and the reasons. Successful deletions remain in effect.

Run `php scripts/test-file-deletion.php` to check deletion behavior in a temporary catalog.

## Download Functionality
- **Individual files**: Each file has a download button that serves the file directly in its original format
- **Individual directories**: Choose **Скачать архив** in the directory menu
- **Root catalog download**: Download the entire configured catalog path as a compressed archive
- **File format**: Individual files are downloaded as-is with proper MIME type detection
- **Archive format**: Directory downloads are compressed as .tar.gz files
- **Streaming**: Both file and archive downloads are streamed in real-time without server storage
- **Security**: Path traversal protection prevents unauthorized access
- **Error handling**: Proper error messages for inaccessible files and directories

## Requirements
- The specified catalog path must exist and be readable by the web server
- **For deletion**: The server must have permission to remove files (write permission on the directory containing the file)
- For best performance, limit the catalog to directories with reasonable file counts
- **For downloads**: The server must have `tar` command available for directory archives (standard on Unix systems)
- **For downloads**: Sufficient permissions to read all files in the target directories
- **MIME detection**: Server should have `mime_content_type()` function available for proper file type detection
- **For downloads**: Client must support gzipped content and file downloads
