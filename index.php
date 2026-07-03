<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db_connect.php';
require_once __DIR__ . '/models/ProductModel.php';
require_once __DIR__ . '/models/WishlistModel.php';

$productModel = new ProductModel($conn);

// --- Filters from GET ---
$filterGender     = null;
$filterCategoryId = null;
$allowedGenders   = ['mens', 'womens', 'unisex'];
if (isset($_GET['gender']) && in_array($_GET['gender'], $allowedGenders, true)) {
    $filterGender = $_GET['gender'];
}
if (isset($_GET['category']) && ctype_digit((string)$_GET['category'])) {
    $filterCategoryId = (int)$_GET['category'];
}

$categories = $productModel->getAllCategories();
$products   = $productModel->getPublishedProducts($filterCategoryId, $filterGender);

$wishlistedIds = [];
if (is_logged_in()) {
    require_once __DIR__ . '/models/WishlistModel.php';
    $wishlistModel = new WishlistModel($conn);
    $wishlistedIds = $wishlistModel->getWishlistedProductIds((int)$_SESSION['user_id']);
}

// Colour swatch map
$swatchMap = [
    'taupe' => '#A89880',
    'black' => '#1A1A1A',
    'white' => '#F5F5F0',
];

// Helper: build filter URL
function filterUrl(string $key, string $value): string {
    $params = $_GET;
    if ($value === '') {
        unset($params[$key]);
    } else {
        $params[$key] = $value;
    }
    return '/index.php' . (!empty($params) ? '?' . http_build_query($params) : '');
}

$pageTitle       = 'Venduxe — Luxury Minimalist Clothing';
$metaDescription = 'Shop the Venduxe collection. Minimal forms, considered materials, enduring quality.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;1,300;1,400&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <style>
        /* Hero CSS-only visual treatment */
        .hero {
            min-height: calc(96dvh - 68px);
            background-color: #1A1A1A;
            position: relative;
            display: flex;
            align-items: center;
            overflow: hidden;
        }
        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                radial-gradient(ellipse at 85% 50%, rgba(168,152,128,0.22) 0%, transparent 55%),
                radial-gradient(ellipse at 15% 20%, rgba(168,152,128,0.12) 0%, transparent 50%),
                radial-gradient(ellipse at 50% 100%, rgba(168,152,128,0.08) 0%, transparent 50%);
            pointer-events: none;
        }
        .hero::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(circle, rgba(168,152,128,0.12) 1px, transparent 1px);
            background-size: 32px 32px;
            pointer-events: none;
        }
        .hero__content { position: relative; z-index: 1; }
        .hero__eyebrow { color: var(--clr-accent); }
        .hero__title {
            color: #F5F5F0;
            font-size: clamp(3.5rem, 8vw, 6.5rem);
            max-width: 10ch;
        }
        .hero__sub { color: rgba(245,245,240,0.6); }

        /* Brand strip */
        .brand-strip {
            background-color: var(--clr-surface);
            border-top: var(--border-thin);
            border-bottom: var(--border-thin);
            padding-block: var(--sp-6);
            overflow: hidden;
        }
        .brand-strip__track {
            display: flex;
            gap: var(--sp-16);
            animation: marquee 28s linear infinite;
            width: max-content;
        }
        .brand-strip__item {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            white-space: nowrap;
            display: flex;
            align-items: center;
            gap: var(--sp-4);
        }
        .brand-strip__item::before {
            content: '';
            display: inline-block;
            width: 4px;
            height: 4px;
            border-radius: 50%;
            background-color: var(--clr-accent);
            flex-shrink: 0;
        }
        @keyframes marquee {
            from { transform: translateX(0); }
            to   { transform: translateX(-50%); }
        }

        /* Scroll-reveal base state */
        .reveal {
            opacity: 0;
            transform: translateY(24px);
            transition:
                opacity  var(--duration-slower) var(--ease-out),
                transform var(--duration-slower) var(--ease-out);
        }
        .reveal.is-visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* Staggered card delays */
        .product-card:nth-child(1)  { transition-delay:  0ms; }
        .product-card:nth-child(2)  { transition-delay: 60ms; }
        .product-card:nth-child(3)  { transition-delay:120ms; }
        .product-card:nth-child(4)  { transition-delay:180ms; }
        .product-card:nth-child(n+5){ transition-delay:  0ms; }

        /* Placeholder image when no featured_image_path */
        .card-img-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: var(--sp-2);
            background-color: var(--clr-bg-alt);
            color: var(--clr-accent-pale);
        }
        .card-img-placeholder svg { opacity: 0.4; }
        .card-img-placeholder span {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            opacity: 0.5;
        }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/includes/header.php'; ?>

