<?php
declare(strict_types=1);

namespace EFood;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Handles transactional checkout, order tracking, and admin order fulfillment.
 */
final class OrderService
{
    public const VALID_PAYMENT_METHODS = ['cod', 'gcash', 'card'];
    public const VALID_STATUSES = ['pending', 'preparing', 'out_for_delivery', 'delivered', 'cancelled'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly int $discountPercent = 10
    ) {
    }

    /**
     * Places an order atomically from the user's persisted cart.
     *
     * @return array<string, mixed>
     */
    public function placeOrder(
        int $userId,
        string $paymentMethod,
        string $paymentReference = '',
        string $deliveryAddress = '',
        string $notes = ''
    ): array {
        if (!in_array($paymentMethod, self::VALID_PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException('Please select a valid payment method.');
        }

        $paymentReference = trim($paymentReference);
        $deliveryAddress = trim($deliveryAddress);
        $notes = trim($notes);

        if ($paymentMethod === 'gcash' && $paymentReference !== '' && !preg_match('/^\+?[0-9]{7,15}$/', Security::normalizeIdentifier($paymentReference))) {
            throw new InvalidArgumentException('Please enter a valid GCash mobile number.');
        }

        if (mb_strlen($deliveryAddress, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Delivery address must be 255 characters or fewer.');
        }

        if (mb_strlen($notes, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Order notes must be 255 characters or fewer.');
        }

        $this->pdo->beginTransaction();

        try {
            // Lock user row to serialize concurrent checkouts and protect first-order promo integrity.
            $userLock = $this->pdo->prepare('SELECT id, address FROM users WHERE id = :id FOR UPDATE');
            $userLock->execute(['id' => $userId]);
            $userRow = $userLock->fetch();
            if ($userRow === false) {
                throw new InvalidArgumentException('User account not found.');
            }

            if ($deliveryAddress === '') {
                $deliveryAddress = (string) ($userRow['address'] ?? '');
            }
            if ($deliveryAddress === '') {
                $deliveryAddress = 'Standard Delivery';
            }

            $cartStmt = $this->pdo->prepare(
                'SELECT c.menu_item_id, c.quantity, m.name, m.price_centavos
                 FROM cart_items c
                 INNER JOIN menu_items m ON m.id = c.menu_item_id
                 WHERE c.user_id = :user_id AND m.is_available = 1
                 ORDER BY c.id ASC
                 FOR UPDATE'
            );
            $cartStmt->execute(['user_id' => $userId]);
            $cartRows = $cartStmt->fetchAll();

            if ($cartRows === []) {
                throw new InvalidArgumentException('Your cart is empty. Please add items before checking out.');
            }

            $subtotalCentavos = 0;
            $preparedItems = [];

            foreach ($cartRows as $row) {
                $qty = (int) $row['quantity'];
                $unitCentavos = (int) $row['price_centavos'];
                $lineCentavos = $unitCentavos * $qty;
                $subtotalCentavos += $lineCentavos;

                $preparedItems[] = [
                    'menu_item_id' => (int) $row['menu_item_id'],
                    'item_name' => (string) $row['name'],
                    'unit_price_centavos' => $unitCentavos,
                    'quantity' => $qty,
                    'line_total_centavos' => $lineCentavos,
                ];
            }

            $orderCountStmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM orders WHERE user_id = :user_id AND status <> 'cancelled'"
            );
            $orderCountStmt->execute(['user_id' => $userId]);
            $isFirstOrder = ((int) $orderCountStmt->fetchColumn()) === 0;

            $discountCentavos = $isFirstOrder
                ? intdiv($subtotalCentavos * $this->discountPercent, 100)
                : 0;
            $discountLabel = $isFirstOrder
                ? sprintf('%d%% OFF First Order', $this->discountPercent)
                : '';
            $totalCentavos = max(0, $subtotalCentavos - $discountCentavos);

            $orderCode = $this->generateOrderCode();

            $insertOrder = $this->pdo->prepare(
                'INSERT INTO orders (
                    order_code, user_id, payment_method, payment_reference,
                    delivery_address, notes, subtotal_centavos, discount_centavos,
                    discount_label, total_centavos, status
                 ) VALUES (
                    :order_code, :user_id, :payment_method, :payment_reference,
                    :delivery_address, :notes, :subtotal_centavos, :discount_centavos,
                    :discount_label, :total_centavos, :status
                 )'
            );
            $insertOrder->execute([
                'order_code' => $orderCode,
                'user_id' => $userId,
                'payment_method' => $paymentMethod,
                'payment_reference' => $paymentReference,
                'delivery_address' => $deliveryAddress,
                'notes' => $notes,
                'subtotal_centavos' => $subtotalCentavos,
                'discount_centavos' => $discountCentavos,
                'discount_label' => $discountLabel,
                'total_centavos' => $totalCentavos,
                'status' => 'pending',
            ]);

            $orderId = (int) $this->pdo->lastInsertId();

            $insertItem = $this->pdo->prepare(
                'INSERT INTO order_items (order_id, menu_item_id, item_name, unit_price_centavos, quantity, line_total_centavos)
                 VALUES (:order_id, :menu_item_id, :item_name, :unit_price_centavos, :quantity, :line_total_centavos)'
            );

            foreach ($preparedItems as $item) {
                $insertItem->execute([
                    'order_id' => $orderId,
                    'menu_item_id' => $item['menu_item_id'],
                    'item_name' => $item['item_name'],
                    'unit_price_centavos' => $item['unit_price_centavos'],
                    'quantity' => $item['quantity'],
                    'line_total_centavos' => $item['line_total_centavos'],
                ]);
            }

            $clearCart = $this->pdo->prepare('DELETE FROM cart_items WHERE user_id = :user_id');
            $clearCart->execute(['user_id' => $userId]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $order = $this->getOrderById($orderId);
        if ($order === null) {
            throw new RuntimeException('Order was created but could not be retrieved.');
        }

        return $order;
    }

    /**
     * Lists orders belonging to a specific user.
     *
     * @return list<array<string, mixed>>
     */
    public function listUserOrders(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.*, u.full_name AS customer_name, u.identifier AS customer_contact
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             WHERE o.user_id = :user_id
             ORDER BY o.created_at DESC, o.id DESC'
        );
        $stmt->execute(['user_id' => $userId]);
        $orders = $stmt->fetchAll();

        return $this->attachOrderItems($orders);
    }

    /**
     * Lists all orders for admin dashboard, optionally filtered by status.
     *
     * @return list<array<string, mixed>>
     */
    public function listAllOrders(?string $status = null): array
    {
        $params = [];
        $where = '';
        if ($status !== null && $status !== '' && $status !== 'all') {
            if (!in_array($status, self::VALID_STATUSES, true)) {
                throw new InvalidArgumentException('Invalid order status filter.');
            }
            $where = 'WHERE o.status = :status';
            $params['status'] = $status;
        }

        $stmt = $this->pdo->prepare(
            "SELECT o.*, u.full_name AS customer_name, u.identifier AS customer_contact
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             {$where}
             ORDER BY o.created_at DESC, o.id DESC"
        );
        $stmt->execute($params);
        $orders = $stmt->fetchAll();

        return $this->attachOrderItems($orders);
    }

    /**
     * Updates an order's fulfillment status (admin only).
     *
     * @return array<string, mixed>
     */
    public function updateOrderStatus(int $orderId, string $status): array
    {
        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException('Invalid order status.');
        }

        $stmt = $this->pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
        $stmt->execute([
            'status' => $status,
            'id' => $orderId,
        ]);

        $order = $this->getOrderById($orderId);
        if ($order === null) {
            throw new InvalidArgumentException('Order not found.');
        }

        return $order;
    }

    /**
     * Allows a customer to cancel their own order while it is still pending.
     *
     * @return array<string, mixed>
     */
    public function cancelOwnOrder(int $userId, int $orderId): array
    {
        $stmt = $this->pdo->prepare('SELECT user_id, status FROM orders WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch();

        if ($row === false || (int) $row['user_id'] !== $userId) {
            throw new InvalidArgumentException('Order not found.');
        }

        if ($row['status'] !== 'pending') {
            throw new InvalidArgumentException('Only pending orders can be cancelled.');
        }

        return $this->updateOrderStatus($orderId, 'cancelled');
    }

    /**
     * Returns summary statistics for the admin dashboard.
     *
     * @return array<string, mixed>
     */
    public function adminSummary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                COUNT(*) AS total_orders,
                SUM(CASE WHEN status IN ('pending', 'preparing', 'out_for_delivery') THEN 1 ELSE 0 END) AS active_orders,
                SUM(CASE WHEN status <> 'cancelled' THEN total_centavos ELSE 0 END) AS gross_revenue_centavos
             FROM orders"
        )->fetch();

        $totalOrders = (int) ($row['total_orders'] ?? 0);
        $activeOrders = (int) ($row['active_orders'] ?? 0);
        $revenueCentavos = (int) ($row['gross_revenue_centavos'] ?? 0);

        return [
            'total_orders' => $totalOrders,
            'active_orders' => $activeOrders,
            'revenue_centavos' => $revenueCentavos,
            'revenue_formatted' => Security::formatPeso($revenueCentavos),
        ];
    }

