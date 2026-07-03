<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/WishlistModel.php';
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../models/ProductModel.php';
require_once __DIR__ . '/../models/OrderModel.php';

require_role('customer');

$userId        = (int) $_SESSION['user_id'];
$wishlistModel = new WishlistModel($conn);
$cartModel     = new CartModel($conn);
$productModel  = new ProductModel($conn);
$orderModel    = new OrderModel($conn);

$flash      = AuthController::getFlash();
$wishItems  = $wishlistModel->getWishlistByUserId($userId);
$cartCount  = $cartModel->countItems($userId);
$wishCount  = count($wishItems);
$orderCount = count($orderModel->getOrdersByUserId($userId));

// Pre-load variant matrix for each wishlist product (for the "Add to Cart" modal)
// Structure: product_id => ['Color']['Size'] => {id, stock}
$variantData = [];
foreach ($wishItems as $item) {
    $pid      = (int) $item['product_id'];
    $variants = $productModel->getVariantsByProductId($pid);
    $matrix   = [];
    foreach ($variants as $v) {
        $matrix[$v['color']][$v['size']] = [
            'id'    => (int) $v['id'],
            'stock' => (int) $v['stock_quantity'],
        ];
    }
    $variantData[$pid] = $matrix;
}

$swatchMap = [
    'taupe' => '#A89880',
    'black' => '#1A1A1A',
    'white' => '#F5F5F0',
];

