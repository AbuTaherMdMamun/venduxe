<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/ProductModel.php';
require_once __DIR__ . '/../models/OrderModel.php';

require_role('admin');

$userModel    = new UserModel($conn);
$productModel = new ProductModel($conn);
$orderModel   = new OrderModel($conn);

$selfId = (int) $_SESSION['user_id'];

// ── POST Handler ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['_action'] ?? ''));

    switch ($action) {

        // ── Promote / demote a user's role ────────────────────────────────────
        case 'update_role': {
            $targetId = (int) filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            $newRole  = trim((string) ($_POST['role'] ?? ''));
            $allowed  = ['customer', 'staff', 'stock_manager', 'admin'];

            if ($targetId <= 0 || !in_array($newRole, $allowed, true)) {
                AuthController::setFlash('error', 'Invalid role or user.');
            } elseif ($targetId === $selfId) {
                AuthController::setFlash('error', 'You cannot change your own role.');
            } else {
                $ok = $userModel->updateRole($targetId, $newRole);
                AuthController::setFlash(
                    $ok ? 'success' : 'error',
                    $ok ? 'User role updated to ' . ucfirst(str_replace('_', ' ', $newRole)) . '.'
                        : 'Failed to update role. Please try again.'
                );
            }
            header('Location: ' . BASE_URL . '/admin/dashboard.php#users'); exit;
        }

        // ── Activate / deactivate a user account ──────────────────────────────
        case 'toggle_active': {
            $targetId = (int) filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

            if ($targetId <= 0) {
                AuthController::setFlash('error', 'Invalid user.');
            } elseif ($targetId === $selfId) {
                AuthController::setFlash('error', 'You cannot deactivate your own account.');
            } else {
                $ok = $userModel->toggleActive($targetId);
                AuthController::setFlash(
                    $ok ? 'success' : 'error',
                    $ok ? 'Account status toggled.' : 'Failed to update account status.'
                );
            }
            header('Location: ' . BASE_URL . '/admin/dashboard.php#users'); exit;
        }

        // ── Add a new category ────────────────────────────────────────────────
        case 'add_category': {
            $name   = trim((string) filter_input(INPUT_POST, 'name',   FILTER_DEFAULT));
            $slug   = trim((string) filter_input(INPUT_POST, 'slug',   FILTER_DEFAULT));
            $gender = trim((string) ($_POST['gender'] ?? ''));
            $validGenders = ['mens', 'womens', 'unisex'];

            // Auto-sanitise slug if not provided
            if ($slug === '') {
                $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name));
                $slug = trim($slug, '-');
            }
            $slug = strtolower(preg_replace('/[^a-z0-9\-]/', '', $slug));

            if ($name === '' || $slug === '') {
                AuthController::setFlash('error', 'Name and slug are required.');
            } elseif (!in_array($gender, $validGenders, true)) {
                AuthController::setFlash('error', 'Please select a valid gender.');
            } else {
                $newId = $productModel->createCategory($name, $slug, $gender);
                AuthController::setFlash(
                    $newId !== false ? 'success' : 'error',
                    $newId !== false
                        ? "Category \"{$name}\" created."
                        : 'Failed to create category — the name or slug may already exist.'
                );
            }
            header('Location: ' . BASE_URL . '/admin/dashboard.php#categories'); exit;
        }

        // ── Delete a category ─────────────────────────────────────────────────
        case 'delete_category': {
            $catId = (int) filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
            if ($catId <= 0) {
                AuthController::setFlash('error', 'Invalid category.');
            } else {
                $ok = $productModel->deleteCategory($catId);
                AuthController::setFlash(
                    $ok ? 'success' : 'error',
                    $ok ? 'Category deleted. Products in this category now have no category assigned.'
                        : 'Failed to delete category.'
                );
            }
            header('Location: ' . BASE_URL . '/admin/dashboard.php#categories'); exit;
        }
    }
}

// ── Page data ─────────────────────────────────────────────────────────────────
$flash      = AuthController::getFlash();
$users      = $userModel->getAllUsers();
$categories = $productModel->getAllCategories();

