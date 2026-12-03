<?php
declare(strict_types=1);

namespace EFood;

use InvalidArgumentException;
use PDO;

/**
 * Provides menu catalog querying and admin item management.
 */
final class MenuService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Lists menu items filtered optionally by category and search term.
     *
     * @return list<array<string, mixed>>
     */
    public function listItems(?string $category = null, ?string $search = null, bool $includeUnavailable = false): array
    {
        $clauses = [];
        $params = [];

        if (!$includeUnavailable) {
            $clauses[] = 'is_available = 1';
        }

        if ($category !== null && $category !== '' && $category !== 'all') {
            if (!in_array($category, ['food', 'drinks'], true)) {
                throw new InvalidArgumentException('Invalid menu category.');
            }
            $clauses[] = 'category = :category';
            $params['category'] = $category;
        }

        if ($search !== null && trim($search) !== '') {
            $clauses[] = '(name LIKE :search_name OR description LIKE :search_desc)';
            $like = '%' . trim($search) . '%';
            $params['search_name'] = $like;
            $params['search_desc'] = $like;
        }

        $where = $clauses !== [] ? ('WHERE ' . implode(' AND ', $clauses)) : '';
        $sql = "SELECT id, name, slug, category, description, price_centavos, image_path, is_available, sort_order
                FROM menu_items
                {$where}
                ORDER BY sort_order ASC, id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = $stmt->fetchAll();
        return array_map([$this, 'formatItem'], $rows);
    }

    /**
     * Fetches a single menu item by ID.
     *
     * @return array<string, mixed>|null
     */
    public function getItem(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, slug, category, description, price_centavos, image_path, is_available, sort_order
             FROM menu_items WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $this->formatItem($row) : null;
    }

    /**
     * Creates a new menu item (admin only).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createItem(array $input): array
    {
        $data = $this->validateMenuInput($input);
        $slug = $this->generateUniqueSlug($data['name']);

        $stmt = $this->pdo->prepare(
            'INSERT INTO menu_items (name, slug, category, description, price_centavos, image_path, is_available, sort_order)
             VALUES (:name, :slug, :category, :description, :price_centavos, :image_path, :is_available, :sort_order)'
        );
        $stmt->execute([
            'name' => $data['name'],
            'slug' => $slug,
            'category' => $data['category'],
            'description' => $data['description'],
            'price_centavos' => $data['price_centavos'],
            'image_path' => $data['image_path'],
            'is_available' => $data['is_available'],
            'sort_order' => $data['sort_order'],
        ]);

        $created = $this->getItem((int) $this->pdo->lastInsertId());
        if ($created === null) {
            throw new InvalidArgumentException('Unable to load created menu item.');
        }

        return $created;
    }

    /**
     * Updates an existing menu item (admin only).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateItem(int $id, array $input): array
    {
        $existing = $this->getItem($id);
        if ($existing === null) {
            throw new InvalidArgumentException('Menu item not found.');
        }

        $data = $this->validateMenuInput($input, $existing);

        $stmt = $this->pdo->prepare(
            'UPDATE menu_items
             SET name = :name,
                 category = :category,
                 description = :description,
                 price_centavos = :price_centavos,
                 image_path = :image_path,
                 is_available = :is_available,
                 sort_order = :sort_order
             WHERE id = :id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'category' => $data['category'],
            'description' => $data['description'],
            'price_centavos' => $data['price_centavos'],
            'image_path' => $data['image_path'],
            'is_available' => $data['is_available'],
            'sort_order' => $data['sort_order'],
            'id' => $id,
        ]);

        $updated = $this->getItem($id);
        if ($updated === null) {
            throw new InvalidArgumentException('Menu item not found after update.');
        }

        return $updated;
    }

    /**
     * Deletes a menu item (admin only). Order history snapshots remain intact.
     */
    public function deleteItem(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM menu_items WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) {
            throw new InvalidArgumentException('Menu item not found.');
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatItem(array $row): array
    {
        $priceCentavos = (int) $row['price_centavos'];
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
            'category' => (string) $row['category'],
            'description' => (string) $row['description'],
            'price_centavos' => $priceCentavos,
            'price_pesos' => $priceCentavos / 100,
            'price_formatted' => Security::formatPeso($priceCentavos),
            'image_path' => (string) $row['image_path'],
            'is_available' => ((int) $row['is_available']) === 1,
            'sort_order' => (int) $row['sort_order'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $fallback
     * @return array<string, mixed>
     */
    private function validateMenuInput(array $input, ?array $fallback = null): array
    {
        $name = trim((string) ($input['name'] ?? ($fallback['name'] ?? '')));
        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Item name must be between 2 and 120 characters.');
        }

        $category = (string) ($input['category'] ?? ($fallback['category'] ?? 'food'));
        if (!in_array($category, ['food', 'drinks'], true)) {
            throw new InvalidArgumentException('Category must be food or drinks.');
        }

        $description = trim((string) ($input['description'] ?? ($fallback['description'] ?? '')));
        if (mb_strlen($description, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Description must be 255 characters or fewer.');
        }

        $pricePesosRaw = $input['price_pesos'] ?? ($fallback !== null ? $fallback['price_pesos'] : null);
        if (!is_numeric($pricePesosRaw) || (float) $pricePesosRaw <= 0) {
            throw new InvalidArgumentException('Price must be greater than zero.');
        }
        $priceCentavos = (int) round(((float) $pricePesosRaw) * 100);
        if ($priceCentavos <= 0 || $priceCentavos > 10000000) {
            throw new InvalidArgumentException('Price is out of allowed range.');
        }

        $defaultImage = $category === 'drinks' ? 'assets/images/iced-tea.jpg' : 'assets/images/burger.jpg';
        $imagePath = trim((string) ($input['image_path'] ?? ($fallback['image_path'] ?? $defaultImage)));
        if (!preg_match('#^assets/images/[a-zA-Z0-9._-]+$#', $imagePath)) {
            throw new InvalidArgumentException('Image path must point to a valid file inside assets/images/.');
        }

        $isAvailable = array_key_exists('is_available', $input)
            ? ((bool) $input['is_available'] ? 1 : 0)
            : ($fallback !== null ? ($fallback['is_available'] ? 1 : 0) : 1);

        $sortOrder = (int) ($input['sort_order'] ?? ($fallback['sort_order'] ?? 10));

        return [
            'name' => $name,
            'category' => $category,
            'description' => $description,
            'price_centavos' => $priceCentavos,
            'image_path' => $imagePath,
            'is_available' => $isAvailable,
            'sort_order' => $sortOrder,
        ];
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        if ($base === '') {
            $base = 'item';
        }

        $slug = $base;
        $counter = 2;
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM menu_items WHERE slug = :slug');

        while (true) {
            $stmt->execute(['slug' => $slug]);
            if ((int) $stmt->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $base . '-' . $counter;
            $counter++;
        }
    }
}