$pageTitle = 'My Wishlist — Venduxe';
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
        /* ── Wishlist grid ────────────────────────────────────────────────── */
        .wishlist-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: var(--sp-5);
        }
        @media (max-width: 1200px) { .wishlist-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 700px)  { .wishlist-grid { grid-template-columns: 1fr; } }

        /* ── Wishlist card ────────────────────────────────────────────────── */
        .wishlist-card {
            background-color: var(--clr-surface);
            border: var(--border-thin);
            display: flex;
            flex-direction: column;
            transition:
                box-shadow var(--duration-fast) var(--ease-out),
                opacity    var(--duration-base) var(--ease-out),
                transform  var(--duration-base) var(--ease-out);
        }
        .wishlist-card:hover { box-shadow: var(--shadow-sm); }
        .wishlist-card.is-removing {
            opacity: 0;
            transform: scale(0.96);
            pointer-events: none;
        }

        /* Image area */
        .wishlist-card__image {
            aspect-ratio: 3 / 4;
            overflow: hidden;
            position: relative;
            background-color: var(--clr-bg-alt);
        }
        .wishlist-card__image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform var(--duration-slower) var(--ease-out);
        }
        .wishlist-card:hover .wishlist-card__image img { transform: scale(1.04); }
        .wishlist-card__image-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--clr-accent-pale);
        }

        /* Remove button (top-right corner) */
        .wishlist-card__remove {
            position: absolute;
            top: var(--sp-3);
            right: var(--sp-3);
            width: 32px;
            height: 32px;
            background-color: rgba(245,245,240,0.92);
            border: none;
            cursor: pointer;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--clr-text-muted);
            transition:
                color            var(--duration-fast) var(--ease-out),
                background-color var(--duration-fast) var(--ease-out);
            backdrop-filter: blur(4px);
            z-index: 2;
        }
        .wishlist-card__remove:hover { color: var(--clr-error); background-color: #fff; }

        /* Body */
        .wishlist-card__body {
            padding: var(--sp-4) var(--sp-5) var(--sp-5);
            display: flex;
            flex-direction: column;
            flex: 1;
            gap: var(--sp-3);
        }
        .wishlist-card__category {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-accent);
        }
        .wishlist-card__title {
            font-family: var(--ff-display);
            font-size: var(--fs-lg);
            font-weight: var(--fw-light);
            line-height: 1.2;
            color: var(--clr-text);
            text-decoration: none;
            display: block;
        }
        .wishlist-card__title:hover { text-decoration: underline; text-underline-offset: 3px; }
        .wishlist-card__price {
            font-size: var(--fs-sm);
            font-weight: var(--fw-medium);
            color: var(--clr-text);
            margin-top: auto;
        }

        /* Colour availability dots */
        .wishlist-card__colors {
            display: flex;
            align-items: center;
            gap: var(--sp-2);
            flex-wrap: wrap;
        }
        .wc-dot {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 1px solid var(--clr-border);
            flex-shrink: 0;
            title: attr(data-color);
        }

        /* CTA buttons */
        .wishlist-card__actions {
            display: flex;
            gap: var(--sp-2);
            margin-top: var(--sp-2);
        }
        .wishlist-card__actions .btn-atc {
            flex: 1;
            padding: var(--sp-3) var(--sp-2);
            background-color: var(--clr-text);
            color: var(--clr-bg);
            border: none;
            cursor: pointer;
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            transition: background-color var(--duration-fast) var(--ease-out);
        }
        .wishlist-card__actions .btn-atc:hover { background-color: var(--clr-accent); }
        .wishlist-card__actions .btn-atc:disabled {
            background-color: var(--clr-bg-alt);
            color: var(--clr-text-muted);
            cursor: not-allowed;
        }
        .wishlist-card__actions .btn-view {
            padding: var(--sp-3) var(--sp-3);
            background: none;
            border: 1px solid var(--clr-border);
            cursor: pointer;
            color: var(--clr-text-muted);
            font-size: var(--fs-xs);
            transition: border-color var(--duration-fast) var(--ease-out),
                        color var(--duration-fast) var(--ease-out);
            text-decoration: none;
            display: flex;
            align-items: center;
        }
        .wishlist-card__actions .btn-view:hover { border-color: var(--clr-text); color: var(--clr-text); }

        /* Out-of-stock overlay */
        .wishlist-card.is-oos .wishlist-card__image::after {
            content: 'Out of Stock';
            position: absolute;
            bottom: var(--sp-3);
            left: 50%;
            transform: translateX(-50%);
            background-color: rgba(26,26,26,0.75);
            color: #F5F5F0;
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            padding: var(--sp-1) var(--sp-3);
            white-space: nowrap;
            pointer-events: none;
        }

        /* ── Move-to-cart modal ───────────────────────────────────────────── */
        .atc-modal-product {
            display: flex;
            align-items: center;
            gap: var(--sp-4);
            margin-bottom: var(--sp-6);
            padding-bottom: var(--sp-6);
            border-bottom: var(--border-thin);
        }
        .atc-modal-thumb {
            width: 64px;
            height: 80px;
            object-fit: cover;
            background-color: var(--clr-bg-alt);
            flex-shrink: 0;
        }
        .atc-modal-thumb-placeholder {
            width: 64px;
            height: 80px;
            background-color: var(--clr-bg-alt);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--clr-accent-pale);
            flex-shrink: 0;
        }

        /* Swatch + size pickers in modal */
        .modal-swatch-list { display: flex; gap: var(--sp-3); flex-wrap: wrap; }
        .modal-swatch {
            width: 28px; height: 28px;
            border-radius: 50%;
            cursor: pointer;
            border: 2px solid transparent;
            transition: border-color var(--duration-fast), transform var(--duration-fast);
            box-sizing: border-box;
            position: relative;
        }
        .modal-swatch:hover { transform: scale(1.1); }
        .modal-swatch.is-selected {
            border-color: var(--clr-text);
            box-shadow: 0 0 0 2px var(--clr-bg);
        }
        .modal-swatch.is-oos { opacity: 0.3; cursor: not-allowed; }
        .modal-swatch::after {
            content: attr(data-label);
            position: absolute;
            bottom: calc(100% + 5px);
            left: 50%;
            transform: translateX(-50%);
            background: var(--clr-text);
            color: var(--clr-bg);
            font-size: 10px;
            padding: 2px 5px;
            white-space: nowrap;
            pointer-events: none;
            opacity: 0;
            transition: opacity var(--duration-fast);
            border-radius: 2px;
        }
        .modal-swatch:hover::after { opacity: 1; }

        .modal-size-list { display: flex; gap: var(--sp-2); flex-wrap: wrap; }
        .modal-size-pill {
            min-width: 48px; height: 40px;
            padding: 0 var(--sp-3);
            border: 1px solid var(--clr-border);
            background: none;
            cursor: pointer;
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            transition: background-color var(--duration-fast), border-color var(--duration-fast), color var(--duration-fast);
        }
        .modal-size-pill:hover:not(:disabled) { border-color: var(--clr-text); }
        .modal-size-pill.is-selected { background-color: var(--clr-text); border-color: var(--clr-text); color: var(--clr-bg); }
        .modal-size-pill:disabled { opacity: 0.25; cursor: not-allowed; text-decoration: line-through; }
        .modal-size-pill.is-hidden { display: none; }

        .modal-stock-line {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            min-height: 18px;
            display: flex;
            align-items: center;
            gap: var(--sp-2);
        }
        .modal-stock-dot { width: 6px; height: 6px; border-radius: 50%; flex-shrink: 0; }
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
                <a href="<?= BASE_URL ?>/customer/cart.php">Cart<?php if ($cartCount > 0): ?> <span id="nav-cart-badge" style="font-size:10px;background:var(--clr-accent);color:#fff;border-radius:99px;padding:1px 6px;margin-left:2px;"><?= $cartCount ?></span><?php endif; ?></a>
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
            <a href="<?= BASE_URL ?>/customer/wishlist.php" class="is-active">Wishlist (<span id="sidebar-wish-count"><?= $wishCount ?></span>)</a>
            <a href="<?= BASE_URL ?>/customer/cart.php">Cart (<span id="sidebar-cart-count"><?= $cartCount ?></span>)</a>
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
                    Saved Pieces
                    <?php if ($wishCount > 0): ?>
                    <span style="font-family:var(--ff-body);font-size:var(--fs-sm);font-weight:var(--fw-regular);color:var(--clr-text-muted);margin-left:var(--sp-3);" id="wish-total-label"><?= $wishCount ?> item<?= $wishCount !== 1 ? 's' : '' ?></span>
                    <?php endif; ?>
                </h1>
                <p class="muted body-sm" style="margin-top:var(--sp-2);">Your curated selection of Venduxe pieces.</p>
            </div>
            <a href="<?= BASE_URL ?>/index.php" class="btn-ghost btn--sm">Browse More →</a>
        </div>

        <?php if (empty($wishItems)): ?>
        <!-- Empty state -->
        <div class="empty-state" id="wishlist-empty" style="padding:var(--sp-20) 0;">
            <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
            </svg>
            <p class="empty-state__title">Nothing saved yet</p>
            <p class="empty-state__desc">Tap the heart icon on any product to save it here. Your wishlist is waiting.</p>
            <a href="<?= BASE_URL ?>/index.php" class="btn-primary" style="margin-top:var(--sp-6);">Explore the Collection</a>
        </div>

        <?php else: ?>

        <!-- Wishlist grid -->
        <div class="wishlist-grid" id="wishlist-grid" role="list" aria-label="Wishlist items">
            <?php foreach ($wishItems as $item):
                $pid       = (int) $item['product_id'];
                $matrix    = $variantData[$pid] ?? [];
                $hasColors = !empty($matrix);
                $hasImage  = !empty($item['featured_image_path'])
                             && file_exists(__DIR__ . '/../' . ltrim($item['featured_image_path'], '/'));

                // Check if ANY variant has stock
                $totalStock = 0;
                foreach ($matrix as $colorVariants) {
                    foreach ($colorVariants as $v) { $totalStock += $v['stock']; }
                }
                $isOos = ($totalStock === 0);
            ?>
            <article
                class="wishlist-card <?= $isOos ? 'is-oos' : '' ?>"
                id="wish-card-<?= $pid ?>"
                data-product-id="<?= $pid ?>"
                data-variants="<?= htmlspecialchars(json_encode($matrix, JSON_HEX_QUOT | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8') ?>"
                role="listitem"
                aria-label="<?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>"
            >
                <!-- Image + remove overlay -->
                <div class="wishlist-card__image">
                    <a href="<?= BASE_URL ?>/product.php?id=<?= $pid ?>" tabindex="-1" aria-hidden="true">
                        <?php if ($hasImage): ?>
                            <img
                                src="<?= htmlspecialchars($item['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                                alt="<?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>"
                                loading="lazy"
                            >
                        <?php else: ?>
                            <div class="wishlist-card__image-placeholder">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="0.8" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                            </div>
                        <?php endif; ?>
                    </a>

                    <button
                        type="button"
                        class="wishlist-card__remove js-remove-wish"
                        data-product-id="<?= $pid ?>"
                        aria-label="Remove <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?> from wishlist"
                        title="Remove from wishlist"
                    >
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <line x1="18" y1="6"  x2="6"  y2="18"/>
                            <line x1="6"  y1="6"  x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <!-- Body -->
                <div class="wishlist-card__body">
                    <span class="wishlist-card__category">
                        <?= htmlspecialchars($item['category_name'] ?? 'Venduxe', ENT_QUOTES, 'UTF-8') ?>
                    </span>

                    <a href="<?= BASE_URL ?>/product.php?id=<?= $pid ?>" class="wishlist-card__title">
                        <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>
                    </a>

                    <!-- Available colours as dots -->
                    <?php if ($hasColors): ?>
                    <div class="wishlist-card__colors" aria-label="Available colours">
                        <?php foreach (array_keys($matrix) as $color): ?>
                        <span
                            class="wc-dot"
                            style="background-color:<?= htmlspecialchars($swatchMap[strtolower($color)] ?? '#CCC', ENT_QUOTES, 'UTF-8') ?>;
                                   <?= strtolower($color) === 'white' ? 'border-color:#C0BCBA;' : '' ?>"
                            title="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>"
                            aria-label="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>"
                        ></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <p class="wishlist-card__price">
                        $<?= number_format((float)$item['price'], 2) ?>
                        <span style="font-size:var(--fs-xs);font-weight:var(--fw-light);color:var(--clr-text-muted);">USD</span>
                    </p>

                    <!-- Actions -->
                    <div class="wishlist-card__actions">
                        <?php if ($isOos): ?>
                            <button type="button" class="btn-atc" disabled>Out of Stock</button>
                        <?php else: ?>
                            <button
                                type="button"
                                class="btn-atc js-move-to-cart"
                                data-product-id="<?= $pid ?>"
                                data-product-title="<?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>"
                                data-product-image="<?= htmlspecialchars($item['featured_image_path'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                data-product-price="<?= number_format((float)$item['price'], 2) ?>"
                            >Add to Cart</button>
                        <?php endif; ?>
                        <a href="<?= BASE_URL ?>/product.php?id=<?= $pid ?>" class="btn-view" aria-label="View <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </a>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div><!-- /.wishlist-grid -->

        <?php endif; ?>

    </div><!-- /.dashboard-main -->
