<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use EFood\Database;
use EFood\MenuService;
use EFood\Security;

try {
    Security::requireMethod('GET');
    $pdo = Database::connection();
    $menu = new MenuService($pdo);

    $category = isset($_GET['category']) ? (string) $_GET['category'] : null;
    $search = isset($_GET['q']) ? (string) $_GET['q'] : null;

    $items = $menu->listItems($category, $search, false);
    Security::jsonSuccess(['items' => $items]);
} catch (InvalidArgumentException $e) {
    Security::jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('E-Food menu API error: ' . $e->getMessage());
    Security::jsonError('Unable to load menu items.', 500);
}
