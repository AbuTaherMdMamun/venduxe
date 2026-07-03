<?php
declare(strict_types=1);

/**
 * api/cart.php — Venduxe
 *
 * JSON API endpoint for cart operations.
 * Called via fetch() POST from product detail and cart pages.
 *
 * POST  { "variant_id": N, "quantity": N }
 *   → { "success": bool, "message": string, "cart_count": int }
 *
 * DELETE  { "variant_id": N }
 *   → { "success": bool, "message": string, "cart_count": int }
 *
 * PATCH  { "variant_id": N, "quantity": N }
 *   → { "success": bool, "message": string, "cart_count": int }
 */

if (session_status() === PHP_SESSION_NONE) { session_start(); }

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// ── Reject non-XHR ────────────────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isXhr  = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

if (!$isXhr && !in_array($method, ['POST', 'PATCH', 'DELETE'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// ── Require authentication ────────────────────────────────────────────────────
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please sign in to use your cart.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];

// ── Parse JSON body ───────────────────────────────────────────────────────────
$body    = (string) file_get_contents('php://input');
$payload = json_decode($body, true);

$variantId = isset($payload['variant_id']) ? (int) $payload['variant_id'] : 0;
$quantity  = isset($payload['quantity'])   ? (int) $payload['quantity']   : 1;

if ($variantId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid variant_id.']);
    exit;
}

// ── Load dependencies ─────────────────────────────────────────────────────────
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../models/ProductModel.php';

$cartModel    = new CartModel($conn);
$productModel = new ProductModel($conn);

// ── Verify variant exists on a published product ──────────────────────────────
$variant = $productModel->getVariantById($variantId);
if ($variant === null) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Product variant not found.']);
    exit;
}

$product = $productModel->getPublishedProductById((int) $variant['product_id']);
if ($product === null) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'This product is no longer available.']);
    exit;
}

// ── Route by method ───────────────────────────────────────────────────────────
switch ($method) {

    // ── Add to cart ───────────────────────────────────────────────────────────
    case 'POST': {
        $quantity = max(1, min(10, $quantity)); // clamp 1–10

        // Check available stock
        $currentInCart = $cartModel->getCartItem($userId, $variantId)['quantity'] ?? 0;
        $stock         = (int) $variant['stock_quantity'];
        $requested     = $currentInCart + $quantity;

        if ($stock === 0) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'This variant is out of stock.']);
            exit;
        }

        if ($requested > $stock) {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'message' => "Only {$stock} available — you already have {$currentInCart} in your cart.",
            ]);
            exit;
        }

        $ok = $cartModel->addItem($userId, $variantId, $quantity);

        echo json_encode([
            'success'    => $ok,
            'message'    => $ok
                ? htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') . ' added to your cart.'
                : 'Failed to add to cart. Please try again.',
            'cart_count' => $ok ? $cartModel->countItems($userId) : 0,
        ]);
        break;
    }

    // ── Update quantity ───────────────────────────────────────────────────────
    case 'PATCH': {
        $quantity = max(1, min(10, $quantity));
        $stock    = (int) $variant['stock_quantity'];

        if ($quantity > $stock) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "Only {$stock} units available."]);
            exit;
        }

        $ok = $cartModel->updateQuantity($userId, $variantId, $quantity);

        echo json_encode([
            'success'    => $ok,
            'message'    => $ok ? 'Cart updated.' : 'Failed to update cart.',
            'cart_count' => $cartModel->countItems($userId),
        ]);
        break;
    }

    // ── Remove from cart ──────────────────────────────────────────────────────
    case 'DELETE': {
        $ok = $cartModel->removeItem($userId, $variantId);

        echo json_encode([
            'success'    => $ok,
            'message'    => $ok ? 'Item removed from cart.' : 'Failed to remove item.',
            'cart_count' => $cartModel->countItems($userId),
        ]);
        break;
    }

    default: {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
        break;
    }
}

exit;
