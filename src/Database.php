<?php
declare(strict_types=1);

namespace EFood;

use PDO;
use PDOException;
use RuntimeException;

/**
 * PDO database connection manager and idempotent schema/seed bootstrapper.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static bool $initialized = false;

    /**
     * Returns the shared PDO connection, initializing schema and seed data once per process.
     */
    public static function connection(): PDO
    {
        if (self::$pdo !== null && self::$initialized) {
            return self::$pdo;
        }

        $config = require dirname(__DIR__) . '/config/config.php';
        $db = $config['db'];

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $dsnWithDb = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['name'],
            $db['charset']
        );

        try {
            self::$pdo = new PDO($dsnWithDb, $db['user'], $db['pass'], $options);
        } catch (PDOException $e) {
            // SQLSTATE[HY000] [1049] = Unknown database: create database and schema automatically.
            if (str_contains($e->getMessage(), '1049') || $e->getCode() === 1049) {
                $dsnServer = sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], $db['port'], $db['charset']);
                $serverPdo = new PDO($dsnServer, $db['user'], $db['pass'], $options);
                $safeDbName = str_replace('`', '``', (string) $db['name']);
                $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                self::$pdo = new PDO($dsnWithDb, $db['user'], $db['pass'], $options);
            } else {
                throw new RuntimeException('Database connection failed.', 0, $e);
            }
        }

        if (!self::$initialized) {
            self::ensureSchemaAndSeed(self::$pdo);
            self::$initialized = true;
        }

        return self::$pdo;
    }

    /**
     * Ensures tables exist and default seed records are present.
     */
    private static function ensureSchemaAndSeed(PDO $pdo): void
    {
        $tableCheck = $pdo->query("SHOW TABLES LIKE 'menu_items'");
        if ($tableCheck === false || $tableCheck->fetchColumn() === false) {
            self::createTables($pdo);
        }

        self::seedDefaultMenu($pdo);
        self::seedDefaultUsers($pdo);
    }

    private static function createTables(PDO $pdo): void
    {
        $statements = [
            "CREATE TABLE IF NOT EXISTS `users` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `full_name` VARCHAR(120) NOT NULL,
                `identifier` VARCHAR(160) NOT NULL,
                `email` VARCHAR(160) DEFAULT NULL,
                `phone` VARCHAR(40) DEFAULT NULL,
                `address` VARCHAR(255) NOT NULL DEFAULT '',
                `password_hash` VARCHAR(255) NOT NULL,
                `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_users_identifier` (`identifier`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `menu_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(120) NOT NULL,
                `slug` VARCHAR(140) NOT NULL,
                `category` ENUM('food', 'drinks') NOT NULL,
                `description` VARCHAR(255) NOT NULL DEFAULT '',
                `price_centavos` INT UNSIGNED NOT NULL,
                `image_path` VARCHAR(255) NOT NULL,
                `is_available` TINYINT(1) NOT NULL DEFAULT 1,
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_menu_slug` (`slug`),
                KEY `idx_menu_category_available` (`category`, `is_available`, `sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `cart_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `menu_item_id` INT UNSIGNED NOT NULL,
                `quantity` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_cart_user_item` (`user_id`, `menu_item_id`),
                CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_cart_menu_item` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `orders` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `order_code` VARCHAR(32) NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `payment_method` ENUM('cod', 'gcash', 'card') NOT NULL,
                `payment_reference` VARCHAR(120) NOT NULL DEFAULT '',
                `delivery_address` VARCHAR(255) NOT NULL DEFAULT '',
                `notes` VARCHAR(255) NOT NULL DEFAULT '',
                `subtotal_centavos` INT UNSIGNED NOT NULL,
                `discount_centavos` INT UNSIGNED NOT NULL DEFAULT 0,
                `discount_label` VARCHAR(80) NOT NULL DEFAULT '',
                `total_centavos` INT UNSIGNED NOT NULL,
                `status` ENUM('pending', 'preparing', 'out_for_delivery', 'delivered', 'cancelled') NOT NULL DEFAULT 'pending',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_orders_code` (`order_code`),
                KEY `idx_orders_user_created` (`user_id`, `created_at`),
                CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `order_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `order_id` INT UNSIGNED NOT NULL,
                `menu_item_id` INT UNSIGNED DEFAULT NULL,
                `item_name` VARCHAR(120) NOT NULL,
                `unit_price_centavos` INT UNSIGNED NOT NULL,
                `quantity` SMALLINT UNSIGNED NOT NULL,
                `line_total_centavos` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_order_items_order` (`order_id`),
                CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_order_items_menu` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }
    }

    private static function seedDefaultMenu(PDO $pdo): void
    {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM menu_items')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $items = [
            [
                'name' => 'Burger',
                'slug' => 'burger',
                'category' => 'food',
                'description' => 'Juicy grilled beef patty with melted cheddar, crisp lettuce, and ripe tomato on a toasted sesame bun.',
                'price_centavos' => 9900,
                'image_path' => 'assets/images/burger.jpg',
                'sort_order' => 1,
            ],
            [
                'name' => 'Pizza',
                'slug' => 'pizza',
                'category' => 'food',
                'description' => 'Freshly baked supreme crust loaded with mozzarella, pepperoni, mushrooms, olives, and bell peppers.',
                'price_centavos' => 14900,
                'image_path' => 'assets/images/pizza.jpg',
                'sort_order' => 2,
            ],
            [
                'name' => 'Fries',
                'slug' => 'fries',
                'category' => 'food',
                'description' => 'Golden crispy shoestring french fries seasoned with sea salt.',
                'price_centavos' => 6900,
                'image_path' => 'assets/images/fries.jpg',
                'sort_order' => 3,
            ],
            [
                'name' => 'Iced Tea',
                'slug' => 'iced-tea',
                'category' => 'drinks',
                'description' => 'Chilled brewed black tea served over ice with fresh lemon and mint.',
                'price_centavos' => 4900,
                'image_path' => 'assets/images/iced-tea.jpg',
                'sort_order' => 4,
            ],
        ];

        $stmt = $pdo->prepare(
            'INSERT INTO menu_items (name, slug, category, description, price_centavos, image_path, is_available, sort_order)
             VALUES (:name, :slug, :category, :description, :price_centavos, :image_path, 1, :sort_order)'
        );

        foreach ($items as $item) {
            $stmt->execute($item);
        }
    }

    private static function seedDefaultUsers(PDO $pdo): void
    {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO users (full_name, identifier, email, phone, address, password_hash, role)
             VALUES (:full_name, :identifier, :email, :phone, :address, :password_hash, :role)'
        );

        $stmt->execute([
            'full_name' => 'Demo Customer',
            'identifier' => 'demo@efood.local',
            'email' => 'demo@efood.local',
            'phone' => '09171234567',
            'address' => '123 Rizal Ave, Manila',
            'password_hash' => password_hash('Demo1234!', PASSWORD_DEFAULT),
            'role' => 'customer',
        ]);

        $stmt->execute([
            'full_name' => 'E-Food Admin',
            'identifier' => 'admin@efood.local',
            'email' => 'admin@efood.local',
            'phone' => '09170000001',
            'address' => 'E-Food Kitchen HQ',
            'password_hash' => password_hash('Admin1234!', PASSWORD_DEFAULT),
            'role' => 'admin',
        ]);
    }
}
