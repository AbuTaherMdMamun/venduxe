<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db_connect.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/models/CartModel.php';
require_once __DIR__ . '/models/OrderModel.php';
require_once __DIR__ . '/models/UserModel.php';
require_once __DIR__ . '/models/WishlistModel.php';

require_role('customer');

$userId        = (int) $_SESSION['user_id'];
$cartModel     = new CartModel($conn);
$orderModel    = new OrderModel($conn);
$userModel     = new UserModel($conn);
$wishlistModel = new WishlistModel($conn);

// ── Address decode helper (mirrors profile.php) ───────────────────────────────
function decodeAddr(?string $raw): array
{
    $defaults = [
        'house' => '', 'road' => '', 'area' => '',
        'district' => 'Dhaka', 'division' => 'Dhaka',
        'postal' => '', 'phone' => '',
    ];
    if (empty($raw)) return $defaults;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? array_merge($defaults, $decoded) : array_merge($defaults, ['house' => $raw]);
}

// Format a human-readable address block for order storage
function formatAddressBlock(array $fields, string $name): string
{
    $lines = [];
    $lines[] = trim($name);
    if ($fields['house']) $lines[] = trim($fields['house']);
    if ($fields['road'])  $lines[] = trim($fields['road']);

    $localLine = array_filter([trim($fields['area']), trim($fields['district'])]);
    if ($localLine) $lines[] = implode(', ', $localLine);

    $divLine = array_filter([trim($fields['division']), trim($fields['postal'])]);
    if ($divLine) $lines[] = implode(' — ', $divLine);

    if ($fields['phone']) $lines[] = 'Mobile: ' . trim($fields['phone']);
    $lines[] = '';
    $lines[] = 'Payment: Cash on Delivery (COD)';
    return implode("\n", array_filter($lines, fn($l) => $l !== '' || end($lines) === $l));
}

// ── Redirect if cart is empty and not on success page ────────────────────────
$isSuccess = isset($_GET['success']) && isset($_GET['order_id']);
if (!$isSuccess) {
    $cartItems = $cartModel->getCartByUserId($userId);
    if (empty($cartItems)) {
        AuthController::setFlash('info', 'Your cart is empty. Add some pieces before checking out.');
        header('Location: ' . BASE_URL . '/customer/cart.php');
        exit;
    }
}

// ── POST: Place Order ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'place_order') {

    // Collect & sanitise address fields from the form
    $recipientName = trim((string) filter_input(INPUT_POST, 'recipient_name', FILTER_DEFAULT));
    $addrFields = [
        'house'    => trim((string) filter_input(INPUT_POST, 'house',    FILTER_DEFAULT)),
        'road'     => trim((string) filter_input(INPUT_POST, 'road',     FILTER_DEFAULT)),
        'area'     => trim((string) filter_input(INPUT_POST, 'area',     FILTER_DEFAULT)),
        'district' => trim((string) filter_input(INPUT_POST, 'district', FILTER_DEFAULT)),
        'division' => trim((string) filter_input(INPUT_POST, 'division', FILTER_DEFAULT)),
        'postal'   => trim((string) filter_input(INPUT_POST, 'postal',   FILTER_DEFAULT)),
        'phone'    => trim((string) filter_input(INPUT_POST, 'phone',    FILTER_DEFAULT)),
    ];
    $specialNotes = trim((string) filter_input(INPUT_POST, 'special_notes', FILTER_DEFAULT));

    // Validation
    $errors = [];
    if (mb_strlen($recipientName) < 2) $errors[] = 'Recipient name is required.';
    if ($addrFields['house'] === '')   $errors[] = 'House / apartment number is required.';
    if ($addrFields['area']  === '')   $errors[] = 'Area / Thana is required.';
    if ($addrFields['phone'] === '')   $errors[] = 'Delivery mobile number is required.';
    if (!preg_match('/^01[3-9]\d{8}$/', preg_replace('/[\s\-]/', '', $addrFields['phone'])))
        $errors[] = 'Please enter a valid Bangladeshi mobile number (e.g. 01712345678).';

    if (!empty($errors)) {
        AuthController::setFlash('error', implode(' ', $errors));
        header('Location: ' . BASE_URL . '/customer/checkout.php');
        exit;
    }

    // Compose human-readable shipping address string
    $shippingBlock = formatAddressBlock($addrFields, $recipientName);
    if ($specialNotes !== '') {
        $shippingBlock .= "\n\nDelivery Note: " . $specialNotes;
    }

    // Place the order (transaction: insert order + items, deduct stock, clear cart)
    $newOrderId = $orderModel->createOrderFromCart($userId, $shippingBlock);

    if ($newOrderId !== false && $newOrderId > 0) {
        // Also persist address back to user profile for next time
        $userModel->updateProfile($userId, $_SESSION['user_name'], json_encode($addrFields, JSON_UNESCAPED_UNICODE));

        header('Location: ' . BASE_URL . '/customer/checkout.php?success=1&order_id=' . $newOrderId);
        exit;
    } else {
        AuthController::setFlash('error', 'We could not place your order. A stock issue may have occurred. Please review your cart and try again.');
        header('Location: ' . BASE_URL . '/customer/checkout.php');
        exit;
    }
}

