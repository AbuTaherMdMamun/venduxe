<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db_connect.php';
require_once __DIR__ . '/models/ProductModel.php';
require_once __DIR__ . '/models/WishlistModel.php';

$productModel  = new ProductModel($conn);
$wishlistModel = new WishlistModel($conn);

// ── Load & validate the requested product ────────────────────────────────────
$productId = isset($_GET['id']) && ctype_digit((string) $_GET['id'])
    ? (int) $_GET['id']
    : 0;

$product  = $productId > 0 ? $productModel->getPublishedProductById($productId) : null;
$is404    = ($product === null);

// ── Collect page data (skip on 404) ──────────────────────────────────────────
$variants        = [];
$variantMatrix   = []; // [Color][Size] => ['id' => int, 'stock' => int]
$colors          = [];
$sizes           = [];
$sizeOrder       = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
$isWishlisted    = false;
$relatedProducts = [];

if (!$is404) {
    $variants = $productModel->getVariantsByProductId($productId);

    // Build colour → size → stock matrix for JS
    foreach ($variants as $v) {
        $color = $v['color'];
        $size  = $v['size'];
        $variantMatrix[$color][$size] = [
            'id'    => (int) $v['id'],
            'stock' => (int) $v['stock_quantity'],
        ];
        if (!in_array($color, $colors, true)) $colors[] = $color;
        if (!in_array($size,  $sizes,  true)) $sizes[]  = $size;
    }

    // Sort sizes in logical order
    usort($sizes, function (string $a, string $b) use ($sizeOrder): int {
        $ai = array_search($a, $sizeOrder, true);
        $bi = array_search($b, $sizeOrder, true);
        $ai = ($ai === false) ? 99 : $ai;
        $bi = ($bi === false) ? 99 : $bi;
        return $ai <=> $bi;
    });

    // Wishlist status for logged-in customers
    if (is_logged_in() && $_SESSION['role'] === 'customer') {
        $isWishlisted = $wishlistModel->isWishlisted((int) $_SESSION['user_id'], $productId);
    }

    // Related products (same category, ≤4, excluding current)
    if (!empty($product['category_id'])) {
        $allInCategory   = $productModel->getPublishedProducts((int) $product['category_id']);
        $relatedProducts = array_filter($allInCategory, fn($p) => (int)$p['id'] !== $productId);
        $relatedProducts = array_slice(array_values($relatedProducts), 0, 4);
    }
}

// ── Colour swatch map ─────────────────────────────────────────────────────────
$swatchMap = [
    'taupe' => '#A89880',
    'black' => '#1A1A1A',
    'white' => '#F5F5F0',
];

function swatchColor(string $color, array $map): string {
    return $map[strtolower($color)] ?? '#CCCCCC';
}

// ── SEO meta ──────────────────────────────────────────────────────────────────
if ($is404) {
    $pageTitle       = 'Page Not Found — Venduxe';
    $metaDescription = 'The product you are looking for could not be found.';
    http_response_code(404);
} else {
    $pageTitle       = htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') . ' — Venduxe';
    $rawDesc         = strip_tags($product['description'] ?? '');
    $metaDescription = mb_strlen($rawDesc) > 160
        ? mb_substr($rawDesc, 0, 157) . '…'
        : $rawDesc;
}

