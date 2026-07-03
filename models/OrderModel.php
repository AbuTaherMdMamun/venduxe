<?php
declare(strict_types=1);

/**
 * OrderModel.php — Venduxe
 *
 * Handles all database operations for `orders` and `order_items`.
 * Used by: Staff (view + update status), Customer (own order history).
 * All queries use mysqli prepared statements.
 */
class OrderModel
{
    private mysqli $conn;

    private const VALID_STATUSES = [
        'pending', 'processing', 'shipped', 'delivered', 'cancelled',
    ];

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    // =========================================================================
    // STAFF — ALL ORDERS
    // =========================================================================

    /**
     * Return all orders joined with customer info, newest first.
     * @return array[]
     */
    public function getAllOrders(): array
    {
        $stmt = $this->conn->prepare(
            'SELECT o.id, o.total_amount, o.shipping_address, o.status,
                    o.created_at,
                    u.id   AS user_id,
                    u.name AS customer_name,
                    u.email AS customer_email
             FROM   orders o
             JOIN   users u ON o.user_id = u.id
             ORDER BY o.created_at DESC'
        );
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Return a single order with customer info.
     * @return array|null
     */
    public function getOrderById(int $orderId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT o.id, o.total_amount, o.shipping_address, o.status,
                    o.created_at,
                    u.id    AS user_id,
                    u.name  AS customer_name,
                    u.email AS customer_email
             FROM   orders o
             JOIN   users u ON o.user_id = u.id
             WHERE  o.id = ?
             LIMIT 1'
        );
        $stmt->bind_param('i', $orderId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /**
     * Return all line-items for an order, with variant and product info.
     * @return array[]
     */
    public function getOrderItems(int $orderId): array
    {
        $stmt = $this->conn->prepare(
            'SELECT oi.id, oi.quantity, oi.price_at_time,
                    (oi.quantity * oi.price_at_time) AS line_total,
                    pv.size, pv.color, pv.sku,
                    p.id    AS product_id,
                    p.title AS product_title,
                    p.featured_image_path
             FROM   order_items oi
             JOIN   product_variants pv ON oi.variant_id  = pv.id
             JOIN   products         p  ON pv.product_id  = p.id
             WHERE  oi.order_id = ?
             ORDER BY oi.id ASC'
        );
        $stmt->bind_param('i', $orderId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Update the status of an order. Staff only.
     * Validates against the allowed ENUM values before writing.
     */
    public function updateStatus(int $orderId, string $newStatus): bool
    {
        if (!in_array($newStatus, self::VALID_STATUSES, true)) {
            return false;
        }

        $stmt = $this->conn->prepare(
            'UPDATE orders SET status = ? WHERE id = ?'
        );
        $stmt->bind_param('si', $newStatus, $orderId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    // =========================================================================
    // CUSTOMER — OWN ORDERS
    // =========================================================================

    /**
     * Return all orders for a specific customer, newest first.
     * @return array[]
     */
    public function getOrdersByUserId(int $userId): array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, total_amount, shipping_address, status, created_at
             FROM   orders
             WHERE  user_id = ?
             ORDER BY created_at DESC'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Return a single order, verified to belong to $userId.
     * Prevents customers from viewing other users' orders.
     * @return array|null
     */
    public function getOrderByIdForUser(int $orderId, int $userId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, total_amount, shipping_address, status, created_at
             FROM   orders
             WHERE  id = ? AND user_id = ?
             LIMIT 1'
        );
        $stmt->bind_param('ii', $orderId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    // =========================================================================
    // ORDER CREATION (for future checkout flow)
    // =========================================================================

    /**
     * Create a new order from a user's cart contents.
     * Wraps the insert + items + stock deduction in a transaction.
     *
     * @param  array[]  $cartItems   Rows from CartModel::getCartByUserId()
     * @return int|false             New order ID on success, false on failure.
     */
    public function createOrderFromCart(
        int    $userId,
        float  $totalAmount,
        string $shippingAddress,
        array  $cartItems
    ): int|false {
        $this->conn->begin_transaction();

        try {
            // Insert order header
            $stmt = $this->conn->prepare(
                'INSERT INTO orders (user_id, total_amount, shipping_address, status)
                 VALUES (?, ?, ?, \'pending\')'
            );
            $stmt->bind_param('ids', $userId, $totalAmount, $shippingAddress);
            $stmt->execute();
            $orderId = (int) $this->conn->insert_id;
            $stmt->close();

            // Insert order items + deduct stock
            $itemStmt  = $this->conn->prepare(
                'INSERT INTO order_items (order_id, variant_id, quantity, price_at_time)
                 VALUES (?, ?, ?, ?)'
            );
            $stockStmt = $this->conn->prepare(
                'UPDATE product_variants
                 SET stock_quantity = GREATEST(0, stock_quantity - ?)
                 WHERE id = ?'
            );

            foreach ($cartItems as $item) {
                $variantId = (int)   $item['variant_id'];
                $qty       = (int)   $item['quantity'];
                $price     = (float) $item['unit_price'];

                $itemStmt->bind_param('iiid', $orderId, $variantId, $qty, $price);
                $itemStmt->execute();

                $stockStmt->bind_param('ii', $qty, $variantId);
                $stockStmt->execute();
            }

            $itemStmt->close();
            $stockStmt->close();

            $this->conn->commit();
            return $orderId;

        } catch (Throwable $e) {
            $this->conn->rollback();
            return false;
        }
    }

    // =========================================================================
    // COUNTS (stat cards)
    // =========================================================================

    /** Count all orders. */
    public function countAll(): int
    {
        $result = $this->conn->query('SELECT COUNT(*) FROM orders');
        return (int) $result->fetch_row()[0];
    }

    /** Count orders by status. */
    public function countByStatus(string $status): int
    {
        if (!in_array($status, self::VALID_STATUSES, true)) {
            return 0;
        }
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) FROM orders WHERE status = ?'
        );
        $stmt->bind_param('s', $status);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();
        return (int) $count;
    }
}
