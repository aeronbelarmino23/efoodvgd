<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => 'E-FOOD',
        'tagline' => 'Order. Enjoy. Repeat.',
        'currency_symbol' => '₱',
        'first_order_discount_percent' => 10,
        'max_cart_item_qty' => 50,
    ],
    'db' => [
        'host' => getenv('EFOOD_DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('EFOOD_DB_PORT') ?: 3306),
        'name' => getenv('EFOOD_DB_NAME') ?: 'efood',
        'user' => getenv('EFOOD_DB_USER') ?: 'root',
        'pass' => getenv('EFOOD_DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
];