    /**
     * Fetches a single order receipt if owned by the viewer or if viewer is an admin.
     *
     * @return array<string, mixed>
     */
    public function getOrderForViewer(int $orderId, int $viewerUserId, bool $isAdmin = false): array
    {
        if ($orderId <= 0) {
            throw new InvalidArgumentException('Invalid order ID.');
        }

        $order = $this->getOrderById($orderId);
        if ($order === null) {
            throw new InvalidArgumentException('Order not found.');
        }

        if (!$isAdmin && (int) $order['user_id'] !== $viewerUserId) {
            throw new InvalidArgumentException('Order not found.');
        }

        return $order;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOrderById(int $orderId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.*, u.full_name AS customer_name, u.identifier AS customer_contact
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             WHERE o.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $attached = $this->attachOrderItems([$row]);
        return $attached[0] ?? null;
    }

    /**
     * @param list<array<string, mixed>> $orders
     * @return list<array<string, mixed>>
     */
    private function attachOrderItems(array $orders): array
    {
        if ($orders === []) {
            return [];
        }

        $ids = array_map(static fn (array $o): int => (int) $o['id'], $orders);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $itemsStmt = $this->pdo->prepare(
            "SELECT order_id, menu_item_id, item_name, unit_price_centavos, quantity, line_total_centavos
             FROM order_items
             WHERE order_id IN ({$placeholders})
             ORDER BY id ASC"
        );
        $itemsStmt->execute($ids);

        $grouped = [];
        foreach ($itemsStmt->fetchAll() as $itemRow) {
            $oid = (int) $itemRow['order_id'];
            $unit = (int) $itemRow['unit_price_centavos'];
            $line = (int) $itemRow['line_total_centavos'];
            $grouped[$oid][] = [
                'menu_item_id' => $itemRow['menu_item_id'] !== null ? (int) $itemRow['menu_item_id'] : null,
                'item_name' => (string) $itemRow['item_name'],
                'unit_price_centavos' => $unit,
                'unit_price_formatted' => Security::formatPeso($unit),
                'quantity' => (int) $itemRow['quantity'],
                'line_total_centavos' => $line,
                'line_total_formatted' => Security::formatPeso($line),
            ];
        }

        $result = [];
        foreach ($orders as $order) {
            $id = (int) $order['id'];
            $subtotal = (int) $order['subtotal_centavos'];
            $discount = (int) $order['discount_centavos'];
            $total = (int) $order['total_centavos'];

            $result[] = [
                'id' => $id,
                'order_code' => (string) $order['order_code'],
                'user_id' => (int) $order['user_id'],
                'customer_name' => (string) ($order['customer_name'] ?? ''),
                'customer_contact' => (string) ($order['customer_contact'] ?? ''),
                'payment_method' => (string) $order['payment_method'],
                'payment_method_label' => $this->paymentMethodLabel((string) $order['payment_method']),
                'payment_reference' => (string) $order['payment_reference'],
                'delivery_address' => (string) $order['delivery_address'],
                'notes' => (string) $order['notes'],
                'subtotal_centavos' => $subtotal,
                'subtotal_formatted' => Security::formatPeso($subtotal),
                'discount_centavos' => $discount,
                'discount_formatted' => Security::formatPeso($discount),
                'discount_label' => (string) $order['discount_label'],
                'total_centavos' => $total,
                'total_formatted' => Security::formatPeso($total),
                'status' => (string) $order['status'],
                'created_at' => (string) $order['created_at'],
                'items' => $grouped[$id] ?? [],
            ];
        }

        return $result;
    }

    private function paymentMethodLabel(string $method): string
    {
        return match ($method) {
            'cod' => 'Cash on Delivery',
            'gcash' => 'GCash',
            'card' => 'Credit/Debit Card',
            default => strtoupper($method),
        };
    }

    private function generateOrderCode(): string
    {
        $suffix = strtoupper(bin2hex(random_bytes(3)));
        return 'EF-' . date('ymd') . '-' . $suffix;
    }
}
