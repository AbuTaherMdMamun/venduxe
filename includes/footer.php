<?php
/**
 * includes/footer.php — Venduxe Global Site Footer
 *
 * Closes the <main class="site-main"> opened by header.php,
 * then renders the full site footer and closes </body></html>.
 *
 * Outputs:
 *   1. </main> closing tag
 *   2. <footer> with 3-column brand grid + policy row
 *   3. Global toast container (shared with all public pages)
 *   4. </body></html>
 */
?>
</main><!-- /.site-main -->

<style>
/* ── Footer ──────────────────────────────────────────────────────────────── */
.site-footer {
    background-color: var(--clr-text);          /* deep charcoal */
    color: rgba(245, 245, 240, 0.6);
    margin-top: var(--sp-20);
    border-top: 1px solid rgba(255,255,255,0.06);
}

/* Upper grid */
.footer-upper {
    max-width: 1280px;
    margin-inline: auto;
    padding: var(--sp-16) var(--sp-8) var(--sp-12);
    display: grid;
    grid-template-columns: 2fr 1fr 1fr 1fr;
    gap: var(--sp-10);
}
@media (max-width: 960px) {
    .footer-upper {
        grid-template-columns: 1fr 1fr;
        gap: var(--sp-8);
        padding: var(--sp-10) var(--sp-6);
    }
}
@media (max-width: 560px) {
    .footer-upper {
        grid-template-columns: 1fr;
        gap: var(--sp-8);
        padding: var(--sp-8) var(--sp-5);
    }
}

/* Brand column */
.footer-brand-col {}

.footer-wordmark {
    font-family: var(--ff-display);
    font-size: clamp(1.8rem, 4vw, 2.6rem);
    font-weight: var(--fw-light);
    letter-spacing: var(--ls-widest);
    color: var(--clr-bg);                        /* near-white */
    line-height: 1;
    margin-bottom: var(--sp-5);
    display: block;
    text-decoration: none;
}
.footer-wordmark:hover { opacity: 0.8; }

.footer-tagline {
    font-size: var(--fs-sm);
    font-weight: var(--fw-light);
    line-height: var(--lh-loose);
    color: rgba(245, 245, 240, 0.55);
    margin-bottom: var(--sp-7);
    max-width: 260px;
}

/* Country / Delivery note pill */
.footer-delivery-note {
    display: inline-flex;
    align-items: center;
    gap: var(--sp-2);
    padding: var(--sp-2) var(--sp-4);
    border: 1px solid rgba(245,245,240,0.15);
    border-radius: var(--radius-pill);
    font-size: var(--fs-xs);
    letter-spacing: var(--ls-wider);
    color: rgba(245,245,240,0.5);
}

/* Nav columns */
.footer-nav-col {}

.footer-nav-heading {
    font-size: var(--fs-xs);
    font-weight: var(--fw-medium);
    letter-spacing: var(--ls-widest);
    text-transform: uppercase;
    color: rgba(245,245,240,0.35);
    margin-bottom: var(--sp-5);
}

.footer-nav-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: var(--sp-3);
}

.footer-nav-list a {
    font-size: var(--fs-sm);
    font-weight: var(--fw-light);
    color: rgba(245,245,240,0.65);
    text-decoration: none;
    transition: color var(--duration-fast) var(--ease-out);
    letter-spacing: var(--ls-wide);
}
.footer-nav-list a:hover { color: var(--clr-bg); }

/* Thin divider between upper and lower */
.footer-divider {
    max-width: 1280px;
    margin-inline: auto;
    height: 1px;
    background: linear-gradient(
        90deg,
        transparent 0%,
        rgba(245,245,240,0.12) 15%,
        rgba(245,245,240,0.12) 85%,
        transparent 100%
    );
    padding: 0 var(--sp-8);
}
.footer-divider-line {
    height: 1px;
    background-color: rgba(245,245,240,0.10);
}

/* Lower / policy row */
.footer-lower {
    max-width: 1280px;
    margin-inline: auto;
    padding: var(--sp-7) var(--sp-8);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--sp-6);
    flex-wrap: wrap;
}
@media (max-width: 600px) {
    .footer-lower {
        flex-direction: column;
        align-items: flex-start;
        padding: var(--sp-6) var(--sp-5);
        gap: var(--sp-4);
    }
}

.footer-copy {
    font-size: var(--fs-xs);
    color: rgba(245,245,240,0.35);
    letter-spacing: var(--ls-wide);
}

.footer-policy-links {
    display: flex;
    gap: var(--sp-6);
    flex-wrap: wrap;
}
.footer-policy-links a {
    font-size: var(--fs-xs);
    letter-spacing: var(--ls-wider);
    text-transform: uppercase;
    color: rgba(245,245,240,0.35);
    text-decoration: none;
    transition: color var(--duration-fast) var(--ease-out);
}
.footer-policy-links a:hover { color: rgba(245,245,240,0.75); }

