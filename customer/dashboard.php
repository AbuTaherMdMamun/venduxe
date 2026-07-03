<?php
// ─── Session & Auth ──────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';

require_role('customer');

// ─── Models ──────────────────────────────────────────────────────────────────
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../models/WishlistModel.php';
require_once __DIR__ . '/../models/OrderModel.php';

// ─── Data ────────────────────────────────────────────────────────────────────
$userId = (int) $_SESSION['user_id'];

$wishlistModel = new WishlistModel($conn);
$wishCount     = $wishlistModel->countItems($userId);
$wishItems     = $wishlistModel->getWishlistByUserId($userId);   // first 4 used below

$cartModel  = new CartModel($conn);
$cartCount  = $cartModel->countItems($userId);

$orderModel  = new OrderModel($conn);
$myOrders    = $orderModel->getOrdersByUserId($userId);
$orderCount  = count($myOrders);

// ─── Flash ───────────────────────────────────────────────────────────────────
$flash = AuthController::getFlash();

// ─── Meta ────────────────────────────────────────────────────────────────────
$pageTitle = 'My Account — Venduxe';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>

  <!-- Google Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">

  <!-- Main Stylesheet -->
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
</head>
<body>

<!-- ─── Sticky Header ───────────────────────────────────────────────────────── -->
<header class="site-header">
  <nav class="nav-container">
    <a href="<?= BASE_URL ?>/index.php" class="nav-brand">
      <span style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);">VENDUXE</span>
    </a>
    <ul class="nav-links">
      <li><a href="<?= BASE_URL ?>/index.php">Shop</a></li>
      <li><a href="<?= BASE_URL ?>/customer/wishlist.php">Wishlist</a></li>
      <li><a href="<?= BASE_URL ?>/customer/cart.php">Cart</a></li>
      <li><a href="<?= BASE_URL ?>/logout.php">Sign Out</a></li>
    </ul>
  </nav>
</header>