// Stat card data
$totalUsers     = count($users);
$activeUsers    = count(array_filter($users, fn($u) => (int)$u['is_active'] === 1));
$totalProducts  = $productModel->countAll();
$pubProducts    = $productModel->countPublished();
$totalOrders    = $orderModel->countAll();
$pendingOrders  = $orderModel->countByStatus('pending');

// Role label helper
function roleLabel(string $role): string {
    return match($role) {
        'customer'      => 'Customer',
        'staff'         => 'Staff',
        'stock_manager' => 'Stock Manager',
        'admin'         => 'Admin',
        default         => ucfirst($role),
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel — Venduxe</title>
    <meta name="description" content="Venduxe admin panel — user management and category management.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <style>
        /* Role badge colouring */
        .role-badge {
            display: inline-flex;
            align-items: center;
            padding: var(--sp-1) var(--sp-3);
            border-radius: var(--radius-pill);
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            letter-spacing: var(--ls-wide);
            text-transform: uppercase;
            white-space: nowrap;
        }
        .role-badge--customer      { background: rgba(168,152,128,.12); color:#8C7A65; }
        .role-badge--staff         { background: rgba(58,107,200,.10);  color:#3A6BC8; }
        .role-badge--stock_manager { background: rgba(90,140,80,.10);   color:#4A7A3A; }
        .role-badge--admin         { background: rgba(26,26,26,.08);    color:var(--clr-text); }

        /* Self-row highlight */
        tr.is-self td { background-color: rgba(168,152,128,0.05); }

        /* Subtle section divider */
        .admin-section { margin-top: var(--sp-16); }
        .admin-section:first-of-type { margin-top: var(--sp-8); }

        /* Inline form layout */
        .inline-form { display: flex; align-items: center; gap: var(--sp-2); flex-wrap: nowrap; }
        .inline-form .form-control {
            padding: var(--sp-2) var(--sp-3);
            font-size: var(--fs-xs);
            min-width: 130px;
        }

        /* Category gender badge */
        .gender-badge {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            color: var(--clr-text-muted);
        }

        /* Stat delta link */
        .stat-card .btn-ghost { font-size: var(--fs-xs); }
    </style>
</head>
<body>

<!-- ── Sticky Header ─────────────────────────────────────────────────────────── -->
<header class="site-header">
    <nav class="nav-container">
        <a href="<?= BASE_URL ?>/index.php" style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);font-weight:var(--fw-regular);">
            VENDUXE
        </a>
        <ul class="nav-links">
            <li><a href="<?= BASE_URL ?>/index.php">View Shop</a></li>
            <li><a href="<?= BASE_URL ?>/logout.php">Sign Out</a></li>
        </ul>
    </nav>
</header>

<main class="site-main">
<div class="dashboard-layout">

    <!-- ══════════════════════════════════════════════ SIDEBAR ═══════ -->
    <aside class="dashboard-sidebar">
        <p class="sidebar-heading">Admin Panel</p>

        <nav class="sidebar-nav" id="admin-nav">
            <a href="#overview"   class="js-scroll-nav is-active" data-target="overview">Overview</a>
            <a href="#users"      class="js-scroll-nav"           data-target="users">User Management</a>
            <a href="#categories" class="js-scroll-nav"           data-target="categories">Categories</a>
            <a href="<?= BASE_URL ?>/staff/dashboard.php">Staff Orders</a>
            <a href="<?= BASE_URL ?>/stock_manager/dashboard.php">Product Stock</a>
        </nav>

        <div class="sidebar-user">
            <p class="sidebar-user__name"><?= htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <p class="sidebar-user__role">Administrator</p>
        </div>
    </aside>

    <!-- ══════════════════════════════════════════════ MAIN ══════════ -->
    <div class="dashboard-main">

        <!-- Flash message -->
        <?php if ($flash): ?>
        <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>"
             role="alert"
             style="margin-bottom:var(--sp-6);"
             id="flash-msg">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <!-- ── OVERVIEW ────────────────────────────────────────────────── -->
        <section id="overview">
            <div class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Admin Overview</h1>
                    <p class="muted body-sm" style="margin-top:var(--sp-2);">
                        Welcome back, <?= htmlspecialchars(explode(' ', $_SESSION['user_name'])[0], ENT_QUOTES, 'UTF-8') ?>.
                        Here is your store at a glance.
                    </p>
                </div>
            </div>

            <div class="stat-grid" style="grid-template-columns:repeat(3,1fr);">
                <div class="stat-card">
                    <p class="stat-card__label">Registered Users</p>
                    <p class="stat-card__value"><?= $totalUsers ?></p>
                    <p class="stat-card__delta"><?= $activeUsers ?> active &middot; <?= $totalUsers - $activeUsers ?> inactive</p>
                </div>
                <div class="stat-card">
                    <p class="stat-card__label">Products</p>
                    <p class="stat-card__value"><?= $totalProducts ?></p>
                    <p class="stat-card__delta"><?= $pubProducts ?> published &middot; <?= $totalProducts - $pubProducts ?> draft</p>
                </div>
                <div class="stat-card">
                    <p class="stat-card__label">Total Orders</p>
                    <p class="stat-card__value"><?= $totalOrders ?></p>
                    <p class="stat-card__delta <?= $pendingOrders > 0 ? 'stat-card__delta--down' : '' ?>">
                        <?= $pendingOrders ?> pending
                    </p>
                </div>
            </div>
        </section>

        <!-- ── USER MANAGEMENT ─────────────────────────────────────────── -->
        <section id="users" class="admin-section">
            <div class="section-header" style="margin-bottom:var(--sp-6);">
                <h2 class="heading-3">User Management</h2>
                <p class="muted body-sm"><?= $totalUsers ?> registered accounts</p>
            </div>

            <div class="table-wrap">
                <table class="data-table" aria-label="Registered users">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Current Role</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th>Change Role</th>
                            <th>Account</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center;padding:var(--sp-10);color:var(--clr-text-muted);">
                                No users found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $user):
                            $isSelf   = ((int)$user['id'] === $selfId);
                            $isActive = (int)$user['is_active'] === 1;
                        ?>
                        <tr class="<?= $isSelf ? 'is-self' : '' ?>">
                            <td class="muted"><?= (int)$user['id'] ?></td>

                            <td>
                                <span style="font-weight:var(--fw-medium);">
                                    <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <?php if ($isSelf): ?>
                                    <span style="font-size:var(--fs-xs);color:var(--clr-accent);margin-left:4px;">(you)</span>
                                <?php endif; ?>
                            </td>

                            <td class="muted"><?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?></td>

                            <td>
                                <span class="role-badge role-badge--<?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= roleLabel($user['role']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="badge badge--<?= $isActive ? 'active' : 'inactive' ?>">
                                    <?= $isActive ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>

                            <td class="muted" style="white-space:nowrap;">
                                <?= date('d M Y', strtotime($user['created_at'])) ?>
                            </td>

                            <!-- Inline role update -->
                            <td>
                                <?php if ($isSelf): ?>
                                    <span class="muted" style="font-size:var(--fs-xs);">Cannot edit own role</span>
                                <?php else: ?>
                                <form method="POST" class="inline-form" aria-label="Change role for <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="_action" value="update_role">
                                    <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                                    <select name="role"
                                            class="form-control"
                                            aria-label="Select new role"
                                            title="Select a new role for this user">
                                        <option value="customer"      <?= $user['role'] === 'customer'      ? 'selected' : '' ?>>Customer</option>
                                        <option value="staff"         <?= $user['role'] === 'staff'         ? 'selected' : '' ?>>Staff</option>
                                        <option value="stock_manager" <?= $user['role'] === 'stock_manager' ? 'selected' : '' ?>>Stock Manager</option>
                                        <option value="admin"         <?= $user['role'] === 'admin'         ? 'selected' : '' ?>>Admin</option>
                                    </select>
                                    <button type="submit" class="btn-primary btn--sm">Set</button>
                                </form>
                                <?php endif; ?>
                            </td>

                            <!-- Activate / Deactivate toggle -->
                            <td>
                                <?php if ($isSelf): ?>
                                    <span class="muted" style="font-size:var(--fs-xs);">—</span>
                                <?php else: ?>
                                <form method="POST"
                                      style="display:inline;"
                                      onsubmit="return confirm('<?= $isActive ? 'Deactivate' : 'Activate' ?> this account?');">
                                    <input type="hidden" name="_action" value="toggle_active">
                                    <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                                    <button type="submit"
                                            class="<?= $isActive ? 'btn-danger' : 'btn-secondary' ?> btn--sm"
                                            title="<?= $isActive ? 'Deactivate account' : 'Reactivate account' ?>">
                                        <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- ── CATEGORY MANAGEMENT ─────────────────────────────────────── -->
        <section id="categories" class="admin-section" style="padding-bottom:var(--sp-24);">
            <div class="section-header" style="margin-bottom:var(--sp-6);">
                <h2 class="heading-3">Category Management</h2>
                <button type="button"
                        id="btn-add-category"
                        class="btn-primary btn--sm"
                        aria-controls="modal-add-category"
                        aria-expanded="false">
                    + Add Category
                </button>
            </div>

            <div class="table-wrap">
                <table class="data-table" aria-label="Product categories">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Slug</th>
                            <th>Gender</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="5" style="text-align:center;padding:var(--sp-10);color:var(--clr-text-muted);">
                                No categories yet. Add one above.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td class="muted"><?= (int)$cat['id'] ?></td>
                            <td style="font-weight:var(--fw-medium);">
                                <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <code style="font-size:var(--fs-xs);letter-spacing:0.04em;color:var(--clr-text-muted);">
                                    <?= htmlspecialchars($cat['slug'], ENT_QUOTES, 'UTF-8') ?>
                                </code>
                            </td>
                            <td>
                                <span class="gender-badge">
                                    <?= htmlspecialchars(ucfirst($cat['gender']), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST"
                                      style="display:inline;"
                                      onsubmit="return confirm('Delete category &quot;<?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>&quot;? Products in this category will not be deleted but will lose their category assignment.');">
                                    <input type="hidden" name="_action"     value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                    <button type="submit" class="btn-danger btn--sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    </div><!-- /.dashboard-main -->
</div><!-- /.dashboard-layout -->
</main>

<!-- ══════════════════════════════════ ADD CATEGORY MODAL ════════════════════ -->
<div class="modal-overlay"
     id="modal-add-category"
     role="dialog"
     aria-modal="true"
     aria-labelledby="modal-cat-title">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-cat-title">Add New Category</h2>
            <button type="button"
                    class="modal-close js-close-modal"
                    aria-label="Close add category modal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <line x1="18" y1="6"  x2="6"  y2="18"/>
                    <line x1="6"  y1="6"  x2="18" y2="18"/>
                </svg>
            </button>
        </div>

        <form method="POST" id="form-add-category" novalidate>
            <input type="hidden" name="_action" value="add_category">
            <div class="form" style="gap:var(--sp-5);">

                <div class="form-group">
                    <label class="form-label" for="cat-name">Category Name *</label>
                    <input
                        id="cat-name"
                        name="name"
                        type="text"
                        class="form-control"
                        placeholder="e.g. Shirts"
                        maxlength="100"
                        required
                        autocomplete="off"
                    >
                </div>

                <div class="form-group">
                    <label class="form-label" for="cat-slug">
                        URL Slug *
                        <span class="muted" style="font-size:var(--fs-xs);text-transform:none;letter-spacing:0;font-weight:var(--fw-light);">
                            (auto-generated, lowercase, hyphens only)
                        </span>
                    </label>
                    <input
                        id="cat-slug"
                        name="slug"
                        type="text"
                        class="form-control"
                        placeholder="e.g. shirts"
                        maxlength="100"
                        required
                        autocomplete="off"
                        pattern="[a-z0-9\-]+"
                        title="Lowercase letters, numbers, and hyphens only"
                    >
                    <p class="form-hint">Used in filter URLs. Edit if you need a custom slug.</p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="cat-gender">Gender *</label>
                    <select id="cat-gender" name="gender" class="form-control" required>
                        <option value="">— Select gender —</option>
                        <option value="mens">Mens</option>
                        <option value="womens">Womens</option>
                        <option value="unisex">Unisex</option>
                    </select>
                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn-secondary js-close-modal">Cancel</button>
                <button type="submit" class="btn-primary" id="btn-save-category">Save Category</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════ SCRIPTS ════════════ -->
<script>
/* ── Modal open / close helpers ─────────────────────────────────────────────── */
const modalAddCategory  = document.getElementById('modal-add-category');
const btnAddCategory    = document.getElementById('btn-add-category');

function openModal(overlay) {
    if (!overlay) return;
    overlay.classList.add('is-open');
    document.body.style.overflow = 'hidden';
    // Focus first interactive element
    const first = overlay.querySelector('input:not([type=hidden]),select,textarea');
    if (first) setTimeout(() => first.focus(), 80);
}

function closeModal(overlay) {
    if (!overlay) return;
    overlay.classList.remove('is-open');
    document.body.style.overflow = '';
}

function closeAllModals() {
    document.querySelectorAll('.modal-overlay').forEach(o => closeModal(o));
}

// Open add-category modal
btnAddCategory?.addEventListener('click', () => {
    btnAddCategory.setAttribute('aria-expanded', 'true');
    openModal(modalAddCategory);
});

// Close buttons
document.querySelectorAll('.js-close-modal').forEach(btn => {
    btn.addEventListener('click', closeAllModals);
});

// Backdrop click
document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', e => {
        if (e.target === overlay) closeAllModals();
    });
});

