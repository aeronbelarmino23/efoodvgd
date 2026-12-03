<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use EFood\CartService;
use EFood\Database;
use EFood\Security;

try {
    $pdo = Database::connection();
    $config = require dirname(__DIR__) . '/config/config.php';
    $cartService = new CartService(
        $pdo,
        (int) $config['app']['first_order_discount_percent'],
        (int) $config['app']['max_cart_item_qty']
    );

    $userId = Security::requireAuthUserId();
    $method = Security::requireMethod('GET', 'POST', 'PATCH', 'DELETE');

    if ($method === 'GET') {
        Security::jsonSuccess($cartService->getCart($userId));
    }

    $body = Security::readJsonBody();
    Security::verifyCsrf($body);

    if ($method === 'POST') {
        $itemId = (int) ($body['menu_item_id'] ?? 0);
        $qty = (int) ($body['quantity'] ?? 1);
        Security::jsonSuccess($cartService->addItem($userId, $itemId, $qty));
    }

    if ($method === 'PATCH') {
        $itemId = (int) ($body['menu_item_id'] ?? 0);
        $qty = (int) ($body['quantity'] ?? 0);
        Security::jsonSuccess($cartService->setQuantity($userId, $itemId, $qty));
    }

    // DELETE clears entire cart or removes a specific item when menu_item_id is given.
    $itemId = isset($body['menu_item_id']) ? (int) $body['menu_item_id'] : 0;
    if ($itemId > 0) {
        Security::jsonSuccess($cartService->setQuantity($userId, $itemId, 0));
    }
    Security::jsonSuccess($cartService->clearCart($userId));
} catch (InvalidArgumentException $e) {
    Security::jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('E-Food cart API error: ' . $e->getMessage());
    Security::jsonError('Unable to update cart.', 500);
}