</div><!-- /.dashboard-layout -->
</main>

<!-- Toast container -->
<div id="toast-container"></div>

<!-- ══════════════════════ MOVE-TO-CART MODAL ════════════════════════════════ -->
<div class="modal-overlay" id="modal-atc" role="dialog" aria-modal="true" aria-labelledby="modal-atc-title">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-atc-title">Select Options</h2>
            <button type="button" class="modal-close" id="btn-close-atc" aria-label="Close">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18"/>
                    <line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>

        <!-- Product preview row -->
        <div class="atc-modal-product" id="atc-preview">
            <div id="atc-thumb-wrap">
                <!-- Populated by JS -->
            </div>
            <div>
                <p id="atc-product-name" style="font-weight:var(--fw-medium);margin-bottom:var(--sp-1);"></p>
                <p id="atc-product-price" class="muted" style="font-size:var(--fs-sm);"></p>
            </div>
        </div>

        <!-- Colour selector -->
        <div class="form-group" style="margin-bottom:var(--sp-5);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-3);">
                <label class="form-label" style="margin:0;">Colour</label>
                <span id="atc-selected-color" style="font-size:var(--fs-xs);color:var(--clr-text-muted);">—</span>
            </div>
            <div class="modal-swatch-list" id="atc-color-list" role="group" aria-label="Select colour"></div>
        </div>

        <!-- Size selector -->
        <div class="form-group" style="margin-bottom:var(--sp-5);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-3);">
                <label class="form-label" style="margin:0;">Size</label>
                <span id="atc-selected-size" style="font-size:var(--fs-xs);color:var(--clr-text-muted);">—</span>
            </div>
            <div class="modal-size-list" id="atc-size-list" role="group" aria-label="Select size"></div>
        </div>

        <!-- Stock indicator -->
        <div class="modal-stock-line" id="atc-stock-line" style="margin-bottom:var(--sp-6);" aria-live="polite">
            <span class="modal-stock-dot" id="atc-stock-dot"></span>
            <span id="atc-stock-text">Select a colour to see available sizes.</span>
        </div>

        <!-- Actions -->
        <div class="modal-footer" style="gap:var(--sp-3);">
            <button type="button" class="btn-secondary" id="btn-close-atc-2">Cancel</button>
            <button type="button" class="btn-primary" id="btn-confirm-atc" disabled style="flex:1;">
                Add to Cart
            </button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════ SCRIPTS ═════════════ -->