<!-- ─── Page Body ───────────────────────────────────────────────────────────── -->
<main class="site-main">
  <div class="dashboard-layout">

    <!-- ── Sidebar ─────────────────────────────────────────────────────────── -->
    <aside class="dashboard-sidebar">
      <p class="sidebar-heading">My Account</p>

      <nav class="sidebar-nav">
        <a href="<?= BASE_URL ?>/customer/dashboard.php" class="is-active">Dashboard</a>
        <a href="<?= BASE_URL ?>/customer/wishlist.php">Wishlist (<?= (int) $wishCount ?>)</a>
        <a href="<?= BASE_URL ?>/customer/cart.php">Cart (<?= (int) $cartCount ?>)</a>
        <a href="<?= BASE_URL ?>/customer/orders.php">My Orders</a>
        <a href="<?= BASE_URL ?>/customer/profile.php">Account Settings</a>
      </nav>

      <div class="sidebar-user">
        <p class="sidebar-user__name"><?= htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8') ?></p>
        <p class="sidebar-user__role">Customer</p>
      </div>
    </aside>

    <!-- ── Dashboard Main ──────────────────────────────────────────────────── -->
    <main class="dashboard-main">

      <!-- Flash message -->
      <?php if ($flash): ?>
        <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>">
          <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <!-- Header row -->
      <div class="dashboard-header">
        <div>
          <h1 class="dashboard-title">Welcome back, <?= htmlspecialchars(explode(' ', $_SESSION['user_name'])[0], ENT_QUOTES, 'UTF-8') ?>.</h1>
          <p class="muted body-sm" style="margin-top:var(--sp-2);">Here's a summary of your Venduxe account.</p>
        </div>
        <a href="<?= BASE_URL ?>/index.php" class="btn-primary btn--sm">Shop Now</a>
      </div>

      <!-- ── Stat cards ─────────────────────────────────────────────────────── -->
      <div class="stat-grid">

        <div class="stat-card">
          <p class="stat-card__label">Wishlist</p>
          <p class="stat-card__value"><?= (int) $wishCount ?></p>
          <p class="stat-card__delta">
            <a href="<?= BASE_URL ?>/customer/wishlist.php" class="btn-ghost">View wishlist</a>
          </p>
        </div>

        <div class="stat-card">
          <p class="stat-card__label">Cart Items</p>
          <p class="stat-card__value"><?= (int) $cartCount ?></p>
          <p class="stat-card__delta">
            <a href="<?= BASE_URL ?>/customer/cart.php" class="btn-ghost">View cart</a>
          </p>
        </div>

        <div class="stat-card">
          <p class="stat-card__label">Orders Placed</p>
          <p class="stat-card__value"><?= (int) $orderCount ?></p>
          <p class="stat-card__delta">
            <a href="<?= BASE_URL ?>/customer/orders.php" class="btn-ghost">View orders</a>
          </p>
        </div>

      </div>

      <!-- ── Wishlist preview (first 4 items) ──────────────────────────────── -->
      <?php if (!empty($wishItems)): ?>
        <div style="margin-top:var(--sp-10);">

          <div class="section-header" style="margin-bottom:var(--sp-6);">
            <h2 class="heading-3">Saved Pieces</h2>
            <a href="<?= BASE_URL ?>/customer/wishlist.php" class="btn-ghost">View All</a>
          </div>

          <div class="product-grid product-grid--4col" style="grid-template-columns:repeat(4,1fr);">
            <?php foreach (array_slice($wishItems, 0, 4) as $item): ?>
              <div class="product-card">

                <div class="product-card__image-wrap">
                  <?php if (!empty($item['featured_image_path']) && file_exists(__DIR__ . '/../' . ltrim($item['featured_image_path'], '/'))): ?>
                    <img
                      src="<?= htmlspecialchars($item['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                      alt="<?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>"
                      loading="lazy">
                  <?php else: ?>
                    <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--clr-bg-alt);color:var(--clr-accent-pale);">
                      <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true">
                        <rect x="3" y="3" width="18" height="18" rx="1"/>
                        <circle cx="8.5" cy="8.5" r="1.5"/>
                        <polyline points="21 15 16 10 5 21"/>
                      </svg>
                    </div>
                  <?php endif; ?>
                </div>

                <div class="product-card__body">
                  <p class="product-card__category">
                    <?= htmlspecialchars($item['category_name'] ?? 'Venduxe', ENT_QUOTES, 'UTF-8') ?>
                  </p>
                  <a href="<?= BASE_URL ?>/product.php?id=<?= (int) $item['product_id'] ?>" class="product-card__title">
                    <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>
                  </a>
                  <p class="product-card__price">$<?= number_format((float) $item['price'], 2) ?> USD</p>
                </div>

              </div>
            <?php endforeach; ?>
          </div>

        </div>
      <?php else: ?>
        <!-- Empty wishlist state -->
        <div class="empty-state" style="padding:var(--sp-16) 0;">
          <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
          </svg>
          <p class="empty-state__title">Your wishlist is empty</p>
          <p class="empty-state__desc">Save pieces you love to your wishlist while you shop.</p>
          <a href="<?= BASE_URL ?>/index.php" class="btn-primary" style="margin-top:var(--sp-4);">Explore the Collection</a>
        </div>
      <?php endif; ?>

      <!-- ── Recent Orders (up to 5) ───────────────────────────────────────── -->
      <?php if (!empty($myOrders)): ?>
        <div style="margin-top:var(--sp-12);">

          <div class="section-header" style="margin-bottom:var(--sp-6);">
            <h2 class="heading-3">Recent Orders</h2>
            <a href="<?= BASE_URL ?>/customer/orders.php" class="btn-ghost">View All</a>
          </div>

          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Order #</th>
                  <th>Date</th>
                  <th>Total</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach (array_slice($myOrders, 0, 5) as $order): ?>
                  <tr>
                    <td>#<?= (int) $order['id'] ?></td>
                    <td class="muted"><?= date('d M Y', strtotime($order['created_at'])) ?></td>
                    <td>$<?= number_format((float) $order['total_amount'], 2) ?></td>
                    <td>
                      <span class="badge badge--<?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= ucfirst(htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8')) ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

        </div>
      <?php endif; ?>

    </main>
    <!-- /.dashboard-main -->

  </div>
  <!-- /.dashboard-layout -->
</main>
<!-- /.site-main -->

</body>
</html>
