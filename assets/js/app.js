(() => {
    'use strict';

    const state = {
        user: null,
        cart: {
            items: [],
            item_count: 0,
            subtotal_centavos: 0,
            subtotal_formatted: '₱0',
            eligible_first_order_discount: false,
            discount_percent: 0,
            discount_centavos: 0,
            discount_formatted: '₱0',
            discount_label: '',
            total_centavos: 0,
            total_formatted: '₱0',
        },
        menu: [],
        orders: [],
        adminData: null,
        view: 'login',
        previousView: 'home',
        menuCategory: 'all',
        menuQuery: '',
        selectedPayment: 'cod',
        paymentReference: '',
        deliveryAddress: '',
        orderNotes: '',
        lastOrder: null,
        receiptOrder: null,
        receiptReturnView: 'profile',
        csrfToken: '',
        busy: false,
        adminTab: 'orders',
    };

    const dom = {
        view: document.getElementById('appView'),
        bottomNav: document.getElementById('bottomNav'),
        navCartBadge: document.getElementById('navCartBadge'),
        drawer: document.getElementById('appDrawer'),
        drawerBackdrop: document.getElementById('drawerBackdrop'),
        drawerUserCard: document.getElementById('drawerUserCard'),
        drawerAdminLink: document.getElementById('drawerAdminLink'),
        toastRegion: document.getElementById('toastRegion'),
    };

    /* =========================================================
       UTILITIES & API CLIENT
       ========================================================= */
    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.textContent = message;
        dom.toastRegion.appendChild(toast);

        window.setTimeout(() => {
            toast.remove();
        }, 3200);
    }

    function syncCsrf(token) {
        if (typeof token === 'string' && token.length > 0) {
            state.csrfToken = token;
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) {
                meta.setAttribute('content', token);
            }
        }
    }

    async function apiRequest(url, options = {}) {
        const method = (options.method || 'GET').toUpperCase();
        const headers = {
            Accept: 'application/json',
        };

        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-Token'] = state.csrfToken;
        }

        const response = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
        });

        let payload = null;
        try {
            payload = await response.json();
        } catch {
            throw new Error('Server returned an unexpected response.');
        }

        if (!response.ok || !payload || !payload.ok) {
            const msg = payload && payload.error ? payload.error : 'Request failed.';
            throw new Error(msg);
        }

        return payload.data;
    }

    function emptyCart() {
        return {
            items: [],
            item_count: 0,
            subtotal_centavos: 0,
            subtotal_formatted: '₱0',
            eligible_first_order_discount: Boolean(state.user && state.user.eligible_first_order_discount),
            discount_percent: 0,
            discount_centavos: 0,
            discount_formatted: '₱0',
            discount_label: '',
            total_centavos: 0,
            total_formatted: '₱0',
        };
    }

    /* =========================================================
       INLINE SVG ILLUSTRATIONS
       ========================================================= */
    const ICONS = {
        back: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>',
        hamburger: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>',
        cartHeader: '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.5" fill="currentColor"/><circle cx="17" cy="20" r="1.5" fill="currentColor"/><path d="M2.5 3.5h2.7l2.2 10.5a1.5 1.5 0 0 0 1.5 1.2h8.5a1.5 1.5 0 0 0 1.45-1.15L20.5 7H6.2"/></svg>',
        trash: '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>',
        mail: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#333" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>',
        mailSolid: '<svg width="18" height="18" viewBox="0 0 24 24" fill="#111"><path d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zm0 2v.4l8 5.2 8-5.2V7H4zm16 10V9.7l-7.45 4.84a1 1 0 0 1-1.1 0L4 9.7V17h16z"/></svg>',
        lock: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><circle cx="12" cy="16" r="1" fill="#222"/></svg>',
        lockSolid: '<svg width="18" height="18" viewBox="0 0 24 24" fill="#111"><path d="M17 10h-1V7a4 4 0 1 0-8 0v3H7a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2zm-7-3a2 2 0 1 1 4 0v3h-4V7zm2 10a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3z"/></svg>',
        userSolid: '<svg width="18" height="18" viewBox="0 0 24 24" fill="#111"><path d="M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9zm0 2c-4.42 0-8 2.24-8 5v1.5c0 .55.45 1 1 1h14c.55 0 1-.45 1-1V19c0-2.76-3.58-5-8-5z"/></svg>',
        eyeOpen: '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>',
        eyeOff: '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-6.5 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94"/><path d="M9.9 4.24A10.8 10.8 0 0 1 12 4c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19"/><path d="m1 1 22 22"/></svg>',
        arrowRight: '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>',
        search: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#888" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
        printer: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>',
        download: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
    };

    function chefLogoSvg(size = 128) {
        return `
        <svg class="logo-mark" width="${size}" height="${size}" viewBox="0 0 160 160" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <!-- Tilted Chef Hat -->
            <g transform="translate(18, 6) rotate(-18 52 38)">
                <path d="M31 46 C18 46 13 31 24 22 C24 10 42 5 52 14 C62 5 80 10 80 22 C91 31 86 46 73 46 Z" fill="#FFFFFF" stroke="#000000" stroke-width="4.5" stroke-linejoin="round"/>
                <path d="M35 46 L38 62 L66 62 L69 46 Z" fill="#000000"/>
                <path d="M36 55 C45 52 59 52 68 55" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round"/>
            </g>
            <!-- Stylized 'e' with fork crossbar -->
            <path d="M126 105 C126 78 107 62 83 62 C57 62 40 81 40 106 C40 133 58 148 85 148 C105 148 119 138 124 125 L107 125 C102 132 94 135 85 135 C68 135 58 125 56 110 L126 110 Z M57 98 C60 83 70 75 83 75 C97 75 107 83 109 98 Z" fill="#000000"/>
            <!-- Fork handle overlapping crossbar -->
            <rect x="44" y="100" width="78" height="7.5" rx="3" fill="#000000"/>
            <path d="M18 93 L38 93 C44 93 46 98 46 103.5 C46 109 44 114 38 114 L18 114 L18 109.5 L33 109.5 L33 106 L18 106 L18 101.5 L33 101.5 L33 97.5 L18 97.5 Z" fill="#000000"/>
        </svg>`;
    }

    function loginWaveSvg() {
        return `
        <svg viewBox="0 0 400 120" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0,44 C78,4 138,32 195,70 C252,108 312,92 355,60 C380,42 394,45 400,52 L400,120 L0,120 Z" fill="#FFA858"/>
            <path d="M0,84 C72,42 128,74 190,94 C252,114 316,96 358,76 C380,66 393,69 400,76 L400,120 L0,120 Z" fill="#FF7800"/>
        </svg>`;
    }

    function signupRibbonSvg() {
        return `
        <svg class="signup-hero-ribbon" viewBox="0 0 400 240" preserveAspectRatio="none" aria-hidden="true">
            <rect width="400" height="240" fill="#FF7800"/>
            <path d="M310,-10 L175,115 C150,138 152,162 182,182 L410,310 L410,210 L235,112 L385,-10 Z" fill="#FFA858" opacity="0.88"/>
            <path d="M-20,95 L42,145 C58,158 56,178 36,195 L-20,235 Z" fill="#FFB977" opacity="0.82"/>
        </svg>`;
    }

    function moodSmileSvg() {
        return `
        <svg width="74" height="58" viewBox="0 0 74 58" fill="none" aria-hidden="true">
            <circle cx="11" cy="24" r="4.5" fill="#4A1708"/>
            <circle cx="62" cy="14" r="4.5" fill="#4A1708"/>
            <path d="M13 33 C25 52 56 48 64 23" stroke="#4A1708" stroke-width="7.5" stroke-linecap="round"/>
        </svg>`;
    }

    function paymentMethodIcon(method) {
        if (method === 'cod') {
            return `
            <svg width="42" height="28" viewBox="0 0 42 28" fill="none" aria-hidden="true">
                <rect x="1" y="3" width="40" height="22" rx="4" fill="#45D138" stroke="#188C12" stroke-width="1.8"/>
                <rect x="5" y="7" width="32" height="14" rx="2" fill="#7BF06E"/>
                <circle cx="21" cy="14" r="6" fill="#45D138" stroke="#188C12" stroke-width="1.5"/>
                <text x="21" y="17.5" text-anchor="middle" font-size="10" font-weight="800" fill="#136F0E">0</text>
            </svg>`;
        }
        if (method === 'gcash') {
            return `
            <svg width="42" height="36" viewBox="0 0 42 36" fill="none" aria-hidden="true">
                <rect x="4" y="1" width="34" height="34" rx="8" fill="#0066F5"/>
                <circle cx="21" cy="15" r="8.5" stroke="#FFFFFF" stroke-width="2.4"/>
                <path d="M21 15h6.5" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round"/>
                <text x="21" y="31" text-anchor="middle" font-size="6.8" font-weight="800" fill="#FFFFFF">GCash</text>
            </svg>`;
        }
        return `
        <svg width="44" height="32" viewBox="0 0 44 32" fill="none" aria-hidden="true">
            <rect x="6" y="2" width="34" height="21" rx="3.5" transform="rotate(-8 6 2)" fill="#1A3B7A"/>
            <rect x="2" y="9" width="36" height="21" rx="3.5" fill="#1D75BD"/>
            <rect x="2" y="13" width="36" height="4" fill="#8CD3FF"/>
            <rect x="6" y="21" width="7" height="5" rx="1" fill="#F9C74F"/>
            <circle cx="30" cy="24" r="2.5" fill="#EA4335"/>
            <circle cx="33" cy="24" r="2.5" fill="#FBBC05" opacity="0.9"/>
        </svg>`;
    }

    function promoTagSvg() {
        return `
        <svg width="50" height="50" viewBox="0 0 50 50" fill="none" aria-hidden="true">
            <path d="M27.5 7H12a5 5 0 0 0-5 5v15.5a4 4 0 0 0 1.17 2.83l15.5 15.5a4 4 0 0 0 5.66 0l12.5-12.5a4 4 0 0 0 0-5.66l-15.5-15.5A4 4 0 0 0 27.5 7Z" fill="#FF7800"/>
            <circle cx="15.5" cy="15.5" r="3" fill="#FBEAD2"/>
        </svg>`;
    }

    function promoRaysSvg() {
        return `
        <svg class="promo-rays" width="26" height="24" viewBox="0 0 26 24" fill="none" aria-hidden="true">
            <path d="M4 16L9 4M12 18L19 7M16 21L24 16" stroke="#E87A24" stroke-width="3" stroke-linecap="round"/>
        </svg>`;
    }

    function successCheckSvg() {
        return `
        <svg width="190" height="164" viewBox="0 0 190 164" fill="none" aria-hidden="true">
            <!-- Celebratory orange rays -->
            <path d="M22 42L10 24M32 34L26 12M42 29L43 10" stroke="#FF7800" stroke-width="5.5" stroke-linecap="round"/>
            <path d="M168 42L180 24M158 34L164 12M148 29L147 10" stroke="#FF7800" stroke-width="5.5" stroke-linecap="round"/>
            <!-- Green circle + crisp white checkmark -->
            <circle cx="95" cy="94" r="64" fill="#00B300"/>
            <path d="M64 95L85 116L127 72" stroke="#FFFFFF" stroke-width="14" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>`;
    }

    function deliveryBagSvg() {
        return `
        <svg viewBox="0 0 400 165" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
            <!-- Cream hills -->
            <path d="M0 112 C60 66 130 92 185 104 C245 118 308 32 372 48 C388 52 396 60 400 66 L400 165 L0 165 Z" fill="#F8E1B4"/>
            <!-- Green leaves left & right -->
            <path d="M120 156 C96 154 78 134 86 118 C104 118 122 134 126 156 Z" fill="#46B828"/>
            <path d="M126 156 C106 142 100 114 114 98 C128 106 136 130 132 156 Z" fill="#70D63D"/>
            <path d="M276 156 C296 154 316 134 308 118 C290 118 274 134 270 156 Z" fill="#46B828"/>
            <path d="M270 156 C290 142 296 114 282 98 C268 106 260 130 264 156 Z" fill="#70D63D"/>
            <!-- Bag handle -->
            <path d="M168 38 V26 C168 18 175 12 184 12 H216 C225 12 232 18 232 26 V38" stroke="#A65514" stroke-width="13" stroke-linecap="round" fill="none"/>
            <!-- Paper bag body -->
            <path d="M138 38 H254 L270 158 H122 Z" fill="#FAD096"/>
            <path d="M254 38 L272 158 L254 158 L244 46 Z" fill="#E99A48"/>
            <rect x="138" y="34" width="116" height="12" rx="4" fill="#FAD096"/>
            <!-- Mini E-food emblem on bag -->
            <g transform="translate(206, 52) scale(0.32)">
                <path d="M35 28 C22 28 17 15 26 8 C31 0 46 0 51 8 C60 15 55 28 42 28 Z" fill="#FFF" stroke="#000" stroke-width="5"/>
                <path d="M74 68 C74 48 61 36 44 36 C25 36 13 50 13 68 C13 87 26 98 45 98 C60 98 70 91 73 82 L60 82 C57 87 51 89 45 89 C33 89 26 82 25 71 L74 71 Z M25 63 C28 52 35 46 44 46 C54 46 61 52 62 63 Z" fill="#000"/>
                <rect x="16" y="64" width="54" height="6" fill="#000"/>
            </g>
            <!-- Orange cloche tray icon on bag -->
            <path d="M160 124 C160 104 176 92 193 92 C210 92 226 104 226 124 Z" fill="#FF7800" stroke="#5A2506" stroke-width="3"/>
            <circle cx="193" cy="88" r="4.5" fill="#5A2506"/>
            <rect x="154" y="124" width="78" height="7" rx="3.5" fill="#5A2506"/>
            <path d="M150 96L142 86M156 90L153 78M164 87L165 76" stroke="#FF7800" stroke-width="3.5" stroke-linecap="round"/>
        </svg>`;
    }

    /* =========================================================
       NAVIGATION & DATA LOADING
       ========================================================= */
    function isAuthenticated() {
        return state.user !== null;
    }

    function openDrawer() {
        dom.drawer.classList.add('open');
        dom.drawer.setAttribute('aria-hidden', 'false');
        dom.drawerBackdrop.classList.remove('hidden');
    }

    function closeDrawer() {
        dom.drawer.classList.remove('open');
        dom.drawer.setAttribute('aria-hidden', 'true');
        dom.drawerBackdrop.classList.add('hidden');
    }

    function updateChrome() {
        const showNavViews = ['home', 'menu', 'cart', 'profile', 'admin'];
        const shouldShowBottomNav = isAuthenticated() && showNavViews.includes(state.view);

        dom.bottomNav.classList.toggle('hidden', !shouldShowBottomNav);
        dom.view.classList.toggle('with-bottom-nav', shouldShowBottomNav);

        const count = Number(state.cart.item_count || 0);
        dom.navCartBadge.textContent = String(count);
        dom.navCartBadge.classList.toggle('hidden', count <= 0);

        document.querySelectorAll('.bottom-nav-item').forEach((btn) => {
            const tab = btn.dataset.tab;
            btn.classList.toggle('active', tab === state.view);
        });

        if (state.user) {
            const contact = state.user.email || state.user.phone || state.user.identifier;
            dom.drawerUserCard.innerHTML = `
                <strong>${escapeHtml(state.user.full_name)}</strong>
                <span>${escapeHtml(contact)}</span>
            `;
            dom.drawerAdminLink.classList.toggle('hidden', state.user.role !== 'admin');
        } else {
            dom.drawerUserCard.innerHTML = '';
            dom.drawerAdminLink.classList.add('hidden');
        }
    }

    async function navigateTo(view, opts = {}) {
        closeDrawer();

        if (!isAuthenticated() && !['login', 'register'].includes(view)) {
            view = 'login';
        }
        if (isAuthenticated() && ['login', 'register'].includes(view)) {
            view = 'home';
        }

        if (opts.category) {
            state.menuCategory = opts.category;
        }

        if (view !== state.view) {
            state.previousView = state.view;
        }
        state.view = view;
        render();

        if (view === 'menu') {
            await loadMenu();
        } else if (view === 'cart' || view === 'payment') {
            await loadCart();
        } else if (view === 'profile') {
            await loadOrders();
        } else if (view === 'admin') {
            await loadAdminData();
        }
    }

    async function loadMenu() {
        try {
            const params = new URLSearchParams();
            if (state.menuCategory && state.menuCategory !== 'all') {
                params.set('category', state.menuCategory);
            }
            if (state.menuQuery.trim() !== '') {
                params.set('q', state.menuQuery.trim());
            }
            const query = params.toString();
            const data = await apiRequest(`api/menu.php${query ? `?${query}` : ''}`);
            state.menu = data.items || [];
            if (state.view === 'menu') {
                renderMenuList();
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    async function loadCart() {
        if (!isAuthenticated()) {
            return;
        }
        try {
            const data = await apiRequest('api/cart.php');
            state.cart = data;
            if (state.user) {
                state.user.eligible_first_order_discount = Boolean(data.eligible_first_order_discount);
            }
            updateChrome();
            if (state.view === 'cart' || state.view === 'payment') {
                render();
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    async function loadOrders() {
        if (!isAuthenticated()) {
            return;
        }
        try {
            const data = await apiRequest('api/orders.php');
            state.orders = data.orders || [];
            if (state.view === 'profile') {
                render();
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    async function loadAdminData() {
        if (!state.user || state.user.role !== 'admin') {
            return;
        }
        try {
            const data = await apiRequest('api/admin.php');
            state.adminData = data;
            if (state.view === 'admin') {
                render();
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    /* =========================================================
       VIEW RENDERERS
       ========================================================= */
    function render() {
        updateChrome();

        switch (state.view) {
            case 'login':
                dom.view.innerHTML = renderLoginView();
                break;
            case 'register':
                dom.view.innerHTML = renderRegisterView();
                break;
            case 'home':
                dom.view.innerHTML = renderHomeView();
                break;
            case 'menu':
                dom.view.innerHTML = renderMenuView();
                break;
            case 'cart':
                dom.view.innerHTML = renderCartView();
                break;
            case 'payment':
                dom.view.innerHTML = renderPaymentView();
                break;
            case 'success':
                dom.view.innerHTML = renderSuccessView();
                break;
            case 'receipt':
                dom.view.innerHTML = renderReceiptView();
                break;
            case 'profile':
                dom.view.innerHTML = renderProfileView();
                break;
            case 'admin':
                dom.view.innerHTML = renderAdminView();
                break;
            default:
                dom.view.innerHTML = renderHomeView();
        }
    }

    function renderLoginView() {
        return `
        <section class="login-screen">
            <div class="login-body">
                ${chefLogoSvg(128)}
                <h1 class="brand-wordmark"><span class="brand-e">E-</span><span class="brand-food">FOOD</span></h1>
                <p class="brand-tagline">Order. Enjoy. Repeat.</p>

                <form id="loginForm" class="auth-form" novalidate>
                    <div class="pill-input-group">
                        ${ICONS.mail}
                        <input type="text" name="contact" placeholder="Email Address" autocomplete="username" required>
                    </div>
                    <div class="pill-input-group">
                        ${ICONS.lock}
                        <input type="password" name="password" placeholder="Password" autocomplete="current-password" required>
                        <button type="button" class="eye-toggle" data-action="toggle-password" aria-label="Show password">
                            ${ICONS.eyeOff}
                        </button>
                    </div>
                    <div class="login-submit-wrap">
                        <button type="submit" class="btn-pill-orange" ${state.busy ? 'disabled' : ''}>Login</button>
                    </div>
                </form>

                <p class="auth-switch-text">
                    Don't have an account?
                    <button type="button" class="text-link-orange" data-action="nav" data-view="register">Sign Up</button>
                </p>

                <div class="demo-helper">
                    <button type="button" class="demo-chip" data-action="fill-demo" data-role="customer">Demo Customer</button>
                    <button type="button" class="demo-chip" data-action="fill-demo" data-role="admin">Demo Admin</button>
                </div>
            </div>

            <div class="login-wave-footer">
                ${loginWaveSvg()}
            </div>
        </section>`;
    }

    function renderRegisterView() {
        return `
        <section class="signup-screen">
            <div class="signup-hero">
                ${signupRibbonSvg()}
                <div class="signup-hero-top">
                    <button type="button" class="icon-btn" style="color:#fff" data-action="nav" data-view="login" aria-label="Back to login">
                        ${ICONS.back}
                    </button>
                    <button type="button" class="signup-dots-btn" data-action="nav" data-view="login" aria-label="Back to login">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="2.2"/><circle cx="12" cy="12" r="2.2"/><circle cx="19" cy="12" r="2.2"/></svg>
                    </button>
                </div>
                <h1 class="signup-hero-title">CREATE YOUR<br>ACCOUNT</h1>
            </div>

            <div class="signup-sheet">
                <form id="registerForm" class="underline-field-list" novalidate>
                    <div class="underline-input-group">
                        ${ICONS.userSolid}
                        <input type="text" name="full_name" placeholder="Full Name" autocomplete="name" required>
                    </div>
                    <div class="underline-input-group">
                        ${ICONS.mailSolid}
                        <input type="text" name="contact" placeholder="Phone or Email" autocomplete="email" required>
                    </div>
                    <div class="underline-input-group">
                        ${ICONS.lockSolid}
                        <input type="password" name="password" placeholder="Password" autocomplete="new-password" required>
                        <button type="button" class="eye-toggle" data-action="toggle-password" aria-label="Show password">
                            ${ICONS.eyeOff}
                        </button>
                    </div>
                    <div class="underline-input-group">
                        ${ICONS.lockSolid}
                        <input type="password" name="confirm_password" placeholder="Confirm Password" autocomplete="new-password" required>
                        <button type="button" class="eye-toggle" data-action="toggle-password" aria-label="Show confirm password">
                            ${ICONS.eyeOff}
                        </button>
                    </div>

                    <div class="signup-actions">
                        <button type="submit" class="btn-pill-orange" ${state.busy ? 'disabled' : ''}>SIGN UP</button>
                    </div>
                </form>

                <p class="auth-switch-text" style="margin-top:20px">
                    Already have an account?
                    <button type="button" class="text-link-orange" data-action="nav" data-view="login">Login</button>
                </p>
            </div>
        </section>`;
    }

    function renderCartHeaderBtn() {
        const count = Number(state.cart.item_count || 0);
        return `
        <button type="button" class="icon-btn cart-badge-btn" data-action="nav" data-view="cart" aria-label="Open cart">
            ${ICONS.cartHeader}
            ${count > 0 ? `<span class="cart-count-pill">${count}</span>` : ''}
        </button>`;
    }

    function renderHomeView() {
        return `
        <header class="top-bar">
            <button type="button" class="icon-btn" data-action="open-drawer" aria-label="Open menu drawer">
                ${ICONS.hamburger}
            </button>
            ${renderCartHeaderBtn()}
        </header>

        <section class="home-content">
            <h1 class="page-title">Select Your Order</h1>

            <button type="button" class="category-card" data-action="nav" data-view="menu" data-category="food">
                <img src="assets/images/burger.jpg" alt="Food" class="category-card-thumb">
                <span class="category-card-title">Food</span>
                <span class="circle-arrow-badge">${ICONS.arrowRight}</span>
            </button>

            <button type="button" class="category-card" data-action="nav" data-view="menu" data-category="drinks">
                <img src="assets/images/iced-tea.jpg" alt="Drinks" class="category-card-thumb">
                <span class="category-card-title">Drinks</span>
                <span class="circle-arrow-badge">${ICONS.arrowRight}</span>
            </button>

            <div class="mood-banner">
                <div class="mood-text">Good Food<br>&nbsp;&nbsp;&nbsp;Good Mood!</div>
                ${moodSmileSvg()}
            </div>

            <div class="home-explore-wrap">
                <button type="button" class="btn-pill-orange" data-action="nav" data-view="menu" data-category="all">
                    Explore Menu
                </button>
            </div>
        </section>`;
    }

    function renderMenuView() {
        const cats = [
            { id: 'all', label: 'All' },
            { id: 'food', label: 'Food' },
            { id: 'drinks', label: 'Drinks' },
        ];

        return `
        <header class="top-bar">
            <button type="button" class="icon-btn" data-action="nav" data-view="home" aria-label="Back to home">
                ${ICONS.back}
            </button>
            ${renderCartHeaderBtn()}
        </header>

        <section class="menu-content">
            <h1 class="page-title" style="margin-bottom:8px">Our Menu</h1>

            <div class="menu-controls">
                <div class="filter-pills">
                    ${cats.map((c) => `
                        <button type="button"
                            class="filter-pill ${state.menuCategory === c.id ? 'active' : ''}"
                            data-action="filter-category"
                            data-category="${c.id}">
                            ${escapeHtml(c.label)}
                        </button>
                    `).join('')}
                </div>
                <div class="menu-search-box">
                    ${ICONS.search}
                    <input id="menuSearchInput" type="search" placeholder="Search burger, pizza, iced tea..." value="${escapeHtml(state.menuQuery)}">
                </div>
            </div>

            <div id="menuListContainer" class="menu-list">
                ${buildMenuCardsHtml()}
            </div>
        </section>`;
    }

    function buildMenuCardsHtml() {
        if (!state.menu.length) {
            return `
            <div class="empty-state">
                <h3>No matching items</h3>
                <p>Try another category or clear your search filter.</p>
            </div>`;
        }

        return state.menu.map((item) => `
            <article class="menu-card">
                <img src="${escapeHtml(item.image_path)}" alt="${escapeHtml(item.name)}" class="menu-card-img">
                <div class="menu-card-info">
                    <h2 class="menu-card-name">${escapeHtml(item.name)}</h2>
                    <p class="menu-card-price">${escapeHtml(item.price_formatted)}</p>
                    ${item.description ? `<p class="menu-card-desc">${escapeHtml(item.description)}</p>` : ''}
                </div>
                <button type="button" class="btn-add-item" data-action="add-to-cart" data-id="${item.id}">
                    Add <span>+</span>
                </button>
            </article>
        `).join('');
    }

    function renderMenuList() {
        const container = document.getElementById('menuListContainer');
        if (container) {
            container.innerHTML = buildMenuCardsHtml();
        }
    }

    function renderCartView() {
        const items = state.cart.items || [];
        const hasItems = items.length > 0;

        return `
        <header class="top-bar bordered">
            <button type="button" class="icon-btn" data-action="nav" data-view="menu" aria-label="Back to menu">
                ${ICONS.back}
            </button>
            <button type="button" class="icon-btn" data-action="clear-cart" aria-label="Clear cart" ${hasItems ? '' : 'disabled'}>
                ${ICONS.trash}
            </button>
        </header>

        <section class="cart-content">
            ${!hasItems ? `
                <div class="empty-state">
                    <h3>Your Cart is Empty</h3>
                    <p>Add delicious burgers, pizza, fries, or iced tea from our menu.</p>
                    <button type="button" class="btn-pill-orange compact" style="max-width:220px" data-action="nav" data-view="menu" data-category="all">
                        Explore Menu
                    </button>
                </div>
            ` : `
                <div class="cart-list">
                    ${items.map((item) => `
                        <div class="cart-row">
                            <img src="${escapeHtml(item.image_path)}" alt="${escapeHtml(item.name)}" class="cart-row-img">
                            <div class="cart-row-mid">
                                <h2 class="cart-row-name">${escapeHtml(item.name)}</h2>
                                <p class="cart-row-unit">${escapeHtml(item.unit_price_formatted)}</p>
                                <div class="qty-stepper">
                                    <button type="button" class="qty-btn" data-action="qty-dec" data-id="${item.menu_item_id}" data-qty="${item.quantity}" aria-label="Decrease quantity">-</button>
                                    <span class="qty-val">${item.quantity}</span>
                                    <button type="button" class="qty-btn" data-action="qty-inc" data-id="${item.menu_item_id}" data-qty="${item.quantity}" aria-label="Increase quantity">+</button>
                                </div>
                            </div>
                            <div class="cart-row-subtotal">${escapeHtml(item.line_total_formatted)}</div>
                        </div>
                    `).join('')}
                </div>

                <hr class="cart-divider">

                <div class="cart-total-row">
                    <span class="cart-total-label">Total</span>
                    <span class="cart-total-value">${escapeHtml(state.cart.subtotal_formatted)}</span>
                </div>

                <div class="cart-order-wrap">
                    <button type="button" class="btn-pill-orange" data-action="nav" data-view="payment">
                        Order Now
                    </button>
                </div>
            `}
        </section>`;
    }

    function renderPaymentView() {
        const items = state.cart.items || [];
        if (!items.length) {
            return `
            <header class="top-bar">
                <button type="button" class="icon-btn" data-action="nav" data-view="cart" aria-label="Back to cart">
                    ${ICONS.back}
                </button>
                <span></span>
            </header>
            <div class="empty-state">
                <h3>Nothing to pay yet</h3>
                <p>Your cart is currently empty.</p>
                <button type="button" class="btn-pill-orange compact" style="max-width:220px" data-action="nav" data-view="menu">Browse Menu</button>
            </div>`;
        }

        const methods = [
            { id: 'cod', label: 'Cash on Delivery' },
            { id: 'gcash', label: 'Gcash' },
            { id: 'card', label: 'Credit/Debit Card' },
        ];

        const defaultAddr = state.deliveryAddress || (state.user && state.user.address) || '';
        const promoEligible = Boolean(state.cart.eligible_first_order_discount);

        return `
        <header class="top-bar">
            <button type="button" class="icon-btn" data-action="nav" data-view="cart" aria-label="Back to cart">
                ${ICONS.back}
            </button>
            <span></span>
        </header>

        <section class="payment-content">
            <h1 class="page-title" style="margin-bottom:6px">Payment</h1>

            <div class="payment-card" role="radiogroup" aria-label="Payment Method">
                ${methods.map((m) => `
                    <label class="payment-option ${state.selectedPayment === m.id ? 'selected' : ''}" data-action="select-payment" data-method="${m.id}">
                        <input class="payment-radio" type="radio" name="payment_method" value="${m.id}" ${state.selectedPayment === m.id ? 'checked' : ''}>
                        <span class="payment-option-left">
                            ${paymentMethodIcon(m.id)}
                            <span class="payment-option-label">${escapeHtml(m.label)}</span>
                        </span>
                        <span class="radio-ring"></span>
                    </label>
                `).join('')}
            </div>

            <div class="payment-extra-box">
                <label for="deliveryAddressInput">Delivery Address</label>
                <input id="deliveryAddressInput" type="text" placeholder="House no., Street, Barangay, City" value="${escapeHtml(defaultAddr)}">

                ${state.selectedPayment === 'gcash' ? `
                    <label for="paymentRefInput">GCash Mobile Number</label>
                    <input id="paymentRefInput" type="tel" placeholder="09XXXXXXXXX" value="${escapeHtml(state.paymentReference)}">
                ` : ''}

                ${state.selectedPayment === 'card' ? `
                    <label for="paymentRefInput">Cardholder Name (Demo Checkout)</label>
                    <input id="paymentRefInput" type="text" placeholder="Name on card" value="${escapeHtml(state.paymentReference)}">
                ` : ''}

                <label for="orderNotesInput">Delivery Notes (Optional)</label>
                <input id="orderNotesInput" type="text" placeholder="e.g., Extra ketchup, call upon arrival" value="${escapeHtml(state.orderNotes)}">
            </div>

            <div class="promo-card">
                ${promoTagSvg()}
                <div class="promo-text">
                    <h4>Get 10% OFF</h4>
                    <p>on your first order!</p>
                    <span class="promo-status-tag">
                        ${promoEligible ? '10% First-Order Discount Applied!' : 'Welcome promo already used'}
                    </span>
                </div>
                ${promoRaysSvg()}
            </div>

            <div class="checkout-summary">
                <div class="summary-line">
                    <span>Subtotal (${state.cart.item_count} ${state.cart.item_count === 1 ? 'item' : 'items'})</span>
                    <span>${escapeHtml(state.cart.subtotal_formatted)}</span>
                </div>
                ${promoEligible && state.cart.discount_centavos > 0 ? `
                    <div class="summary-line discount">
                        <span>First Order Promo (-10%)</span>
                        <span>-${escapeHtml(state.cart.discount_formatted)}</span>
                    </div>
                ` : ''}
                <div class="summary-line total">
                    <span>Total to Pay</span>
                    <span>${escapeHtml(state.cart.total_formatted)}</span>
                </div>
            </div>

            <button type="button" class="btn-pill-orange" data-action="confirm-order" ${state.busy ? 'disabled' : ''}>
                Confirm Order
            </button>
        </section>`;
    }

    function renderSuccessView() {
        const order = state.lastOrder;
        return `
        <section class="success-screen">
            <div class="success-main">
                <div class="success-check-wrap">
                    ${successCheckSvg()}
                </div>

                <h1 class="success-title">Order Successfully<br>Placed!</h1>
                <p class="success-subtitle">Thank you for ordering.</p>

                ${order ? `
                    <div class="success-order-pill">
                        ${escapeHtml(order.order_code)} • ${escapeHtml(order.payment_method_label)} • ${escapeHtml(order.total_formatted)}
                    </div>
                ` : '<div style="height:24px"></div>'}

                <div class="success-btn-wrap" style="display:flex;flex-direction:column;gap:10px">
                    <button type="button" class="btn-pill-orange" data-action="nav" data-view="home">
                        Back to Home
                    </button>
                    ${order ? `
                        <button type="button" class="btn-pill-outline" data-action="view-receipt" data-id="${order.id}" data-return="success">
                            View Receipt
                        </button>
                    ` : ''}
                </div>
            </div>

            <div class="success-bag-footer">
                ${deliveryBagSvg()}
            </div>
        </section>`;
    }

    function formatReceiptDate(isoString) {
        if (!isoString) {
            return '';
        }
        const normalized = String(isoString).replace(' ', 'T');
        const date = new Date(normalized);
        if (Number.isNaN(date.getTime())) {
            return String(isoString);
        }
        return date.toLocaleString('en-PH', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
        });
    }

    function buildBarcodeBars(code) {
        const seed = String(code || 'EF-0000');
        const widths = [2, 1, 3, 1, 2, 2, 1, 3, 1, 1, 2, 3, 1, 2, 1, 3, 2, 1, 2, 1, 3, 2];
        return widths.map((w, i) => {
            const charCode = seed.charCodeAt(i % seed.length) || 65;
            const barWidth = ((charCode + w) % 3) + 1;
            return `<span style="width:${barWidth}px"></span>`;
        }).join('');
    }

    function downloadReceiptText(order) {
        if (!order) {
            return;
        }
        const divider = '----------------------------------------';
        const lines = [
            '                 E-FOOD                 ',
            '          Order. Enjoy. Repeat.         ',
            '         OFFICIAL ORDER RECEIPT         ',
            divider,
            `Order Code   : ${order.order_code}`,
            `Date         : ${formatReceiptDate(order.created_at)}`,
            `Status       : ${String(order.status || '').replace(/_/g, ' ').toUpperCase()}`,
            `Customer     : ${order.customer_name || ''}`,
            `Contact      : ${order.customer_contact || ''}`,
            `Address      : ${order.delivery_address || 'Standard Delivery'}`,
            `Payment      : ${order.payment_method_label}`,
        ];
        if (order.payment_reference) {
            lines.push(`Reference    : ${order.payment_reference}`);
        }
        if (order.notes) {
            lines.push(`Notes        : ${order.notes}`);
        }
        lines.push(divider);
        lines.push('ITEMS:');
        (order.items || []).forEach((it) => {
            lines.push(`${it.quantity}x ${it.item_name} (@ ${it.unit_price_formatted}) = ${it.line_total_formatted}`);
        });
        lines.push(divider);
        lines.push(`Subtotal     : ${order.subtotal_formatted}`);
        if (Number(order.discount_centavos) > 0) {
            lines.push(`${order.discount_label || 'Discount'} : -${order.discount_formatted}`);
        }
        lines.push(`TOTAL        : ${order.total_formatted}`);
        lines.push(divider);
        lines.push('     Thank you for ordering E-FOOD!     ');

        const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${order.order_code || 'efood-receipt'}.txt`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    }

    async function openReceipt(orderId, returnView = 'profile') {
        state.receiptReturnView = returnView;
        const cached =
            (state.lastOrder && Number(state.lastOrder.id) === orderId && state.lastOrder) ||
            (state.orders || []).find((o) => Number(o.id) === orderId) ||
            (state.adminData && (state.adminData.orders || []).find((o) => Number(o.id) === orderId)) ||
            null;

        state.receiptOrder = cached;
        await navigateTo('receipt');

        try {
            const data = await apiRequest(`api/orders.php?id=${encodeURIComponent(String(orderId))}`);
            if (data && data.order) {
                state.receiptOrder = data.order;
                if (state.view === 'receipt') {
                    render();
                }
            }
        } catch (err) {
            if (!cached) {
                showToast(err.message, 'error');
                await navigateTo(returnView);
            }
        }
    }

    function renderReceiptView() {
        const order = state.receiptOrder;
        const backView = state.receiptReturnView || 'profile';

        if (!order) {
            return `
            <header class="top-bar bordered no-print">
                <button type="button" class="icon-btn" data-action="nav" data-view="${escapeHtml(backView)}" aria-label="Back">
                    ${ICONS.back}
                </button>
                <strong style="font-size:17px;font-weight:800">Order Receipt</strong>
                <span></span>
            </header>
            <div class="section-pad"><p>Loading receipt...</p></div>`;
        }

        const hasDiscount = Number(order.discount_centavos || 0) > 0;

        return `
        <header class="top-bar bordered no-print">
            <button type="button" class="icon-btn" data-action="nav" data-view="${escapeHtml(backView)}" aria-label="Back">
                ${ICONS.back}
            </button>
            <strong style="font-size:17px;font-weight:800">Order Receipt</strong>
            <button type="button" class="icon-btn" data-action="print-receipt" aria-label="Print receipt">
                ${ICONS.printer}
            </button>
        </header>

        <section class="receipt-page">
            <article class="receipt-paper">
                <div class="receipt-brand-head">
                    ${chefLogoSvg(54)}
                    <h1 class="receipt-brand-title"><span class="brand-e">E-</span><span class="brand-food">FOOD</span></h1>
                    <div class="receipt-subtitle">Official Order Receipt</div>
                    <span class="status-badge status-${escapeHtml(order.status)}" style="margin-top:4px">
                        ${escapeHtml(String(order.status || '').replace(/_/g, ' '))}
                    </span>
                </div>

                <hr class="receipt-dash">

                <div class="receipt-meta-grid">
                    <div class="receipt-meta-row">
                        <span class="receipt-meta-key">Order No.</span>
                        <span class="receipt-meta-val">${escapeHtml(order.order_code)}</span>
                    </div>
                    <div class="receipt-meta-row">
                        <span class="receipt-meta-key">Date &amp; Time</span>
                        <span class="receipt-meta-val">${escapeHtml(formatReceiptDate(order.created_at))}</span>
                    </div>
                    <div class="receipt-meta-row">
                        <span class="receipt-meta-key">Customer</span>
                        <span class="receipt-meta-val">${escapeHtml(order.customer_name)}</span>
                    </div>
                    <div class="receipt-meta-row">
                        <span class="receipt-meta-key">Contact</span>
                        <span class="receipt-meta-val">${escapeHtml(order.customer_contact)}</span>
                    </div>
                    <div class="receipt-meta-row">
                        <span class="receipt-meta-key">Payment</span>
                        <span class="receipt-meta-val">${escapeHtml(order.payment_method_label)}</span>
                    </div>
                    ${order.payment_reference ? `
                        <div class="receipt-meta-row">
                            <span class="receipt-meta-key">Reference</span>
                            <span class="receipt-meta-val">${escapeHtml(order.payment_reference)}</span>
                        </div>
                    ` : ''}
                    <div class="receipt-meta-row">
                        <span class="receipt-meta-key">Delivery Address</span>
                        <span class="receipt-meta-val">${escapeHtml(order.delivery_address || 'Standard Delivery')}</span>
                    </div>
                    ${order.notes ? `
                        <div class="receipt-meta-row">
                            <span class="receipt-meta-key">Notes</span>
                            <span class="receipt-meta-val">${escapeHtml(order.notes)}</span>
                        </div>
                    ` : ''}
                </div>

                <hr class="receipt-dash">

                <div class="receipt-items-head">
                    <span>Item</span>
                    <span>Amount</span>
                </div>
                <div class="receipt-items-list">
                    ${(order.items || []).map((it) => `
                        <div class="receipt-item-row">
                            <div class="receipt-item-main">
                                <span class="receipt-item-name">${it.quantity} × ${escapeHtml(it.item_name)}</span>
                                <span class="receipt-item-unit">@ ${escapeHtml(it.unit_price_formatted)} each</span>
                            </div>
                            <span class="receipt-item-total">${escapeHtml(it.line_total_formatted)}</span>
                        </div>
                    `).join('')}
                </div>

                <hr class="receipt-dash">

                <div class="receipt-totals">
                    <div class="receipt-total-line">
                        <span>Subtotal</span>
                        <span>${escapeHtml(order.subtotal_formatted)}</span>
                    </div>
                    ${hasDiscount ? `
                        <div class="receipt-total-line discount">
                            <span>${escapeHtml(order.discount_label || 'Promo Discount')}</span>
                            <span>-${escapeHtml(order.discount_formatted)}</span>
                        </div>
                    ` : ''}
                    <div class="receipt-total-line grand">
                        <span>Total</span>
                        <span>${escapeHtml(order.total_formatted)}</span>
                    </div>
                </div>

                <hr class="receipt-dash">

                <div class="receipt-footer-note">
                    <div class="receipt-barcode" aria-hidden="true">${buildBarcodeBars(order.order_code)}</div>
                    <div class="receipt-code-caption">${escapeHtml(order.order_code)}</div>
                    <div style="font-size:12px;color:var(--muted);font-weight:600">
                        Thank you for ordering with E-FOOD!
                    </div>
                </div>
            </article>

            <div class="receipt-actions no-print">
                <button type="button" class="btn-pill-outline" data-action="download-receipt">
                    ${ICONS.download} Save (.txt)
                </button>
                <button type="button" class="btn-pill-orange compact" data-action="print-receipt">
                    ${ICONS.printer} Print / PDF
                </button>
            </div>
        </section>`;
    }

    function renderProfileView() {
        const u = state.user;
        const orders = state.orders || [];

        return `
        <header class="top-bar bordered">
            <button type="button" class="icon-btn" data-action="open-drawer" aria-label="Open menu drawer">
                ${ICONS.hamburger}
            </button>
            <strong style="font-size:17px;font-weight:800">Profile &amp; Orders</strong>
            ${renderCartHeaderBtn()}
        </header>

        <section class="section-pad">
            <div class="card-box">
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <h3>Account Details</h3>
                    ${u.role === 'admin' ? `<button type="button" class="btn-small-ghost" data-action="nav" data-view="admin">Admin Panel</button>` : ''}
                </div>
                <form id="profileForm" class="form-grid">
                    <div>
                        <label class="field-label" for="profName">Full Name</label>
                        <input id="profName" class="text-input" type="text" name="full_name" value="${escapeHtml(u.full_name)}" required>
                    </div>
                    <div>
                        <label class="field-label" for="profPhone">Phone Number</label>
                        <input id="profPhone" class="text-input" type="text" name="phone" value="${escapeHtml(u.phone || '')}" placeholder="09XXXXXXXXX">
                    </div>
                    <div>
                        <label class="field-label" for="profAddress">Default Delivery Address</label>
                        <input id="profAddress" class="text-input" type="text" name="address" value="${escapeHtml(u.address || '')}" placeholder="Street, Barangay, City">
                    </div>
                    <button type="submit" class="btn-pill-orange compact">Save Profile</button>
                </form>
            </div>

            <div class="card-box">
                <h3>My Orders (${orders.length})</h3>
                ${orders.length === 0 ? `<p style="margin:0;color:var(--muted);font-size:13.5px">No orders placed yet. Enjoy 10% OFF your first order!</p>` : ''}
                ${orders.map((ord) => `
                    <div class="order-card">
                        <div class="order-card-head">
                            <span class="order-code">${escapeHtml(ord.order_code)}</span>
                            <span class="status-badge status-${escapeHtml(ord.status)}">${escapeHtml(ord.status.replace(/_/g, ' '))}</span>
                        </div>
                        <div class="order-items-mini">
                            ${ord.items.map((it) => `
                                <div>${it.quantity}x ${escapeHtml(it.item_name)} — ${escapeHtml(it.line_total_formatted)}</div>
                            `).join('')}
                        </div>
                        <div style="font-size:12px;color:var(--muted)">
                            ${escapeHtml(ord.payment_method_label)} • ${escapeHtml(ord.delivery_address)}
                        </div>
                        <div class="order-card-foot">
                            <span>Total: <strong style="color:var(--orange)">${escapeHtml(ord.total_formatted)}</strong></span>
                            <div style="display:flex;gap:6px">
                                <button type="button" class="btn-small-orange" data-action="view-receipt" data-id="${ord.id}" data-return="profile">Receipt</button>
                                ${ord.status === 'pending' ? `
                                    <button type="button" class="btn-small-danger" data-action="cancel-order" data-id="${ord.id}">Cancel</button>
                                ` : ''}
                            </div>
                        </div>
                    </div>
                `).join('')}
            </div>

            <div class="card-box">
                <h3>Change Password</h3>
                <form id="passwordForm" class="form-grid">
                    <input class="text-input" type="password" name="current_password" placeholder="Current Password" required>
                    <input class="text-input" type="password" name="new_password" placeholder="New Password (min 6 chars)" required>
                    <input class="text-input" type="password" name="confirm_password" placeholder="Confirm New Password" required>
                    <button type="submit" class="btn-small-ghost" style="padding:10px 14px">Update Password</button>
                </form>
            </div>

            <button type="button" class="btn-outline-danger" data-action="logout">Log Out</button>
        </section>`;
    }

    function renderAdminView() {
        const data = state.adminData;
        if (!data) {
            return `
            <header class="top-bar bordered">
                <button type="button" class="icon-btn" data-action="nav" data-view="home">${ICONS.back}</button>
                <strong>Kitchen &amp; Admin</strong>
                <span></span>
            </header>
            <div class="section-pad"><p>Loading dashboard...</p></div>`;
        }

        const statuses = ['pending', 'preparing', 'out_for_delivery', 'delivered', 'cancelled'];

        return `
        <header class="top-bar bordered">
            <button type="button" class="icon-btn" data-action="nav" data-view="home" aria-label="Back">${ICONS.back}</button>
            <strong style="font-size:17px;font-weight:800">Kitchen &amp; Admin</strong>
            <button type="button" class="icon-btn" data-action="open-drawer" aria-label="Drawer">${ICONS.hamburger}</button>
        </header>

        <section class="section-pad">
            <div class="kpi-grid">
                <div class="kpi-box">
                    <div class="kpi-val">${data.summary.total_orders}</div>
                    <div class="kpi-lbl">Total Orders</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-val">${data.summary.active_orders}</div>
                    <div class="kpi-lbl">Active</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-val">${escapeHtml(data.summary.revenue_formatted)}</div>
                    <div class="kpi-lbl">Revenue</div>
                </div>
            </div>

            <div class="filter-pills">
                <button type="button" class="filter-pill ${state.adminTab === 'orders' ? 'active' : ''}" data-action="admin-tab" data-tab="orders">Orders</button>
                <button type="button" class="filter-pill ${state.adminTab === 'menu' ? 'active' : ''}" data-action="admin-tab" data-tab="menu">Menu Manager</button>
            </div>

            ${state.adminTab === 'orders' ? `
                <div class="card-box">
                    <h3>Incoming Orders</h3>
                    ${data.orders.length === 0 ? '<p style="margin:0;color:var(--muted)">No orders yet.</p>' : ''}
                    ${data.orders.map((ord) => `
                        <div class="order-card">
                            <div class="order-card-head">
                                <span class="order-code">${escapeHtml(ord.order_code)}</span>
                                <span class="status-badge status-${escapeHtml(ord.status)}">${escapeHtml(ord.status.replace(/_/g, ' '))}</span>
                            </div>
                            <div style="font-size:12.5px;font-weight:700">${escapeHtml(ord.customer_name)} (${escapeHtml(ord.customer_contact)})</div>
                            <div class="order-items-mini">
                                ${ord.items.map((it) => `<div>${it.quantity}x ${escapeHtml(it.item_name)}</div>`).join('')}
                            </div>
                            <div style="font-size:12px;color:var(--muted)">${escapeHtml(ord.payment_method_label)} • ${escapeHtml(ord.total_formatted)} • ${escapeHtml(ord.delivery_address)}</div>
                            <div style="display:flex;gap:8px;align-items:center;margin-top:4px">
                                <select class="select-input" data-action="admin-order-status" data-id="${ord.id}">
                                    ${statuses.map((st) => `<option value="${st}" ${ord.status === st ? 'selected' : ''}>${escapeHtml(st.replace(/_/g, ' '))}</option>`).join('')}
                                </select>
                                <button type="button" class="btn-small-orange" style="flex-shrink:0;padding:9px 12px" data-action="view-receipt" data-id="${ord.id}" data-return="admin">Receipt</button>
                            </div>
                        </div>
                    `).join('')}
                </div>
            ` : `
                <div class="card-box">
                    <h3>Add Menu Item</h3>
                    <form id="adminMenuForm" class="form-grid">
                        <input class="text-input" type="text" name="name" placeholder="Item Name (e.g., Cheeseburger)" required>
                        <select class="select-input" name="category">
                            <option value="food">Food</option>
                            <option value="drinks">Drinks</option>
                        </select>
                        <input class="text-input" type="number" name="price_pesos" step="0.01" min="1" placeholder="Price in Pesos (e.g., 99)" required>
                        <select class="select-input" name="image_path">
                            <option value="assets/images/burger.jpg">Burger Photo</option>
                            <option value="assets/images/pizza.jpg">Pizza Photo</option>
                            <option value="assets/images/fries.jpg">Fries Photo</option>
                            <option value="assets/images/iced-tea.jpg">Iced Tea Photo</option>
                        </select>
                        <input class="text-input" type="text" name="description" placeholder="Short description">
                        <button type="submit" class="btn-pill-orange compact">Add Menu Item</button>
                    </form>
                </div>

                <div class="card-box">
                    <h3>Menu Catalog (${data.menu_items.length})</h3>
                    ${data.menu_items.map((item) => `
                        <div class="order-card">
                            <div class="order-card-head">
                                <strong>${escapeHtml(item.name)} (${escapeHtml(item.price_formatted)})</strong>
                                <span class="status-badge ${item.is_available ? 'status-delivered' : 'status-cancelled'}">
                                    ${item.is_available ? 'Available' : 'Hidden'}
                                </span>
                            </div>
                            <div style="display:flex;gap:8px">
                                <button type="button" class="btn-small-ghost" data-action="admin-toggle-item" data-id="${item.id}" data-available="${item.is_available ? '1' : '0'}">
                                    ${item.is_available ? 'Hide' : 'Show'}
                                </button>
                                <button type="button" class="btn-small-danger" data-action="admin-delete-item" data-id="${item.id}">Delete</button>
                            </div>
                        </div>
                    `).join('')}
                </div>
            `}
        </section>`;
    }

    /* =========================================================
       EVENT HANDLERS
       ========================================================= */
    document.addEventListener('click', async (event) => {
        const target = event.target.closest('[data-action]');
        if (!target) {
            return;
        }

        const action = target.dataset.action;

        switch (action) {
            case 'open-drawer':
                openDrawer();
                break;

            case 'close-drawer':
                closeDrawer();
                break;

            case 'nav':
                await navigateTo(target.dataset.view || 'home', {
                    category: target.dataset.category,
                });
                break;

            case 'toggle-password': {
                const group = target.closest('.pill-input-group, .underline-input-group');
                const input = group ? group.querySelector('input') : null;
                if (input) {
                    const isHidden = input.type === 'password';
                    input.type = isHidden ? 'text' : 'password';
                    target.innerHTML = isHidden ? ICONS.eyeOpen : ICONS.eyeOff;
                }
                break;
            }

            case 'fill-demo': {
                const form = document.getElementById('loginForm');
                if (!form) {
                    break;
                }
                const isAdmin = target.dataset.role === 'admin';
                form.elements.contact.value = isAdmin ? 'admin@efood.local' : 'demo@efood.local';
                form.elements.password.value = isAdmin ? 'Admin1234!' : 'Demo1234!';
                break;
            }

            case 'filter-category':
                state.menuCategory = target.dataset.category || 'all';
                render();
                await loadMenu();
                break;

            case 'add-to-cart': {
                const itemId = Number(target.dataset.id);
                if (!itemId) {
                    break;
                }
                target.disabled = true;
                try {
                    const cart = await apiRequest('api/cart.php', {
                        method: 'POST',
                        body: { menu_item_id: itemId, quantity: 1 },
                    });
                    state.cart = cart;
                    updateChrome();
                    render();
                    showToast('Added to cart!', 'success');
                } catch (err) {
                    showToast(err.message, 'error');
                } finally {
                    target.disabled = false;
                }
                break;
            }

            case 'qty-inc':
            case 'qty-dec': {
                const itemId = Number(target.dataset.id);
                const currentQty = Number(target.dataset.qty);
                const nextQty = action === 'qty-inc' ? currentQty + 1 : currentQty - 1;
                try {
                    const cart = await apiRequest('api/cart.php', {
                        method: 'PATCH',
                        body: { menu_item_id: itemId, quantity: nextQty },
                    });
                    state.cart = cart;
                    render();
                } catch (err) {
                    showToast(err.message, 'error');
                }
                break;
            }

            case 'clear-cart': {
                if (!window.confirm('Remove all items from your cart?')) {
                    break;
                }
                try {
                    const cart = await apiRequest('api/cart.php', {
                        method: 'DELETE',
                        body: {},
                    });
                    state.cart = cart;
                    render();
                    showToast('Cart cleared.');
                } catch (err) {
                    showToast(err.message, 'error');
                }
                break;
            }

            case 'select-payment': {
                const method = target.dataset.method;
                if (method) {
                    state.selectedPayment = method;
                    state.paymentReference = '';
                    render();
                }
                break;
            }

            case 'confirm-order': {
                const addrEl = document.getElementById('deliveryAddressInput');
                const refEl = document.getElementById('paymentRefInput');
                const notesEl = document.getElementById('orderNotesInput');

                state.deliveryAddress = addrEl ? addrEl.value.trim() : '';
                state.paymentReference = refEl ? refEl.value.trim() : '';
                state.orderNotes = notesEl ? notesEl.value.trim() : '';

                if (state.selectedPayment === 'gcash' && !state.paymentReference) {
                    showToast('Please enter your GCash mobile number.', 'error');
                    if (refEl) {
                        refEl.focus();
                    }
                    break;
                }

                state.busy = true;
                render();
                try {
                    const data = await apiRequest('api/orders.php', {
                        method: 'POST',
                        body: {
                            payment_method: state.selectedPayment,
                            payment_reference: state.paymentReference,
                            delivery_address: state.deliveryAddress,
                            notes: state.orderNotes,
                        },
                    });
                    state.lastOrder = data.order;
                    if (state.user) {
                        state.user.eligible_first_order_discount = false;
                        if (state.deliveryAddress) {
                            state.user.address = state.deliveryAddress;
                        }
                    }
                    state.cart = emptyCart();
                    state.paymentReference = '';
                    state.orderNotes = '';
                    await navigateTo('success');
                } catch (err) {
                    showToast(err.message, 'error');
                } finally {
                    state.busy = false;
                    render();
                }
                break;
            }

            case 'cancel-order': {
                const orderId = Number(target.dataset.id);
                if (!orderId || !window.confirm('Cancel this pending order?')) {
                    break;
                }
                try {
                    await apiRequest('api/orders.php', {
                        method: 'PATCH',
                        body: { action: 'cancel', order_id: orderId },
                    });
                    showToast('Order cancelled.');
                    await loadOrders();
                    await loadCart();
                } catch (err) {
                    showToast(err.message, 'error');
                }
                break;
            }

            case 'view-receipt': {
                const orderId = Number(target.dataset.id);
                const returnView = target.dataset.return || 'profile';
                if (orderId) {
                    await openReceipt(orderId, returnView);
                }
                break;
            }

            case 'print-receipt':
                window.print();
                break;

            case 'download-receipt':
                downloadReceiptText(state.receiptOrder);
                break;

            case 'admin-tab':
                state.adminTab = target.dataset.tab || 'orders';
                render();
                break;

            case 'admin-toggle-item': {
                const id = Number(target.dataset.id);
                const currentlyAvailable = target.dataset.available === '1';
                try {
                    await apiRequest('api/admin.php', {
                        method: 'PATCH',
                        body: {
                            resource: 'menu',
                            id,
                            is_available: !currentlyAvailable,
                        },
                    });
                    showToast('Menu item updated.', 'success');
                    await loadAdminData();
                } catch (err) {
                    showToast(err.message, 'error');
                }
                break;
            }

            case 'admin-delete-item': {
                const id = Number(target.dataset.id);
                if (!id || !window.confirm('Delete this menu item?')) {
                    break;
                }
                try {
                    await apiRequest('api/admin.php', {
                        method: 'DELETE',
                        body: { resource: 'menu', id },
                    });
                    showToast('Menu item deleted.');
                    await loadAdminData();
                } catch (err) {
                    showToast(err.message, 'error');
                }
                break;
            }

            case 'logout':
                try {
                    const data = await apiRequest('api/auth.php', {
                        method: 'POST',
                        body: { action: 'logout' },
                    });
                    syncCsrf(data.csrf_token);
                    state.user = null;
                    state.cart = emptyCart();
                    state.orders = [];
                    state.adminData = null;
                    await navigateTo('login');
                    showToast('Logged out.');
                } catch (err) {
                    showToast(err.message, 'error');
                }
                break;
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (form.id === 'loginForm') {
            event.preventDefault();
            const fd = new FormData(form);
            state.busy = true;
            try {
                const data = await apiRequest('api/auth.php', {
                    method: 'POST',
                    body: {
                        action: 'login',
                        contact: String(fd.get('contact') || ''),
                        password: String(fd.get('password') || ''),
                    },
                });
                state.user = data.user;
                syncCsrf(data.csrf_token);
                await loadCart();
                await navigateTo('home');
                showToast(`Welcome back, ${state.user.full_name}!`, 'success');
            } catch (err) {
                showToast(err.message, 'error');
            } finally {
                state.busy = false;
            }
        } else if (form.id === 'registerForm') {
            event.preventDefault();
            const fd = new FormData(form);
            state.busy = true;
            try {
                const data = await apiRequest('api/auth.php', {
                    method: 'POST',
                    body: {
                        action: 'register',
                        full_name: String(fd.get('full_name') || ''),
                        contact: String(fd.get('contact') || ''),
                        password: String(fd.get('password') || ''),
                        confirm_password: String(fd.get('confirm_password') || ''),
                    },
                });
                state.user = data.user;
                syncCsrf(data.csrf_token);
                await loadCart();
                await navigateTo('home');
                showToast('Account created! Welcome to E-FOOD.', 'success');
            } catch (err) {
                showToast(err.message, 'error');
            } finally {
                state.busy = false;
            }
        } else if (form.id === 'profileForm') {
            event.preventDefault();
            const fd = new FormData(form);
            try {
                const data = await apiRequest('api/auth.php', {
                    method: 'POST',
                    body: {
                        action: 'update_profile',
                        full_name: String(fd.get('full_name') || ''),
                        phone: String(fd.get('phone') || ''),
                        address: String(fd.get('address') || ''),
                    },
                });
                state.user = data.user;
                updateChrome();
                showToast('Profile saved.', 'success');
            } catch (err) {
                showToast(err.message, 'error');
            }
        } else if (form.id === 'passwordForm') {
            event.preventDefault();
            const fd = new FormData(form);
            try {
                await apiRequest('api/auth.php', {
                    method: 'POST',
                    body: {
                        action: 'change_password',
                        current_password: String(fd.get('current_password') || ''),
                        new_password: String(fd.get('new_password') || ''),
                        confirm_password: String(fd.get('confirm_password') || ''),
                    },
                });
                form.reset();
                showToast('Password updated.', 'success');
            } catch (err) {
                showToast(err.message, 'error');
            }
        } else if (form.id === 'adminMenuForm') {
            event.preventDefault();
            const fd = new FormData(form);
            try {
                await apiRequest('api/admin.php', {
                    method: 'POST',
                    body: {
                        resource: 'menu',
                        name: String(fd.get('name') || ''),
                        category: String(fd.get('category') || 'food'),
                        price_pesos: Number(fd.get('price_pesos') || 0),
                        image_path: String(fd.get('image_path') || 'assets/images/burger.jpg'),
                        description: String(fd.get('description') || ''),
                    },
                });
                form.reset();
                showToast('Menu item added.', 'success');
                await loadAdminData();
            } catch (err) {
                showToast(err.message, 'error');
            }
        }
    });

    let searchTimer = null;
    document.addEventListener('input', (event) => {
        const target = event.target;
        if (target && target.id === 'menuSearchInput') {
            state.menuQuery = target.value;
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => {
                loadMenu();
            }, 220);
        } else if (target && target.id === 'deliveryAddressInput') {
            state.deliveryAddress = target.value;
        } else if (target && target.id === 'paymentRefInput') {
            state.paymentReference = target.value;
        } else if (target && target.id === 'orderNotesInput') {
            state.orderNotes = target.value;
        }
    });

    document.addEventListener('change', async (event) => {
        const target = event.target;
        if (target && target.dataset && target.dataset.action === 'admin-order-status') {
            const orderId = Number(target.dataset.id);
            const status = target.value;
            try {
                await apiRequest('api/admin.php', {
                    method: 'PATCH',
                    body: {
                        resource: 'order',
                        order_id: orderId,
                        status,
                    },
                });
                showToast('Order status updated.', 'success');
                await loadAdminData();
            } catch (err) {
                showToast(err.message, 'error');
            }
        }
    });

    /* =========================================================
       BOOTSTRAP
       ========================================================= */
    function init() {
        const bootstrapEl = document.getElementById('efood-bootstrap');
        if (bootstrapEl) {
            try {
                const boot = JSON.parse(bootstrapEl.textContent || '{}');
                syncCsrf(boot.csrf_token);
                if (boot.user) {
                    state.user = boot.user;
                    state.cart = boot.cart || emptyCart();
                    state.view = 'home';
                } else {
                    state.view = 'login';
                }
                if (boot.db_warning) {
                    showToast(boot.db_warning, 'error');
                }
            } catch {
                state.view = 'login';
            }
        }

        render();
    }

    init();
})();