// ── Structured Data (JSON-LD) ─────────────────────────────────────────────────
$jsonLd = '';
if (!$is404) {
    $jsonLd = json_encode([
        '@context' => 'https://schema.org',
        '@type'    => 'Product',
        'name'     => $product['title'],
        'description' => strip_tags($product['description'] ?? ''),
        'offers'   => [
            '@type'         => 'Offer',
            'priceCurrency' => 'USD',
            'price'         => number_format((float) $product['price'], 2, '.', ''),
            'availability'  => count($variants) > 0
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($is404): ?>
    <meta name="robots" content="noindex">
    <?php else: ?>
    <meta property="og:type"        content="product">
    <meta property="og:title"       content="<?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?> — Venduxe">
    <meta property="og:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:site_name"   content="Venduxe">
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;1,300;1,400&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <?php if (!empty($jsonLd)): ?>
    <script type="application/ld+json"><?= $jsonLd ?></script>
    <?php endif; ?>
    <style>
        /* ── Product detail layout ────────────────────────────────────────── */
        .product-detail {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
            min-height: 80vh;
        }
        @media (max-width: 900px) {
            .product-detail { grid-template-columns: 1fr; }
        }

        /* ── Image column ─────────────────────────────────────────────────── */
        .product-image-col {
            position: sticky;
            top: 68px; /* header height */
            height: calc(100dvh - 68px);
            overflow: hidden;
        }
        @media (max-width: 900px) {
            .product-image-col {
                position: relative;
                top: 0;
                height: 72vw;
                max-height: 520px;
            }
        }

        .product-image-wrap {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: stretch;
        }

        .product-image-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        /* CSS-only luxury placeholder (used when no image) */
        .product-image-placeholder {
            width: 100%;
            height: 100%;
            background-color: #1A1A1A;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            padding: var(--sp-12);
            position: relative;
            overflow: hidden;
        }
        .product-image-placeholder::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                radial-gradient(ellipse at 80% 20%, rgba(168,152,128,0.2) 0%, transparent 55%),
                radial-gradient(ellipse at 20% 80%, rgba(168,152,128,0.1) 0%, transparent 55%);
            pointer-events: none;
        }
        .product-image-placeholder::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(circle, rgba(168,152,128,0.1) 1px, transparent 1px);
            background-size: 28px 28px;
            pointer-events: none;
        }
        .product-image-placeholder__text {
            position: relative;
            z-index: 1;
        }
        .product-image-placeholder__label {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-accent);
            display: block;
            margin-bottom: var(--sp-3);
        }
        .product-image-placeholder__title {
            font-family: var(--ff-display);
            font-size: clamp(2rem, 4vw, 3.5rem);
            font-weight: var(--fw-light);
            line-height: 1.1;
            letter-spacing: -0.02em;
            color: rgba(245,245,240,0.9);
        }

        /* ── Info column ──────────────────────────────────────────────────── */
        .product-info-col {
            padding: var(--sp-16) var(--sp-12);
            display: flex;
            flex-direction: column;
            gap: 0;
        }
        @media (max-width: 1100px) {
            .product-info-col { padding: var(--sp-10) var(--sp-8); }
        }
        @media (max-width: 900px) {
            .product-info-col { padding: var(--sp-8) var(--sp-5); }
        }

        /* Breadcrumb */
        .breadcrumb {
            display: flex;
            align-items: center;
            gap: var(--sp-2);
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            margin-bottom: var(--sp-8);
            flex-wrap: wrap;
        }
        .breadcrumb a { color: inherit; text-decoration: none; transition: color var(--duration-fast) var(--ease-out); }
        .breadcrumb a:hover { color: var(--clr-text); }
        .breadcrumb__sep { opacity: 0.4; }

        /* Product heading */
        .product-title {
            font-family: var(--ff-display);
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: var(--fw-light);
            line-height: 1.1;
            letter-spacing: -0.02em;
            color: var(--clr-text);
            margin-bottom: var(--sp-3);
        }

        .product-price-line {
            display: flex;
            align-items: baseline;
            gap: var(--sp-3);
            margin-bottom: var(--sp-8);
            padding-bottom: var(--sp-8);
            border-bottom: var(--border-thin);
        }
        .product-price {
            font-size: var(--fs-xl);
            font-weight: var(--fw-medium);
            color: var(--clr-text);
        }
        .product-price-currency {
            font-size: var(--fs-sm);
            color: var(--clr-text-muted);
            font-weight: var(--fw-light);
        }

        /* Description */
        .product-description {
            font-size: var(--fs-sm);
            line-height: var(--lh-loose);
            color: var(--clr-text-muted);
            white-space: pre-line;
            margin-bottom: var(--sp-8);
        }

        /* ── Variant selectors ────────────────────────────────────────────── */
        .variant-section {
            margin-bottom: var(--sp-6);
        }
        .variant-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: var(--sp-3);
        }
        .variant-label-text {
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text);
        }
        .variant-selected-value {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            letter-spacing: 0;
        }

        /* Colour swatches */
        .swatch-list {
            display: flex;
            flex-wrap: wrap;
            gap: var(--sp-3);
        }
        .swatch-option {
            display: block;
            position: relative;
        }
        .swatch-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .swatch-option__circle {
            display: block;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            cursor: pointer;
            transition:
                transform var(--duration-fast) var(--ease-out),
                box-shadow var(--duration-fast) var(--ease-out);
            position: relative;
        }
        /* Ring for selected state */
        .swatch-option input:checked + .swatch-option__circle {
            box-shadow: 0 0 0 2px var(--clr-bg), 0 0 0 4px var(--clr-text);
        }
        .swatch-option__circle:hover {
            transform: scale(1.12);
        }
        /* Tooltip */
        .swatch-option__circle::after {
            content: attr(data-label);
            position: absolute;
            bottom: calc(100% + 6px);
            left: 50%;
            transform: translateX(-50%);
            background-color: var(--clr-text);
            color: var(--clr-bg);
            font-size: 10px;
            letter-spacing: 0.08em;
            padding: 2px 6px;
            border-radius: 2px;
            white-space: nowrap;
            pointer-events: none;
            opacity: 0;
            transition: opacity var(--duration-fast) var(--ease-out);
        }
        .swatch-option__circle:hover::after { opacity: 1; }

        /* Size pills */
        .size-list {
            display: flex;
            flex-wrap: wrap;
            gap: var(--sp-2);
        }
        .size-option {
            display: block;
            position: relative;
        }
        .size-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .size-option__pill {
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 52px;
            height: 44px;
            padding: 0 var(--sp-3);
            border: 1px solid var(--clr-border);
            background-color: transparent;
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            cursor: pointer;
            transition:
                background-color var(--duration-fast) var(--ease-out),
                border-color     var(--duration-fast) var(--ease-out),
                color            var(--duration-fast) var(--ease-out);
            user-select: none;
        }
        .size-option input:checked + .size-option__pill {
            background-color: var(--clr-text);
            border-color: var(--clr-text);
            color: var(--clr-bg);
        }
        .size-option__pill:hover:not(.is-disabled) {
            border-color: var(--clr-text);
        }
        .size-option.is-disabled .size-option__pill {
            opacity: 0.3;
            cursor: not-allowed;
            text-decoration: line-through;
            pointer-events: none;
        }
        .size-option.is-hidden { display: none; }

        /* ── Stock indicator ──────────────────────────────────────────────── */
        #stock-status {
            display: flex;
            align-items: center;
            gap: var(--sp-2);
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            min-height: 20px;
            margin-bottom: var(--sp-6);
            transition: opacity var(--duration-fast) var(--ease-out);
        }
        .stock-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .stock-dot.in-stock   { background-color: #6A9A5A; }
        .stock-dot.low-stock  { background-color: #C08030; }
        .stock-dot.out-stock  { background-color: var(--clr-error); }

        /* ── Add to cart button block ─────────────────────────────────────── */
        .add-to-cart-block {
            display: flex;
            flex-direction: column;
            gap: var(--sp-3);
            margin-bottom: var(--sp-8);
            padding-bottom: var(--sp-8);
            border-bottom: var(--border-thin);
        }

        /* ── Product meta (material, care) ────────────────────────────────── */
        .product-meta {
            display: flex;
            flex-direction: column;
            gap: 0;
        }
        .accordion-item {
            border-top: var(--border-thin);
        }
        .accordion-trigger {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: var(--sp-4) 0;
            background: none;
            border: none;
            cursor: pointer;
            text-align: left;
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text);
            transition: color var(--duration-fast) var(--ease-out);
        }
        .accordion-trigger:hover { color: var(--clr-accent); }
        .accordion-icon {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
            transition: transform var(--duration-base) var(--ease-out);
        }
        .accordion-item.is-open .accordion-icon { transform: rotate(45deg); }
        .accordion-body {
            max-height: 0;
            overflow: hidden;
            transition: max-height var(--duration-slower) var(--ease-out);
        }
        .accordion-item.is-open .accordion-body { max-height: 300px; }
        .accordion-content {
            padding-bottom: var(--sp-5);
            font-size: var(--fs-sm);
            line-height: var(--lh-loose);
            color: var(--clr-text-muted);
        }

        /* ── Wishlist button ──────────────────────────────────────────────── */
        .wishlist-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: var(--sp-2);
            width: 100%;
            padding: var(--sp-3) var(--sp-4);
            background: none;
            border: 1px solid var(--clr-border);
            cursor: pointer;
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            transition:
                border-color var(--duration-fast) var(--ease-out),
                color        var(--duration-fast) var(--ease-out);
        }
        .wishlist-btn:hover,
        .wishlist-btn.is-wishlisted { border-color: var(--clr-text); color: var(--clr-text); }
        .wishlist-btn.is-wishlisted svg { fill: currentColor; }

        /* ── Related products ─────────────────────────────────────────────── */
        .related-section {
            padding-block: var(--sp-20);
            background-color: var(--clr-surface);
            border-top: var(--border-thin);
        }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/includes/header.php'; ?>

