# File Index Feature

## Overview
The File Index feature provides a web-based file browser that displays files and directories from a configurable catalog path, with the ability to download directories as compressed archives.

## Features
- **Directory-by-directory navigation** like a traditional file manager
- **Recursive filename search** from the current directory through all readable subdirectories
- **Sorting by name or modified date** in ascending or descending order
- **Breadcrumb navigation** with clickable path segments
- **File type detection** with appropriate icons and badges
- **File size formatting** in human-readable units (B, KB, MB, GB)
- **Last modified timestamps**
- **Individual file downloads** as-is (original format, not compressed)
- **Directory download** as gzipped tar archives (.tar.gz)
- **Streaming downloads** without temporary files on server
- **Configurable catalog path** through the settings interface
- **Parent directory navigation** with up arrow button
- **Single and bulk deletion** of files and empty directories with confirmation
- **Error handling** for permissions and non-existent paths
- **Responsive Bootstrap UI** with download progress indicators
- **Security protections** against directory traversal attacks
- **MIME type detection** for proper file content-type headers

## Configuration
1. Navigate to **Settings** → **File Index Settings** tab
2. Enter the desired catalog path in the "Catalog Path" field
3. Click "Save Changes"

## Supported File Types
The file index displays different icons and badges for various file types:
- 📁 **Directories** - Yellow folder icon with DIR badge
- 💻 **Code files** (.php, .js, .html, .css, .py, etc.) - Computer icon
- 🖼️ **Images** (.jpg, .png, .gif, etc.) - Picture icon
- 📕 **PDF files** - Red book icon
- 🎵 **Audio files** (.mp3, .wav, etc.) - Musical note icon
- 🎬 **Video files** (.mp4, .avi, etc.) - Movie camera icon
- 📦 **Archives** (.zip, .rar, etc.) - Package icon
- 📄 **Generic files** - Document icon

## Configuration File
Settings are stored in `config/file_index.json`:
```json
{
    "catalogPath": "/path/to/your/directory"
}
```

## Usage
- Access via the "file index" button in the navigation
- Or navigate directly to `/file-index`
- **Navigation**: Click on directory names to enter them
- **Breadcrumb navigation**: Click on any path segment to jump to that directory
- **Parent directory**: Use the "⬆️ Parent Directory" button to go up one level
- **Current directory info**: View directory and file counts with badges
- **Search**: Enter part of a filename to search the current directory and all of its subdirectories
- **Sorting**: Click the Name or Modified table header; click it again to toggle ascending/descending order
- **Download files**: Click the "💾 Download" button next to any file for direct download
- **Delete files**: Click "🗑 Delete" next to a file, confirm in the modal dialog
- **Delete multiple items** — Check individual rows or use the header checkbox to select all listed items. Click **Delete selected**, review the paths and confirm. Use **Clear** to reset the selection.
- **Download directories**: Click the "📦 Archive" button next to any directory for compressed download
- **Download current directory**: Click "📦 Download Current Directory" at the top
- File downloads are served as-is in their original format with proper MIME types
- Directory downloads are streamed as .tar.gz files without creating temporary files on the server

## Deletion Notes
- Bulk deletion applies to the current listing, including recursive search results. The directory, search and sort order are preserved after deletion.
- The server requires **write permissions** on the parent directory. Directories must be empty. Deleting a pinned directory also removes its pin.
- The confirmation sends one JSON POST to `/file-index/delete-selected`. If some items cannot be removed, the dialog lists those paths and the reasons. Successful deletions remain in effect.

Run `php scripts/test-file-deletion.php` to check deletion behavior in a temporary catalog.

## Download Functionality
- **Individual files**: Each file has a download button that serves the file directly in its original format
- **Individual directories**: Each directory has an archive button in the Actions column
- **Root catalog download**: Download the entire configured catalog path as a compressed archive
- **File format**: Individual files are downloaded as-is with proper MIME type detection
- **Archive format**: Directory downloads are compressed as .tar.gz files
- **Streaming**: Both file and archive downloads are streamed in real-time without server storage
- **Security**: Path traversal protection prevents unauthorized access
- **Progress indication**: Download buttons show loading state during operations
- **Error handling**: Proper error messages for inaccessible files and directories

## Requirements
- The specified catalog path must exist and be readable by the web server
- **For deletion**: The server must have permission to remove files (write permission on the directory containing the file)
- For best performance, limit the catalog to directories with reasonable file counts
- **For downloads**: The server must have `tar` command available for directory archives (standard on Unix systems)
- **For downloads**: Sufficient permissions to read all files in the target directories
- **MIME detection**: Server should have `mime_content_type()` function available for proper file type detection
- **For downloads**: Client must support gzipped content and file downloads
