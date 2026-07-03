<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../models/WishlistModel.php';
require_once __DIR__ . '/../models/OrderModel.php';

require_role('customer');

$userId        = (int) $_SESSION['user_id'];
$userModel     = new UserModel($conn);
$cartModel     = new CartModel($conn);
$wishlistModel = new WishlistModel($conn);
$orderModel    = new OrderModel($conn);

// ── Address helpers ───────────────────────────────────────────────────────────
// Address is stored in users.shipping_address as a JSON object.
// Falls back gracefully for any pre-existing plain-text addresses.

function encodeAddress(array $fields): string
{
    return json_encode(array_map('trim', $fields), JSON_UNESCAPED_UNICODE);
}

function decodeAddress(?string $raw): array
{
    $defaults = [
        'house'    => '',
        'road'     => '',
        'area'     => '',
        'district' => 'Dhaka',
        'division' => 'Dhaka',
        'postal'   => '',
        'phone'    => '',
    ];

    if (empty($raw)) return $defaults;

    $decoded = json_decode($raw, true);

    if (is_array($decoded)) {
        return array_merge($defaults, $decoded);
    }

    // Legacy plain-text fallback
    $defaults['house'] = $raw;
    return $defaults;
}

// ── POST Handler ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['_action'] ?? ''));

    // ── Update personal info + address ────────────────────────────────────────
    if ($action === 'update_profile') {
        $name = trim((string) filter_input(INPUT_POST, 'name', FILTER_DEFAULT));

        // Compose Bangladesh address from individual fields
        $address = encodeAddress([
            'house'    => filter_input(INPUT_POST, 'house',    FILTER_DEFAULT) ?? '',
            'road'     => filter_input(INPUT_POST, 'road',     FILTER_DEFAULT) ?? '',
            'area'     => filter_input(INPUT_POST, 'area',     FILTER_DEFAULT) ?? '',
            'district' => filter_input(INPUT_POST, 'district', FILTER_DEFAULT) ?? 'Dhaka',
            'division' => filter_input(INPUT_POST, 'division', FILTER_DEFAULT) ?? 'Dhaka',
            'postal'   => filter_input(INPUT_POST, 'postal',   FILTER_DEFAULT) ?? '',
            'phone'    => filter_input(INPUT_POST, 'phone',    FILTER_DEFAULT) ?? '',
        ]);

        if (mb_strlen($name) < 2) {
            AuthController::setFlash('error', 'Name must be at least 2 characters.');
        } else {
            $ok = $userModel->updateProfile($userId, $name, $address);
            if ($ok) {
                $_SESSION['user_name'] = $name; // keep session in sync
                AuthController::setFlash('success', 'Your profile has been updated.');
            } else {
                AuthController::setFlash('error', 'Could not save profile. Please try again.');
            }
        }
        header('Location: ' . BASE_URL . '/customer/profile.php#profile');
        exit;
    }

    // ── Change password ───────────────────────────────────────────────────────
    if ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword     = (string) ($_POST['new_password']     ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (mb_strlen($newPassword) < 8) {
            AuthController::setFlash('error', 'New password must be at least 8 characters.');
        } elseif ($newPassword !== $confirmPassword) {
            AuthController::setFlash('error', 'New passwords do not match.');
        } else {
            $ok = $userModel->changePassword($userId, $currentPassword, $newPassword);
            AuthController::setFlash(
                $ok ? 'success' : 'error',
                $ok
                    ? 'Password changed successfully.'
                    : 'Current password is incorrect. Please try again.'
            );
        }
        header('Location: ' . BASE_URL . '/customer/profile.php#security');
        exit;
    }
}

// ── Load data ─────────────────────────────────────────────────────────────────
$flash      = AuthController::getFlash();
$user       = $userModel->findById($userId);
$address    = decodeAddress($user['shipping_address'] ?? null);
$cartCount  = $cartModel->countItems($userId);
$wishCount  = $wishlistModel->countItems($userId);
$orderCount = count($orderModel->getOrdersByUserId($userId));

