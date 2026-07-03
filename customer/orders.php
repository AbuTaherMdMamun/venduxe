<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/OrderModel.php';
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../models/WishlistModel.php';

require_role('customer');

$userId        = (int) $_SESSION['user_id'];
$orderModel    = new OrderModel($conn);
$cartModel     = new CartModel($conn);
$wishlistModel = new WishlistModel($conn);

$flash      = AuthController::getFlash();
$orders     = $orderModel->getOrdersByUserId($userId);
$cartCount  = $cartModel->countItems($userId);
$wishCount  = $wishlistModel->countItems($userId);

// Pre-load all order items for every order (avoids N+1 in template)
$orderItems = [];
foreach ($orders as $order) {
    $orderItems[(int)$order['id']] = $orderModel->getOrderItems((int)$order['id']);
}

// Summary stats
$totalOrders    = count($orders);
$totalSpend     = array_sum(array_column($orders, 'total_amount'));
$pendingOrders  = count(array_filter($orders, fn($o) => $o['status'] === 'pending'));
$deliveredOrders = count(array_filter($orders, fn($o) => $o['status'] === 'delivered'));

$pageTitle = 'Order History — Venduxe';

// Status step map for the progress tracker
$statusSteps = ['pending', 'processing', 'shipped', 'delivered'];

function statusStepIndex(string $status): int {
    $steps = ['pending', 'processing', 'shipped', 'delivered'];
    $idx   = array_search($status, $steps, true);
    return ($idx !== false) ? (int)$idx : -1;
}