<!-- ═══════════════════════════════════════════════ HERO ═══ -->
<section class="hero" aria-label="Venduxe hero">
    <div class="hero__content container">
        <p class="hero__eyebrow label-caps">New Season — SS26</p>
        <h1 class="hero__title display-1">Form Follows Silence.</h1>
        <p class="hero__sub" style="max-width:36ch; font-size:var(--fs-md); line-height:var(--lh-loose); margin-bottom:var(--sp-10);">
            Considered clothing in double gauze and waffle weave.<br>
            A palette of black, white, and taupe.
        </p>
        <div class="hero__actions">
            <a href="#collection" class="btn-primary btn--lg">Explore the Collection</a>
            <a href="#collection" class="btn-ghost" style="color:rgba(245,245,240,0.8); border-color:rgba(168,152,128,0.5);">View All Pieces</a>
        </div>
    </div>
    <!-- Scroll indicator -->
    <div style="position:absolute; bottom:var(--sp-8); left:50%; transform:translateX(-50%); display:flex; flex-direction:column; align-items:center; gap:var(--sp-2); z-index:1;" aria-hidden="true">
        <span style="font-size:var(--fs-xs); letter-spacing:var(--ls-widest); text-transform:uppercase; color:rgba(245,245,240,0.35);">Scroll</span>
        <div style="width:1px; height:40px; background:linear-gradient(to bottom, rgba(168,152,128,0.6), transparent); animation: fadeSlideIn 1.5s ease-out infinite;"></div>
    </div>
</section>