/* "Made in BD" micro-credit */
.footer-credit {
    font-size: var(--fs-xs);
    color: rgba(245,245,240,0.25);
    letter-spacing: var(--ls-wide);
    display: flex;
    align-items: center;
    gap: 5px;
}
.footer-credit span { color: #C08030; } /* taupe accent for the heart */

/* Toast container (shared across all public pages) */
#toast-container {
    position: fixed;
    bottom: var(--sp-6);
    right: var(--sp-6);
    z-index: 9999;
    display: flex;
    flex-direction: column;
    gap: var(--sp-3);
    pointer-events: none;
}
</style>

<footer class="site-footer" aria-label="Site footer">

    <!-- ── Upper: Brand + Nav columns ───────────────────────────────────────── -->
    <div class="footer-upper">

        <!-- Column 1: Brand -->
        <div class="footer-brand-col">
            <a href="<?= BASE_URL ?>/index.php" class="footer-wordmark" aria-label="Venduxe — homepage">VENDUXE</a>
            <p class="footer-tagline">
                Luxury minimalist clothing for those who find beauty in restraint. Crafted for the considered wardrobe.
            </p>
            <div class="footer-delivery-note" aria-label="Delivery region">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                    <circle cx="12" cy="10" r="3"/>
                </svg>
                🇧🇩 &nbsp;Delivering across Bangladesh
            </div>
        </div>

        <!-- Column 2: Shop -->
        <nav class="footer-nav-col" aria-label="Shop navigation">
            <p class="footer-nav-heading">Shop</p>
            <ul class="footer-nav-list" role="list">
                <li><a href="<?= BASE_URL ?>/index.php">All Pieces</a></li>
                <li><a href="<?= BASE_URL ?>/index.php?gender=mens">Men</a></li>
                <li><a href="<?= BASE_URL ?>/index.php?gender=womens">Women</a></li>
                <li><a href="<?= BASE_URL ?>/index.php?gender=unisex">Unisex</a></li>
                <li><a href="<?= BASE_URL ?>/index.php?filter=new">New Arrivals</a></li>
            </ul>
        </nav>

        <!-- Column 3: Account -->
        <nav class="footer-nav-col" aria-label="Account navigation">
            <p class="footer-nav-heading">Account</p>
            <ul class="footer-nav-list" role="list">
                <?php if (function_exists('is_logged_in') && is_logged_in()): ?>
                    <?php $__role = $_SESSION['role'] ?? 'customer'; ?>
                    <li><a href="<?= BASE_URL ?>/<?= $__role === 'customer' ? 'customer' : $__role ?>/dashboard.php">
                        <?= $__role === 'customer' ? 'My Dashboard' : 'Dashboard' ?>
                    </a></li>
                    <?php if ($__role === 'customer'): ?>
                    <li><a href="<?= BASE_URL ?>/customer/orders.php">My Orders</a></li>
                    <li><a href="<?= BASE_URL ?>/customer/wishlist.php">Wishlist</a></li>
                    <li><a href="<?= BASE_URL ?>/customer/cart.php">Cart</a></li>
                    <li><a href="<?= BASE_URL ?>/customer/profile.php">Account Settings</a></li>
                    <?php endif; ?>
                    <li><a href="<?= BASE_URL ?>/logout.php">Sign Out</a></li>
                <?php else: ?>
                    <li><a href="<?= BASE_URL ?>/login.php">Sign In</a></li>
                    <li><a href="<?= BASE_URL ?>/register.php">Create Account</a></li>
                <?php endif; ?>
            </ul>
        </nav>

        <!-- Column 4: Info -->
        <nav class="footer-nav-col" aria-label="Company information">
            <p class="footer-nav-heading">Info</p>
            <ul class="footer-nav-list" role="list">
                <li><a href="#">About Venduxe</a></li>
                <li><a href="#">Sizing Guide</a></li>
                <li><a href="#">Fabric &amp; Care</a></li>
                <li><a href="#">Shipping &amp; Delivery</a></li>
                <li><a href="#">Returns Policy</a></li>
                <li><a href="#">Contact</a></li>
            </ul>
        </nav>

    </div><!-- /.footer-upper -->

    <!-- Divider -->
    <div class="footer-divider" aria-hidden="true">
        <div class="footer-divider-line"></div>
    </div>

    <!-- ── Lower: Copyright + Policy ────────────────────────────────────────── -->
    <div class="footer-lower">

        <p class="footer-copy">
            &copy; <?= date('Y') ?> Venduxe. All rights reserved.
        </p>

        <nav class="footer-policy-links" aria-label="Legal links">
            <a href="#">Privacy Policy</a>
            <a href="#">Terms of Service</a>
            <a href="#">Cookie Policy</a>
        </nav>

        <p class="footer-credit" aria-hidden="true">
            Made with <span aria-hidden="true">♥</span> in Dhaka
        </p>

    </div><!-- /.footer-lower -->

</footer>

<!-- ── Global toast container ──────────────────────────────────────────────── -->
<div id="toast-container" role="status" aria-live="polite" aria-atomic="false"></div>

</body>
</html>
