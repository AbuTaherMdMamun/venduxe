<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/ProductModel.php';

require_role('stock_manager');

$productModel = new ProductModel($conn);

// ── POST Handler ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['_action'] ?? ''));

    switch ($action) {

        // ── Add new product ───────────────────────────────────────────────────
        case 'add_product': {
            $title       = trim((string) filter_input(INPUT_POST, 'title',       FILTER_DEFAULT));
            $description = trim((string) filter_input(INPUT_POST, 'description', FILTER_DEFAULT));
            $price       = (float) filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $categoryId  = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
            $status      = in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'draft';

            if ($title === '' || $description === '' || $price <= 0) {
                AuthController::setFlash('error', 'Title, description, and a valid price are required.');
                header('Location: ' . $_SERVER['PHP_SELF']); exit;
            }

            $categoryId = ($categoryId && $categoryId > 0) ? (int) $categoryId : null;

            // Handle image upload
            $imagePath = null;
            if (!empty($_FILES['featured_image']['name'])) {
                $uploadResult = handleImageUpload($_FILES['featured_image']);
                if ($uploadResult['success']) {
                    $imagePath = $uploadResult['path'];
                } else {
                    AuthController::setFlash('error', $uploadResult['error']);
                    header('Location: ' . $_SERVER['PHP_SELF']); exit;
                }
            }

            $newId = $productModel->createProduct($categoryId, $title, $description, $price, $imagePath, $status);
            if ($newId !== false) {
                AuthController::setFlash('success', "Product \"{$title}\" created (ID: {$newId}).");
            } else {
                AuthController::setFlash('error', 'Failed to create product. Please try again.');
            }
            header('Location: ' . $_SERVER['PHP_SELF']); exit;
        }

        // ── Edit existing product ─────────────────────────────────────────────
        case 'edit_product': {
            $productId   = (int) filter_input(INPUT_POST, 'product_id',  FILTER_VALIDATE_INT);
            $title       = trim((string) filter_input(INPUT_POST, 'title',       FILTER_DEFAULT));
            $description = trim((string) filter_input(INPUT_POST, 'description', FILTER_DEFAULT));
            $price       = (float) filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $categoryId  = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
            $status      = in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'draft';

            if ($productId <= 0 || $title === '' || $price <= 0) {
                AuthController::setFlash('error', 'Invalid product data.');
                header('Location: ' . $_SERVER['PHP_SELF']); exit;
            }

            $categoryId = ($categoryId && $categoryId > 0) ? (int) $categoryId : null;
            $ok = $productModel->updateProduct($productId, $categoryId, $title, $description, $price, $status);

            // Upload new image if provided
            if ($ok && !empty($_FILES['featured_image']['name'])) {
                $uploadResult = handleImageUpload($_FILES['featured_image']);
                if ($uploadResult['success']) {
                    $productModel->updateFeaturedImage($productId, $uploadResult['path']);
                }
            }

            AuthController::setFlash($ok ? 'success' : 'error', $ok ? "Product updated." : "Update failed.");
            header('Location: ' . $_SERVER['PHP_SELF']); exit;
        }

        // ── Delete product ────────────────────────────────────────────────────
        case 'delete_product': {
            $productId = (int) filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
            if ($productId <= 0) { header('Location: ' . $_SERVER['PHP_SELF']); exit; }
            $ok = $productModel->deleteProduct($productId);
            AuthController::setFlash($ok ? 'success' : 'error', $ok ? 'Product deleted.' : 'Could not delete product (it may have associated orders).');
            header('Location: ' . $_SERVER['PHP_SELF']); exit;
        }
    }
}

// ── Image upload helper ───────────────────────────────────────────────────────
function handleImageUpload(array $file): array
{
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    $maxSize      = 3 * 1024 * 1024; // 3 MB
    $uploadDir    = __DIR__ . '/../assets/uploads/products/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'File upload failed (error code ' . $file['error'] . ').'];
    }
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'error' => 'Image must be under 3 MB.'];
    }

    $mimeType = mime_content_type($file['tmp_name']);
    if (!in_array($mimeType, $allowedMimes, true)) {
        return ['success' => false, 'error' => 'Only JPEG, PNG, and WebP images are allowed.'];
    }

    $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'product_' . uniqid('', true) . '.' . strtolower($ext);
    $fullPath = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        return ['success' => false, 'error' => 'Could not save image. Check folder permissions.'];
    }

    return ['success' => true, 'path' => '/assets/uploads/products/' . $filename];
}

