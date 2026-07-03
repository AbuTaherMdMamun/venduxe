<?php
/**
 * includes/header.php — Venduxe Global Site Header
 *
 * Included INSIDE <body> by public pages that already emit their own <head>.
 * Outputs:
 *   1. A <style> block for header/nav/mobile-menu styles not in main.css
 *   2. The <header class="site-header"> element
 *   3. A hidden mobile slide-down nav panel
 *
 * Dependencies (must be required BEFORE this file):
 *   includes/auth.php     → is_logged_in(), $_SESSION
 *   config/db_connect.php → $conn  (for badge counts when customer is signed in)
 *
 * Variables consumed from the including page (all optional):
 *   $pageTitle        string  (used in <title> of the including page, not here)
 *   $cartBadgeCount   int     override badge; computed automatically if omitted
 *   $wishBadgeCount   int     override badge; computed automatically if omitted
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// ── Badge counts ──────────────────────────────────────────────────────────────
// Only load for signed-in customers. Other roles never see cart/wishlist.
$_h_cartCount = (int) ($cartBadgeCount ?? -1);
$_h_wishCount = (int) ($wishBadgeCount ?? -1);

if (is_logged_in() && ($_SESSION['role'] ?? '') === 'customer') {
    if ($_h_cartCount < 0 && isset($conn)) {
        if (!class_exists('CartModel'))     require_once __DIR__ . '/../models/CartModel.php';
        if (!class_exists('WishlistModel')) require_once __DIR__ . '/../models/WishlistModel.php';
        $_h_uid = (int) $_SESSION['user_id'];
        $_h_cm  = new CartModel($conn);
        $_h_wm  = new WishlistModel($conn);
        $_h_cartCount = $_h_cm->countItems($_h_uid);
        $_h_wishCount = $_h_wm->countItems($_h_uid);
        unset($_h_cm, $_h_wm, $_h_uid);
    }
}

// ── Role-aware dashboard link ─────────────────────────────────────────────────
$_h_dashLink = match($_SESSION['role'] ?? '') {
    'admin'         => BASE_URL . '/admin/dashboard.php',
    'staff'         => BASE_URL . '/staff/dashboard.php',
    'stock_manager' => BASE_URL . '/stock_manager/dashboard.php',
    default         => BASE_URL . '/customer/dashboard.php',
};

// ── Active route helper ───────────────────────────────────────────────────────
// Strip the subfolder prefix so _h_active('/index.php') works with any BASE_URL depth.
$_h_uri = str_replace(BASE_URL, '', strtok($_SERVER['REQUEST_URI'] ?? '/', '?'));
function _h_active(string $path): string {
    global $_h_uri;
    return ($_h_uri === $path || str_starts_with($_h_uri, $path)) ? ' is-active' : '';
}
?>
<style>
/* ── Mobile nav additions (supplements main.css) ───────────────────────────── */
.nav-hamburger {
    display: none;
    width: 44px;
    height: 44px;
    background: none;
    border: none;
    cursor: pointer;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    gap: 5px;
    padding: var(--sp-2);
    color: var(--clr-text);
    flex-shrink: 0;
}
.nav-hamburger span {
    display: block;
    width: 22px;
    height: 1px;
    background-color: currentColor;
    transition: transform var(--duration-base) var(--ease-out),
                opacity   var(--duration-base) var(--ease-out);
    transform-origin: center;
}
.nav-hamburger[aria-expanded="true"] span:nth-child(1) { transform: translateY(6px) rotate(45deg); }
.nav-hamburger[aria-expanded="true"] span:nth-child(2) { opacity: 0; transform: scaleX(0); }
.nav-hamburger[aria-expanded="true"] span:nth-child(3) { transform: translateY(-6px) rotate(-45deg); }

