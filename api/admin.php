<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use EFood\AuthService;
use EFood\Database;
use EFood\MenuService;
use EFood\OrderService;
use EFood\Security;

try {
    $pdo = Database::connection();
    $config = require dirname(__DIR__) . '/config/config.php';

    $auth = new AuthService($pdo);
    $userId = Security::requireAuthUserId();
    $user = $auth->findUserById($userId);
    if ($user === null) {
        Security::jsonError('Authentication required.', 401);
    }
    Security::requireAdmin($user);

    $menuService = new MenuService($pdo);
    $orderService = new OrderService(
        $pdo,
        (int) $config['app']['first_order_discount_percent']
    );

    $method = Security::requireMethod('GET', 'POST', 'PATCH', 'DELETE');

    if ($method === 'GET') {
        $status = isset($_GET['status']) ? (string) $_GET['status'] : null;
        Security::jsonSuccess([
            'summary' => $orderService->adminSummary(),
            'orders' => $orderService->listAllOrders($status),
            'menu_items' => $menuService->listItems(null, null, true),
        ]);
    }

    $body = Security::readJsonBody();
    Security::verifyCsrf($body);
    $resource = (string) ($body['resource'] ?? '');

    if ($resource === 'order' && $method === 'PATCH') {
        $orderId = (int) ($body['order_id'] ?? 0);
        $status = (string) ($body['status'] ?? '');
        $order = $orderService->updateOrderStatus($orderId, $status);
        Security::jsonSuccess(['order' => $order]);
    }

    if ($resource === 'menu') {
        if ($method === 'POST') {
            $item = $menuService->createItem($body);
            Security::jsonSuccess(['item' => $item], 201);
        }
        if ($method === 'PATCH') {
            $id = (int) ($body['id'] ?? 0);
            $item = $menuService->updateItem($id, $body);
            Security::jsonSuccess(['item' => $item]);
        }
        if ($method === 'DELETE') {
            $id = (int) ($body['id'] ?? 0);
            $menuService->deleteItem($id);
            Security::jsonSuccess(['deleted_id' => $id]);
        }
    }

    Security::jsonError('Invalid admin operation.', 400);
} catch (InvalidArgumentException $e) {
    Security::jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('E-Food admin API error: ' . $e->getMessage());
    Security::jsonError('Unable to complete admin request.', 500);
}