$pageTitle  = 'Account Settings — Venduxe';

// District options (Bangladesh)
$districts = [
    'Bagerhat','Bandarban','Barguna','Barishal','Bhola','Bogura',
    'Brahmanbaria','Chandpur','Chapai Nawabganj','Chattogram (Chittagong)',
    'Chuadanga','Cox\'s Bazar','Cumilla','Dhaka','Dinajpur','Faridpur',
    'Feni','Gaibandha','Gazipur','Gopalganj','Habiganj','Jamalpur',
    'Jashore (Jessore)','Jhalokathi','Jhenaidah','Joypurhat','Khagrachhari',
    'Khulna','Kishoreganj','Kurigram','Kushtia','Lakshmipur','Lalmonirhat',
    'Madaripur','Magura','Manikganj','Meherpur','Moulvibazar','Munshiganj',
    'Mymensingh','Naogaon','Narail','Narayanganj','Narsingdi','Natore',
    'Netrokona','Nilphamari','Noakhali','Pabna','Panchagarh','Patuakhali',
    'Pirojpur','Rajbari','Rajshahi','Rangamati','Rangpur','Satkhira',
    'Shariatpur','Sherpur','Sirajganj','Sunamganj','Sylhet','Tangail',
    'Thakurgaon',
];

$divisions = [
    'Barishal','Chattogram (Chittagong)','Dhaka','Khulna',
    'Mymensingh','Rajshahi','Rangpur','Sylhet',
];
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
        /* ── Profile section cards ────────────────────────────────────────── */
        .profile-card {
            background-color: var(--clr-surface);
            border: var(--border-thin);
            padding: var(--sp-8);
            margin-bottom: var(--sp-6);
        }
        .profile-card__title {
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
            gap: var(--sp-2);
        }
        .profile-card__title svg { color: var(--clr-accent); }

        /* Address section label above group */
        .address-section-label {
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
            margin-top: var(--sp-6);
            margin-bottom: var(--sp-3);
            padding-top: var(--sp-4);
            border-top: var(--border-thin);
        }

        /* Static info rows (email / payment method) */
        .static-field {
            display: flex;
            flex-direction: column;
            gap: var(--sp-1);
            padding: var(--sp-4) 0;
            border-bottom: var(--border-thin);
        }
        .static-field:last-of-type { border-bottom: none; }
        .static-field__label {
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: var(--clr-text-muted);
        }
        .static-field__value {
            font-size: var(--fs-sm);
            color: var(--clr-text);
        }
        .static-field__note {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
        }

        /* CoD chip */
        .cod-chip {
            display: inline-flex;
            align-items: center;
            gap: var(--sp-2);
            padding: var(--sp-2) var(--sp-3);
            background-color: rgba(90,140,80,0.1);
            color: #4A7A3A;
            border-radius: var(--radius-pill);
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-wide);
        }

        /* Password strength meter */
        .pw-strength {
            height: 3px;
            background-color: var(--clr-bg-alt);
            border-radius: 2px;
            margin-top: var(--sp-2);
            overflow: hidden;
            position: relative;
        }
        .pw-strength__bar {
            height: 100%;
            width: 0;
            border-radius: 2px;
            transition: width var(--duration-base) var(--ease-out),
                        background-color var(--duration-base) var(--ease-out);
        }
        .pw-strength__label {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            margin-top: var(--sp-1);
            display: block;
            min-height: 16px;
        }
    </style>
</head>
<body>