/* Mobile slide-down panel */
.nav-mobile {
    display: none;
    border-top: var(--border-thin);
    background-color: var(--clr-bg);
    max-height: 0;
    overflow: hidden;
    transition: max-height var(--duration-slow) var(--ease-out);
}
.nav-mobile.is-open { max-height: 500px; }
.nav-mobile__inner {
    padding: var(--sp-4) var(--sp-5) var(--sp-6);
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.nav-mobile__inner a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--sp-3) var(--sp-2);
    font-size: var(--fs-sm);
    font-weight: var(--fw-regular);
    letter-spacing: var(--ls-wide);
    color: var(--clr-text);
    text-decoration: none;
    border-bottom: 1px solid var(--clr-bg-alt);
    transition: color var(--duration-fast);
}
.nav-mobile__inner a:last-child { border-bottom: none; }
.nav-mobile__inner a:hover,
.nav-mobile__inner a.is-active { color: var(--clr-accent); }
.nav-mobile__sep {
    height: 1px;
    background-color: var(--clr-border);
    margin: var(--sp-3) 0;
}
.nav-mobile__role-label {
    font-size: 10px;
    letter-spacing: var(--ls-widest);
    text-transform: uppercase;
    color: var(--clr-text-muted);
    padding: var(--sp-2) var(--sp-2) 0;
}

/* Nav badges */
.nav-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    background-color: var(--clr-accent);
    color: #fff;
    border-radius: 99px;
    font-size: 10px;
    font-weight: var(--fw-medium);
    margin-left: 4px;
    line-height: 1;
    vertical-align: middle;
}

/* Hide mobile nav on desktop, show hamburger on mobile */
@media (max-width: 768px) {
    .nav-links        { display: none !important; }
    .nav-hamburger    { display: flex; }
    .nav-mobile       { display: block; }
}
</style>