// ── Load page data ────────────────────────────────────────────────────────────
$flash      = AuthController::getFlash();
$user       = $userModel->findById($userId);
$savedAddr  = decodeAddr($user['shipping_address'] ?? null);
$cartCount  = $cartModel->countItems($userId);
$wishCount  = $wishlistModel->countItems($userId);

// ── Success state data ────────────────────────────────────────────────────────
$confirmedOrder = null;
$confirmedItems = [];
if ($isSuccess) {
    $orderId = (int) $_GET['order_id'];
    $confirmedOrder = $orderModel->getOrderByIdForUser($orderId, $userId);
    if ($confirmedOrder) {
        $confirmedItems = $orderModel->getOrderItems($orderId);
    }
}

// ── Cart data (checkout form) ────────────────────────────────────────────────
if (!$isSuccess) {
    $cartTotal = $cartModel->getCartTotal($userId);
}

// Bangladesh data
$districts = [
    'Bagerhat','Bandarban','Barguna','Barishal','Bhola','Bogura',
    'Brahmanbaria','Chandpur','Chapai Nawabganj','Chattogram (Chittagong)',
    'Chuadanga',"Cox's Bazar",'Cumilla','Dhaka','Dinajpur','Faridpur',
    'Feni','Gaibandha','Gazipur','Gopalganj','Habiganj','Jamalpur',
    'Jashore (Jessore)','Jhalokathi','Jhenaidah','Joypurhat','Khagrachhari',
    'Khulna','Kishoreganj','Kurigram','Kushtia','Lakshmipur','Lalmonirhat',
    'Madaripur','Magura','Manikganj','Meherpur','Moulvibazar','Munshiganj',
    'Mymensingh','Naogaon','Narail','Narayanganj','Narsingdi','Natore',
    'Netrokona','Nilphamari','Noakhali','Pabna','Panchagarh','Patuakhali',
    'Pirojpur','Rajbari','Rajshahi','Rangamati','Rangpur','Satkhira',
    'Shariatpur','Sherpur','Sirajganj','Sunamganj','Sylhet','Tangail','Thakurgaon',
];
$divisions = [
    'Barishal','Chattogram (Chittagong)','Dhaka','Khulna',
    'Mymensingh','Rajshahi','Rangpur','Sylhet',
];