function statusIcon(string $status): string {
    return match($status) {
        'pending'    => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'processing' => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 102.13-9.36L1 10"/></svg>',
        'shipped'    => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>',
        'delivered'  => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>',
        'cancelled'  => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
        default      => '',
    };
}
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
        /* ── Order card ──────────────────────────────────────────────────── */
        .order-card {
            border: var(--border-thin);
            background-color: var(--clr-surface);
            margin-bottom: var(--sp-5);
            transition: box-shadow var(--duration-fast) var(--ease-out);
        }
        .order-card:hover { box-shadow: var(--shadow-sm); }

        /* Order card header row */
        .order-card__header {
            display: grid;
            grid-template-columns: auto 1fr auto auto auto;
            align-items: center;
            gap: var(--sp-6);
            padding: var(--sp-5) var(--sp-6);
            cursor: pointer;
            user-select: none;
        }
        @media (max-width: 768px) {
            .order-card__header {
                grid-template-columns: 1fr 1fr;
                gap: var(--sp-3);
            }
        }

        .order-card__id {
            font-family: var(--ff-display);
            font-size: var(--fs-lg);
            font-weight: var(--fw-light);
            color: var(--clr-text);
            white-space: nowrap;
        }
        .order-card__date {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            letter-spacing: var(--ls-wide);
        }
        .order-card__total {
            font-size: var(--fs-md);
            font-weight: var(--fw-medium);
            white-space: nowrap;
        }
        .order-card__toggle {
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--clr-text-muted);
            flex-shrink: 0;
            transition: transform var(--duration-base) var(--ease-out),
                        color var(--duration-fast) var(--ease-out);
        }
        .order-card.is-open .order-card__toggle { transform: rotate(180deg); color: var(--clr-text); }

        /* Order card body (collapsible) */
        .order-card__body {
            max-height: 0;
            overflow: hidden;
            transition: max-height var(--duration-slower) var(--ease-out);
        }
        .order-card.is-open .order-card__body { max-height: 2000px; }
        .order-card__body-inner {
            padding: 0 var(--sp-6) var(--sp-6);
            border-top: var(--border-thin);
        }

        /* ── Order progress tracker ──────────────────────────────────────── */
        .order-progress {
            display: flex;
            align-items: center;
            gap: 0;
            padding: var(--sp-6) 0;
            margin-bottom: var(--sp-6);
        }
        .progress-step {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: var(--sp-2);
            flex: 1;
            position: relative;
        }
        /* Connector line between steps */
        .progress-step:not(:last-child)::after {
            content: '';
            position: absolute;
            top: 14px;
            left: calc(50% + 14px);
            right: calc(-50% + 14px);
            height: 1px;
            background-color: var(--clr-border);
            z-index: 0;
        }
        .progress-step.is-done:not(:last-child)::after {
            background-color: var(--clr-accent);
        }
        .progress-dot {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            border: 1px solid var(--clr-border);
            background-color: var(--clr-surface);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            z-index: 1;
            transition: border-color var(--duration-base), background-color var(--duration-base);
        }
        .progress-step.is-done .progress-dot {
            border-color: var(--clr-accent);
            background-color: var(--clr-accent);
            color: var(--clr-bg);
        }
        .progress-step.is-current .progress-dot {
            border-color: var(--clr-text);
            background-color: var(--clr-bg);
            box-shadow: 0 0 0 3px rgba(168,152,128,0.2);
        }
        .progress-step.is-cancelled .progress-dot {
            border-color: var(--clr-error);
            background-color: var(--clr-error);
            color: #fff;
        }
        .progress-label {
            font-size: 10px;
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            text-align: center;
        }
        .progress-step.is-done .progress-label,
        .progress-step.is-current .progress-label { color: var(--clr-text); }

        /* ── Items table ─────────────────────────────────────────────────── */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: var(--sp-4);
        }
        .items-table th {
            padding: var(--sp-2) var(--sp-3);
            font-size: 10px;
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            border-bottom: var(--border-thin);
            text-align: left;
        }
        .items-table td {
            padding: var(--sp-4) var(--sp-3);
            font-size: var(--fs-sm);
            border-bottom: var(--border-thin);
            vertical-align: middle;
        }
        .items-table tr:last-child td { border-bottom: none; }
        .items-table .item-name { font-weight: var(--fw-medium); }
        .items-table .item-meta {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            margin-top: 2px;
        }
        .items-table tfoot td {
            padding: var(--sp-3) var(--sp-3);
            font-size: var(--fs-sm);
            border-top: 1px solid var(--clr-border);
        }

        /* ── Thumb in item row ───────────────────────────────────────────── */
        .item-thumb {
            width: 48px;
            height: 60px;
            object-fit: cover;
            background-color: var(--clr-bg-alt);
            flex-shrink: 0;
        }
        .item-thumb-placeholder {
            width: 48px;
            height: 60px;
            background-color: var(--clr-bg-alt);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--clr-accent-pale);
            flex-shrink: 0;
        }

        /* ── Stat cards row ──────────────────────────────────────────────── */
        .orders-stat-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: var(--sp-4);
            margin-bottom: var(--sp-8);
        }
        @media (max-width: 900px) {
            .orders-stat-grid { grid-template-columns: repeat(2, 1fr); }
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
                <a href="<?= BASE_URL ?>/customer/cart.php">Cart
                    <?php if ($cartCount > 0): ?>
                        <span style="font-size:10px;background:var(--clr-accent);color:#fff;border-radius:99px;padding:1px 6px;margin-left:2px;"><?= $cartCount ?></span>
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
            <a href="<?= BASE_URL ?>/customer/cart.php">Cart (<?= $cartCount ?>)</a>
            <a href="<?= BASE_URL ?>/customer/orders.php" class="is-active">My Orders (<?= $totalOrders ?>)</a>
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
                <h1 class="dashboard-title">Order History</h1>
                <p class="muted body-sm" style="margin-top:var(--sp-2);">
                    A complete record of your Venduxe purchases.
                </p>
            </div>
            <a href="<?= BASE_URL ?>/index.php" class="btn-primary btn--sm">Shop Again</a>
        </div>

        <?php if ($totalOrders > 0): ?>

        <!-- ── Stat cards ───────────────────────────────────────────────── -->
        <div class="orders-stat-grid">
            <div class="stat-card">
                <p class="stat-card__label">Total Orders</p>
                <p class="stat-card__value"><?= $totalOrders ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-card__label">Total Spent</p>
                <p class="stat-card__value" style="font-size:var(--fs-xl);">$<?= number_format((float)$totalSpend, 2) ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-card__label">Pending</p>
                <p class="stat-card__value <?= $pendingOrders > 0 ? 'stock-low' : '' ?>"><?= $pendingOrders ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-card__label">Delivered</p>
                <p class="stat-card__value"><?= $deliveredOrders ?></p>
            </div>
        </div>

        <!-- ── Order cards ──────────────────────────────────────────────── -->
        <div id="orders-list" role="list">
        <?php foreach ($orders as $order):
            $orderId    = (int) $order['id'];
            $status     = $order['status'];
            $isCancelled = ($status === 'cancelled');
            $stepIndex  = statusStepIndex($status);
            $items      = $orderItems[$orderId] ?? [];
        ?>
        <article class="order-card" id="order-card-<?= $orderId ?>" role="listitem" aria-label="Order #<?= $orderId ?>">

            <!-- ── Card header (always visible, clickable toggle) ── -->
            <div class="order-card__header js-order-toggle" data-order-id="<?= $orderId ?>"
                 role="button" tabindex="0"
                 aria-expanded="false"
                 aria-controls="order-body-<?= $orderId ?>">

                <!-- Order ID -->
                <div>
                    <p class="order-card__id">Order #<?= $orderId ?></p>
                    <p class="order-card__date"><?= date('d M Y', strtotime($order['created_at'])) ?></p>
                </div>

                <!-- Item count -->
                <div>
                    <p style="font-size:var(--fs-xs);color:var(--clr-text-muted);letter-spacing:var(--ls-wide);">
                        <?= count($items) ?> item<?= count($items) !== 1 ? 's' : '' ?>
                    </p>
                </div>

                <!-- Status badge -->
                <div>
                    <span class="badge badge--<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
                        <?= statusIcon($status) ?>
                        <?= ucfirst($status) ?>
                    </span>
                </div>

                <!-- Total -->
                <p class="order-card__total">$<?= number_format((float)$order['total_amount'], 2) ?> <span style="font-size:var(--fs-xs);font-weight:var(--fw-light);color:var(--clr-text-muted);">USD</span></p>

                <!-- Expand chevron -->
                <div class="order-card__toggle" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 12 15 18 9"/>
                    </svg>
                </div>
            </div><!-- /.order-card__header -->

            <!-- ── Collapsible body ─────────────────────────────────────── -->
            <div class="order-card__body" id="order-body-<?= $orderId ?>" role="region">
                <div class="order-card__body-inner">

                    <?php if (!$isCancelled): ?>
                    <!-- Order progress tracker -->
                    <div class="order-progress" aria-label="Order progress">
                        <?php foreach ($statusSteps as $i => $step):
                            $isDone    = $stepIndex > $i;
                            $isCurrent = $stepIndex === $i;
                            $cls = $isDone ? 'is-done' : ($isCurrent ? 'is-current' : '');
                        ?>
                        <div class="progress-step <?= $cls ?>"
                             aria-label="<?= ucfirst($step) ?> <?= $isDone ? '(complete)' : ($isCurrent ? '(current)' : '(pending)') ?>">
                            <div class="progress-dot">
                                <?php if ($isDone || $isCurrent): echo statusIcon($step); endif; ?>
                            </div>
                            <span class="progress-label"><?= ucfirst($step) ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <!-- Cancelled notice -->
                    <div class="alert alert--error" style="margin:var(--sp-4) 0;" role="alert">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                        This order was cancelled. If you have questions, please contact support.
                    </div>
                    <?php endif; ?>

                    <!-- Shipping address if available -->
                    <?php if (!empty($order['shipping_address'])): ?>
                    <div style="margin-bottom:var(--sp-4);">
                        <p style="font-size:var(--fs-xs);font-weight:var(--fw-medium);letter-spacing:var(--ls-widest);text-transform:uppercase;color:var(--clr-text-muted);margin-bottom:var(--sp-2);">Shipping To</p>
                        <p style="font-size:var(--fs-sm);color:var(--clr-text);"><?= nl2br(htmlspecialchars($order['shipping_address'], ENT_QUOTES, 'UTF-8')) ?></p>
                    </div>
                    <?php endif; ?>

                    <!-- Line items table -->
                    <?php if (!empty($items)): ?>
                    <table class="items-table" aria-label="Items in Order #<?= $orderId ?>">
                        <thead>
                            <tr>
                                <th colspan="2">Product</th>
                                <th>Colour / Size</th>
                                <th>Qty</th>
                                <th style="text-align:right;">Unit Price</th>
                                <th style="text-align:right;">Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $item):
                            $unitPrice = (float) $item['unit_price'];
                            $qty       = (int)   $item['quantity'];
                            $lineTotal = $unitPrice * $qty;
                            $hasImage  = !empty($item['featured_image_path'])
                                         && file_exists(__DIR__ . '/../' . ltrim($item['featured_image_path'], '/'));
                        ?>
                        <tr>
                            <td style="width:56px;padding-right:0;">
                                <?php if ($hasImage): ?>
                                    <img class="item-thumb"
                                         src="<?= htmlspecialchars($item['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                                         alt="<?= htmlspecialchars($item['product_title'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                         loading="lazy">
                                <?php else: ?>
                                    <div class="item-thumb-placeholder" aria-hidden="true">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <p class="item-name"><?= htmlspecialchars($item['product_title'] ?? 'Product', ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="item-meta"><?= htmlspecialchars($item['sku'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                            </td>
                            <td class="muted" style="white-space:nowrap;">
                                <?= htmlspecialchars($item['color'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                                <span style="opacity:0.4;">/</span>
                                <?= htmlspecialchars($item['size'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td style="text-align:center;"><?= $qty ?></td>
                            <td style="text-align:right;white-space:nowrap;" class="muted">
                                $<?= number_format($unitPrice, 2) ?>
                            </td>
                            <td style="text-align:right;white-space:nowrap;font-weight:var(--fw-medium);">
                                $<?= number_format($lineTotal, 2) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" style="color:var(--clr-text-muted);font-size:var(--fs-xs);letter-spacing:var(--ls-wide);text-transform:uppercase;border-top:var(--border-thin);">Order Total</td>
                                <td colspan="2" style="text-align:right;font-size:var(--fs-md);font-weight:var(--fw-medium);border-top:var(--border-thin);">
                                    $<?= number_format((float)$order['total_amount'], 2) ?> USD
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                    <?php else: ?>
                    <p class="muted" style="font-size:var(--fs-sm);padding:var(--sp-4) 0;">No item details available for this order.</p>
                    <?php endif; ?>

                </div><!-- /.order-card__body-inner -->
            </div><!-- /.order-card__body -->

        </article>
        <?php endforeach; ?>
        </div><!-- /#orders-list -->

        <?php else: ?>
        <!-- Empty state: no orders -->
        <div class="empty-state" style="padding:var(--sp-20) 0;">
            <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
            </svg>
            <p class="empty-state__title">No orders yet</p>
            <p class="empty-state__desc">Your completed orders will appear here. Start exploring the collection.</p>
            <a href="<?= BASE_URL ?>/index.php" class="btn-primary" style="margin-top:var(--sp-6);">Shop the Collection</a>
        </div>
        <?php endif; ?>

    </div><!-- /.dashboard-main -->
</div><!-- /.dashboard-layout -->
</main>

<script>
/* ── Order card accordion ──────────────────────────────────────────────────── */
document.querySelectorAll('.js-order-toggle').forEach(header => {
    header.addEventListener('click', toggleOrder);
    header.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            toggleOrder.call(header, e);
        }
    });
});

function toggleOrder(e) {
    const orderId = this.dataset.orderId;
    const card    = document.getElementById('order-card-' + orderId);
    const isOpen  = card.classList.contains('is-open');

    // Close all
    document.querySelectorAll('.order-card').forEach(c => {
        c.classList.remove('is-open');
        c.querySelector('.js-order-toggle')?.setAttribute('aria-expanded', 'false');
    });

    // Open this one if it was closed
    if (!isOpen) {
        card.classList.add('is-open');
        this.setAttribute('aria-expanded', 'true');

        // Smooth scroll card into view after transition starts
        setTimeout(() => {
            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 80);
    }
}

/* ── Auto-open latest order on load (if only one order) ───────────────────── */
(function () {
    const cards = document.querySelectorAll('.order-card');
    if (cards.length === 1) {
        const toggle = cards[0].querySelector('.js-order-toggle');
        if (toggle) toggle.click();
    }
})();
</script>

</body>
</html>
