<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use EFood\AuthService;
use EFood\Database;
use EFood\OrderService;
use EFood\Security;

try {
    $pdo = Database::connection();
    $config = require dirname(__DIR__) . '/config/config.php';
    $orderService = new OrderService(
        $pdo,
        (int) $config['app']['first_order_discount_percent']
    );

    $userId = Security::requireAuthUserId();
    $method = Security::requireMethod('GET', 'POST', 'PATCH');

    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $auth = new AuthService($pdo);
            $viewer = $auth->findUserById($userId);
            $isAdmin = $viewer !== null && ($viewer['role'] ?? '') === 'admin';
            $order = $orderService->getOrderForViewer((int) $_GET['id'], $userId, $isAdmin);
            Security::jsonSuccess(['order' => $order]);
        }

        $orders = $orderService->listUserOrders($userId);
        Security::jsonSuccess(['orders' => $orders]);
    }

    $body = Security::readJsonBody();
    Security::verifyCsrf($body);

    if ($method === 'POST') {
        $order = $orderService->placeOrder(
            $userId,
            (string) ($body['payment_method'] ?? ''),
            (string) ($body['payment_reference'] ?? ''),
            (string) ($body['delivery_address'] ?? ''),
            (string) ($body['notes'] ?? '')
        );
        Security::jsonSuccess(['order' => $order], 201);
    }

    // PATCH allows a customer to cancel their own pending order.
    $action = (string) ($body['action'] ?? '');
    if ($action === 'cancel') {
        $orderId = (int) ($body['order_id'] ?? 0);
        $order = $orderService->cancelOwnOrder($userId, $orderId);
        Security::jsonSuccess(['order' => $order]);
    }

    Security::jsonError('Unsupported order action.', 400);
} catch (InvalidArgumentException $e) {
    Security::jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('E-Food orders API error: ' . $e->getMessage());
    Security::jsonError('Unable to process order request.', 500);
}