<script>
/* ── Global variant data from PHP ──────────────────────────────────────────── */
const ALL_VARIANTS = <?= json_encode($variantData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const SWATCH_MAP   = <?= json_encode($swatchMap) ?>;
const SIZE_ORDER   = ['XS','S','M','L','XL','XXL'];

let activeProductId  = null;
let activeMatrix     = null;
let modalColor       = null;
let modalSize        = null;
let modalVariantId   = null;

let currentWishCount = <?= $wishCount ?>;
let currentCartCount = <?= $cartCount ?>;

/* ── Toast helper ──────────────────────────────────────────────────────────── */
window.showToast = function (message, type = 'info', duration = 3200) {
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

/* ── Badge + count updaters ─────────────────────────────────────────────────── */
function updateWishCount(newCount) {
    currentWishCount = newCount;
    const el = document.getElementById('sidebar-wish-count');
    if (el) el.textContent = newCount;
    const lbl = document.getElementById('wish-total-label');
    if (lbl) lbl.textContent = newCount + ' item' + (newCount !== 1 ? 's' : '');
}

function updateCartCount(newCount) {
    currentCartCount = newCount;
    const sideEl = document.getElementById('sidebar-cart-count');
    const navEl  = document.getElementById('nav-cart-badge');
    if (sideEl) sideEl.textContent = newCount;
    if (navEl)  { navEl.textContent = newCount; navEl.style.display = newCount > 0 ? '' : 'none'; }
}

function checkAndShowEmpty() {
    const grid = document.getElementById('wishlist-grid');
    if (!grid) return;
    if (grid.children.length === 0) {
        grid.remove();
        const main = document.querySelector('.dashboard-main');
        const div  = document.createElement('div');
        div.id        = 'wishlist-empty';
        div.className = 'empty-state';
        div.style.padding = 'var(--sp-20) 0';
        div.innerHTML = `
            <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
            </svg>
            <p class="empty-state__title">Wishlist cleared</p>
            <p class="empty-state__desc">You've removed all your saved pieces. Head back to the collection to discover more.</p>
            <a href="<?= BASE_URL ?>/index.php" class="btn-primary" style="margin-top:var(--sp-6);">Explore the Collection</a>
        `;
        main.appendChild(div);
    }
}

/* ── Remove from wishlist (heart-cross button) ─────────────────────────────── */
document.querySelectorAll('.js-remove-wish').forEach(btn => {
    btn.addEventListener('click', async () => {
        const pid  = parseInt(btn.dataset.productId, 10);
        const card = document.getElementById('wish-card-' + pid);
        if (!card) return;

        btn.disabled = true;
        card.classList.add('is-removing');

        try {
            const res  = await fetch('<?= BASE_URL ?>/api/wishlist.php', {
                method:  'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body:    JSON.stringify({ product_id: pid }),
            });
            const data = await res.json();

            if (data.success && !data.wishlisted) {
                card.addEventListener('transitionend', () => {
                    card.remove();
                    updateWishCount(currentWishCount - 1);
                    checkAndShowEmpty();
                }, { once: true });
                showToast('Removed from wishlist.', 'info');
            } else {
                card.classList.remove('is-removing');
                btn.disabled = false;
                showToast(data.message || 'Could not remove item.', 'error');
            }
        } catch (err) {
            card.classList.remove('is-removing');
            btn.disabled = false;
            showToast('Something went wrong.', 'error');
        }
    });
});

/* ── Modal helpers ─────────────────────────────────────────────────────────── */
function openAtcModal()  {
    document.getElementById('modal-atc').classList.add('is-open');
    document.body.style.overflow = 'hidden';
}
function closeAtcModal() {
    document.getElementById('modal-atc').classList.remove('is-open');
    document.body.style.overflow = '';
    resetModal();
}

document.getElementById('btn-close-atc')?.addEventListener('click', closeAtcModal);
document.getElementById('btn-close-atc-2')?.addEventListener('click', closeAtcModal);
document.getElementById('modal-atc')?.addEventListener('click', e => {
    if (e.target === document.getElementById('modal-atc')) closeAtcModal();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAtcModal(); });

function resetModal() {
    activeProductId = null;
    activeMatrix    = null;
    modalColor      = null;
    modalSize       = null;
    modalVariantId  = null;
    document.getElementById('atc-color-list').innerHTML = '';
    document.getElementById('atc-size-list').innerHTML  = '';
    document.getElementById('atc-selected-color').textContent = '—';
    document.getElementById('atc-selected-size').textContent  = '—';
    document.getElementById('atc-stock-dot').className   = 'modal-stock-dot';
    document.getElementById('atc-stock-text').textContent = 'Select a colour to see available sizes.';
    document.getElementById('btn-confirm-atc').disabled  = true;
    document.getElementById('btn-confirm-atc').textContent = 'Add to Cart';
}

/* ── Populate and open modal when "Add to Cart" clicked ───────────────────── */
document.querySelectorAll('.js-move-to-cart').forEach(btn => {
    btn.addEventListener('click', () => {
        const pid   = parseInt(btn.dataset.productId, 10);
        const title = btn.dataset.productTitle;
        const img   = btn.dataset.productImage;
        const price = btn.dataset.productPrice;

        activeProductId = pid;
        activeMatrix    = ALL_VARIANTS[pid] ?? {};

        // Product preview
        document.getElementById('atc-product-name').textContent  = title;
        document.getElementById('atc-product-price').textContent = '$' + price + ' USD';

        const thumbWrap = document.getElementById('atc-thumb-wrap');
        if (img) {
            thumbWrap.innerHTML = `<img class="atc-modal-thumb" src="${img}" alt="${title}" loading="lazy">`;
        } else {
            thumbWrap.innerHTML = `
                <div class="atc-modal-thumb-placeholder" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                </div>`;
        }

        // Render colour swatches
        const colorList = document.getElementById('atc-color-list');
        colorList.innerHTML = '';
        Object.keys(activeMatrix).forEach(color => {
            const sizesInColor = activeMatrix[color];
            const hasAnyStock  = Object.values(sizesInColor).some(v => v.stock > 0);
            const hexColor     = SWATCH_MAP[color.toLowerCase()] ?? '#CCC';
            const borderStyle  = color.toLowerCase() === 'white' ? 'border:1px solid #C0BCBA;' : '';

            const swatch = document.createElement('span');
            swatch.className   = 'modal-swatch' + (hasAnyStock ? '' : ' is-oos');
            swatch.dataset.color = color;
            swatch.dataset.label = color;
            swatch.style.cssText = `background-color:${hexColor};${borderStyle}`;
            swatch.setAttribute('role', 'button');
            swatch.setAttribute('tabindex', hasAnyStock ? '0' : '-1');
            swatch.setAttribute('aria-label', color + (hasAnyStock ? '' : ' (out of stock)'));

            if (hasAnyStock) {
                swatch.addEventListener('click', () => selectModalColor(color));
                swatch.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selectModalColor(color); } });
            }
            colorList.appendChild(swatch);
        });

        // Render all size pills (initially disabled)
        const allSizes = [...new Set(
            Object.values(activeMatrix).flatMap(s => Object.keys(s))
        )].sort((a, b) => SIZE_ORDER.indexOf(a) - SIZE_ORDER.indexOf(b));

        const sizeList = document.getElementById('atc-size-list');
        sizeList.innerHTML = '';
        allSizes.forEach(size => {
            const pill = document.createElement('button');
            pill.type      = 'button';
            pill.className = 'modal-size-pill';
            pill.dataset.size = size;
            pill.textContent = size;
            pill.disabled    = true;
            pill.addEventListener('click', () => { if (!pill.disabled) selectModalSize(size); });
            sizeList.appendChild(pill);
        });

        openAtcModal();
    });
});