// ── Load data ─────────────────────────────────────────────────────────────────
$flash      = AuthController::getFlash();
$products   = $productModel->getAllProducts();
$categories = $productModel->getAllCategories();

$statTotal     = $productModel->countAll();
$statPublished = $productModel->countPublished();
$statVariants  = $productModel->countVariants();
$statOos       = $productModel->countOutOfStock();

$pageTitle = 'Product Management \u2014 Venduxe';

// Build category lookup map for form selects
$categoryMap = [];
foreach ($categories as $cat) {
    $categoryMap[(int)$cat['id']] = $cat['name'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management — Venduxe</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <style>
        .variant-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 24px;
            padding: 0 6px;
            background-color: var(--clr-bg-alt);
            border: var(--border-thin);
            border-radius: var(--radius-pill);
            font-size: var(--fs-xs);
            font-weight: var(--fw-medium);
            color: var(--clr-text-muted);
        }
        .product-thumb {
            width: 44px;
            height: 58px;
            object-fit: cover;
            background-color: var(--clr-bg-alt);
            flex-shrink: 0;
        }
        .product-thumb-placeholder {
            width: 44px;
            height: 58px;
            background-color: var(--clr-bg-alt);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            color: var(--clr-accent-pale);
        }
    </style>
</head>
<body>

<!-- ── Header ───────────────────────────────────────────────────────────────── -->
<header class="site-header">
    <nav class="nav-container">
        <a href="<?= BASE_URL ?>/index.php" style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);font-weight:var(--fw-regular);">VENDUXE</a>
        <ul class="nav-links">
            <li><a href="<?= BASE_URL ?>/index.php">View Shop</a></li>
            <li><a href="<?= BASE_URL ?>/logout.php">Sign Out</a></li>
        </ul>
    </nav>
</header>