$pageTitle       = $isSuccess ? 'Order Confirmed — Venduxe' : 'Checkout — Venduxe';
$metaDescription = $isSuccess ? 'Your Venduxe order has been placed.' : 'Complete your Venduxe order.';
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
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;1,300&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <style>
        /* ── Checkout layout ─────────────────────────────────────────────── */
        .checkout-grid {
            display: grid;
            grid-template-columns: 1fr 420px;
            gap: var(--sp-10);
            align-items: start;
            max-width: 1100px;
            margin-inline: auto;
            padding: var(--sp-10) var(--sp-6);
        }
        @media (max-width: 960px) {
            .checkout-grid {
                grid-template-columns: 1fr;
                gap: var(--sp-8);
                padding: var(--sp-6) var(--sp-4);
            }
            /* On mobile: order summary stacks first */
            .checkout-order-col { order: -1; }
        }

        /* ── Section heading strip ───────────────────────────────────────── */
        .checkout-section {
            background-color: var(--clr-surface);
            border: var(--border-thin);
            padding: var(--sp-7) var(--sp-8);
            margin-bottom: var(--sp-5);
        }
        .checkout-section:last-child { margin-bottom: 0; }
        .checkout-section__title {
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text);
            margin-bottom: var(--sp-6);
            padding-bottom: var(--sp-4);
            border-bottom: var(--border-thin);
            display: flex;
            align-items: center;
            gap: var(--sp-3);
        }
        .checkout-section__title svg { color: var(--clr-accent); flex-shrink: 0; }

        /* ── Order summary items ─────────────────────────────────────────── */
        .order-item-row {
            display: flex;
            align-items: center;
            gap: var(--sp-4);
            padding: var(--sp-4) 0;
            border-bottom: var(--border-thin);
        }
        .order-item-row:last-of-type { border-bottom: none; }
        .order-item-thumb {
            width: 56px;
            height: 72px;
            object-fit: cover;
            background-color: var(--clr-bg-alt);
            flex-shrink: 0;
        }
        .order-item-placeholder {
            width: 56px;
            height: 72px;
            background-color: var(--clr-bg-alt);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            color: var(--clr-accent-pale);
        }
        .order-item-details { flex: 1; min-width: 0; }
        .order-item-name {
            font-size: var(--fs-sm);
            font-weight: var(--fw-medium);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .order-item-meta {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            margin-top: 2px;
        }
        .order-item-price {
            font-size: var(--fs-sm);
            font-weight: var(--fw-medium);
            text-align: right;
            white-space: nowrap;
            flex-shrink: 0;
        }

        /* ── Totals block ────────────────────────────────────────────────── */
        .checkout-totals { margin-top: var(--sp-5); }
        .totals-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: var(--sp-2) 0;
            font-size: var(--fs-sm);
        }
        .totals-row.total { margin-top: var(--sp-3); padding-top: var(--sp-3); border-top: var(--border-thin); font-weight: var(--fw-medium); font-size: var(--fs-md); }
        .totals-label { color: var(--clr-text-muted); }
        .cod-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--sp-2);
            padding: var(--sp-2) var(--sp-3);
            background-color: rgba(90,140,80,0.1);
            color: #4A7A3A;
            border-radius: var(--radius-pill);
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
        }

        /* ── Place Order button ──────────────────────────────────────────── */
        .btn-place-order {
            width: 100%;
            padding: var(--sp-5) var(--sp-6);
            background-color: var(--clr-text);
            color: var(--clr-bg);
            border: none;
            cursor: pointer;
            font-size: var(--fs-sm);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            transition: background-color var(--duration-fast) var(--ease-out),
                        opacity var(--duration-fast) var(--ease-out);
            margin-top: var(--sp-6);
        }
        .btn-place-order:hover:not(:disabled) { background-color: var(--clr-accent); }
        .btn-place-order:disabled { opacity: 0.5; cursor: not-allowed; }

        /* ── Mobile phone hint ───────────────────────────────────────────── */
        .phone-prefix {
            display: flex;
            align-items: center;
        }
        .phone-prefix__flag {
            display: flex;
            align-items: center;
            gap: var(--sp-2);
            padding: 0 var(--sp-3);
            border: 1px solid var(--clr-border);
            border-right: none;
            height: 48px;
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            white-space: nowrap;
            background-color: var(--clr-bg-alt);
            flex-shrink: 0;
        }
        .phone-prefix .form-control { border-radius: 0; }

        /* ── SUCCESS PAGE ────────────────────────────────────────────────── */
        .success-page {
            max-width: 680px;
            margin: 0 auto;
            padding: var(--sp-16) var(--sp-6);
        }
        .success-icon-wrap {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            background-color: rgba(90,140,80,0.12);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--sp-6);
            color: #4A7A3A;
        }
        .success-order-id {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-accent);
            margin-bottom: var(--sp-2);
            text-align: center;
        }
        .success-heading {
            font-family: var(--ff-display);
            font-size: clamp(2rem, 5vw, 3rem);
            font-weight: var(--fw-light);
            line-height: 1.1;
            text-align: center;
            margin-bottom: var(--sp-3);
        }
        .success-sub {
            font-size: var(--fs-sm);
            color: var(--clr-text-muted);
            text-align: center;
            line-height: var(--lh-loose);
            margin-bottom: var(--sp-10);
        }
        .success-card {
            background-color: var(--clr-surface);
            border: var(--border-thin);
            padding: var(--sp-7) var(--sp-8);
            margin-bottom: var(--sp-5);
        }
        .success-card__title {
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            margin-bottom: var(--sp-4);
        }
        .cod-instruction {
            background-color: rgba(90,140,80,0.07);
            border: 1px solid rgba(90,140,80,0.25);
            padding: var(--sp-5) var(--sp-6);
            display: flex;
            gap: var(--sp-4);
            align-items: flex-start;
            margin-bottom: var(--sp-5);
        }
        .cod-instruction__icon { color: #4A7A3A; flex-shrink: 0; margin-top: 2px; }
        .cod-instruction__text { font-size: var(--fs-sm); line-height: var(--lh-loose); }
        .cod-instruction__text strong { color: var(--clr-text); }

        /* Address display in success */
        .addr-display {
            font-size: var(--fs-sm);
            line-height: var(--lh-loose);
            white-space: pre-line;
            color: var(--clr-text);
        }

        /* Page breadcrumb */
        .checkout-breadcrumb {
            background-color: var(--clr-surface);
            border-bottom: var(--border-thin);
        }
        .checkout-breadcrumb__inner {
            max-width: 1100px;
            margin-inline: auto;
            padding: var(--sp-3) var(--sp-6);
            display: flex;
            align-items: center;
            gap: var(--sp-3);
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            color: var(--clr-text-muted);
        }
        .checkout-breadcrumb a { color: inherit; text-decoration: none; }
        .checkout-breadcrumb a:hover { color: var(--clr-text); }
        .checkout-step {
            display: flex;
            align-items: center;
            gap: var(--sp-2);
        }
        .checkout-step.is-active { color: var(--clr-text); }
        .checkout-step__num {
            width: 20px; height: 20px;
            border-radius: 50%;
            border: 1px solid currentColor;
            display: flex; align-items: center; justify-content: center;
            font-size: 10px;
        }
        .checkout-step.is-done .checkout-step__num {
            background-color: var(--clr-accent);
            border-color: var(--clr-accent);
            color: var(--clr-bg);
        }
    </style>
</head>
<body>

<!-- ── Site Header ───────────────────────────────────────────────────────────── -->
<header class="site-header">
    <nav class="nav-container">
        <a href="<?= BASE_URL ?>/index.php" style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);font-weight:var(--fw-regular);">VENDUXE</a>
        <ul class="nav-links">
            <li><a href="<?= BASE_URL ?>/index.php">Shop</a></li>
            <li>
                <a href="<?= BASE_URL ?>/customer/cart.php">Cart
                    <?php if ($cartCount > 0 && !$isSuccess): ?>
                        <span style="font-size:10px;background:var(--clr-accent);color:#fff;border-radius:99px;padding:1px 6px;margin-left:2px;"><?= $cartCount ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li><a href="<?= BASE_URL ?>/logout.php">Sign Out</a></li>
        </ul>
    </nav>