<!-- ── Site Header ────────────────────────────────────────────────────────── -->
<header class="site-header" id="site-header">
    <nav class="nav-container">

        <!-- Logo / Brand -->
        <a href="<?= BASE_URL ?>/index.php"
           style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);font-weight:var(--fw-regular);text-decoration:none;color:var(--clr-text);"
           aria-label="Venduxe — return to homepage">
            VENDUXE
        </a>

        <!-- Desktop navigation -->
        <ul class="nav-links" role="list">
            <li>
                <a href="<?= BASE_URL ?>/index.php" class="<?= _h_active('/index.php') ?>">Shop</a>
            </li>

            <?php if (is_logged_in()): ?>

                <?php if (($_SESSION['role'] ?? '') === 'customer'): ?>
                <li>
                    <a href="<?= BASE_URL ?>/customer/wishlist.php" class="<?= _h_active('/customer/wishlist') ?>">
                        Wishlist
                        <?php if ($_h_wishCount > 0): ?>
                            <span class="nav-badge" id="header-wish-badge" aria-label="<?= $_h_wishCount ?> items in wishlist"><?= $_h_wishCount ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL ?>/customer/cart.php" class="<?= _h_active('/customer/cart') ?>">
                        Cart
                        <?php if ($_h_cartCount > 0): ?>
                            <span class="nav-badge nav-cart-count" id="header-cart-badge" aria-label="<?= $_h_cartCount ?> items in cart"><?= $_h_cartCount ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <?php endif; ?>

                <li>
                    <a href="<?= htmlspecialchars($_h_dashLink, ENT_QUOTES, 'UTF-8') ?>" class="<?= _h_active('/customer/') ?>">
                        <?php if (($_SESSION['role'] ?? '') === 'customer'): ?>
                            Account
                        <?php else: ?>
                            Dashboard
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="<?= BASE_URL ?>/logout.php">Sign Out</a>
                </li>

            <?php else: ?>

                <li><a href="<?= BASE_URL ?>/login.php" class="<?= _h_active('/login') ?>">Sign In</a></li>
                <li>
                    <a href="<?= BASE_URL ?>/register.php"
                       style="padding:var(--sp-2) var(--sp-5);border:1px solid var(--clr-text);font-size:var(--fs-xs);letter-spacing:var(--ls-widest);text-transform:uppercase;font-weight:var(--fw-medium);"
                       class="<?= _h_active('/register') ?>">
                        Register
                    </a>
                </li>

            <?php endif; ?>
        </ul>

        <!-- Mobile hamburger -->
        <button
            type="button"
            class="nav-hamburger"
            id="nav-hamburger"
            aria-label="Toggle navigation menu"
            aria-expanded="false"
            aria-controls="nav-mobile"
        >
            <span aria-hidden="true"></span>
            <span aria-hidden="true"></span>
            <span aria-hidden="true"></span>
        </button>

    </nav>

    <!-- ── Mobile slide-down menu ────────────────────────────────────────── -->
    <div class="nav-mobile" id="nav-mobile" aria-hidden="true" role="navigation" aria-label="Mobile navigation">
        <div class="nav-mobile__inner">

            <a href="<?= BASE_URL ?>/index.php" class="<?= _h_active('/index.php') ?>">
                Shop <span aria-hidden="true">›</span>
            </a>

            <?php if (is_logged_in()): ?>

                <?php if (($_SESSION['role'] ?? '') === 'customer'): ?>
                <a href="<?= BASE_URL ?>/customer/wishlist.php" class="<?= _h_active('/customer/wishlist') ?>">
                    Wishlist
                    <?php if ($_h_wishCount > 0): ?>
                        <span class="nav-badge"><?= $_h_wishCount ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?= BASE_URL ?>/customer/cart.php" class="<?= _h_active('/customer/cart') ?>">
                    Cart
                    <?php if ($_h_cartCount > 0): ?>
                        <span class="nav-badge"><?= $_h_cartCount ?></span>
                    <?php endif; ?>
                </a>
                <?php endif; ?>

                <div class="nav-mobile__sep" aria-hidden="true"></div>

                <?php if (($_SESSION['role'] ?? '') !== 'customer'): ?>
                <p class="nav-mobile__role-label">Staff Access</p>
                <?php endif; ?>

                <a href="<?= htmlspecialchars($_h_dashLink, ENT_QUOTES, 'UTF-8') ?>">
                    <?= ($_SESSION['role'] ?? '') === 'customer' ? 'My Account' : 'Dashboard' ?>
                    <span aria-hidden="true">›</span>
                </a>

                <?php if (($_SESSION['role'] ?? '') === 'customer'): ?>
                <a href="<?= BASE_URL ?>/customer/orders.php">My Orders <span aria-hidden="true">›</span></a>
                <a href="<?= BASE_URL ?>/customer/profile.php">Account Settings <span aria-hidden="true">›</span></a>
                <?php endif; ?>

                <div class="nav-mobile__sep" aria-hidden="true"></div>
                <a href="<?= BASE_URL ?>/logout.php">
                    Sign Out
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                </a>

            <?php else: ?>

                <div class="nav-mobile__sep" aria-hidden="true"></div>
                <a href="<?= BASE_URL ?>/login.php">Sign In <span aria-hidden="true">›</span></a>
                <a href="<?= BASE_URL ?>/register.php">Register <span aria-hidden="true">›</span></a>

            <?php endif; ?>
        </div>
    </div>
</header>

<main class="site-main">

<script>
/* ── Mobile hamburger toggle ─────────────────────────────────────────────────── */
(function () {
    const btn    = document.getElementById('nav-hamburger');
    const panel  = document.getElementById('nav-mobile');
    if (!btn || !panel) return;

    btn.addEventListener('click', function () {
        const isOpen = panel.classList.toggle('is-open');
        btn.setAttribute('aria-expanded', String(isOpen));
        panel.setAttribute('aria-hidden', String(!isOpen));
    });

    // Close on outside click
    document.addEventListener('click', function (e) {
        if (!document.getElementById('site-header')?.contains(e.target)) {
            panel.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
            panel.setAttribute('aria-hidden', 'true');
        }
    });

    // Close on Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && panel.classList.contains('is-open')) {
            panel.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
            panel.setAttribute('aria-hidden', 'true');
            btn.focus();
        }
    });
})();
</script>
