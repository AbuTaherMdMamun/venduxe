<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../models/WishlistModel.php';
require_once __DIR__ . '/../models/OrderModel.php';

require_role('customer');

$userId        = (int) $_SESSION['user_id'];
$cartModel     = new CartModel($conn);
$wishlistModel = new WishlistModel($conn);
$orderModel    = new OrderModel($conn);

$cartItems   = $cartModel->getCartByUserId($userId);
$cartTotal   = $cartModel->getCartTotal($userId);
$cartCount   = $cartModel->countItems($userId);
$wishCount   = $wishlistModel->countItems($userId);
$orderCount  = count($orderModel->getOrdersByUserId($userId));
$flash       = AuthController::getFlash();

$pageTitle = 'Shopping Cart — Venduxe';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="robots" content="noindex">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <style>
        /* ── Cart-specific styles ──────────────────────────────────────────── */

        /* Cart table with image column */
        .cart-table { width: 100%; border-collapse: collapse; }
        .cart-table th {
            padding: var(--sp-3) var(--sp-4);
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            border-bottom: var(--border-thin);
            text-align: left;
            white-space: nowrap;
        }
        .cart-table td {
            padding: var(--sp-5) var(--sp-4);
            border-bottom: var(--border-thin);
            vertical-align: middle;
            font-size: var(--fs-sm);
        }
        .cart-table .cart-row { transition: background-color var(--duration-fast) var(--ease-out); }
        .cart-table .cart-row.is-removing {
            opacity: 0.4;
            pointer-events: none;
            transition: opacity var(--duration-base) var(--ease-out);
        }

        /* Product cell */
        .cart-product-cell { display: flex; align-items: center; gap: var(--sp-4); }
        .cart-thumb {
            width: 64px;
            height: 80px;
            object-fit: cover;
            flex-shrink: 0;
            background-color: var(--clr-bg-alt);
            display: block;
        }
        .cart-thumb-placeholder {
            width: 64px;
            height: 80px;
            flex-shrink: 0;
            background-color: var(--clr-bg-alt);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--clr-accent-pale);
        }
        .cart-product-name {
            font-weight: var(--fw-medium);
            color: var(--clr-text);
            display: block;
            margin-bottom: var(--sp-1);
            font-size: var(--fs-sm);
        }
        .cart-product-meta {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            letter-spacing: var(--ls-wide);
        }

        /* Quantity stepper */
        .qty-stepper {
            display: inline-flex;
            align-items: center;
            border: 1px solid var(--clr-border);
            height: 40px;
        }
        .qty-btn {
            width: 36px;
            height: 100%;
            background: none;
            border: none;
            cursor: pointer;
            font-size: var(--fs-md);
            color: var(--clr-text-muted);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color var(--duration-fast) var(--ease-out),
                        background-color var(--duration-fast) var(--ease-out);
            flex-shrink: 0;
        }
        .qty-btn:hover:not(:disabled) { color: var(--clr-text); background-color: var(--clr-bg-alt); }
        .qty-btn:disabled { opacity: 0.3; cursor: not-allowed; }
        .qty-btn.is-loading { pointer-events: none; }
        .qty-value {
            min-width: 40px;
            text-align: center;
            font-size: var(--fs-sm);
            font-weight: var(--fw-medium);
            border-left: 1px solid var(--clr-border);
            border-right: 1px solid var(--clr-border);
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            user-select: none;
        }

        /* Line total */
        .line-total {
            font-weight: var(--fw-medium);
            white-space: nowrap;
            transition: color var(--duration-fast) var(--ease-out);
        }
        .line-total.is-updating { color: var(--clr-accent); }

        /* Remove btn */
        .btn-remove {
            background: none;
            border: none;
            cursor: pointer;
            color: var(--clr-text-muted);
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            padding: var(--sp-2) var(--sp-3);
            transition: color var(--duration-fast) var(--ease-out);
            white-space: nowrap;
        }
        .btn-remove:hover { color: var(--clr-error); }

        /* ── Order summary card ──────────────────────────────────────────── */
        .cart-layout {
            display: grid;
            grid-template-columns: 1fr 340px;
            gap: var(--sp-8);
            align-items: start;
        }
        @media (max-width: 1100px) {
            .cart-layout { grid-template-columns: 1fr; }
        }
        .order-summary-card {
            position: sticky;
            top: calc(68px + var(--sp-6));
            background-color: var(--clr-surface);
            border: var(--border-thin);
            padding: var(--sp-8);
        }
        .summary-title {
            font-size: var(--fs-sm);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text);
            margin-bottom: var(--sp-6);
            padding-bottom: var(--sp-4);
            border-bottom: var(--border-thin);
        }
        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: var(--sp-2) 0;
            font-size: var(--fs-sm);
        }
        .summary-row.total-row {
            margin-top: var(--sp-4);
            padding-top: var(--sp-4);
            border-top: var(--border-thin);
            font-size: var(--fs-md);
            font-weight: var(--fw-medium);
        }
        .summary-row.total-row .summary-value {
            font-size: var(--fs-lg);
        }
        .summary-label { color: var(--clr-text-muted); }
        .summary-note {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            text-align: center;
            margin-top: var(--sp-4);
            line-height: var(--lh-loose);
        }

        /* Cart count badge (inline next to "Shopping Cart" title) */
        .count-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 24px;
            padding: 0 6px;
            background-color: var(--clr-accent);
            color: var(--clr-bg);
            border-radius: var(--radius-pill);
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            margin-left: var(--sp-2);
            vertical-align: middle;
        }
    </style>