<?php if ($is404): ?>
<!-- ══════════════════════════════════════════════════ 404 PAGE ════════════ -->
<main class="site-main">
    <section class="section section--lg" style="min-height: 60vh; display:flex; align-items:center;">
        <div class="container--narrow text-center">
            <p class="label-caps muted" style="margin-bottom:var(--sp-4);">404 — Not Found</p>
            <h1 class="display-2" style="margin-bottom:var(--sp-6);">This piece doesn't exist.</h1>
            <p class="body-lg muted" style="max-width:44ch; margin-inline:auto; margin-bottom:var(--sp-10); line-height:var(--lh-loose);">
                The product you're looking for may have been removed, is no longer available, or the link may be incorrect.
            </p>
            <div style="display:flex; align-items:center; justify-content:center; gap:var(--sp-4);">
                <a href="<?= BASE_URL ?>/index.php" class="btn-primary btn--lg">Browse the Collection</a>
                <a href="javascript:history.back()" class="btn-ghost">Go Back</a>
            </div>
        </div>
    </section>
</main>

<?php else: ?>
<!-- ══════════════════════════════════════════════ PRODUCT PAGE ═══════════ -->
<main class="site-main">

    <!-- Breadcrumb strip -->
    <div style="border-bottom:var(--border-thin); background-color:var(--clr-surface);">
        <div class="container" style="padding-block:var(--sp-3);">
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <a href="<?= BASE_URL ?>/index.php">Shop</a>
                <span class="breadcrumb__sep" aria-hidden="true">—</span>
                <?php if (!empty($product['category_name'])): ?>
                    <a href="<?= BASE_URL ?>/index.php?category=<?= (int)($product['category_id'] ?? 0) ?>">
                        <?= htmlspecialchars($product['category_name'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <span class="breadcrumb__sep" aria-hidden="true">—</span>
                <?php endif; ?>
                <span style="color:var(--clr-text);"><?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?></span>
            </nav>
        </div>
    </div>

    <!-- ══════════════ PRODUCT DETAIL SPLIT ══════════════ -->
    <div class="product-detail">

        <!-- ── LEFT: Image column ─────────────────────────────────────────── -->
        <div class="product-image-col">
            <div class="product-image-wrap">
                <?php if (!empty($product['featured_image_path']) && file_exists(__DIR__ . '/' . ltrim($product['featured_image_path'], '/'))): ?>
                    <img
                        src="<?= htmlspecialchars($product['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                        alt="<?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>"
                        width="800"
                        height="1067"
                        loading="eager"
                        fetchpriority="high"
                    >
                <?php else: ?>
                    <!-- CSS-only luxury placeholder -->
                    <div class="product-image-placeholder" aria-hidden="true">
                        <div class="product-image-placeholder__text">
                            <span class="product-image-placeholder__label">
                                <?= htmlspecialchars($product['category_name'] ?? 'Venduxe', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <p class="product-image-placeholder__title">
                                <?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── RIGHT: Product info ────────────────────────────────────────── -->
        <div class="product-info-col" role="main">

            <!-- Breadcrumb (mobile only — hidden on desktop via CSS above) -->

            <!-- Category + New label -->
            <nav class="breadcrumb" style="margin-bottom:var(--sp-5);" aria-label="Category">
                <?php if (!empty($product['category_name'])): ?>
                    <a href="<?= BASE_URL ?>/index.php?category=<?= (int)($product['category_id'] ?? 0) ?>">
                        <?= htmlspecialchars($product['category_name'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <span class="breadcrumb__sep" aria-hidden="true">—</span>
                <?php endif; ?>
                <?php
                $daysOld = (time() - strtotime($product['created_at'])) / 86400;
                if ($daysOld <= 30): ?>
                    <span style="color:var(--clr-accent);">New Arrival</span>
                <?php endif; ?>
            </nav>

            <!-- Product title -->
            <h1 class="product-title"><?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?></h1>

            <!-- Price -->
            <div class="product-price-line">
                <span class="product-price">$<?= number_format((float)$product['price'], 2) ?></span>
                <span class="product-price-currency">USD</span>
            </div>

            <!-- Description -->
            <?php if (!empty($product['description'])): ?>
            <p class="product-description"><?= htmlspecialchars($product['description'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <?php if (empty($variants)): ?>
            <!-- No variants at all -->
            <div class="alert alert--info" style="margin-bottom:var(--sp-8);">
                This product is currently unavailable. Please check back soon.
            </div>

            <?php else: ?>

            <!-- ── Colour selector ─────────────────────────────────────────── -->
            <div class="variant-section" id="color-section">
                <div class="variant-label">
                    <span class="variant-label-text">Colour</span>
                    <span class="variant-selected-value" id="selected-color-label">Select a colour</span>
                </div>
                <div class="swatch-list" role="group" aria-label="Select colour">
                    <?php foreach ($colors as $color): ?>
                    <label class="swatch-option" title="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>">
                        <input
                            type="radio"
                            name="product_color"
                            value="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>"
                            aria-label="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>"
                        >
                        <span
                            class="swatch-option__circle"
                            style="background-color:<?= swatchColor($color, $swatchMap) ?>;
                                   <?= strtolower($color) === 'white' ? 'border:1px solid #D0CCC5;' : '' ?>"
                            data-label="<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>"
                        ></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ── Size selector ──────────────────────────────────────────── -->
            <div class="variant-section" id="size-section">
                <div class="variant-label">
                    <span class="variant-label-text">Size</span>
                    <span class="variant-selected-value" id="selected-size-label">Select a size</span>
                </div>
                <div class="size-list" role="group" aria-label="Select size">
                    <?php foreach ($sizes as $size): ?>
                    <label class="size-option is-disabled" id="size-option-<?= htmlspecialchars($size, ENT_QUOTES, 'UTF-8') ?>">
                        <input
                            type="radio"
                            name="product_size"
                            value="<?= htmlspecialchars($size, ENT_QUOTES, 'UTF-8') ?>"
                            aria-label="Size <?= htmlspecialchars($size, ENT_QUOTES, 'UTF-8') ?>"
                            disabled
                        >
                        <span class="size-option__pill"><?= htmlspecialchars($size, ENT_QUOTES, 'UTF-8') ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <p class="form-hint" style="margin-top:var(--sp-3);">
                    Please select a colour to see available sizes.
                </p>
            </div>

            <!-- ── Stock status indicator ─────────────────────────────────── -->
            <div id="stock-status" aria-live="polite" style="opacity:0;">
                <span class="stock-dot" id="stock-dot"></span>
                <span id="stock-text"></span>
            </div>

            <!-- ── Add to cart block ───────────────────────────────────────── -->
            <div class="add-to-cart-block">
                <input type="hidden" id="selected-variant-id" value="">

                <button
                    type="button"
                    id="btn-add-to-cart"
                    class="btn-primary btn--lg btn--full"
                    disabled
                    aria-label="Add to cart"
                >
                    Select Options
                </button>

                <!-- Wishlist button -->
                <?php if (is_logged_in() && $_SESSION['role'] === 'customer'): ?>
                <button
                    type="button"
                    id="btn-wishlist"
                    class="wishlist-btn <?= $isWishlisted ? 'is-wishlisted' : '' ?>"
                    data-product-id="<?= $productId ?>"
                    aria-label="<?= $isWishlisted ? 'Remove from wishlist' : 'Add to wishlist' ?>"
                    aria-pressed="<?= $isWishlisted ? 'true' : 'false' ?>"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24"
                         fill="<?= $isWishlisted ? 'currentColor' : 'none' ?>"
                         stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                    </svg>
                    <span id="wishlist-label"><?= $isWishlisted ? 'Saved to Wishlist' : 'Save to Wishlist' ?></span>
                </button>
                <?php elseif (!is_logged_in()): ?>
                <a href="<?= BASE_URL ?>/login.php" class="wishlist-btn" style="text-decoration:none; text-align:center;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24"
                         fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                    </svg>
                    Sign in to Save
                </a>
                <?php endif; ?>
            </div>

            <!-- ── Accordion: material / care ─────────────────────────────── -->
            <div class="product-meta" id="product-accordions">

                <div class="accordion-item" id="acc-material">
                    <button class="accordion-trigger" aria-expanded="false" aria-controls="acc-material-body">
                        <span>Material &amp; Composition</span>
                        <svg class="accordion-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                    </button>
                    <div class="accordion-body" id="acc-material-body" role="region">
                        <div class="accordion-content">
                            <p>
                                Crafted in our core SS26 fabrics — double gauze cotton or structured waffle-weave.
                                Each piece is made without synthetic blends to ensure breathability and longevity.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="accordion-item" id="acc-care">
                    <button class="accordion-trigger" aria-expanded="false" aria-controls="acc-care-body">
                        <span>Care Instructions</span>
                        <svg class="accordion-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                    </button>
                    <div class="accordion-body" id="acc-care-body" role="region">
                        <div class="accordion-content">
                            <p>Hand or machine wash cold. Lay flat or hang to dry. Do not tumble dry. Iron on low heat through a pressing cloth if needed. Avoid harsh detergents — the fabric is best preserved with a gentle, fragrance-free wash.</p>
                        </div>
                    </div>
                </div>

                <div class="accordion-item" id="acc-shipping">
                    <button class="accordion-trigger" aria-expanded="false" aria-controls="acc-shipping-body">
                        <span>Shipping &amp; Returns</span>
                        <svg class="accordion-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                    </button>
                    <div class="accordion-body" id="acc-shipping-body" role="region">
                        <div class="accordion-content">
                            <p>Orders dispatched within 2 business days. Standard delivery 3–5 business days. Free returns on unworn items within 30 days of delivery. Items must be in original condition with tags attached.</p>
                        </div>
                    </div>
                </div>

            </div><!-- /.product-meta -->

            <?php endif; // $variants ?>
        </div><!-- /.product-info-col -->
    </div><!-- /.product-detail -->

    <!-- ══════════════ RELATED PRODUCTS ══════════════ -->
    <?php if (!empty($relatedProducts)): ?>
    <section class="related-section" aria-label="More from this category">
        <div class="container">
            <div class="section-header" style="margin-bottom:var(--sp-10);">
                <h2 class="heading-3">
                    More from
                    <?= htmlspecialchars($product['category_name'] ?? 'the Collection', ENT_QUOTES, 'UTF-8') ?>
                </h2>
                <a href="<?= BASE_URL ?>/index.php?category=<?= (int)($product['category_id'] ?? 0) ?>" class="btn-ghost">View All</a>
            </div>
            <div class="product-grid" role="list" aria-label="Related products">
                <?php foreach ($relatedProducts as $rel): ?>
                <article class="product-card" role="listitem" aria-label="<?= htmlspecialchars($rel['title'], ENT_QUOTES, 'UTF-8') ?>">
                    <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$rel['id'] ?>" style="text-decoration:none;color:inherit;">
                        <div class="product-card__image-wrap">
                            <?php if (!empty($rel['featured_image_path']) && file_exists(__DIR__ . '/' . ltrim($rel['featured_image_path'], '/'))): ?>
                                <img src="<?= htmlspecialchars($rel['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="<?= htmlspecialchars($rel['title'], ENT_QUOTES, 'UTF-8') ?>"
                                     loading="lazy">
                            <?php else: ?>
                                <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--clr-bg-alt);color:var(--clr-accent-pale);" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="product-card__body">
                            <p class="product-card__category"><?= htmlspecialchars($rel['category_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="product-card__title"><?= htmlspecialchars($rel['title'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="product-card__price">$<?= number_format((float)$rel['price'], 2) ?> USD</p>
                        </div>
                    </a>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

</main>
<?php endif; // $is404 ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<!-- ══════════════════════════════════════════════════════ SCRIPTS ════════════ -->
<?php if (!$is404 && !empty($variants)): ?>
<script>
/* ── Data from PHP ──────────────────────────────────────────────────────────── */
const VARIANT_MATRIX = <?= json_encode($variantMatrix, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const IS_LOGGED_IN   = <?= json_encode(is_logged_in()) ?>;
const PRODUCT_ID     = <?= $productId ?>;

/* ── Elements ───────────────────────────────────────────────────────────────── */
const colorInputs     = document.querySelectorAll('input[name="product_color"]');
const sizeInputs      = document.querySelectorAll('input[name="product_size"]');
const stockStatus     = document.getElementById('stock-status');
const stockDot        = document.getElementById('stock-dot');
const stockText       = document.getElementById('stock-text');
const variantIdInput  = document.getElementById('selected-variant-id');
const btnCart         = document.getElementById('btn-add-to-cart');
const selectedColorLbl = document.getElementById('selected-color-label');
const selectedSizeLbl  = document.getElementById('selected-size-label');

let activeColor = null;
let activeSize  = null;

/* ── Colour change handler ──────────────────────────────────────────────────── */
colorInputs.forEach(input => {
    input.addEventListener('change', () => {
        activeColor = input.value;
        activeSize  = null;

        selectedColorLbl.textContent = activeColor;
        selectedSizeLbl.textContent  = 'Select a size';

        // Reset size selections
        sizeInputs.forEach(si => { si.checked = false; });

        // Update size pill availability
        const sizesForColor = VARIANT_MATRIX[activeColor] ?? {};

        sizeInputs.forEach(si => {
            const sizeLabel = si.closest('.size-option');
            const size      = si.value;
            const variantInfo = sizesForColor[size];

            if (!variantInfo) {
                // Colour doesn't have this size at all
                sizeLabel.classList.add('is-hidden');
                sizeLabel.classList.remove('is-disabled');
                si.disabled = true;
            } else if (variantInfo.stock <= 0) {
                // Has size, but OOS
                sizeLabel.classList.remove('is-hidden');
                sizeLabel.classList.add('is-disabled');
                si.disabled = true;
            } else {
                // Available
                sizeLabel.classList.remove('is-hidden', 'is-disabled');
                si.disabled = false;
            }
        });

        // Reveal size section hint
        document.querySelector('#size-section .form-hint').textContent = 'Greyed sizes are unavailable in this colour.';

        // Reset stock display and cart button
        resetStockDisplay();
        resetCartButton('Choose a Size');
    });
});

/* ── Size change handler ────────────────────────────────────────────────────── */
sizeInputs.forEach(input => {
    input.addEventListener('change', () => {
        if (!activeColor) return;
        activeSize = input.value;
        selectedSizeLbl.textContent = activeSize;

        const variantInfo = VARIANT_MATRIX[activeColor]?.[activeSize];
        if (!variantInfo) return;

        variantIdInput.value = variantInfo.id;
        updateStockDisplay(variantInfo.stock);
        updateCartButton(variantInfo.stock);
    });
});

function updateStockDisplay(stock) {
    stockStatus.style.opacity = '1';
    stockDot.className = 'stock-dot';

    if (stock <= 0) {
        stockDot.classList.add('out-stock');
        stockText.textContent = 'Out of stock';
    } else if (stock <= 3) {
        stockDot.classList.add('low-stock');
        stockText.textContent = `Only ${stock} left — order soon`;
    } else {
        stockDot.classList.add('in-stock');
        stockText.textContent = 'In stock';
    }
}

function resetStockDisplay() {
    stockStatus.style.opacity = '0';
    variantIdInput.value = '';
}

function updateCartButton(stock) {
    if (stock <= 0) {
        btnCart.disabled = true;
        btnCart.textContent = 'Out of Stock';
    } else {
        btnCart.disabled = false;
        btnCart.textContent = 'Add to Cart';
    }
}

function resetCartButton(text = 'Select Options') {
    btnCart.disabled = true;
    btnCart.textContent = text;
}

/* ── Toast helper ───────────────────────────────────────────────────────────── */
(function () {
    const container = document.createElement('div');
    container.id = 'toast-container';
    document.body.appendChild(container);

    window.showToast = function (message, type = 'info', duration = 3500) {
        const toast = document.createElement('div');
        toast.className = `toast toast--${type}`;
        toast.innerHTML = `<span class="toast__msg">${message}</span>`;
        container.appendChild(toast);
        setTimeout(() => {
            toast.classList.add('is-leaving');
            toast.addEventListener('animationend', () => toast.remove(), { once: true });
        }, duration);
    };
})();

/* ── Add to Cart AJAX ───────────────────────────────────────────────────────── */
btnCart.addEventListener('click', async () => {
    if (!IS_LOGGED_IN) {
        window.location.href = '<?= BASE_URL ?>/login.php';
        return;
    }

    const variantId = parseInt(variantIdInput.value, 10);
    if (!variantId) return;

    const originalText = btnCart.textContent;
    btnCart.disabled     = true;
    btnCart.textContent  = 'Adding…';
    btnCart.classList.add('btn--loading');

    try {
        const res  = await fetch('<?= BASE_URL ?>/api/cart.php', {
            method:  'POST',
            headers: {
                'Content-Type':     'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ variant_id: variantId, quantity: 1 }),
        });

        const data = await res.json();

        if (data.success) {
            showToast(data.message, 'success');

            // Update cart count badge in header if element exists
            const cartBadge = document.querySelector('.nav-cart-count');
            if (cartBadge && typeof data.cart_count === 'number') {
                cartBadge.textContent = data.cart_count;
                cartBadge.style.display = data.cart_count > 0 ? 'inline-flex' : 'none';
            }

            // Brief success state on button
            btnCart.textContent = '✓ Added to Cart';
            setTimeout(() => {
                btnCart.textContent = originalText;
                btnCart.disabled    = false;
                btnCart.classList.remove('btn--loading');
            }, 1800);

        } else {
            showToast(data.message || 'Could not add to cart.', 'error');
            btnCart.textContent = originalText;
            btnCart.disabled    = false;
            btnCart.classList.remove('btn--loading');
        }

    } catch (err) {
        console.error('Cart error:', err);
        showToast('Something went wrong. Please try again.', 'error');
        btnCart.textContent = originalText;
        btnCart.disabled    = false;
        btnCart.classList.remove('btn--loading');
    }
});

/* ── Wishlist toggle ─────────────────────────────────────────────────────────── */
(function () {
    const btn   = document.getElementById('btn-wishlist');
    const label = document.getElementById('wishlist-label');
    if (!btn) return;

    btn.addEventListener('click', async () => {
        if (!IS_LOGGED_IN) { window.location.href = '<?= BASE_URL ?>/login.php'; return; }

        btn.disabled = true;

        try {
            const res  = await fetch('<?= BASE_URL ?>/api/wishlist.php', {
                method:  'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body:    JSON.stringify({ product_id: PRODUCT_ID }),
            });
            const data = await res.json();

            if (data.success) {
                const wishlisted = data.wishlisted;
                btn.classList.toggle('is-wishlisted', wishlisted);
                btn.setAttribute('aria-pressed', wishlisted ? 'true' : 'false');
                btn.setAttribute('aria-label',   wishlisted ? 'Remove from wishlist' : 'Add to wishlist');
                btn.querySelector('svg').setAttribute('fill', wishlisted ? 'currentColor' : 'none');
                if (label) label.textContent = wishlisted ? 'Saved to Wishlist' : 'Save to Wishlist';
                showToast(data.message, wishlisted ? 'success' : 'info');
            } else {
                showToast(data.message || 'Could not update wishlist.', 'error');
            }
        } catch (err) {
            showToast('Something went wrong.', 'error');
        } finally {
            btn.disabled = false;
        }
    });
})();

/* ── Accordion ───────────────────────────────────────────────────────────────── */
document.querySelectorAll('.accordion-trigger').forEach(trigger => {
    trigger.addEventListener('click', () => {
        const item      = trigger.closest('.accordion-item');
        const isOpen    = item.classList.contains('is-open');
        const bodyId    = trigger.getAttribute('aria-controls');
        const body      = document.getElementById(bodyId);

        // Close all
        document.querySelectorAll('.accordion-item').forEach(i => {
            i.classList.remove('is-open');
            i.querySelector('.accordion-trigger')?.setAttribute('aria-expanded', 'false');
        });

        // Open this one if it was closed
        if (!isOpen) {
            item.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
        }
    });
});
</script>
<?php endif; ?>

</body>
</html>
