<?php
declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use EFood\AuthService;
use EFood\CartService;
use EFood\Database;
use EFood\Security;

$config = require __DIR__ . '/config/config.php';
$csrfToken = Security::csrfToken();
$initialUser = null;
$initialCart = null;
$dbWarning = null;

try {
    $pdo = Database::connection();
    $auth = new AuthService($pdo);
    $initialUser = $auth->currentUser();
    if ($initialUser !== null) {
        $cartService = new CartService(
            $pdo,
            (int) $config['app']['first_order_discount_percent'],
            (int) $config['app']['max_cart_item_qty']
        );
        $initialCart = $cartService->getCart((int) $initialUser['id']);
    }
} catch (Throwable $e) {
    error_log('E-Food bootstrap error: ' . $e->getMessage());
    $dbWarning = 'Database connection is unavailable. Please ensure MySQL is running in XAMPP.';
}

$bootstrapPayload = json_encode([
    'user' => $initialUser,
    'cart' => $initialCart,
    'csrf_token' => $csrfToken,
    'db_warning' => $dbWarning,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="<?= Security::e($csrfToken) ?>">
    <title>E-FOOD — Order. Enjoy. Repeat.</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>
    <div class="desktop-backdrop">
        <div id="appShell" class="app-shell">
            <!-- Slide-out Drawer -->
            <div id="drawerBackdrop" class="drawer-backdrop hidden" data-action="close-drawer"></div>
            <aside id="appDrawer" class="app-drawer" aria-hidden="true">
                <div class="drawer-header">
                    <div class="drawer-brand">
                        <span class="brand-e">E-</span><span class="brand-food">FOOD</span>
                    </div>
                    <button type="button" class="icon-btn" data-action="close-drawer" aria-label="Close menu">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2" stroke-linecap="round">
                            <path d="M18 6L6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div id="drawerUserCard" class="drawer-user-card"></div>
                <nav class="drawer-nav">
                    <button type="button" class="drawer-link" data-action="nav" data-view="home">Home</button>
                    <button type="button" class="drawer-link" data-action="nav" data-view="menu" data-category="all">Our
                        Menu</button>
                    <button type="button" class="drawer-link" data-action="nav" data-view="cart">My Cart</button>
                    <button type="button" class="drawer-link" data-action="nav" data-view="profile">Profile &amp;
                        Orders</button>
                    <button type="button" id="drawerAdminLink" class="drawer-link hidden" data-action="nav"
                        data-view="admin">Kitchen &amp; Admin</button>
                </nav>
                <div class="drawer-footer">
                    <button type="button" class="btn-outline-danger" data-action="logout">Log Out</button>
                </div>
            </aside>

            <!-- Toast Notification -->
            <div id="toastRegion" class="toast-region" aria-live="polite"></div>

            <!-- Main View Container -->
            <main id="appView" class="app-view"></main>

            <!-- Fixed Bottom Navigation Bar (shown on authenticated main screens) -->
            <nav id="bottomNav" class="bottom-nav hidden" aria-label="Primary navigation">
                <button type="button" class="bottom-nav-item" data-action="nav" data-view="home" data-tab="home">
                    <svg viewBox="0 0 24 24" class="nav-svg" fill="currentColor" aria-hidden="true">
                        <path
                            d="M12 3.17L2.25 11.2a.75.75 0 0 0 .48 1.33H5v7.72c0 .41.34.75.75.75h4.5a.75.75 0 0 0 .75-.75v-4.5h2v4.5c0 .41.34.75.75.75h4.5a.75.75 0 0 0 .75-.75v-7.72h2.27a.75.75 0 0 0 .48-1.33L12 3.17z" />
                    </svg>
                    <span>Home</span>
                </button>
                <button type="button" class="bottom-nav-item" data-action="nav" data-view="menu" data-category="all"
                    data-tab="menu">
                    <svg viewBox="0 0 24 24" class="nav-svg" fill="currentColor" aria-hidden="true">
                        <rect x="3" y="3" width="8" height="8" rx="2" />
                        <rect x="13" y="3" width="8" height="8" rx="2" />
                        <rect x="3" y="13" width="8" height="8" rx="2" />
                        <rect x="13" y="13" width="8" height="8" rx="2" />
                    </svg>
                    <span>Menu</span>
                </button>
                <button type="button" class="bottom-nav-item" data-action="nav" data-view="cart" data-tab="cart">
                    <span class="nav-icon-wrap">
                        <svg viewBox="0 0 24 24" class="nav-svg" fill="currentColor" aria-hidden="true">
                            <path
                                d="M2.25 3a.75.75 0 0 0 0 1.5h1.52l2.18 9.25a2.25 2.25 0 0 0 2.19 1.75h8.72a2.25 2.25 0 0 0 2.19-1.74l1.42-5.99A.75.75 0 0 0 19.75 7H6.15l-.66-2.82A1.5 1.5 0 0 0 4.03 3H2.25zm6.25 14.5a1.75 1.75 0 1 0 0 3.5 1.75 1.75 0 0 0 0-3.5zm9 0a1.75 1.75 0 1 0 0 3.5 1.75 1.75 0 0 0 0-3.5z" />
                        </svg>
                        <span id="navCartBadge" class="nav-cart-badge hidden">0</span>
                    </span>
                    <span>Cart</span>
                </button>
                <button type="button" class="bottom-nav-item" data-action="nav" data-view="profile" data-tab="profile">
                    <svg viewBox="0 0 24 24" class="nav-svg" fill="currentColor" aria-hidden="true">
                        <path
                            d="M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9zm0 1.75c-4.14 0-7.5 2.46-7.5 5.5 0 .69.56 1.25 1.25 1.25h12.5c.69 0 1.25-.56 1.25-1.25 0-3.04-3.36-5.5-7.5-5.5z" />
                    </svg>
                    <span>Profile</span>
                </button>
            </nav>
        </div>
    </div>

    <script id="efood-bootstrap" type="application/json"><?= $bootstrapPayload ?></script>
    <script src="assets/js/app.js" defer></script>
</body>

</html>