</head>
<body>

<!-- ── Header ───────────────────────────────────────────────────────────────── -->
<header class="site-header">
    <nav class="nav-container">
        <a href="<?= BASE_URL ?>/index.php" style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);font-weight:var(--fw-regular);">VENDUXE</a>
        <ul class="nav-links">
            <li><a href="<?= BASE_URL ?>/index.php">Shop</a></li>
            <li><a href="<?= BASE_URL ?>/customer/wishlist.php">Wishlist</a></li>
            <li>
                <a href="<?= BASE_URL ?>/customer/cart.php">
                    Cart
                    <?php if ($cartCount > 0): ?>
                        <span class="nav-cart-count" style="font-size:10px;background:var(--clr-accent);color:#fff;border-radius:99px;padding:1px 6px;margin-left:2px;"><?= $cartCount ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li><a href="<?= BASE_URL ?>/logout.php">Sign Out</a></li>
        </ul>
    </nav>
</header>

<main class="site-main">
<div class="dashboard-layout">

    <!-- ── Sidebar ──────────────────────────────────────────────────────────── -->
    <aside class="dashboard-sidebar">
        <p class="sidebar-heading">My Account</p>
        <nav class="sidebar-nav">
            <a href="<?= BASE_URL ?>/customer/dashboard.php">Dashboard</a>
            <a href="<?= BASE_URL ?>/customer/wishlist.php">Wishlist (<?= $wishCount ?>)</a>
            <a href="<?= BASE_URL ?>/customer/cart.php" class="is-active">
                Cart
                <?php if ($cartCount > 0): ?><span class="count-badge" id="sidebar-cart-count"><?= $cartCount ?></span><?php endif; ?>
            </a>
            <a href="<?= BASE_URL ?>/customer/orders.php">My Orders (<?= $orderCount ?>)</a>
            <a href="<?= BASE_URL ?>/customer/profile.php">Account Settings</a>
        </nav>
        <div class="sidebar-user">
            <p class="sidebar-user__name"><?= htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <p class="sidebar-user__role">Customer</p>
        </div>
    </aside>

    <!-- ── Main ─────────────────────────────────────────────────────────────── -->
    <div class="dashboard-main">

        <?php if ($flash): ?>
        <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert" style="margin-bottom:var(--sp-6);">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <div class="dashboard-header">
            <div>
                <h1 class="dashboard-title">
                    Shopping Cart
                    <?php if ($cartCount > 0): ?>
                        <span class="count-badge" id="header-cart-count"><?= $cartCount ?></span>
                    <?php endif; ?>
                </h1>
                <p class="muted body-sm" style="margin-top:var(--sp-2);">Review your selected pieces before checking out.</p>
            </div>
            <a href="<?= BASE_URL ?>/index.php" class="btn-ghost btn--sm">← Continue Shopping</a>
        </div>

        <?php if (empty($cartItems)): ?>
        <!-- Empty cart state -->
        <div class="empty-state" id="empty-state" style="padding:var(--sp-20) 0;">
            <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
            </svg>
            <p class="empty-state__title">Your cart is empty</p>
            <p class="empty-state__desc">You haven't added any pieces yet. Explore the collection and find something you love.</p>
            <a href="<?= BASE_URL ?>/index.php" class="btn-primary" style="margin-top:var(--sp-6);">Browse the Collection</a>
        </div>

        <?php else: ?>
        <!-- Cart content grid -->
        <div class="cart-layout">

            <!-- ── Left: Cart Items ──────────────────────────────────────── -->
            <div>
                <div class="table-wrap" style="overflow-x:auto;" id="cart-table-wrap">
                    <table class="cart-table" id="cart-table" aria-label="Cart items">
                        <thead>
                            <tr>
                                <th style="min-width:280px;">Product</th>
                                <th>Details</th>
                                <th>Price</th>
                                <th>Quantity</th>
                                <th>Total</th>
                                <th><span class="sr-only">Remove</span></th>
                            </tr>
                        </thead>
                        <tbody id="cart-tbody">
                        <?php foreach ($cartItems as $item):
                            $unitPrice  = (float) $item['unit_price'];
                            $qty        = (int)   $item['quantity'];
                            $lineTotal  = $unitPrice * $qty;
                            $stock      = (int)   $item['stock_quantity'];
                            $variantId  = (int)   $item['variant_id'];
                            $hasImage   = !empty($item['featured_image_path'])
                                         && file_exists(__DIR__ . '/../' . ltrim($item['featured_image_path'], '/'));
                        ?>
                        <tr class="cart-row"
                            id="row-<?= $variantId ?>"
                            data-variant-id="<?= $variantId ?>"
                            data-unit-price="<?= number_format($unitPrice, 4, '.', '') ?>"
                            data-stock="<?= $stock ?>">
                            <!-- Product -->
                            <td>
                                <div class="cart-product-cell">
                                    <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$item['product_id'] ?>" tabindex="-1" aria-hidden="true">
                                        <?php if ($hasImage): ?>
                                            <img class="cart-thumb"
                                                 src="<?= htmlspecialchars($item['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                                                 alt="<?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
                                                 loading="lazy">
                                        <?php else: ?>
                                            <div class="cart-thumb-placeholder" aria-hidden="true">
                                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                            </div>
                                        <?php endif; ?>
                                    </a>
                                    <div>
                                        <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$item['product_id'] ?>" class="cart-product-name">
                                            <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>
                                        </a>
                                        <?php if ($stock <= 3 && $stock > 0): ?>
                                            <span style="font-size:var(--fs-xs);color:#C08030;">Only <?= $stock ?> left</span>
                                        <?php elseif ($stock === 0): ?>
                                            <span style="font-size:var(--fs-xs);color:var(--clr-error);">Out of stock</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <!-- Details -->
                            <td>
                                <p class="cart-product-meta"><?= htmlspecialchars($item['color'], ENT_QUOTES, 'UTF-8') ?> / <?= htmlspecialchars($item['size'], ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="cart-product-meta" style="margin-top:2px;font-size:10px;"><?= htmlspecialchars($item['sku'], ENT_QUOTES, 'UTF-8') ?></p>
                            </td>
                            <!-- Unit price -->
                            <td class="muted" style="white-space:nowrap;">
                                $<?= number_format($unitPrice, 2) ?>
                            </td>
                            <!-- Quantity stepper -->
                            <td>
                                <div class="qty-stepper" role="group" aria-label="Quantity for <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button
                                        type="button"
                                        class="qty-btn js-qty-decrease"
                                        data-variant-id="<?= $variantId ?>"
                                        aria-label="Decrease quantity"
                                        <?= $qty <= 1 ? '' /* allow going to 0 = remove */ : '' ?>
                                    >−</button>
                                    <span class="qty-value js-qty-value" aria-live="polite" aria-atomic="true"><?= $qty ?></span>
                                    <button
                                        type="button"
                                        class="qty-btn js-qty-increase"
                                        data-variant-id="<?= $variantId ?>"
                                        aria-label="Increase quantity"
                                        <?= $qty >= $stock ? 'disabled' : '' ?>
                                    >+</button>
                                </div>
                            </td>
                            <!-- Line total -->
                            <td class="line-total js-line-total" style="white-space:nowrap;">
                                $<?= number_format($lineTotal, 2) ?>
                            </td>
                            <!-- Remove -->
                            <td>
                                <button
                                    type="button"
                                    class="btn-remove js-remove-item"
                                    data-variant-id="<?= $variantId ?>"
                                    aria-label="Remove <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?> from cart"
                                    title="Remove item"
                                >Remove</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ── Right: Order Summary ──────────────────────────────────── -->
            <aside class="order-summary-card" aria-label="Order summary">
                <p class="summary-title">Order Summary</p>

                <div class="summary-row">
                    <span class="summary-label">Subtotal (<span id="summary-item-count"><?= $cartCount ?></span> <?= $cartCount === 1 ? 'item' : 'items' ?>)</span>
                    <span class="summary-value" id="summary-subtotal">$<?= number_format($cartTotal, 2) ?></span>
                </div>
                <div class="summary-row">
                    <span class="summary-label">Shipping</span>
                    <span class="summary-value" style="color:var(--clr-success);font-size:var(--fs-xs);letter-spacing:var(--ls-wider);text-transform:uppercase;">Calculated at checkout</span>
                </div>

                <div class="summary-row total-row">
                    <span>Estimated Total</span>
                    <span class="summary-value" id="summary-total">$<?= number_format($cartTotal, 2) ?> <span style="font-size:var(--fs-xs);font-weight:var(--fw-light);color:var(--clr-text-muted);">USD</span></span>
                </div>

                <button
                    type="button"
                    class="btn-primary btn--full btn--lg"
                    style="margin-top:var(--sp-6);"
                    id="btn-checkout"
                    onclick="window.location.href = '<?= BASE_URL ?>/customer/checkout.php'"
                >
                    Proceed to Checkout
                </button>

                <p class="summary-note">
                    Taxes calculated at checkout.<br>
                    Free returns within 30 days.
                </p>

                <div style="margin-top:var(--sp-6); padding-top:var(--sp-6); border-top:var(--border-thin);">
                    <a href="<?= BASE_URL ?>/index.php" class="btn-ghost btn--full" style="text-align:center;">
                        ← Continue Shopping
                    </a>
                </div>
            </aside>

        </div><!-- /.cart-layout -->
        <?php endif; ?>

    </div><!-- /.dashboard-main -->
</div><!-- /.dashboard-layout -->
</main>

<!-- Toast container -->
<div id="toast-container"></div>

<script>
/* ── Toast helper ──────────────────────────────────────────────────────────── */
window.showToast = function (message, type = 'info', duration = 3000) {
    const c     = document.getElementById('toast-container');
    const toast = document.createElement('div');
    toast.className = `toast toast--${type}`;
    toast.innerHTML = `<span class="toast__msg">${message}</span>`;
    c.appendChild(toast);
    setTimeout(() => {
        toast.classList.add('is-leaving');
        toast.addEventListener('animationend', () => toast.remove(), { once: true });
    }, duration);
};

/* ── Cart state ────────────────────────────────────────────────────────────── */
let cartTotal = <?= $cartTotal ?>;
let cartCount = <?= $cartCount ?>;

/* ── Helpers ───────────────────────────────────────────────────────────────── */
function formatPrice(amount) {
    return '$' + parseFloat(amount).toFixed(2);
}

function updateSummaryUI() {
    const subtotalEl   = document.getElementById('summary-subtotal');
    const totalEl      = document.getElementById('summary-total');
    const countEl      = document.getElementById('summary-item-count');
    const sidebarBadge = document.getElementById('sidebar-cart-count');
    const headerBadge  = document.getElementById('header-cart-count');
    const navBadge     = document.querySelector('.nav-cart-count');

    if (subtotalEl) subtotalEl.textContent = formatPrice(cartTotal);
    if (totalEl)    totalEl.innerHTML = formatPrice(cartTotal) + ' <span style="font-size:var(--fs-xs);font-weight:var(--fw-light);color:var(--clr-text-muted);">USD</span>';
    if (countEl)    countEl.textContent = cartCount;
    if (sidebarBadge) {
        sidebarBadge.textContent = cartCount;
        sidebarBadge.style.display = cartCount > 0 ? 'inline-flex' : 'none';
    }
    if (headerBadge) {
        headerBadge.textContent = cartCount;
        headerBadge.style.display = cartCount > 0 ? 'inline-flex' : 'none';
    }
    if (navBadge) {
        navBadge.textContent = cartCount;
        navBadge.style.display = cartCount > 0 ? '' : 'none';
    }
}

function showEmptyState() {
    const wrap      = document.getElementById('cart-table-wrap');
    const layout    = document.querySelector('.cart-layout');
    const emptyEl   = document.getElementById('empty-state');
    const headerBadge = document.getElementById('header-cart-count');
    const main      = document.querySelector('.dashboard-main');

    if (layout)   layout.remove();
    if (headerBadge) headerBadge.remove();

    if (!emptyEl && main) {
        const div = document.createElement('div');
        div.id = 'empty-state';
        div.className = 'empty-state';
        div.style.padding = 'var(--sp-20) 0';
        div.innerHTML = `
            <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
            </svg>
            <p class="empty-state__title">Your cart is empty</p>
            <p class="empty-state__desc">All items have been removed. Explore the collection to find something you love.</p>
            <a href="<?= BASE_URL ?>/index.php" class="btn-primary" style="margin-top:var(--sp-6);">Browse the Collection</a>
        `;
        main.appendChild(div);
    }
}

/* ── AJAX cart update ─────────────────────────────────────────────────────── */
async function cartRequest(method, variantId, quantity = null) {
    const body = { variant_id: variantId };
    if (quantity !== null) body.quantity = quantity;

    const res  = await fetch('<?= BASE_URL ?>/api/cart.php', {
        method,
        headers: {
            'Content-Type':     'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });

    if (!res.ok && res.status !== 409) throw new Error('Server error ' + res.status);
    return await res.json();
}

/* ── Quantity decrease ─────────────────────────────────────────────────────── */
document.querySelectorAll('.js-qty-decrease').forEach(btn => {
    btn.addEventListener('click', async () => {
        const variantId = parseInt(btn.dataset.variantId, 10);
        const row       = document.getElementById('row-' + variantId);
        if (!row) return;

        const qtyEl       = row.querySelector('.js-qty-value');
        const lineTotalEl = row.querySelector('.js-line-total');
        const increaseBtn = row.querySelector('.js-qty-increase');
        const currentQty  = parseInt(qtyEl.textContent, 10);
        const unitPrice   = parseFloat(row.dataset.unitPrice);

        btn.disabled = true;

        try {
            if (currentQty <= 1) {
                // Remove the item
                row.classList.add('is-removing');
                const data = await cartRequest('DELETE', variantId);

                if (data.success) {
                    cartTotal -= unitPrice * currentQty;
                    cartCount  = data.cart_count;
                    row.remove();
                    updateSummaryUI();
                    showToast('Item removed from cart.', 'info');
                    if (cartCount === 0) showEmptyState();
                } else {
                    row.classList.remove('is-removing');
                    showToast(data.message || 'Could not remove item.', 'error');
                }
            } else {
                // Decrease by 1
                const newQty = currentQty - 1;
                const data   = await cartRequest('PATCH', variantId, newQty);

                if (data.success) {
                    cartTotal    -= unitPrice;
                    cartCount     = data.cart_count;
                    qtyEl.textContent              = newQty;
                    lineTotalEl.textContent        = formatPrice(unitPrice * newQty);
                    lineTotalEl.classList.add('is-updating');
                    setTimeout(() => lineTotalEl.classList.remove('is-updating'), 400);
                    if (increaseBtn) increaseBtn.disabled = false;
                    updateSummaryUI();
                } else {
                    showToast(data.message || 'Could not update quantity.', 'error');
                }
                btn.disabled = false;
            }
        } catch (err) {
            console.error(err);
            showToast('Something went wrong. Please try again.', 'error');
            row.classList.remove('is-removing');
            btn.disabled = false;
        }
    });
});

/* ── Quantity increase ─────────────────────────────────────────────────────── */
document.querySelectorAll('.js-qty-increase').forEach(btn => {
    btn.addEventListener('click', async () => {
        const variantId = parseInt(btn.dataset.variantId, 10);
        const row       = document.getElementById('row-' + variantId);
        if (!row) return;

        const qtyEl       = row.querySelector('.js-qty-value');
        const lineTotalEl = row.querySelector('.js-line-total');
        const currentQty  = parseInt(qtyEl.textContent, 10);
        const unitPrice   = parseFloat(row.dataset.unitPrice);
        const maxStock    = parseInt(row.dataset.stock, 10);
        const newQty      = currentQty + 1;

        btn.disabled = true;

        try {
            const data = await cartRequest('PATCH', variantId, newQty);

            if (data.success) {
                cartTotal  += unitPrice;
                cartCount   = data.cart_count;
                qtyEl.textContent       = newQty;
                lineTotalEl.textContent = formatPrice(unitPrice * newQty);
                lineTotalEl.classList.add('is-updating');
                setTimeout(() => lineTotalEl.classList.remove('is-updating'), 400);
                // Re-enable decrease
                const decreaseBtn = row.querySelector('.js-qty-decrease');
                if (decreaseBtn) decreaseBtn.disabled = false;
                // Disable increase if at stock limit
                if (newQty >= maxStock) btn.disabled = true;
                else                    btn.disabled = false;
                updateSummaryUI();
            } else {
                showToast(data.message || 'Could not update quantity.', 'error');
                btn.disabled = newQty >= maxStock;
            }
        } catch (err) {
            console.error(err);
            showToast('Something went wrong. Please try again.', 'error');
            btn.disabled = false;
        }
    });
});

/* ── Remove item ───────────────────────────────────────────────────────────── */
document.querySelectorAll('.js-remove-item').forEach(btn => {
    btn.addEventListener('click', async () => {
        const variantId = parseInt(btn.dataset.variantId, 10);
        const row       = document.getElementById('row-' + variantId);
        if (!row) return;

        const qtyEl    = row.querySelector('.js-qty-value');
        const qty      = parseInt(qtyEl.textContent, 10);
        const unitPrice = parseFloat(row.dataset.unitPrice);

        row.classList.add('is-removing');
        btn.disabled = true;

        try {
            const data = await cartRequest('DELETE', variantId);

            if (data.success) {
                cartTotal -= unitPrice * qty;
                cartCount  = data.cart_count;
                row.remove();
                updateSummaryUI();
                showToast('Item removed.', 'info');
                if (cartCount === 0) showEmptyState();
            } else {
                row.classList.remove('is-removing');
                btn.disabled = false;
                showToast(data.message || 'Could not remove item.', 'error');
            }
        } catch (err) {
            row.classList.remove('is-removing');
            btn.disabled = false;
            showToast('Something went wrong. Please try again.', 'error');
        }
    });
});
</script>

</body>
</html>