/* ── Modal colour selection ─────────────────────────────────────────────────── */
function selectModalColor(color) {
    modalColor = color;
    modalSize  = null;
    modalVariantId = null;

    document.getElementById('atc-selected-color').textContent = color;
    document.getElementById('atc-selected-size').textContent  = '—';
    document.getElementById('btn-confirm-atc').disabled       = true;
    document.getElementById('btn-confirm-atc').textContent    = 'Add to Cart';

    // Highlight selected swatch
    document.querySelectorAll('#atc-color-list .modal-swatch').forEach(s => {
        s.classList.toggle('is-selected', s.dataset.color === color);
    });

    // Update size pills for this colour
    const sizesInColor = activeMatrix[color] ?? {};
    const allSizes     = [...new Set(Object.values(activeMatrix).flatMap(s => Object.keys(s)))]
                          .sort((a, b) => SIZE_ORDER.indexOf(a) - SIZE_ORDER.indexOf(b));

    document.querySelectorAll('#atc-size-list .modal-size-pill').forEach(pill => {
        const size    = pill.dataset.size;
        const variant = sizesInColor[size];

        if (!variant) {
            pill.classList.add('is-hidden');
            pill.disabled = true;
        } else if (variant.stock <= 0) {
            pill.classList.remove('is-hidden');
            pill.disabled = true;
            pill.classList.remove('is-selected');
        } else {
            pill.classList.remove('is-hidden', 'is-selected');
            pill.disabled = false;
        }
    });

    // Reset stock line
    document.getElementById('atc-stock-dot').className   = 'modal-stock-dot';
    document.getElementById('atc-stock-text').textContent = 'Select a size.';
}