<!-- ═══════════════════════════════════════ BRAND STRIP ═══ -->
<div class="brand-strip" aria-hidden="true">
    <div class="brand-strip__track">
        <!-- Duplicated for seamless loop -->
        <?php
        $strips = [
            'Double Gauze Cotton', 'Waffle-Weave Texture', 'Considered Silhouettes',
            'Neutral Palette', 'Relaxed Tailoring', 'Minimal Construction',
            'Enduring Quality', 'SS26 Collection', 'Made to Last',
            'Double Gauze Cotton', 'Waffle-Weave Texture', 'Considered Silhouettes',
            'Neutral Palette', 'Relaxed Tailoring', 'Minimal Construction',
            'Enduring Quality', 'SS26 Collection', 'Made to Last',
        ];
        foreach ($strips as $strip): ?>
            <span class="brand-strip__item"><?= htmlspecialchars($strip, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endforeach; ?>
    </div>
</div>

<!-- ═══════════════════════════════════════ COLLECTION ═══ -->
<section id="collection" class="section section--lg">
    <div class="container">

        <!-- Section header -->
        <div class="section-header reveal">
            <h2 class="section-header__title">
                <?php if ($filterGender || $filterCategoryId): ?>
                    Filtered Collection
                <?php else: ?>
                    The Collection
                <?php endif; ?>
            </h2>
            <a href="<?= BASE_URL ?>/index.php" class="btn-ghost" style="<?= (!$filterGender && !$filterCategoryId) ? 'visibility:hidden;' : '' ?>">
                Clear Filters
            </a>
        </div>

        <!-- Gender filter pills -->
        <div class="product-filters reveal" style="transition-delay:80ms;" role="navigation" aria-label="Filter by gender">
            <span class="filter-label">Gender</span>
            <a href="<?= filterUrl('gender', '') ?>" class="filter-btn <?= (!$filterGender) ? 'is-active' : '' ?>">All</a>
            <a href="<?= filterUrl('gender', 'mens') ?>" class="filter-btn <?= ($filterGender === 'mens') ? 'is-active' : '' ?>">Mens</a>
            <a href="<?= filterUrl('gender', 'womens') ?>" class="filter-btn <?= ($filterGender === 'womens') ? 'is-active' : '' ?>">Womens</a>
            <a href="<?= filterUrl('gender', 'unisex') ?>" class="filter-btn <?= ($filterGender === 'unisex') ? 'is-active' : '' ?>">Unisex</a>
        </div>

        <!-- Category filter pills -->
        <?php if (!empty($categories)): ?>
        <div class="product-filters reveal" style="transition-delay:120ms; margin-top:calc(var(--sp-3) * -1); padding-top:var(--sp-4); border-top:none;" role="navigation" aria-label="Filter by category">
            <span class="filter-label">Category</span>
            <a href="<?= filterUrl('category', '') ?>" class="filter-btn <?= (!$filterCategoryId) ? 'is-active' : '' ?>">All Categories</a>
            <?php foreach ($categories as $cat): ?>
                <a href="<?= filterUrl('category', (string)$cat['id']) ?>" class="filter-btn <?= ((int)($filterCategoryId ?? 0) === (int)$cat['id']) ? 'is-active' : '' ?>">
                    <?= htmlspecialchars(ucfirst($cat['name']), ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Product grid -->
        <?php if (empty($products)): ?>
            <div class="empty-state reveal" style="transition-delay:160ms;">
                <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 10V11"/>
                </svg>
                <p class="empty-state__title">No pieces found</p>
                <p class="empty-state__desc">No products match your current filters. Try adjusting or clearing them.</p>
                <a href="<?= BASE_URL ?>/index.php" class="btn-secondary" style="margin-top:var(--sp-4);">Clear All Filters</a>
            </div>
        <?php else: ?>
            <div class="product-grid" role="list" aria-label="Product listing">
                <?php foreach ($products as $i => $product):
                    $isWishlisted = in_array((int)$product['id'], $wishlistedIds, true);
                    $delay        = min($i, 3) * 60;

                    // Collect unique colors for this product's swatches
                    // We'll load variants in a separate query per product (acceptable for <50 products)
                    // For efficiency, swatches will be derived from product title/description later
                    // For now: parse color hints from title keywords
                    $swatches = [];
                    $titleLower = strtolower($product['product_title'] ?? $product['title'] ?? '');
                    foreach ($swatchMap as $colorName => $colorHex) {
                        // Default: show all 3 neutral swatches for every product
                        $swatches[$colorName] = $colorHex;
                    }
                ?>
                <article
                    class="product-card reveal"
                    style="transition-delay: <?= $delay ?>ms;"
                    role="listitem"
                    data-product-id="<?= (int)$product['id'] ?>"
                    aria-label="<?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>"
                >
                    <!-- Image -->
                    <div class="product-card__image-wrap">
                        <?php if (!empty($product['featured_image_path']) && file_exists(__DIR__ . '/' . ltrim($product['featured_image_path'], '/'))): ?>
                            <img
                                src="<?= htmlspecialchars($product['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                                alt="<?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>"
                                loading="lazy"
                                width="400"
                                height="533"
                            >
                        <?php else: ?>
                            <div class="card-img-placeholder" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="3" width="18" height="18" rx="1"/>
                                    <circle cx="8.5" cy="8.5" r="1.5"/>
                                    <polyline points="21 15 16 10 5 21"/>
                                </svg>
                                <span>No Image</span>
                            </div>
                        <?php endif; ?>

                        <!-- New badge -->
                        <?php
                        $createdDaysAgo = (time() - strtotime($product['created_at'])) / 86400;
                        if ($createdDaysAgo <= 30): ?>
                            <span class="product-card__badge" aria-label="New arrival">New</span>
                        <?php endif; ?>

                        <!-- Hover action buttons -->
                        <div class="product-card__actions" role="group" aria-label="Quick actions">
                            <!-- Wishlist toggle -->
                            <button
                                type="button"
                                class="product-card__action-btn js-wishlist-btn <?= $isWishlisted ? 'is-wishlisted' : '' ?>"
                                data-product-id="<?= (int)$product['id'] ?>"
                                aria-label="<?= $isWishlisted ? 'Remove from wishlist' : 'Add to wishlist' ?>"
                                aria-pressed="<?= $isWishlisted ? 'true' : 'false' ?>"
                                title="<?= $isWishlisted ? 'Remove from Wishlist' : 'Add to Wishlist' ?>"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                     fill="<?= $isWishlisted ? 'currentColor' : 'none' ?>"
                                     stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                                     aria-hidden="true">
                                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Card body -->
                    <div class="product-card__body">
                        <p class="product-card__category">
                            <?= htmlspecialchars($product['category_name'] ?? 'Venduxe', ENT_QUOTES, 'UTF-8') ?>
                        </p>
                        <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$product['id'] ?>" class="product-card__title" aria-label="View <?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>
                        </a>
                        <p class="product-card__price">
                            $<?= number_format((float)$product['price'], 2) ?> USD
                        </p>
                        <!-- Colour swatches -->
                        <div class="product-card__swatches" role="list" aria-label="Available colours">
                            <?php foreach ($swatches as $colorName => $colorHex): ?>
                                <span
                                    class="swatch"
                                    role="listitem"
                                    style="background-color: <?= htmlspecialchars($colorHex, ENT_QUOTES, 'UTF-8') ?>; <?= $colorName === 'white' ? 'border: 1px solid #D0CCC5;' : '' ?>"
                                    title="<?= htmlspecialchars(ucfirst($colorName), ENT_QUOTES, 'UTF-8') ?>"
                                    aria-label="<?= htmlspecialchars(ucfirst($colorName), ENT_QUOTES, 'UTF-8') ?>"
                                ></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
            </div>

            <!-- Product count -->
            <p class="muted" style="margin-top:var(--sp-8); font-size:var(--fs-xs); letter-spacing:var(--ls-wider); text-transform:uppercase; text-align:center;">
                <?= count($products) ?> <?= count($products) === 1 ? 'piece' : 'pieces' ?>
            </p>
        <?php endif; ?>

    </div>
</section>

<!-- ═══════════════════════════════ EDITORIAL STRIP ═══ -->
<section class="section section--sm" style="background-color: var(--clr-surface); border-top: var(--border-thin);">
    <div class="container--narrow text-center reveal">
        <div class="sep sep--center"></div>
        <h2 style="font-family:var(--ff-display); font-size:clamp(1.5rem, 3vw, 2.5rem); font-weight:var(--fw-light); line-height:1.2; margin-bottom:var(--sp-6);">
            Clothing as a form of quiet resolve.
        </h2>
        <p class="body-lg muted" style="max-width:52ch; margin-inline:auto; line-height:var(--lh-loose);">
            Venduxe is built on the conviction that the most lasting garments are the ones that disappear into a life well-lived. No logos. No noise. Just considered form.
        </p>
        <div class="sep sep--center" style="margin-top:var(--sp-8);"></div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<!-- ══════════════════════════════════════════ SCRIPTS ═══ -->
<script>
/* ── Toast notification helper ─────────────────────────────────────────────── */
(function(){
    const container = document.createElement('div');
    container.id = 'toast-container';
    document.body.appendChild(container);

    window.showToast = function(message, type = 'info', duration = 3200) {
        const toast = document.createElement('div');
        toast.className = `toast toast--${type}`;
        toast.innerHTML = `<span class="toast__msg">${message}</span>`;
        container.appendChild(toast);
        setTimeout(() => {
            toast.classList.add('is-leaving');
            toast.addEventListener('animationend', () => toast.remove());
        }, duration);
    };
})();

/* ── Wishlist AJAX toggle ───────────────────────────────────────────────────── */
(function(){
    const loggedIn = <?= json_encode(is_logged_in()) ?>;

    document.querySelectorAll('.js-wishlist-btn').forEach(btn => {
        btn.addEventListener('click', async function(e) {
            e.stopPropagation();

            if (!loggedIn) {
                window.location.href = '<?= BASE_URL ?>/login.php';
                return;
            }

            const productId = parseInt(this.dataset.productId, 10);
            if (!productId) return;

            this.disabled = true;

            try {
                const res  = await fetch('<?= BASE_URL ?>/api/wishlist.php', {
                    method:  'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body:    JSON.stringify({ product_id: productId }),
                });

                if (!res.ok) throw new Error('Server error');

                const data = await res.json();

                if (data.success) {
                    const isNowWishlisted = data.wishlisted;
                    const svg = this.querySelector('svg');

                    this.classList.toggle('is-wishlisted', isNowWishlisted);
                    this.setAttribute('aria-pressed', isNowWishlisted ? 'true' : 'false');
                    this.setAttribute('aria-label',   isNowWishlisted ? 'Remove from wishlist' : 'Add to wishlist');

                    if (svg) svg.setAttribute('fill', isNowWishlisted ? 'currentColor' : 'none');

                    showToast(
                        isNowWishlisted ? 'Added to your wishlist.' : 'Removed from wishlist.',
                        isNowWishlisted ? 'success' : 'info'
                    );
                } else {
                    showToast(data.message || 'Something went wrong.', 'error');
                }
            } catch (err) {
                showToast('Unable to update wishlist. Please try again.', 'error');
                console.error('Wishlist error:', err);
            } finally {
                this.disabled = false;
            }
        });
    });
})();

/* ── Scroll-reveal with IntersectionObserver ───────────────────────────────── */
(function(){
    if (!('IntersectionObserver' in window)) {
        document.querySelectorAll('.reveal').forEach(el => el.classList.add('is-visible'));
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });

    document.querySelectorAll('.reveal').forEach(el => observer.observe(el));
})();
</script>

</body>
</html>
