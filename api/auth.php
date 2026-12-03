<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use EFood\AuthService;
use EFood\CartService;
use EFood\Database;
use EFood\Security;

try {
    $pdo = Database::connection();
    $auth = new AuthService($pdo);
    $method = Security::requireMethod('GET', 'POST');

    if ($method === 'GET') {
        $user = $auth->currentUser();
        $cart = null;
        if ($user !== null) {
            $config = require dirname(__DIR__) . '/config/config.php';
            $cartService = new CartService(
                $pdo,
                (int) $config['app']['first_order_discount_percent'],
                (int) $config['app']['max_cart_item_qty']
            );
            $cart = $cartService->getCart((int) $user['id']);
        }

        Security::jsonSuccess([
            'user' => $user,
            'cart' => $cart,
            'csrf_token' => Security::csrfToken(),
        ]);
    }

    $body = Security::readJsonBody();
    Security::verifyCsrf($body);
    $action = (string) ($body['action'] ?? ($_GET['action'] ?? ''));

    switch ($action) {
        case 'login':
            $user = $auth->login(
                (string) ($body['contact'] ?? ''),
                (string) ($body['password'] ?? '')
            );
            Security::jsonSuccess([
                'user' => $user,
                'csrf_token' => Security::csrfToken(),
            ]);

        case 'register':
            $user = $auth->register(
                (string) ($body['full_name'] ?? ''),
                (string) ($body['contact'] ?? ''),
                (string) ($body['password'] ?? ''),
                (string) ($body['confirm_password'] ?? '')
            );
            Security::jsonSuccess([
                'user' => $user,
                'csrf_token' => Security::csrfToken(),
            ], 201);

        case 'logout':
            $auth->logout();
            Security::jsonSuccess([
                'user' => null,
                'csrf_token' => Security::csrfToken(),
            ]);

        case 'update_profile':
            $userId = Security::requireAuthUserId();
            $user = $auth->updateProfile(
                $userId,
                (string) ($body['full_name'] ?? ''),
                (string) ($body['phone'] ?? ''),
                (string) ($body['address'] ?? '')
            );
            Security::jsonSuccess(['user' => $user]);

        case 'change_password':
            $userId = Security::requireAuthUserId();
            $auth->changePassword(
                $userId,
                (string) ($body['current_password'] ?? ''),
                (string) ($body['new_password'] ?? ''),
                (string) ($body['confirm_password'] ?? '')
            );
            Security::jsonSuccess(['message' => 'Password updated successfully.']);

        default:
            Security::jsonError('Unknown authentication action.', 400);
    }
} catch (InvalidArgumentException $e) {
    Security::jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('E-Food auth API error: ' . $e->getMessage());
    Security::jsonError('An unexpected server error occurred.', 500);
}