/* ── Modal size selection ───────────────────────────────────────────────────── */
function selectModalSize(size) {
    if (!modalColor) return;
    modalSize = size;

    document.getElementById('atc-selected-size').textContent = size;

    document.querySelectorAll('#atc-size-list .modal-size-pill').forEach(p => {
        p.classList.toggle('is-selected', p.dataset.size === size);
    });

    const variant      = activeMatrix[modalColor]?.[size];
    const dot          = document.getElementById('atc-stock-dot');
    const stockText    = document.getElementById('atc-stock-text');
    const confirmBtn   = document.getElementById('btn-confirm-atc');

    if (!variant || variant.stock <= 0) {
        dot.className   = 'modal-stock-dot';
        dot.style.backgroundColor = 'var(--clr-error)';
        stockText.textContent = 'Out of stock';
        confirmBtn.disabled   = true;
        modalVariantId = null;
    } else {
        modalVariantId = variant.id;
        dot.style.backgroundColor = variant.stock <= 3 ? '#C08030' : '#6A9A5A';
        stockText.textContent = variant.stock <= 3
            ? `Only ${variant.stock} left — order soon`
            : 'In stock';
        confirmBtn.disabled   = false;
        confirmBtn.textContent = 'Add to Cart';
    }
}

/* ── Confirm: add to cart then remove from wishlist ────────────────────────── */
document.getElementById('btn-confirm-atc')?.addEventListener('click', async () => {
    if (!modalVariantId || !activeProductId) return;

    const confirmBtn = document.getElementById('btn-confirm-atc');
    confirmBtn.disabled   = true;
    confirmBtn.textContent = 'Adding…';

    try {
        // Step 1: Add to cart
        const cartRes  = await fetch('<?= BASE_URL ?>/api/cart.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body:    JSON.stringify({ variant_id: modalVariantId, quantity: 1 }),
        });
        const cartData = await cartRes.json();

        if (!cartData.success) {
            showToast(cartData.message || 'Could not add to cart.', 'error');
            confirmBtn.disabled   = false;
            confirmBtn.textContent = 'Add to Cart';
            return;
        }

        updateCartCount(cartData.cart_count);
        showToast(cartData.message, 'success');

        // Step 2: Remove from wishlist (toggle off)
        const wishRes  = await fetch('<?= BASE_URL ?>/api/wishlist.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body:    JSON.stringify({ product_id: activeProductId }),
        });
        const wishData = await wishRes.json();

        closeAtcModal();

        // Remove card from grid
        const card = document.getElementById('wish-card-' + activeProductId);
        if (card) {
            card.classList.add('is-removing');
            card.addEventListener('transitionend', () => {
                card.remove();
                updateWishCount(currentWishCount - 1);
                checkAndShowEmpty();
            }, { once: true });
        }

    } catch (err) {
        console.error(err);
        showToast('Something went wrong. Please try again.', 'error');
        confirmBtn.disabled   = false;
        confirmBtn.textContent = 'Add to Cart';
    }
});
</script>

</body>
</html>