<header class="site-header">
    <nav class="nav-container">
        <a href="<?= BASE_URL ?>/index.php" style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);font-weight:var(--fw-regular);">VENDUXE</a>
        <ul class="nav-links">
            <li><a href="<?= BASE_URL ?>/index.php">Shop</a></li>
            <li><a href="<?= BASE_URL ?>/customer/wishlist.php">Wishlist</a></li>
            <li>
                <a href="<?= BASE_URL ?>/customer/cart.php">Cart<?php if ($cartCount > 0): ?> <span style="font-size:10px;background:var(--clr-accent);color:#fff;border-radius:99px;padding:1px 6px;margin-left:2px;"><?= $cartCount ?></span><?php endif; ?></a>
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
            <a href="<?= BASE_URL ?>/customer/orders.php">My Orders (<?= $orderCount ?>)</a>
            <a href="<?= BASE_URL ?>/customer/profile.php" class="is-active">Account Settings</a>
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
                <h1 class="dashboard-title">Account Settings</h1>
                <p class="muted body-sm" style="margin-top:var(--sp-2);">Manage your personal details, delivery address, and security settings.</p>
            </div>
        </div>

        <!-- ══════════════════════════════ SECTION: Account Info (static) ══ -->
        <section id="account" class="profile-card" aria-label="Account info">
            <p class="profile-card__title">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                Account Information
            </p>

            <div class="static-field">
                <span class="static-field__label">Email Address</span>
                <span class="static-field__value"><?= htmlspecialchars($user['email'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                <span class="static-field__note">Your email cannot be changed. Contact support if you need to update it.</span>
            </div>

            <div class="static-field">
                <span class="static-field__label">Account Role</span>
                <span class="static-field__value">Customer</span>
            </div>

            <div class="static-field">
                <span class="static-field__label">Preferred Payment Method</span>
                <span class="static-field__value">
                    <span class="cod-chip">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                        Cash on Delivery (COD)
                    </span>
                </span>
                <span class="static-field__note">COD is the standard payment method for all Venduxe orders in Bangladesh. Additional payment options will be available in a future update.</span>
            </div>

            <div class="static-field">
                <span class="static-field__label">Member Since</span>
                <span class="static-field__value"><?= date('d F Y', strtotime($user['created_at'] ?? 'now')) ?></span>
            </div>
        </section>

        <!-- ══════════════════════════════ SECTION: Personal Info + Address ═ -->
        <section id="profile" class="profile-card" aria-label="Personal info and delivery address">
            <p class="profile-card__title">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                Personal Details &amp; Delivery Address
            </p>

            <form method="POST" id="form-profile" novalidate>
                <input type="hidden" name="_action" value="update_profile">
                <div class="form" style="gap:var(--sp-5);">

                    <!-- Full name -->
                    <div class="form-group">
                        <label class="form-label" for="profile-name">Full Name *</label>
                        <input
                            id="profile-name"
                            name="name"
                            type="text"
                            class="form-control"
                            value="<?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="100"
                            required
                            autocomplete="name"
                        >
                    </div>

                    <!-- ── Delivery address ──────────────────────────────── -->
                    <p class="address-section-label">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:inline;vertical-align:middle;margin-right:4px;" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        Delivery Address
                        <span style="font-weight:var(--fw-light);text-transform:none;letter-spacing:0;">(Bangladesh)</span>
                    </p>

                    <!-- House / Apartment / Building -->
                    <div class="form-group">
                        <label class="form-label" for="addr-house">House / Apartment No. &amp; Building Name</label>
                        <input
                            id="addr-house"
                            name="house"
                            type="text"
                            class="form-control"
                            value="<?= htmlspecialchars($address['house'], ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="e.g. House 12, Apt 5A — Mawna Tower"
                            maxlength="200"
                            autocomplete="address-line1"
                        >
                        <p class="form-hint">Include your house number, flat/apartment number, and building name if applicable.</p>
                    </div>

                    <!-- Road / Street -->
                    <div class="form-group">
                        <label class="form-label" for="addr-road">Road / Street</label>
                        <input
                            id="addr-road"
                            name="road"
                            type="text"
                            class="form-control"
                            value="<?= htmlspecialchars($address['road'], ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="e.g. Road 7, Block C — or Bashundhara R/A Main Road"
                            maxlength="200"
                            autocomplete="address-line2"
                        >
                    </div>

                    <!-- Area / Thana -->
                    <div class="form-group">
                        <label class="form-label" for="addr-area">Area / Thana</label>
                        <input
                            id="addr-area"
                            name="area"
                            type="text"
                            class="form-control"
                            value="<?= htmlspecialchars($address['area'], ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="e.g. Bashundhara R/A, Gulshan-1, Banani, Dhanmondi, Mirpur-10"
                            maxlength="150"
                            list="thana-suggestions"
                            autocomplete="address-level3"
                        >
                        <datalist id="thana-suggestions">
                            <?php foreach ([
                                'Bashundhara Residential Area (R/A)',
                                'Gulshan-1','Gulshan-2','Banani','Dhanmondi',
                                'Mohammadpur','Mirpur-1','Mirpur-10','Mirpur-12',
                                'Uttara (Sector 1)','Uttara (Sector 6)','Uttara (Sector 14)',
                                'Khilkhet','Badda','Rampura','Hatirpool',
                                'Motijheel','Paltan','Puran Dhaka','Lalbagh',
                                'Wari','Shyampur','Demra','Jatrabari',
                                'Khilgaon','Rayer Bazar','Hazaribagh','Adabor',
                                'Turag','Dakshinkhan','Uttarkhan',
                            ] as $thana): ?>
                            <option value="<?= htmlspecialchars($thana, ENT_QUOTES, 'UTF-8') ?>">
                            <?php endforeach; ?>
                        </datalist>
                        <p class="form-hint">Type your area or select from suggestions — includes Bashundhara R/A, Gulshan, Banani, Dhanmondi, and more.</p>
                    </div>

                    <!-- District + Division (side by side) -->
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="addr-district">District</label>
                            <select id="addr-district" name="district" class="form-control" autocomplete="address-level2">
                                <?php foreach ($districts as $d): ?>
                                <option value="<?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>"
                                    <?= ($address['district'] === $d) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="addr-division">Division</label>
                            <select id="addr-division" name="division" class="form-control" autocomplete="address-level1">
                                <?php foreach ($divisions as $div): ?>
                                <option value="<?= htmlspecialchars($div, ENT_QUOTES, 'UTF-8') ?>"
                                    <?= ($address['division'] === $div) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($div, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Postal Code + Phone (side by side) -->
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="addr-postal">Postal Code</label>
                            <input
                                id="addr-postal"
                                name="postal"
                                type="text"
                                inputmode="numeric"
                                class="form-control"
                                value="<?= htmlspecialchars($address['postal'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. 1229"
                                maxlength="10"
                                autocomplete="postal-code"
                            >
                            <p class="form-hint">4-digit code. Bashundhara R/A: 1229 &middot; Gulshan: 1212 &middot; Uttara: 1230</p>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="addr-phone">Mobile No. for Delivery</label>
                            <input
                                id="addr-phone"
                                name="phone"
                                type="tel"
                                inputmode="tel"
                                class="form-control"
                                value="<?= htmlspecialchars($address['phone'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. 01712 345 678"
                                maxlength="20"
                                autocomplete="tel"
                            >
                            <p class="form-hint">Our delivery team will use this number to coordinate your order.</p>
                        </div>
                    </div>

                </div><!-- /.form -->

                <div style="margin-top:var(--sp-8); display:flex; align-items:center; gap:var(--sp-4);">
                    <button type="submit" class="btn-primary">Save Changes</button>
                    <button type="reset" class="btn-ghost">Reset</button>
                </div>
            </form>
        </section>

        <!-- ══════════════════════════════ SECTION: Change Password ════════ -->
        <section id="security" class="profile-card" style="padding-bottom:var(--sp-10);" aria-label="Change password">
            <p class="profile-card__title">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Security — Change Password
            </p>

            <form method="POST" id="form-password" novalidate>
                <input type="hidden" name="_action" value="change_password">
                <div class="form" style="gap:var(--sp-5);">

                    <div class="form-group">
                        <label class="form-label" for="pw-current">Current Password *</label>
                        <input
                            id="pw-current"
                            name="current_password"
                            type="password"
                            class="form-control"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="pw-new">New Password *</label>
                        <input
                            id="pw-new"
                            name="new_password"
                            type="password"
                            class="form-control"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                        <div class="pw-strength" aria-hidden="true">
                            <div class="pw-strength__bar" id="pw-strength-bar"></div>
                        </div>
                        <span class="pw-strength__label" id="pw-strength-label"></span>
                        <p class="form-hint">At least 8 characters. Mix upper/lower case, numbers, and symbols for a strong password.</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="pw-confirm">Confirm New Password *</label>
                        <input
                            id="pw-confirm"
                            name="confirm_password"
                            type="password"
                            class="form-control"
                            autocomplete="new-password"
                            required
                        >
                        <p class="form-error" id="pw-match-error" style="display:none;">Passwords do not match.</p>
                    </div>

                </div>

                <div style="margin-top:var(--sp-8); display:flex; align-items:center; gap:var(--sp-4);">
                    <button type="submit" class="btn-primary" id="btn-change-pw">Change Password</button>
                </div>
            </form>
        </section>

    </div><!-- /.dashboard-main -->
</div><!-- /.dashboard-layout -->
</main>

<script>
/* ── Password strength meter ─────────────────────────────────────────────────── */
(function () {
    const input   = document.getElementById('pw-new');
    const bar     = document.getElementById('pw-strength-bar');
    const label   = document.getElementById('pw-strength-label');
    if (!input) return;

    function scorePassword(pw) {
        let score = 0;
        if (pw.length >= 8)  score++;
        if (pw.length >= 12) score++;
        if (/[A-Z]/.test(pw)) score++;
        if (/[0-9]/.test(pw)) score++;
        if (/[^A-Za-z0-9]/.test(pw)) score++;
        return score;
    }

    const levels = [
        { color: '#8B2635', text: 'Too weak' },
        { color: '#C08030', text: 'Weak' },
        { color: '#C08030', text: 'Fair' },
        { color: '#6A9A5A', text: 'Good' },
        { color: '#3A7A2A', text: 'Strong' },
        { color: '#3A7A2A', text: 'Very strong ✓' },
    ];

    input.addEventListener('input', () => {
        const pw    = input.value;
        const score = pw.length === 0 ? -1 : Math.min(scorePassword(pw), 5);

        if (score < 0) {
            bar.style.width = '0';
            label.textContent = '';
            return;
        }
        bar.style.width           = ((score + 1) / 6 * 100) + '%';
        bar.style.backgroundColor = levels[score].color;
        label.textContent         = levels[score].text;
        label.style.color         = levels[score].color;
    });
})();

/* ── Password match check ────────────────────────────────────────────────────── */
(function () {
    const newPw  = document.getElementById('pw-new');
    const conf   = document.getElementById('pw-confirm');
    const errEl  = document.getElementById('pw-match-error');
    if (!conf) return;

    conf.addEventListener('input', () => {
        if (conf.value && conf.value !== newPw.value) {
            errEl.style.display = '';
            conf.classList.add('form-control--error');
        } else {
            errEl.style.display = 'none';
            conf.classList.remove('form-control--error');
        }
    });

    document.getElementById('form-password')?.addEventListener('submit', e => {
        if (newPw.value !== conf.value) {
            e.preventDefault();
            errEl.style.display = '';
            conf.focus();
        }
    });
})();

/* ── Scroll to section on hash ───────────────────────────────────────────────── */
(function () {
    const hash = window.location.hash?.replace('#', '');
    if (!hash) return;
    const el = document.getElementById(hash);
    if (el) {
        setTimeout(() => el.scrollIntoView({ behavior: 'smooth', block: 'start' }), 150);
    }
})();
</script>

</body>
</html>
