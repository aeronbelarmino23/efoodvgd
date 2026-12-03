<?php
declare(strict_types=1);

namespace EFood;

use InvalidArgumentException;
use PDO;

/**
 * Manages persistent per-user shopping carts and server-side total/promo calculation.
 */
final class CartService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $discountPercent = 10,
        private readonly int $maxQtyPerItem = 50
    ) {
    }

    /**
     * Returns the user's cart items and authoritative server-calculated totals.
     *
     * @return array<string, mixed>
     */
    public function getCart(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.menu_item_id, c.quantity, m.name, m.category, m.price_centavos, m.image_path
             FROM cart_items c
             INNER JOIN menu_items m ON m.id = c.menu_item_id
             WHERE c.user_id = :user_id AND m.is_available = 1
             ORDER BY c.id ASC'
        );
        $stmt->execute(['user_id' => $userId]);
        $rows = $stmt->fetchAll();

        $items = [];
        $subtotalCentavos = 0;
        $totalQuantity = 0;

        foreach ($rows as $row) {
            $qty = (int) $row['quantity'];
            $unitCentavos = (int) $row['price_centavos'];
            $lineCentavos = $unitCentavos * $qty;

            $subtotalCentavos += $lineCentavos;
            $totalQuantity += $qty;

            $items[] = [
                'menu_item_id' => (int) $row['menu_item_id'],
                'name' => (string) $row['name'],
                'category' => (string) $row['category'],
                'image_path' => (string) $row['image_path'],
                'quantity' => $qty,
                'unit_price_centavos' => $unitCentavos,
                'unit_price_formatted' => Security::formatPeso($unitCentavos),
                'line_total_centavos' => $lineCentavos,
                'line_total_formatted' => Security::formatPeso($lineCentavos),
            ];
        }

        $eligibleFirstOrder = $this->isEligibleForFirstOrderDiscount($userId);
        $discountCentavos = ($eligibleFirstOrder && $subtotalCentavos > 0)
            ? intdiv($subtotalCentavos * $this->discountPercent, 100)
            : 0;
        $totalCentavos = max(0, $subtotalCentavos - $discountCentavos);

        return [
            'items' => $items,
            'item_count' => $totalQuantity,
            'subtotal_centavos' => $subtotalCentavos,
            'subtotal_formatted' => Security::formatPeso($subtotalCentavos),
            'eligible_first_order_discount' => $eligibleFirstOrder,
            'discount_percent' => $eligibleFirstOrder ? $this->discountPercent : 0,
            'discount_centavos' => $discountCentavos,
            'discount_formatted' => Security::formatPeso($discountCentavos),
            'discount_label' => $eligibleFirstOrder ? sprintf('%d%% OFF First Order', $this->discountPercent) : '',
            'total_centavos' => $totalCentavos,
            'total_formatted' => Security::formatPeso($totalCentavos),
        ];
    }

    /**
     * Increments an item's quantity in the user's cart.
     *
     * @return array<string, mixed>
     */
    public function addItem(int $userId, int $menuItemId, int $quantity = 1): array
    {
        if ($quantity < 1 || $quantity > $this->maxQtyPerItem) {
            throw new InvalidArgumentException("Quantity must be between 1 and {$this->maxQtyPerItem}.");
        }

        $this->assertAvailableMenuItem($menuItemId);

        $existingStmt = $this->pdo->prepare(
            'SELECT quantity FROM cart_items WHERE user_id = :user_id AND menu_item_id = :menu_item_id LIMIT 1'
        );
        $existingStmt->execute([
            'user_id' => $userId,
            'menu_item_id' => $menuItemId,
        ]);
        $currentQty = $existingStmt->fetchColumn();

        if ($currentQty !== false) {
            $newQty = min($this->maxQtyPerItem, (int) $currentQty + $quantity);
            $update = $this->pdo->prepare(
                'UPDATE cart_items SET quantity = :qty WHERE user_id = :user_id AND menu_item_id = :menu_item_id'
            );
            $update->execute([
                'qty' => $newQty,
                'user_id' => $userId,
                'menu_item_id' => $menuItemId,
            ]);
        } else {
            $insert = $this->pdo->prepare(
                'INSERT INTO cart_items (user_id, menu_item_id, quantity) VALUES (:user_id, :menu_item_id, :qty)'
            );
            $insert->execute([
                'user_id' => $userId,
                'menu_item_id' => $menuItemId,
                'qty' => $quantity,
            ]);
        }

        return $this->getCart($userId);
    }

    /**
     * Sets an exact quantity for a cart item, or removes it if quantity <= 0.
     *
     * @return array<string, mixed>
     */
    public function setQuantity(int $userId, int $menuItemId, int $quantity): array
    {
        if ($quantity <= 0) {
            $del = $this->pdo->prepare(
                'DELETE FROM cart_items WHERE user_id = :user_id AND menu_item_id = :menu_item_id'
            );
            $del->execute([
                'user_id' => $userId,
                'menu_item_id' => $menuItemId,
            ]);
            return $this->getCart($userId);
        }

        if ($quantity > $this->maxQtyPerItem) {
            throw new InvalidArgumentException("Maximum quantity per item is {$this->maxQtyPerItem}.");
        }

        $this->assertAvailableMenuItem($menuItemId);

        $stmt = $this->pdo->prepare(
            'INSERT INTO cart_items (user_id, menu_item_id, quantity)
             VALUES (:user_id, :menu_item_id, :qty)
             ON DUPLICATE KEY UPDATE quantity = :qty_update'
        );
        $stmt->execute([
            'user_id' => $userId,
            'menu_item_id' => $menuItemId,
            'qty' => $quantity,
            'qty_update' => $quantity,
        ]);

        return $this->getCart($userId);
    }

    /**
     * Clears all items from the user's cart.
     *
     * @return array<string, mixed>
     */
    public function clearCart(int $userId): array
    {
        $stmt = $this->pdo->prepare('DELETE FROM cart_items WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);

        return $this->getCart($userId);
    }

    public function isEligibleForFirstOrderDiscount(int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM orders WHERE user_id = :user_id AND status <> 'cancelled'"
        );
        $stmt->execute(['user_id' => $userId]);

        return ((int) $stmt->fetchColumn()) === 0;
    }

    private function assertAvailableMenuItem(int $menuItemId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM menu_items WHERE id = :id AND is_available = 1 LIMIT 1'
        );
        $stmt->execute(['id' => $menuItemId]);

        if ($stmt->fetchColumn() === false) {
            throw new InvalidArgumentException('Selected menu item is currently unavailable.');
        }
    }
}
