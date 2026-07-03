<?php
declare(strict_types=1);

/**
 * CartModel.php — Venduxe
 *
 * Handles all database operations for the `cart_items` table.
 *
 * Business rules enforced here:
 *  - A user can only have one row per variant (UNIQUE KEY on user_id + variant_id).
 *    Adding the same variant again increases quantity instead of inserting a duplicate.
 *  - Quantity is always ≥ 1. Callers should remove the item instead of setting qty to 0.
 *  - Stock is checked before quantity increases (caller can use ProductModel::getVariantById
 *    to retrieve stock_quantity and validate before calling addItem / updateQuantity).
 *
 * All queries use mysqli prepared statements.
 */
class CartModel
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    // =========================================================================
    // READ
    // =========================================================================

    /**
     * Fetch all cart items for a user, joined with variant and product data.
     * Returns everything needed to render the cart page in a single query.
     *
     * @return array[]
     */
    public function getCartByUserId(int $userId): array
    {
        $stmt = $this->conn->prepare(
            'SELECT ci.id AS cart_item_id,
                    ci.quantity,
                    ci.added_at,
                    pv.id    AS variant_id,
                    pv.size,
                    pv.color,
                    pv.sku,
                    pv.stock_quantity,
                    p.id     AS product_id,
                    p.title  AS product_title,
                    p.price  AS unit_price,
                    p.featured_image_path,
                    (p.price * ci.quantity) AS line_total
             FROM   cart_items ci
             JOIN   product_variants pv ON ci.variant_id = pv.id
             JOIN   products p          ON pv.product_id  = p.id
             WHERE  ci.user_id = ?
             ORDER BY ci.added_at DESC'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Count the total number of distinct items (rows) in a user's cart.
     * Useful for the cart badge in the nav.
     */
    public function countItems(int $userId): int
    {
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) FROM cart_items WHERE user_id = ?'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();

        return (int) $count;
    }

    /**
     * Calculate the grand total value of all items in a user's cart.
     *
     * @return float  0.00 if the cart is empty.
     */
    public function getCartTotal(int $userId): float
    {
        $stmt = $this->conn->prepare(
            'SELECT COALESCE(SUM(p.price * ci.quantity), 0) AS grand_total
             FROM   cart_items ci
             JOIN   product_variants pv ON ci.variant_id = pv.id
             JOIN   products p          ON pv.product_id  = p.id
             WHERE  ci.user_id = ?'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->bind_result($total);
        $stmt->fetch();
        $stmt->close();

        return (float) $total;
    }

    /**
     * Find a specific cart item row for a user + variant combination.
     *
     * @return array|null
     */
    public function getCartItem(int $userId, int $variantId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, user_id, variant_id, quantity, added_at
             FROM   cart_items
             WHERE  user_id = ? AND variant_id = ?
             LIMIT 1'
        );
        $stmt->bind_param('ii', $userId, $variantId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    // =========================================================================
    // WRITE
    // =========================================================================

    /**
     * Add a variant to the cart, or increase its quantity if it already exists.
     *
     * Uses INSERT … ON DUPLICATE KEY UPDATE to handle the UNIQUE constraint on
     * (user_id, variant_id) atomically without a separate SELECT.
     *
     * @param  int $quantity  Units to add (must be ≥ 1).
     * @return bool
     */
    public function addItem(int $userId, int $variantId, int $quantity = 1): bool
    {
        if ($quantity < 1) {
            $quantity = 1;
        }

        $stmt = $this->conn->prepare(
            'INSERT INTO cart_items (user_id, variant_id, quantity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)'
        );
        $stmt->bind_param('iii', $userId, $variantId, $quantity);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Set a cart item's quantity to an explicit value.
     * Call this from the qty-stepper AJAX endpoint.
     *
     * @param  int $newQuantity  Must be ≥ 1.
     * @return bool
     */
    public function updateQuantity(int $userId, int $variantId, int $newQuantity): bool
    {
        if ($newQuantity < 1) {
            // Treat setting qty to 0 as a removal
            return $this->removeItem($userId, $variantId);
        }

        $stmt = $this->conn->prepare(
            'UPDATE cart_items
             SET quantity = ?
             WHERE user_id = ? AND variant_id = ?'
        );
        $stmt->bind_param('iii', $newQuantity, $userId, $variantId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Remove a specific variant from the user's cart.
     */
    public function removeItem(int $userId, int $variantId): bool
    {
        $stmt = $this->conn->prepare(
            'DELETE FROM cart_items WHERE user_id = ? AND variant_id = ?'
        );
        $stmt->bind_param('ii', $userId, $variantId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Remove all items from a user's cart.
     * Called after a successful order placement.
     */
    public function clearCart(int $userId): bool
    {
        $stmt = $this->conn->prepare(
            'DELETE FROM cart_items WHERE user_id = ?'
        );
        $stmt->bind_param('i', $userId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    // =========================================================================
    // VALIDATION HELPERS
    // =========================================================================

    /**
     * Check whether adding `$requestedQty` units of a variant would exceed
     * the available stock.
     *
     * Returns the shortfall (positive means not enough stock).
     * Returns 0 if stock is sufficient.
     *
     * Example:
     *   stock = 3, cart already has 2, requesting 2 more → shortfall = 1
     */
    public function checkStockAvailability(int $userId, int $variantId, int $requestedQty): int
    {
        // Current qty already in cart
        $existing = $this->getCartItem($userId, $variantId);
        $currentQty = $existing ? (int) $existing['quantity'] : 0;

        // Available stock from variant
        $stmt = $this->conn->prepare(
            'SELECT stock_quantity FROM product_variants WHERE id = ? LIMIT 1'
        );
        $stmt->bind_param('i', $variantId);
        $stmt->execute();
        $stmt->bind_result($stock);
        $stmt->fetch();
        $stmt->close();

        $needed    = $currentQty + $requestedQty;
        $shortfall = $needed - (int) $stock;

        return max(0, $shortfall);
    }
}
