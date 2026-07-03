<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) { session_start(); }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/ProductModel.php';

require_role('stock_manager');

$productModel = new ProductModel($conn);

// ── Resolve product in scope ──────────────────────────────────────────────────
$productId = isset($_GET['product_id']) && ctype_digit((string)$_GET['product_id'])
    ? (int) $_GET['product_id']
    : 0;

$product = $productId > 0 ? $productModel->getProductById($productId) : null;

// ── POST Handler ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['_action'] ?? ''));
    $pid    = (int) filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

    switch ($action) {

        case 'add_variant': {
            $size  = strtoupper(trim((string) filter_input(INPUT_POST, 'size',  FILTER_DEFAULT)));
            $color = ucfirst(strtolower(trim((string) filter_input(INPUT_POST, 'color', FILTER_DEFAULT))));
            $sku   = strtoupper(trim((string) filter_input(INPUT_POST, 'sku',   FILTER_DEFAULT)));
            $stock = max(0, (int) filter_input(INPUT_POST, 'stock_quantity', FILTER_VALIDATE_INT));

            if ($size === '' || $color === '' || $sku === '') {
                AuthController::setFlash('error', 'Size, colour, and SKU are all required.');
            } elseif ($productModel->getVariantBySku($sku) !== null) {
                AuthController::setFlash('error', "SKU \"{$sku}\" already exists. SKUs must be unique.");
            } else {
                $newId = $productModel->createVariant($pid, $size, $color, $sku, $stock);
                AuthController::setFlash($newId !== false ? 'success' : 'error',
                    $newId !== false ? "Variant added (SKU: {$sku})." : 'Failed to add variant.');
            }
            header("Location: " . BASE_URL . "/stock_manager/variants.php?product_id={$pid}"); exit;
        }

        case 'edit_variant': {
            $variantId = (int) filter_input(INPUT_POST, 'variant_id', FILTER_VALIDATE_INT);
            $size      = strtoupper(trim((string) filter_input(INPUT_POST, 'size',  FILTER_DEFAULT)));
            $color     = ucfirst(strtolower(trim((string) filter_input(INPUT_POST, 'color', FILTER_DEFAULT))));
            $sku       = strtoupper(trim((string) filter_input(INPUT_POST, 'sku',   FILTER_DEFAULT)));
            $stock     = max(0, (int) filter_input(INPUT_POST, 'stock_quantity', FILTER_VALIDATE_INT));

            if ($variantId <= 0 || $size === '' || $color === '' || $sku === '') {
                AuthController::setFlash('error', 'Invalid variant data.');
            } else {
                // Ensure SKU uniqueness (allow same variant keeping its own SKU)
                $existing = $productModel->getVariantBySku($sku);
                if ($existing !== null && (int)$existing['id'] !== $variantId) {
                    AuthController::setFlash('error', "SKU \"{$sku}\" is already used by another variant.");
                } else {
                    $ok = $productModel->updateVariant($variantId, $size, $color, $sku, $stock);
                    AuthController::setFlash($ok ? 'success' : 'error', $ok ? 'Variant updated.' : 'Update failed.');
                }
            }
            header("Location: " . BASE_URL . "/stock_manager/variants.php?product_id={$pid}"); exit;
        }

        case 'delete_variant': {
            $variantId = (int) filter_input(INPUT_POST, 'variant_id', FILTER_VALIDATE_INT);
            if ($variantId <= 0) { header("Location: " . BASE_URL . "/stock_manager/variants.php?product_id={$pid}"); exit; }

            try {
                $ok = $productModel->deleteVariant($variantId);
                AuthController::setFlash($ok ? 'success' : 'error', $ok ? 'Variant deleted.' : 'Delete failed.');
            } catch (mysqli_sql_exception $e) {
                // Foreign key constraint — variant is in an order
                AuthController::setFlash('error', 'Cannot delete: this variant is referenced in existing orders.');
            }
            header("Location: " . BASE_URL . "/stock_manager/variants.php?product_id={$pid}"); exit;
        }

        case 'adjust_stock': {
            $variantId = (int) filter_input(INPUT_POST, 'variant_id', FILTER_VALIDATE_INT);
            $delta     = (int) filter_input(INPUT_POST, 'delta',      FILTER_VALIDATE_INT);
            if ($variantId > 0) {
                $productModel->adjustStock($variantId, $delta);
                AuthController::setFlash('success', 'Stock adjusted.');
            }
            header("Location: " . BASE_URL . "/stock_manager/variants.php?product_id={$pid}"); exit;
        }
    }
}