<main class="site-main">
<div class="dashboard-layout">

    <!-- ── Sidebar ──────────────────────────────────────────────────────────── -->
    <aside class="dashboard-sidebar">
        <p class="sidebar-heading">Stock Manager</p>
        <nav class="sidebar-nav">
            <a href="<?= BASE_URL ?>/stock_manager/dashboard.php" class="is-active">Products</a>
            <a href="<?= BASE_URL ?>/stock_manager/variants.php">Inventory / Variants</a>
        </nav>
        <div class="sidebar-user">
            <p class="sidebar-user__name"><?= htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <p class="sidebar-user__role">Stock Manager</p>
        </div>
    </aside>

    <!-- ── Main content ─────────────────────────────────────────────────────── -->
    <div class="dashboard-main">

        <!-- Flash -->
        <?php if ($flash): ?>
        <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" style="margin-bottom:var(--sp-6);" role="alert">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <div class="dashboard-header">
            <div>
                <h1 class="dashboard-title">Product Management</h1>
                <p class="muted body-sm" style="margin-top:var(--sp-2);">Add, edit, and manage all Venduxe products and stock.</p>
            </div>
            <button type="button" id="btn-add-product" class="btn-primary">+ Add Product</button>
        </div>

        <!-- Stat cards -->
        <div class="stat-grid" style="grid-template-columns:repeat(4,1fr);">
            <div class="stat-card">
                <p class="stat-card__label">Total Products</p>
                <p class="stat-card__value"><?= $statTotal ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-card__label">Published</p>
                <p class="stat-card__value"><?= $statPublished ?></p>
                <p class="stat-card__delta"><?= $statTotal - $statPublished ?> draft</p>
            </div>
            <div class="stat-card">
                <p class="stat-card__label">Total SKUs</p>
                <p class="stat-card__value"><?= $statVariants ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-card__label">Out of Stock</p>
                <p class="stat-card__value <?= $statOos > 0 ? 'stock-low' : 'stock-ok' ?>"><?= $statOos ?></p>
                <p class="stat-card__delta">variant SKUs</p>
            </div>
        </div>

        <!-- Products table -->
        <div class="table-wrap" style="margin-top:var(--sp-8);">
            <table class="data-table" id="products-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Variants</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center;padding:var(--sp-12);color:var(--clr-text-muted);">
                            No products yet. Add your first product above.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $product):
                        $variants = $productModel->getVariantsByProductId((int)$product['id']);
                        $variantCount = count($variants);
                    ?>
                    <tr data-product-id="<?= (int)$product['id'] ?>">
                        <!-- Thumbnail + title -->
                        <td>
                            <div style="display:flex;align-items:center;gap:var(--sp-3);">
                                <?php if (!empty($product['featured_image_path']) && file_exists(__DIR__ . '/../' . ltrim($product['featured_image_path'], '/'))): ?>
                                    <img class="product-thumb" src="<?= htmlspecialchars($product['featured_image_path'], ENT_QUOTES, 'UTF-8') ?>" alt="">
                                <?php else: ?>
                                    <div class="product-thumb-placeholder" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <p style="font-weight:var(--fw-medium);font-size:var(--fs-sm);"><?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <p class="muted" style="font-size:var(--fs-xs);">ID #<?= (int)$product['id'] ?></p>
                                </div>
                            </div>
                        </td>
                        <td class="muted"><?= htmlspecialchars($product['category_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                        <td>$<?= number_format((float)$product['price'], 2) ?></td>
                        <td><span class="badge badge--<?= $product['status'] === 'published' ? 'published' : 'draft' ?>"><?= ucfirst($product['status']) ?></span></td>
                        <td>
                            <span class="variant-count"><?= $variantCount ?></span>
                            <?php if ($variantCount > 0): ?>
                                <a href="<?= BASE_URL ?>/stock_manager/variants.php?product_id=<?= (int)$product['id'] ?>" class="btn-ghost btn--sm" style="margin-left:var(--sp-2);font-size:var(--fs-xs);">Manage</a>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button
                                    type="button"
                                    class="btn-secondary btn--sm js-edit-btn"
                                    data-id="<?= (int)$product['id'] ?>"
                                    data-title="<?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-description="<?= htmlspecialchars($product['description'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                    data-price="<?= number_format((float)$product['price'], 2, '.', '') ?>"
                                    data-category="<?= (int)($product['category_id'] ?? 0) ?>"
                                    data-status="<?= htmlspecialchars($product['status'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-image="<?= htmlspecialchars($product['featured_image_path'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                >Edit</button>
                                <a href="<?= BASE_URL ?>/stock_manager/variants.php?product_id=<?= (int)$product['id'] ?>" class="btn-ghost btn--sm">Variants</a>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this product and all its variants? This cannot be undone.');">
                                    <input type="hidden" name="_action" value="delete_product">
                                    <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                                    <button type="submit" class="btn-danger btn--sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div><!-- /.dashboard-main -->
</div><!-- /.dashboard-layout -->
</main>

<!-- ══════════════════════════════════════ ADD PRODUCT MODAL ══════════════════ -->
<div class="modal-overlay" id="modal-add" role="dialog" aria-modal="true" aria-labelledby="modal-add-title">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-add-title">Add New Product</h2>
            <button type="button" class="modal-close js-modal-close" aria-label="Close">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" enctype="multipart/form-data" id="form-add">
            <input type="hidden" name="_action" value="add_product">
            <div class="form" style="gap:var(--sp-5);">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add-title">Product Title *</label>
                        <input id="add-title" name="title" type="text" class="form-control" placeholder="e.g. Double Gauze Relaxed Shirt" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add-price">Price (USD) *</label>
                        <input id="add-price" name="price" type="number" step="0.01" min="0.01" class="form-control" placeholder="185.00" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="add-description">Description *</label>
                    <textarea id="add-description" name="description" class="form-control" rows="4" placeholder="Fabric, cut, care instructions…" required></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="add-category">Category</label>
                        <select id="add-category" name="category_id" class="form-control">
                            <option value="">— No category —</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?> (<?= $cat['gender'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="add-status">Status</label>
                        <select id="add-status" name="status" class="form-control">
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Featured Image</label>
                    <label class="form-file-label" for="add-image">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                        <span id="add-image-label">Choose image (JPEG / PNG / WebP, max 3 MB)</span>
                    </label>
                    <input class="form-file-input" type="file" id="add-image" name="featured_image" accept="image/jpeg,image/png,image/webp">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary js-modal-close">Cancel</button>
                <button type="submit" class="btn-primary">Create Product</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════════════════════ EDIT PRODUCT MODAL ════════════════ -->
<div class="modal-overlay" id="modal-edit" role="dialog" aria-modal="true" aria-labelledby="modal-edit-title">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-edit-title">Edit Product</h2>
            <button type="button" class="modal-close js-modal-close" aria-label="Close">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" enctype="multipart/form-data" id="form-edit">
            <input type="hidden" name="_action" value="edit_product">
            <input type="hidden" name="product_id" id="edit-product-id">
            <div class="form" style="gap:var(--sp-5);">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="edit-title">Product Title *</label>
                        <input id="edit-title" name="title" type="text" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit-price">Price (USD) *</label>
                        <input id="edit-price" name="price" type="number" step="0.01" min="0.01" class="form-control" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit-description">Description</label>
                    <textarea id="edit-description" name="description" class="form-control" rows="4"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="edit-category">Category</label>
                        <select id="edit-category" name="category_id" class="form-control">
                            <option value="">— No category —</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit-status">Status</label>
                        <select id="edit-status" name="status" class="form-control">
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Replace Featured Image</label>
                    <label class="form-file-label" for="edit-image">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="1"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                        <span id="edit-image-label">Leave empty to keep current image</span>
                    </label>
                    <input class="form-file-input" type="file" id="edit-image" name="featured_image" accept="image/jpeg,image/png,image/webp">
                    <p id="edit-current-image" class="form-hint" style="margin-top:var(--sp-2);"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary js-modal-close">Cancel</button>
                <button type="submit" class="btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ── Modal helpers ────────────────────────────────────────────────────────────── */
function openModal(id) {
    const overlay = document.getElementById(id);
    if (overlay) { overlay.classList.add('is-open'); document.body.style.overflow = 'hidden'; }
}
function closeModal(id) {
    const overlay = document.getElementById(id);
    if (overlay) { overlay.classList.remove('is-open'); document.body.style.overflow = ''; }
}

document.getElementById('btn-add-product').addEventListener('click', () => openModal('modal-add'));

document.querySelectorAll('.js-modal-close').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.modal-overlay').forEach(o => o.classList.remove('is-open'));
        document.body.style.overflow = '';
    });
});

// Close on overlay click
document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', e => {
        if (e.target === overlay) {
            overlay.classList.remove('is-open');
            document.body.style.overflow = '';
        }
    });
});

