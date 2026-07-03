<?php
declare(strict_types=1);

/**
 * WishlistModel.php — Venduxe
 *
 * Handles all database operations for the `wishlists` table.
 *
 * Business rules:
 *  - A wishlist entry is keyed on (user_id, product_id) — UNIQUE in the schema.
 *    Attempting to add a product that is already wishlisted is handled gracefully
 *    using INSERT IGNORE, making the endpoint idempotent.
 *  - Wishlist stores product-level favourites (not variant-level).
 *    Users choose size/colour when they move an item to the cart.
 *
 * All queries use mysqli prepared statements.
 */
class WishlistModel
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
     * Fetch all wishlist entries for a user, joined with product and category data.
     * Returns everything needed to render the wishlist page in one query.
     *
     * @return array[]
     */
    public function getWishlistByUserId(int $userId): array
    {
        $stmt = $this->conn->prepare(
            'SELECT w.id AS wishlist_id,
                    w.saved_at,
                    p.id    AS product_id,
                    p.title AS product_title,
                    p.price,
                    p.featured_image_path,
                    p.status,
                    c.name  AS category_name,
                    c.slug  AS category_slug
             FROM   wishlists w
             JOIN   products    p ON w.product_id = p.id
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE  w.user_id = ?
             ORDER BY w.saved_at DESC'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Check whether a specific product is in a user's wishlist.
     * Used to render the correct heart icon state on product cards / detail pages.
     */
    public function isWishlisted(int $userId, int $productId): bool
    {
        $stmt = $this->conn->prepare(
            'SELECT 1
             FROM   wishlists
             WHERE  user_id = ? AND product_id = ?
             LIMIT 1'
        );
        $stmt->bind_param('ii', $userId, $productId);
        $stmt->execute();
        $stmt->store_result();
        $found = $stmt->num_rows > 0;
        $stmt->close();

        return $found;
    }

    /**
     * Return a flat array of product IDs currently in a user's wishlist.
     * Lets the frontend mark multiple product cards as wishlisted in one go
     * without an individual AJAX call per card.
     *
     * @return int[]
     */
    public function getWishlistedProductIds(int $userId): array
    {
        $stmt = $this->conn->prepare(
            'SELECT product_id FROM wishlists WHERE user_id = ?'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $ids    = [];

        while ($row = $result->fetch_row()) {
            $ids[] = (int) $row[0];
        }

        $stmt->close();
        return $ids;
    }

    /**
     * Count the total number of items in a user's wishlist.
     */
    public function countItems(int $userId): int
    {
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) FROM wishlists WHERE user_id = ?'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();

        return (int) $count;
    }

    // =========================================================================
    // WRITE
    // =========================================================================

    /**
     * Add a product to a user's wishlist.
     *
     * Uses INSERT IGNORE so repeated calls are safe — the unique constraint
     * (user_id, product_id) prevents duplicates without throwing an error.
     *
     * @return bool  True if the insert succeeded or the row already existed.
     */
    public function addToWishlist(int $userId, int $productId): bool
    {
        $stmt = $this->conn->prepare(
            'INSERT IGNORE INTO wishlists (user_id, product_id)
             VALUES (?, ?)'
        );
        $stmt->bind_param('ii', $userId, $productId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Remove a product from a user's wishlist.
     */
    public function removeFromWishlist(int $userId, int $productId): bool
    {
        $stmt = $this->conn->prepare(
            'DELETE FROM wishlists WHERE user_id = ? AND product_id = ?'
        );
        $stmt->bind_param('ii', $userId, $productId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Toggle wishlist state for a product.
     * Adds if not present; removes if already wishlisted.
     *
     * Returns the new state as a boolean:
     *   true  → product is now wishlisted
     *   false → product was removed from wishlist
     */
    public function toggleWishlist(int $userId, int $productId): bool
    {
        if ($this->isWishlisted($userId, $productId)) {
            $this->removeFromWishlist($userId, $productId);
            return false;
        }

        $this->addToWishlist($userId, $productId);
        return true;
    }

    /**
     * Clear all wishlist entries for a user.
     * Reserved for account deletion flows or admin action.
     */
    public function clearWishlist(int $userId): bool
    {
        $stmt = $this->conn->prepare(
            'DELETE FROM wishlists WHERE user_id = ?'
        );
        $stmt->bind_param('i', $userId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }
}
