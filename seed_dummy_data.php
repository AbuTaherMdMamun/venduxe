<?php
declare(strict_types=1);

/**
 * seed_dummy_data.php — Venduxe
 *
 * One-time database seeder.
 * Run via browser: http://localhost/venduxe/seed_dummy_data.php
 * DELETE THIS FILE after seeding is confirmed.
 *
 * Seeds:
 *   - 3 categories
 *   - 5 products (all published)
 *   - 28 product variants across Taupe, Black, and White colourways
 */

// ── Safety guard: only run from CLI or localhost ──────────────────────────────
$allowedHosts = ['localhost', '127.0.0.1', '::1'];
$remoteAddr   = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddr, $allowedHosts, true) && PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Access denied. This script may only be run from localhost.');
}

require_once __DIR__ . '/config/db_connect.php';

// ── Prevent duplicate seeding ─────────────────────────────────────────────────
$check = $conn->query('SELECT COUNT(*) FROM categories');
if ((int) $check->fetch_row()[0] > 0) {
    echo render('⚠️  Already Seeded',
        '<p>The <code>categories</code> table already has rows. '
        . 'Seeding was skipped to prevent duplicates.</p>'
        . '<p>Delete all rows manually in phpMyAdmin if you need to re-seed.</p>');
    exit;
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function insert_category(mysqli $db, string $name, string $slug, string $gender): int
{
    $stmt = $db->prepare(
        'INSERT INTO categories (name, slug, gender) VALUES (?, ?, ?)'
    );
    $stmt->bind_param('sss', $name, $slug, $gender);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();
    return $id;
}

function insert_product(
    mysqli  $db,
    int     $catId,
    string  $title,
    string  $desc,
    float   $price
): int {
    $status = 'published';
    $stmt   = $db->prepare(
        'INSERT INTO products (category_id, title, description, price, status) '
        . 'VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issds', $catId, $title, $desc, $price, $status);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();
    return $id;
}

function insert_variant(
    mysqli $db,
    int    $productId,
    string $size,
    string $color,
    string $sku,
    int    $stock
): int {
    $stmt = $db->prepare(
        'INSERT INTO product_variants (product_id, size, color, sku, stock_quantity) '
        . 'VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('isssi', $productId, $size, $color, $sku, $stock);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();
    return $id;
}

$log = [];
$err = [];

function ok(string $msg): void  { global $log; $log[] = $msg; }
function fail(string $msg): void { global $err; $err[] = $msg; }

// ── Begin transaction ─────────────────────────────────────────────────────────
$conn->begin_transaction();

try {

    // ── CATEGORIES ────────────────────────────────────────────────────────────
    $catShirts    = insert_category($conn, 'Shirts',    'shirts',    'mens');
    $catTrousers  = insert_category($conn, 'Trousers',  'trousers',  'mens');
    $catOuterwear = insert_category($conn, 'Outerwear', 'outerwear', 'unisex');

    ok("Category created: Shirts (id={$catShirts})");
    ok("Category created: Trousers (id={$catTrousers})");
    ok("Category created: Outerwear (id={$catOuterwear})");

    // ── PRODUCT 1 — Double Gauze Relaxed Shirt ────────────────────────────────
    $p1 = insert_product(
        $conn, $catShirts,
        'Double Gauze Relaxed Shirt',
        'A deconstructed, drop-shoulder shirt crafted from double-layered gauze cotton. '
        . 'The open-weave construction creates a weightless hand-feel with subtle texture. '
        . 'Relaxed silhouette with a curved hem. Best worn loose.'
        . "\n\nFabric: 100% Double Gauze Cotton. Care: Hand wash cold.",
        185.00
    );
    ok("Product created: Double Gauze Relaxed Shirt (id={$p1})");

    // Variants: S M L XL × Taupe Black White
    $p1Variants = [
        ['S',  'Taupe', 'VDX-DGS-S-TAU',  12],
        ['M',  'Taupe', 'VDX-DGS-M-TAU',  18],
        ['L',  'Taupe', 'VDX-DGS-L-TAU',  14],
        ['XL', 'Taupe', 'VDX-DGS-XL-TAU',  8],
        ['S',  'Black', 'VDX-DGS-S-BLK',  10],
        ['M',  'Black', 'VDX-DGS-M-BLK',  16],
        ['L',  'Black', 'VDX-DGS-L-BLK',  12],
        ['XL', 'Black', 'VDX-DGS-XL-BLK',  6],
        ['S',  'White', 'VDX-DGS-S-WHT',   8],
        ['M',  'White', 'VDX-DGS-M-WHT',  14],
        ['L',  'White', 'VDX-DGS-L-WHT',  10],
        ['XL', 'White', 'VDX-DGS-XL-WHT',  4],
    ];
    foreach ($p1Variants as [$sz, $cl, $sku, $qty]) {
        insert_variant($conn, $p1, $sz, $cl, $sku, $qty);
        ok("  Variant: {$sz} / {$cl} — SKU {$sku} — Stock {$qty}");
    }

    // ── PRODUCT 2 — Waffle-Textured Baggy Trousers ────────────────────────────
    $p2 = insert_product(
        $conn, $catTrousers,
        'Waffle-Textured Baggy Trousers',
        'Wide-cut trousers in a medium-weight waffle-weave cotton. '
        . 'The grid texture lends quiet dimension to a deliberately oversized silhouette. '
        . 'Elasticated waistband with a single welt pocket at the back.'
        . "\n\nFabric: 100% Waffle-Weave Cotton. Care: Machine wash cold, lay flat to dry.",
        225.00
    );
    ok("Product created: Waffle-Textured Baggy Trousers (id={$p2})");

    $p2Variants = [
        ['M',  'Taupe', 'VDX-WBT-M-TAU',  20],
        ['L',  'Taupe', 'VDX-WBT-L-TAU',  16],
        ['XL', 'Taupe', 'VDX-WBT-XL-TAU', 10],
        ['M',  'Black', 'VDX-WBT-M-BLK',  18],
        ['L',  'Black', 'VDX-WBT-L-BLK',  14],
        ['XL', 'Black', 'VDX-WBT-XL-BLK',  8],
    ];
    foreach ($p2Variants as [$sz, $cl, $sku, $qty]) {
        insert_variant($conn, $p2, $sz, $cl, $sku, $qty);
        ok("  Variant: {$sz} / {$cl} — SKU {$sku} — Stock {$qty}");
    }

    // ── PRODUCT 3 — Double Gauze Oversized Shirt ──────────────────────────────
    $p3 = insert_product(
        $conn, $catShirts,
        'Double Gauze Oversized Shirt',
        'An elongated, boxy shirt in the same double gauze weave. '
        . 'Features a minimalist band collar, hidden button placket, and chest pocket. '
        . 'Intentionally oversized for a layered, sculptural look.'
        . "\n\nFabric: 100% Double Gauze Cotton. Care: Hand wash cold, line dry.",
        210.00
    );
    ok("Product created: Double Gauze Oversized Shirt (id={$p3})");

    $p3Variants = [
        ['S',  'White', 'VDX-DOS-S-WHT',   6],
        ['M',  'White', 'VDX-DOS-M-WHT',  14],
        ['L',  'White', 'VDX-DOS-L-WHT',  10],
        ['XL', 'White', 'VDX-DOS-XL-WHT',  4],
        ['M',  'Black', 'VDX-DOS-M-BLK',  12],
        ['L',  'Black', 'VDX-DOS-L-BLK',   8],
        ['XL', 'Black', 'VDX-DOS-XL-BLK',  4],
    ];
    foreach ($p3Variants as [$sz, $cl, $sku, $qty]) {
        insert_variant($conn, $p3, $sz, $cl, $sku, $qty);
        ok("  Variant: {$sz} / {$cl} — SKU {$sku} — Stock {$qty}");
    }

    // ── PRODUCT 4 — Waffle-Weave Wide-Leg Trousers ───────────────────────────
    $p4 = insert_product(
        $conn, $catTrousers,
        'Waffle-Weave Wide-Leg Trousers',
        'A refined wide-leg trouser in structured waffle cotton. '
        . 'High rise with a clean flat front, side seam pockets, and a pressed centre crease. '
        . 'The weight of the fabric holds the silhouette without stiffness.'
        . "\n\nFabric: 100% Waffle-Weave Cotton. Care: Machine wash cold, hang to dry.",
        250.00
    );
    ok("Product created: Waffle-Weave Wide-Leg Trousers (id={$p4})");

    $p4Variants = [
        ['M',  'Black', 'VDX-WWL-M-BLK',  14],
        ['L',  'Black', 'VDX-WWL-L-BLK',  10],
        ['XL', 'Black', 'VDX-WWL-XL-BLK',  6],
        ['M',  'White', 'VDX-WWL-M-WHT',  10],
        ['L',  'White', 'VDX-WWL-L-WHT',   8],
        ['XL', 'White', 'VDX-WWL-XL-WHT',  4],
        ['M',  'Taupe', 'VDX-WWL-M-TAU',  12],
        ['L',  'Taupe', 'VDX-WWL-L-TAU',   8],
    ];
    foreach ($p4Variants as [$sz, $cl, $sku, $qty]) {
        insert_variant($conn, $p4, $sz, $cl, $sku, $qty);
        ok("  Variant: {$sz} / {$cl} — SKU {$sku} — Stock {$qty}");
    }

    // ── PRODUCT 5 — Double Gauze Unstructured Jacket ─────────────────────────
    $p5 = insert_product(
        $conn, $catOuterwear,
        'Double Gauze Unstructured Jacket',
        'A deconstructed single-button jacket in double gauze. '
        . 'Fully unlined with a soft-rolled lapel, patch pockets, and a clean straight hem. '
        . 'Worn as a light layer it redefines the boundary between shirt and jacket.'
        . "\n\nFabric: 100% Double Gauze Cotton. Care: Hand wash cold, reshape while damp.",
        320.00
    );
    ok("Product created: Double Gauze Unstructured Jacket (id={$p5})");

    $p5Variants = [
        ['S',  'Taupe', 'VDX-DGJ-S-TAU',   6],
        ['M',  'Taupe', 'VDX-DGJ-M-TAU',  10],
        ['L',  'Taupe', 'VDX-DGJ-L-TAU',   8],
        ['XL', 'Taupe', 'VDX-DGJ-XL-TAU',  4],
        ['M',  'Black', 'VDX-DGJ-M-BLK',   8],
        ['L',  'Black', 'VDX-DGJ-L-BLK',   6],
        ['XL', 'Black', 'VDX-DGJ-XL-BLK',  3],
    ];
    foreach ($p5Variants as [$sz, $cl, $sku, $qty]) {
        insert_variant($conn, $p5, $sz, $cl, $sku, $qty);
        ok("  Variant: {$sz} / {$cl} — SKU {$sku} — Stock {$qty}");
    }

    // ── Commit ────────────────────────────────────────────────────────────────
    $conn->commit();
    ok('✅ Transaction committed successfully.');

} catch (Throwable $e) {
    $conn->rollback();
    fail('Transaction rolled back: ' . $e->getMessage());
}

// ── Render result ─────────────────────────────────────────────────────────────
$variantTotal = count(array_filter($log, fn($l) => str_starts_with($l, '  Variant:')));
$productTotal = count(array_filter($log, fn($l) => str_contains($l, 'Product created:')));
$catTotal     = count(array_filter($log, fn($l) => str_contains($l, 'Category created:')));

$summary = empty($err)
    ? "Seeded {$catTotal} categories, {$productTotal} products, {$variantTotal} variants."
    : 'Seeding failed — see errors below.';

echo render(
    empty($err) ? '✅ Seeding Complete' : '❌ Seeding Failed',
    $summary,
    $log,
    $err
);

function render(string $title, string $summary, array $log = [], array $errors = []): string
{
    $logHtml = implode('', array_map(
        fn($l) => '<li style="padding:2px 0; font-family:monospace; font-size:13px; '
                  . (str_starts_with($l, '  ') ? 'color:#6B6560;margin-left:16px;' : 'font-weight:500;')
                  . '">' . htmlspecialchars($l, ENT_QUOTES, 'UTF-8') . '</li>',
        $log
    ));

    $errHtml = implode('', array_map(
        fn($e) => '<li style="color:#8B2635;font-family:monospace;font-size:13px;padding:2px 0;">' . htmlspecialchars($e, ENT_QUOTES, 'UTF-8') . '</li>',
        $errors
    ));

    $errBlock = $errHtml ? "<h3 style='color:#8B2635;margin-top:24px;'>Errors</h3><ul style='margin:8px 0;padding:0;list-style:none;'>{$errHtml}</ul>" : '';
    $logBlock = $logHtml ? "<h3 style='margin-top:24px;font-size:14px;color:#6B6560;'>Operation Log</h3><ul style='margin:8px 0;padding:0;list-style:none;'>{$logHtml}</ul>" : '';
    $warning  = empty($errors)
        ? "<p style='margin-top:24px;padding:12px 16px;background:#FFF8E6;border-left:3px solid #C08030;font-size:13px;'>
               ⚠️ <strong>Security:</strong> Delete <code>seed_dummy_data.php</code> from your server now that seeding is complete.
           </p>"
        : '';

    return "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'>
        <title>Venduxe Seeder</title>
        <style>
          body{font-family:'Inter',sans-serif;background:#F5F5F0;color:#1A1A1A;padding:48px;max-width:800px;margin:0 auto;}
          h1{font-family:Georgia,serif;font-weight:300;font-size:2rem;margin-bottom:4px;}
          h2{font-size:.75rem;letter-spacing:.2em;text-transform:uppercase;color:#A89880;margin-bottom:24px;font-weight:500;}
          code{background:#E8E6E0;padding:1px 5px;border-radius:2px;font-size:12px;}
        </style>
    </head><body>
        <h1>{$title}</h1>
        <h2>Venduxe Database Seeder</h2>
        <p style='font-size:15px;color:#6B6560;'>{$summary}</p>
        {$warning}
        {$errBlock}
        {$logBlock}
    </body></html>";
}
