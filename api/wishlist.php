<?php
declare(strict_types=1);

/**
 * api/wishlist.php — Venduxe
 *
 * JSON API endpoint for wishlist toggle.
 * Called via fetch() POST from product cards and product detail pages.
 *
 * Request  : POST — Content-Type: application/json — Body: { "product_id": N }
 * Response : JSON — { "success": bool, "wishlisted": bool, "message": string }
 *
 * Requires: authenticated session (role: customer)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── Enforce JSON response for all exits ───────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// ── Only allow XHR / fetch calls ──────────────────────────────────────────────
if (
    ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest' &&
    ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// ── Require login ─────────────────────────────────────────────────────────────
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please sign in to manage your wishlist.']);
    exit;
}

// ── Only POST ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required.']);
    exit;
}

// ── Parse JSON body ───────────────────────────────────────────────────────────
$body      = (string) file_get_contents('php://input');
$payload   = json_decode($body, true);
$productId = isset($payload['product_id']) ? (int) $payload['product_id'] : 0;

if ($productId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid product_id.']);
    exit;
}

// ── Initialise dependencies ───────────────────────────────────────────────────
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../models/WishlistModel.php';
require_once __DIR__ . '/../models/ProductModel.php';

$wishlistModel = new WishlistModel($conn);
$productModel  = new ProductModel($conn);

// ── Verify the product exists and is published ────────────────────────────────
$product = $productModel->getPublishedProductById($productId);

if ($product === null) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Product not found.']);
    exit;
}

// ── Toggle wishlist state ─────────────────────────────────────────────────────
$userId     = (int) $_SESSION['user_id'];
$nowSaved   = $wishlistModel->toggleWishlist($userId, $productId);

$message = $nowSaved
    ? 'Added to your wishlist.'
    : 'Removed from your wishlist.';

http_response_code(200);
echo json_encode([
    'success'    => true,
    'wishlisted' => $nowSaved,
    'message'    => $message,
]);
exit;