// Escape key
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay').forEach(o => o.classList.remove('is-open'));
        document.body.style.overflow = '';
    }
});

/* ── Edit button — populate modal ─────────────────────────────────────────────── */
document.querySelectorAll('.js-edit-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('edit-product-id').value   = btn.dataset.id;
        document.getElementById('edit-title').value        = btn.dataset.title;
        document.getElementById('edit-description').value  = btn.dataset.description;
        document.getElementById('edit-price').value        = btn.dataset.price;
        document.getElementById('edit-status').value       = btn.dataset.status;

        const catSelect = document.getElementById('edit-category');
        catSelect.value = btn.dataset.category || '';

        const currentImg = document.getElementById('edit-current-image');
        currentImg.textContent = btn.dataset.image
            ? 'Current: ' + btn.dataset.image.split('/').pop()
            : 'No image currently set.';

        openModal('modal-edit');
    });
});

/* ── File input labels ─────────────────────────────────────────────────────────── */
function bindFileLabel(inputId, labelId) {
    const input = document.getElementById(inputId);
    const label = document.getElementById(labelId);
    if (!input || !label) return;
    input.addEventListener('change', () => {
        label.textContent = input.files[0]?.name || 'Choose image (JPEG / PNG / WebP, max 3 MB)';
    });
}
bindFileLabel('add-image', 'add-image-label');
bindFileLabel('edit-image', 'edit-image-label');
</script>

</body>
</html>