</header>

<!-- ── Checkout breadcrumb ───────────────────────────────────────────────────── -->
<div class="checkout-breadcrumb">
    <div class="checkout-breadcrumb__inner">
        <a href="<?= BASE_URL ?>/customer/cart.php">Cart</a>
        <span aria-hidden="true">›</span>
        <div class="checkout-step <?= !$isSuccess ? 'is-active' : 'is-done' ?>">
            <span class="checkout-step__num"><?= $isSuccess ? '✓' : '2' ?></span>
            <span>Checkout</span>
        </div>
        <span aria-hidden="true">›</span>
        <div class="checkout-step <?= $isSuccess ? 'is-active' : '' ?>">
            <span class="checkout-step__num">3</span>
            <span>Confirmation</span>
        </div>
    </div>
</div>

<main>

<?php if ($isSuccess && $confirmedOrder): ?>
<!-- ══════════════════════════════════════ SUCCESS PAGE ══════════════════════ -->
<div class="success-page">

    <!-- Icon -->
    <div class="success-icon-wrap" aria-hidden="true">
        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="20 6 9 17 4 12"/>
        </svg>
    </div>

    <!-- Heading -->
    <p class="success-order-id">Order #<?= (int)$confirmedOrder['id'] ?></p>
    <h1 class="success-heading">Thank you, <?= htmlspecialchars(explode(' ', $_SESSION['user_name'])[0], ENT_QUOTES, 'UTF-8') ?>.</h1>
    <p class="success-sub">
        Your order has been placed and is now <strong>pending confirmation</strong>.<br>
        Our team will process it shortly. You can track progress in your order history.
    </p>

    <!-- COD instruction -->
    <div class="cod-instruction" role="note" aria-label="Payment instruction">
        <div class="cod-instruction__icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="1" y="4" width="22" height="16" rx="2" ry="2"/>
                <line x1="1" y1="10" x2="23" y2="10"/>
            </svg>
        </div>
        <div class="cod-instruction__text">
            <strong>Cash on Delivery</strong> — Please have <strong>$<?= number_format((float)$confirmedOrder['total_amount'], 2) ?> USD</strong> ready to hand to our courier upon delivery. No payment is required right now.
        </div>
    </div>

    <!-- Order items -->
    <div class="success-card">
        <p class="success-card__title">Items Ordered</p>
        <?php foreach ($confirmedItems as $item):
            $hasImage = !empty($item['featured_image_path'])
                        && file_exists(__DIR__ . '/' . ltrim($item['featured_image_path'] ?? '', '/'));
        ?>
        <div class="order-item-row">
            <?php if ($hasImage): ?>
                <img class="order-item-thumb" src="<?= htmlspecialchars($item['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
            <?php else: ?>
                <div class="order-item-placeholder" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                </div>
            <?php endif; ?>
            <div class="order-item-details">
                <p class="order-item-name"><?= htmlspecialchars($item['product_title'] ?? 'Product', ENT_QUOTES, 'UTF-8') ?></p>
                <p class="order-item-meta">
                    <?= htmlspecialchars($item['color'] ?? '', ENT_QUOTES, 'UTF-8') ?> / <?= htmlspecialchars($item['size'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                    &nbsp;&middot;&nbsp; Qty <?= (int)$item['quantity'] ?>
                </p>
            </div>
            <div class="order-item-price">
                $<?= number_format((float)$item['unit_price'] * (int)$item['quantity'], 2) ?>
            </div>
        </div>
        <?php endforeach; ?>
        <div class="checkout-totals">
            <div class="totals-row total">
                <span>Total Paid on Delivery</span>
                <span>$<?= number_format((float)$confirmedOrder['total_amount'], 2) ?> USD</span>
            </div>
        </div>
    </div>

    <!-- Shipping address -->
    <div class="success-card">
        <p class="success-card__title">Delivering To</p>
        <p class="addr-display"><?= htmlspecialchars($confirmedOrder['shipping_address'] ?? '—', ENT_QUOTES, 'UTF-8') ?></p>
    </div>

    <!-- CTAs -->
    <div style="display:flex;gap:var(--sp-4);justify-content:center;margin-top:var(--sp-8);flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/customer/orders.php" class="btn-primary btn--lg">View Order History</a>
        <a href="<?= BASE_URL ?>/index.php" class="btn-ghost btn--lg">Continue Shopping</a>
    </div>

</div>

<?php elseif (!$isSuccess): ?>
<!-- ══════════════════════════════════════ CHECKOUT FORM ═════════════════════ -->
<div class="checkout-grid">

    <!-- ── LEFT: Shipping & Payment Form ──────────────────────────────────── -->
    <div class="checkout-form-col">

        <?php if ($flash): ?>
        <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert" style="margin-bottom:var(--sp-5);">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <form method="POST" id="checkout-form" novalidate>
            <input type="hidden" name="_action" value="place_order">

            <!-- ── Recipient ─────────────────────────────────────────────── -->
            <div class="checkout-section">
                <p class="checkout-section__title">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Recipient
                </p>
                <div class="form-group">
                    <label class="form-label" for="chk-name">Full Name *</label>
                    <input id="chk-name" name="recipient_name" type="text" class="form-control"
                           value="<?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           autocomplete="name" required maxlength="100">
                </div>
            </div>

            <!-- ── Delivery Address ──────────────────────────────────────── -->
            <div class="checkout-section">
                <p class="checkout-section__title">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    Delivery Address
                    <span style="font-weight:var(--fw-light);text-transform:none;letter-spacing:0;font-size:var(--fs-xs);color:var(--clr-text-muted);">&nbsp;Bangladesh</span>
                </p>

                <div class="form" style="gap:var(--sp-5);">
                    <div class="form-group">
                        <label class="form-label" for="chk-house">House / Apartment &amp; Building *</label>
                        <input id="chk-house" name="house" type="text" class="form-control"
                               value="<?= htmlspecialchars($savedAddr['house'], ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="e.g. House 12, Apt 5A — Mawna Tower"
                               autocomplete="address-line1" required maxlength="200">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="chk-road">Road / Street</label>
                        <input id="chk-road" name="road" type="text" class="form-control"
                               value="<?= htmlspecialchars($savedAddr['road'], ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="e.g. Road 7, Block C, Section 9"
                               autocomplete="address-line2" maxlength="200">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="chk-area">Area / Thana *</label>
                            <input id="chk-area" name="area" type="text" class="form-control"
                                   value="<?= htmlspecialchars($savedAddr['area'], ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="e.g. Bashundhara R/A, Gulshan-1"
                                   list="chk-thana-list" required maxlength="150">
                            <datalist id="chk-thana-list">
                                <?php foreach ([
                                    'Bashundhara Residential Area (R/A)',
                                    'Gulshan-1','Gulshan-2','Banani','Dhanmondi',
                                    'Mohammadpur','Mirpur-1','Mirpur-10','Mirpur-12',
                                    'Uttara (Sector 1)','Uttara (Sector 6)','Uttara (Sector 14)',
                                    'Khilkhet','Badda','Rampura','Hatirpool',
                                    'Motijheel','Paltan','Puran Dhaka','Lalbagh',
                                    'Wari','Jatrabari','Khilgaon','Adabor','Turag',
                                ] as $thana): ?>
                                <option value="<?= htmlspecialchars($thana, ENT_QUOTES, 'UTF-8') ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="chk-district">District</label>
                            <select id="chk-district" name="district" class="form-control" autocomplete="address-level2">
                                <?php foreach ($districts as $d): ?>
                                <option value="<?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>"
                                    <?= ($savedAddr['district'] === $d || (!$savedAddr['district'] && $d === 'Dhaka')) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="chk-division">Division</label>
                            <select id="chk-division" name="division" class="form-control" autocomplete="address-level1">
                                <?php foreach ($divisions as $div): ?>
                                <option value="<?= htmlspecialchars($div, ENT_QUOTES, 'UTF-8') ?>"
                                    <?= ($savedAddr['division'] === $div || (!$savedAddr['division'] && $div === 'Dhaka')) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($div, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="chk-postal">Postal Code</label>
                            <input id="chk-postal" name="postal" type="text" inputmode="numeric" class="form-control"
                                   value="<?= htmlspecialchars($savedAddr['postal'], ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="e.g. 1229" maxlength="10" autocomplete="postal-code">
                        </div>
                    </div>

                    <!-- Mobile number with BD prefix -->
                    <div class="form-group">
                        <label class="form-label" for="chk-phone">Mobile Number for Delivery *</label>
                        <div class="phone-prefix">
                            <div class="phone-prefix__flag" aria-hidden="true">
                                🇧🇩 +880
                            </div>
                            <input id="chk-phone" name="phone" type="tel" inputmode="tel" class="form-control"
                                   value="<?= htmlspecialchars($savedAddr['phone'], ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="01712 345 678" required maxlength="20" autocomplete="tel">
                        </div>
                        <p class="form-hint">Must be a valid Bangladeshi number (e.g. 01712345678). Our courier will call before delivery.</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="chk-notes">Delivery Instructions <span style="font-weight:var(--fw-light);text-transform:none;letter-spacing:0;">(optional)</span></label>
                        <textarea id="chk-notes" name="special_notes" class="form-control" rows="3"
                                  placeholder="e.g. Call before arriving. Gate code: 1234. Leave with security guard if absent."></textarea>
                    </div>
                </div>
            </div>

            <!-- ── Payment method (static COD) ───────────────────────────── -->
            <div class="checkout-section">
                <p class="checkout-section__title">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                    Payment Method
                </p>
                <div style="display:flex;align-items:center;gap:var(--sp-4);">
                    <div style="width:20px;height:20px;border-radius:50%;border:1px solid var(--clr-text);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <div style="width:10px;height:10px;border-radius:50%;background-color:var(--clr-text);"></div>
                    </div>
                    <div>
                        <p style="font-weight:var(--fw-medium);font-size:var(--fs-sm);">Cash on Delivery (COD)</p>
                        <p style="font-size:var(--fs-xs);color:var(--clr-text-muted);margin-top:2px;">Pay the courier upon receiving your order. No online payment needed.</p>
                    </div>
                    <span class="cod-badge" style="margin-left:auto;">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                        Active
                    </span>
                </div>
            </div>

        </form>
    </div>

    <!-- ── RIGHT: Order Summary & Place Order ─────────────────────────────── -->
    <aside class="checkout-order-col">
        <div class="checkout-section" style="position:sticky;top:calc(68px + var(--sp-5));">
            <p class="checkout-section__title">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
                Order Summary
            </p>

            <!-- Items -->
            <?php foreach ($cartItems as $item):
                $unitPrice = (float) $item['unit_price'];
                $qty       = (int)   $item['quantity'];
                $hasImage  = !empty($item['featured_image_path'])
                             && file_exists(__DIR__ . '/' . ltrim($item['featured_image_path'], '/'));
            ?>
            <div class="order-item-row">
                <?php if ($hasImage): ?>
                    <img class="order-item-thumb"
                         src="<?= htmlspecialchars($item['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>"
                         alt="<?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
                         loading="lazy">
                <?php else: ?>
                    <div class="order-item-placeholder" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    </div>
                <?php endif; ?>
                <div class="order-item-details">
                    <p class="order-item-name"><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="order-item-meta">
                        <?= htmlspecialchars($item['color'], ENT_QUOTES, 'UTF-8') ?> / <?= htmlspecialchars($item['size'], ENT_QUOTES, 'UTF-8') ?>
                        &nbsp;&middot;&nbsp; Qty <?= $qty ?>
                    </p>
                </div>
                <div class="order-item-price">
                    $<?= number_format($unitPrice * $qty, 2) ?>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Totals -->
            <div class="checkout-totals">
                <div class="totals-row">
                    <span class="totals-label">Subtotal</span>
                    <span>$<?= number_format($cartTotal, 2) ?></span>
                </div>
                <div class="totals-row">
                    <span class="totals-label">Shipping</span>
                    <span style="font-size:var(--fs-xs);letter-spacing:var(--ls-wider);text-transform:uppercase;color:var(--clr-text-muted);">At delivery</span>
                </div>
                <div class="totals-row">
                    <span class="totals-label">Payment</span>
                    <span class="cod-badge">COD</span>
                </div>
                <div class="totals-row total">
                    <span>Total</span>
                    <span>$<?= number_format($cartTotal, 2) ?> <span style="font-size:var(--fs-xs);font-weight:var(--fw-light);color:var(--clr-text-muted);">USD</span></span>
                </div>
            </div>

            <button type="submit" form="checkout-form" class="btn-place-order" id="btn-place-order">
                Place Order — $<?= number_format($cartTotal, 2) ?>
            </button>

            <p style="font-size:var(--fs-xs);color:var(--clr-text-muted);text-align:center;margin-top:var(--sp-4);line-height:var(--lh-loose);">
                By placing your order you agree to Venduxe's terms of service. Payment collected on delivery only.
            </p>
        </div>
    </aside>

</div>

<?php else: ?>
<!-- Success page but order not found / unauthorised -->
<div style="max-width:640px;margin:var(--sp-20) auto;text-align:center;padding:0 var(--sp-6);">
    <p class="muted label-caps" style="margin-bottom:var(--sp-4);">Order not found</p>
    <h1 style="font-family:var(--ff-display);font-weight:var(--fw-light);font-size:2rem;margin-bottom:var(--sp-6);">We couldn't load your order.</h1>
    <div style="display:flex;gap:var(--sp-4);justify-content:center;">
        <a href="<?= BASE_URL ?>/customer/orders.php" class="btn-primary">Order History</a>
        <a href="<?= BASE_URL ?>/index.php" class="btn-ghost">Shop</a>
    </div>
</div>
<?php endif; ?>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script>
/* ── Prevent double-submit ───────────────────────────────────────────────────── */
document.getElementById('checkout-form')?.addEventListener('submit', function () {
    const btn = document.getElementById('btn-place-order');
    if (btn) {
        btn.disabled    = true;
        btn.textContent = 'Placing Order…';
    }
});
</script>

</body>
</html>