// ── Data ──────────────────────────────────────────────────────────────────────
$flash    = AuthController::getFlash();
$variants = $product ? $productModel->getVariantsByProductId($productId) : [];
$allProducts = $productModel->getAllProducts(); // For product switcher
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $product ? 'Variants: ' . htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') : 'Inventory' ?> — Venduxe</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <style>
        .stock-input { width: 72px; text-align: center; }
        .color-dot {
            display: inline-block;
            width: 12px; height: 12px;
            border-radius: 50%;
            border: 1px solid var(--clr-border);
            vertical-align: middle;
            margin-right: var(--sp-2);
        }
    </style>
</head>
<body>

<header class="site-header">
    <nav class="nav-container">
        <a href="<?= BASE_URL ?>/index.php" style="font-family:var(--ff-display);font-size:var(--fs-xl);letter-spacing:var(--ls-widest);font-weight:var(--fw-regular);">VENDUXE</a>
        <ul class="nav-links">
            <li><a href="<?= BASE_URL ?>/stock_manager/dashboard.php">Products</a></li>
            <li><a href="<?= BASE_URL ?>/logout.php">Sign Out</a></li>
        </ul>
    </nav>
</header>

<main class="site-main">
<div class="dashboard-layout">

    <!-- Sidebar -->
    <aside class="dashboard-sidebar">
        <p class="sidebar-heading">Stock Manager</p>
        <nav class="sidebar-nav">
            <a href="<?= BASE_URL ?>/stock_manager/dashboard.php">Products</a>
            <a href="<?= BASE_URL ?>/stock_manager/variants.php" class="is-active">Inventory / Variants</a>
        </nav>
        <div class="sidebar-user">
            <p class="sidebar-user__name"><?= htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <p class="sidebar-user__role">Stock Manager</p>
        </div>
    </aside>

    <!-- Main -->
    <div class="dashboard-main">

        <!-- Flash -->
        <?php if ($flash): ?>
        <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" style="margin-bottom:var(--sp-6);" role="alert">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <!-- Product Selector -->
        <div class="dashboard-header" style="flex-wrap:wrap;gap:var(--sp-4);">
            <div>
                <h1 class="dashboard-title">
                    <?php if ($product): ?>
                        Variants — <?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>
                    <?php else: ?>
                        Inventory Management
                    <?php endif; ?>
                </h1>
                <p class="muted body-sm" style="margin-top:var(--sp-2);">
                    <?php if ($product): ?>
                        Managing SKUs, sizes, colours and stock for this product.
                    <?php else: ?>
                        Select a product below to manage its variants.
                    <?php endif; ?>
                </p>
            </div>
            <div style="display:flex;align-items:center;gap:var(--sp-3);">
                <label class="form-label" for="product-switcher" style="white-space:nowrap;">Switch product:</label>
                <select id="product-switcher" class="form-control" style="min-width:220px;" onchange="if(this.value) window.location='/stock_manager/variants.php?product_id='+this.value;">
                    <option value="">— Select a product —</option>
                    <?php foreach ($allProducts as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= ((int)$p['id'] === $productId) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($product): ?>
                <button type="button" id="btn-add-variant" class="btn-primary btn--sm">+ Add Variant</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$product): ?>
            <!-- No product selected -->
            <div class="empty-state">
                <svg class="empty-state__icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                <p class="empty-state__title">Select a product</p>
                <p class="empty-state__desc">Use the dropdown above to select a product and manage its size/colour variants.</p>
            </div>
        <?php else: ?>

        <!-- Variant table -->
        <div class="table-wrap" style="margin-top:var(--sp-6);">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Size</th>
                        <th>Colour</th>
                        <th>Stock Qty</th>
                        <th>Quick Adjust</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($variants)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center;padding:var(--sp-10);color:var(--clr-text-muted);">
                            No variants yet. Add the first variant above.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($variants as $variant):
                        $stockClass = (int)$variant['stock_quantity'] === 0 ? 'stock-zero'
                                    : ((int)$variant['stock_quantity'] <= 3 ? 'stock-low' : 'stock-ok');
                        $colorDotColor = match(strtolower($variant['color'])) {
                            'black' => '#1A1A1A',
                            'white' => '#F5F5F0',
                            'taupe' => '#A89880',
                            default => '#CCCCCC',
                        };
                    ?>
                    <tr>
                        <td><code style="font-size:var(--fs-xs);letter-spacing:0.05em;"><?= htmlspecialchars($variant['sku'], ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td><span style="font-weight:var(--fw-medium);"><?= htmlspecialchars($variant['size'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td>
                            <span class="color-dot" style="background-color:<?= $colorDotColor ?>;<?= strtolower($variant['color']) === 'white' ? 'border-color:#CCC;' : '' ?>"></span>
                            <?= htmlspecialchars($variant['color'], ENT_QUOTES, 'UTF-8') ?>
                        </td>
                        <td><span class="<?= $stockClass ?>" style="font-weight:var(--fw-medium);"><?= (int)$variant['stock_quantity'] ?></span></td>
                        <td>
                            <div style="display:flex;gap:var(--sp-2);align-items:center;">
                                <form method="POST" style="display:flex;gap:4px;">
                                    <input type="hidden" name="_action"    value="adjust_stock">
                                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                                    <input type="hidden" name="variant_id" value="<?= (int)$variant['id'] ?>">
                                    <input type="hidden" name="delta"      value="-1">
                                    <button type="submit" class="btn-secondary btn--sm" title="Remove 1">−1</button>
                                </form>
                                <form method="POST" style="display:flex;gap:4px;">
                                    <input type="hidden" name="_action"    value="adjust_stock">
                                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                                    <input type="hidden" name="variant_id" value="<?= (int)$variant['id'] ?>">
                                    <input type="hidden" name="delta"      value="1">
                                    <button type="submit" class="btn-secondary btn--sm" title="Add 1">+1</button>
                                </form>
                            </div>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button
                                    type="button"
                                    class="btn-secondary btn--sm js-edit-variant"
                                    data-id="<?= (int)$variant['id'] ?>"
                                    data-size="<?= htmlspecialchars($variant['size'],  ENT_QUOTES, 'UTF-8') ?>"
                                    data-color="<?= htmlspecialchars($variant['color'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-sku="<?= htmlspecialchars($variant['sku'],   ENT_QUOTES, 'UTF-8') ?>"
                                    data-stock="<?= (int)$variant['stock_quantity'] ?>"
                                >Edit</button>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete variant <?= htmlspecialchars($variant['sku'], ENT_QUOTES, 'UTF-8') ?>?');">
                                    <input type="hidden" name="_action"    value="delete_variant">
                                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                                    <input type="hidden" name="variant_id" value="<?= (int)$variant['id'] ?>">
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
        <p class="muted" style="margin-top:var(--sp-4);font-size:var(--fs-xs);text-align:right;">
            <?= count($variants) ?> variant<?= count($variants) !== 1 ? 's' : '' ?>
            &nbsp;&middot;&nbsp;
            <span class="stock-low">Red = low stock (≤ 3)</span>
            &nbsp;&middot;&nbsp;
            <span class="stock-zero">Strikethrough = out of stock</span>
        </p>

        <?php endif; // $product ?>
    </div>
</div>
</main>

<!-- ── Add Variant Modal ──────────────────────────────────────────────────────── -->
<div class="modal-overlay" id="modal-add-variant" role="dialog" aria-modal="true" aria-labelledby="modal-av-title">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-av-title">Add Variant</h2>
            <button type="button" class="modal-close js-close-modal" aria-label="Close">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST">
            <input type="hidden" name="_action"    value="add_variant">
            <input type="hidden" name="product_id" value="<?= $productId ?>">
            <div class="form" style="gap:var(--sp-5);">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="av-size">Size *</label>
                        <select id="av-size" name="size" class="form-control" required>
                            <option value="">— Select —</option>
                            <?php foreach (['XS','S','M','L','XL','XXL'] as $sz): ?>
                            <option value="<?= $sz ?>"><?= $sz ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="av-color">Colour *</label>
                        <select id="av-color" name="color" class="form-control" required>
                            <option value="">— Select —</option>
                            <option value="Taupe">Taupe</option>
                            <option value="Black">Black</option>
                            <option value="White">White</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="av-sku">SKU *</label>
                        <input id="av-sku" name="sku" type="text" class="form-control" placeholder="VDX-XXX-M-TAU" required style="text-transform:uppercase;" oninput="this.value=this.value.toUpperCase()">
                        <p class="form-hint">Must be globally unique. Suggested: VDX-[CODE]-[SIZE]-[CLR]</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="av-stock">Stock Quantity *</label>
                        <input id="av-stock" name="stock_quantity" type="number" min="0" class="form-control" value="0" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary js-close-modal">Cancel</button>
                <button type="submit" class="btn-primary">Add Variant</button>
            </div>
        </form>
    </div>
</div>

<!-- ── Edit Variant Modal ─────────────────────────────────────────────────────── -->
<div class="modal-overlay" id="modal-edit-variant" role="dialog" aria-modal="true" aria-labelledby="modal-ev-title">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-ev-title">Edit Variant</h2>
            <button type="button" class="modal-close js-close-modal" aria-label="Close">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST">
            <input type="hidden" name="_action"    value="edit_variant">
            <input type="hidden" name="product_id" value="<?= $productId ?>">
            <input type="hidden" name="variant_id" id="ev-id">
            <div class="form" style="gap:var(--sp-5);">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="ev-size">Size *</label>
                        <select id="ev-size" name="size" class="form-control" required>
                            <?php foreach (['XS','S','M','L','XL','XXL'] as $sz): ?>
                            <option value="<?= $sz ?>"><?= $sz ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ev-color">Colour *</label>
                        <select id="ev-color" name="color" class="form-control" required>
                            <option value="Taupe">Taupe</option>
                            <option value="Black">Black</option>
                            <option value="White">White</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="ev-sku">SKU *</label>
                        <input id="ev-sku" name="sku" type="text" class="form-control" required style="text-transform:uppercase;" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ev-stock">Stock Quantity *</label>
                        <input id="ev-stock" name="stock_quantity" type="number" min="0" class="form-control" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary js-close-modal">Cancel</button>
                <button type="submit" class="btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ── Modal helpers ──────────────────────────────────────────────────── */
function openModal(id) {
    document.getElementById(id)?.classList.add('is-open');
    document.body.style.overflow = 'hidden';
}
function closeAllModals() {
    document.querySelectorAll('.modal-overlay').forEach(o => o.classList.remove('is-open'));
    document.body.style.overflow = '';
}

document.getElementById('btn-add-variant')?.addEventListener('click', () => openModal('modal-add-variant'));

document.querySelectorAll('.js-close-modal,.modal-close').forEach(btn => {
    btn.addEventListener('click', closeAllModals);
});

document.querySelectorAll('.modal-overlay').forEach(o => {
    o.addEventListener('click', e => { if (e.target === o) closeAllModals(); });
});

document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAllModals(); });

/* ── Edit variant — populate modal ─────────────────────────────────── */
document.querySelectorAll('.js-edit-variant').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('ev-id').value    = btn.dataset.id;
        document.getElementById('ev-size').value  = btn.dataset.size;
        document.getElementById('ev-color').value = btn.dataset.color;
        document.getElementById('ev-sku').value   = btn.dataset.sku;
        document.getElementById('ev-stock').value = btn.dataset.stock;
        openModal('modal-edit-variant');
    });
});
</script>

</body>
</html>