// Escape key
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeAllModals();
});

// Reset aria-expanded on close
modalAddCategory?.addEventListener('transitionend', () => {
    if (!modalAddCategory.classList.contains('is-open')) {
        btnAddCategory?.setAttribute('aria-expanded', 'false');
    }
});

/* ── Auto-generate slug from category name ──────────────────────────────────── */
(function () {
    const nameInput = document.getElementById('cat-name');
    const slugInput = document.getElementById('cat-slug');
    if (!nameInput || !slugInput) return;

    let slugManuallyEdited = false;

    slugInput.addEventListener('input', () => {
        // Normalise as user types
        slugInput.value = slugInput.value.toLowerCase().replace(/[^a-z0-9\-]/g, '');
        slugManuallyEdited = slugInput.value !== '';
    });

    nameInput.addEventListener('input', () => {
        if (slugManuallyEdited) return; // respect manual edits
        const auto = nameInput.value
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
        slugInput.value = auto;
    });

    // If user clears the slug field, re-enable auto-generation
    slugInput.addEventListener('keydown', () => {
        if (slugInput.value === '') slugManuallyEdited = false;
    });
})();

/* ── Smooth-scroll sidebar links into view ──────────────────────────────────── */
(function () {
    const navLinks = document.querySelectorAll('.js-scroll-nav');

    navLinks.forEach(link => {
        link.addEventListener('click', e => {
            const targetId = link.dataset.target;
            const section  = document.getElementById(targetId);
            if (!section) return;
            e.preventDefault();

            // Update active state
            navLinks.forEach(l => l.classList.remove('is-active'));
            link.classList.add('is-active');

            // Smooth scroll with offset for sticky header
            const offset    = 80; // header height
            const top       = section.getBoundingClientRect().top + window.scrollY - offset;
            window.scrollTo({ top, behavior: 'smooth' });

            // Update URL hash without triggering jump
            history.replaceState(null, '', '#' + targetId);
        });
    });

    // Highlight correct nav item on load if hash is present
    const hash = window.location.hash.replace('#', '');
    if (hash) {
        navLinks.forEach(l => {
            l.classList.toggle('is-active', l.dataset.target === hash);
        });
    }
})();

/* ── Auto-scroll to flash message if present ───────────────────────────────── */
(function () {
    const flash = document.getElementById('flash-msg');
    if (flash) {
        flash.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
})();

/* ── Add category form client-side validation ───────────────────────────────── */
(function () {
    const form = document.getElementById('form-add-category');
    if (!form) return;

    form.addEventListener('submit', function (e) {
        const name   = form.querySelector('#cat-name');
        const slug   = form.querySelector('#cat-slug');
        const gender = form.querySelector('#cat-gender');
        let valid    = true;

        [name, slug, gender].forEach(el => el.classList.remove('form-control--error'));

        if (!name.value.trim()) {
            name.classList.add('form-control--error');
            name.focus();
            valid = false;
        }
        if (!slug.value.trim() || !/^[a-z0-9\-]+$/.test(slug.value)) {
            slug.classList.add('form-control--error');
            if (valid) slug.focus();
            valid = false;
        }
        if (!gender.value) {
            gender.classList.add('form-control--error');
            if (valid) gender.focus();
            valid = false;
        }

        if (!valid) e.preventDefault();
    });
})();
</script>

</body>
</html>
