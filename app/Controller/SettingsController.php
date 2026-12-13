<?php

namespace App\Controller;

use App\FileIndexManager;
use App\MenuManager;
use App\Router;

class SettingsController
{
    public function registerRoutes(Router $router, string $appRoot): void
    {
        $router->addRoute('GET', '/settings', [$this, 'settings'], $appRoot . '/templates/settings.html.php');
        $router->addRoute('POST', '/settings/top-menu/create', [$this, 'createTopMenuItem']);
        $router->addRoute('POST', '/settings/top-menu/edit', [$this, 'editTopMenuItem']);
        $router->addRoute('POST', '/settings/top-menu/delete', [$this, 'deleteTopMenuItem']);
        $router->addRoute('POST', '/settings/file-index/update', [$this, 'updateFileIndexPath']);
    }

    public function settings(): array
    {
        $menuManager = new MenuManager();
        $fileIndexManager = new FileIndexManager();
        $menuItems = $menuManager->getMenuItems();
        $catalogPath = $fileIndexManager->getCatalogPath();

        $tab = $_GET['tab'] ?? 'links';
        if (!in_array($tab, ['links', 'catalog', 'service'], true)) {
            $tab = 'links';
        }
        $result = [
            'tab' => $tab,
            'menuItems' => $menuItems,
            'catalogPath' => $catalogPath
        ];

        if ($tab === 'service' || $tab === 'catalog') {
            session_start();
            if ($tab === 'service') {
                $result['token'] = $_SESSION['maintenanceToken'] ??= bin2hex(random_bytes(32));
                $result['lastOperation'] = $_SESSION['maintenanceResult'] ?? null;
            } else {
                $result['catalogFeedback'] = $_SESSION['catalogFeedback'] ?? null;
                unset($_SESSION['catalogFeedback']);
                $result['pathErrors'] = $fileIndexManager->validatePath($catalogPath);
            }
            session_write_close();
        }

        if (isset($_GET['message']) && is_string($_GET['message'])) {
            $result['message'] = $_GET['message'];
            $result['messageType'] = ($_GET['type'] ?? '') === 'success' ? 'success' : 'danger';
        }

        return $result;
    }

    public function createTopMenuItem(): string
    {
        $menuManager = new MenuManager();
        $name = $_POST['name'] ?? '';
        $url = $_POST['url'] ?? '';

        $errors = $menuManager->validateMenuItem($name, $url);

        if (empty($errors)) {
            $success = $menuManager->addMenuItem($name, $url);
            if ($success) {
                header('Location: /settings?message=' . urlencode('Ссылка добавлена') . '&type=success');
            } else {
                header('Location: /settings?message=' . urlencode('Не удалось добавить ссылку. Проверьте, не занято ли название.') . '&type=danger');
            }
        } else {
            header('Location: /settings?message=' . urlencode(implode(', ', $errors)) . '&type=danger');
        }
        exit;
    }

    public function editTopMenuItem(): string
    {
        $menuManager = new MenuManager();
        $index = intval($_POST['index'] ?? -1);
        $name = $_POST['name'] ?? '';
        $url = $_POST['url'] ?? '';

        $errors = $menuManager->validateMenuItem($name, $url);

        if (empty($errors)) {
            $success = $menuManager->editMenuItem($index, $name, $url);
            if ($success) {
                header('Location: /settings?message=' . urlencode('Ссылка изменена') . '&type=success');
            } else {
                header('Location: /settings?message=' . urlencode('Не удалось изменить ссылку. Проверьте название.') . '&type=danger');
            }
        } else {
            header('Location: /settings?message=' . urlencode(implode(', ', $errors)) . '&type=danger');
        }
        exit;
    }

    public function deleteTopMenuItem(): string
    {
        $menuManager = new MenuManager();
        $index = intval($_POST['index'] ?? -1);

        $success = $menuManager->deleteMenuItem($index);
        if ($success) {
            header('Location: /settings?message=' . urlencode('Ссылка удалена') . '&type=success');
        } else {
            header('Location: /settings?message=' . urlencode('Не удалось удалить ссылку. Обновите страницу.') . '&type=danger');
        }
        exit;
    }

    public function updateFileIndexPath(): string
    {
        $fileIndexManager = new FileIndexManager();
        $catalogPath = $_POST['catalogPath'] ?? '';

        $errors = $fileIndexManager->validatePath($catalogPath);

        if (!$errors && !$fileIndexManager->setCatalogPath($catalogPath)) {
            $errors[] = 'Не удалось сохранить путь. Проверьте права на запись конфигурации.';
        }
        session_start();
        $_SESSION['catalogFeedback'] = ['path' => $catalogPath, 'errors' => $errors];
        session_write_close();
        header('Location: /settings?tab=catalog', true, 303);
        exit;
    }
}
